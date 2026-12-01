<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Empresa;
use App\Models\Enums\AlquilerPor;
use App\Models\Enums\EstadoLogistica;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoCoste;
use App\Models\FacturaLinea;
use App\Models\PeticionesLogistica;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;


class AlquilerService
{
    // Días de clase del curso: los del calendario; si no hay, de fecha_inicio a fecha_fin
    public function diasDeCurso(Curso $curso): int
    {
        $dias = $curso->calendario()->distinct()->count('fecha');

        if ($dias === 0 && $curso->fecha_inicio && $curso->fecha_fin) {
            $dias = (int) $curso->fecha_inicio->diffInDays($curso->fecha_fin) + 1;
        }

        return max(1, $dias);
    }

    public function esFacturable(PeticionesLogistica $peticion): bool
    {
        return ! $peticion->esTraspaso()
            && $peticion->curso_id !== null
            && $peticion->estado !== EstadoLogistica::Cancelada;
    }

    // ¿Alguna factura cobra ya el alquiler de este pedido?
    public function estaFacturada(PeticionesLogistica $peticion): bool
    {
        return $peticion->lineasFacturaAlquiler()->exists();
    }

    /**
     * Alquiler de cada línea del pedido, sin guardar nada.
     * [peticion_producto_id => ['precio', 'por' => AlquilerPor, 'dias', 'unidades', 'importe']]
     */
    public function desglose(PeticionesLogistica $peticion): array
    {
        if (! $this->esFacturable($peticion)) {
            return [];
        }

        $peticion->loadMissing('peticionProductos.articulo', 'curso');
        $congelada = $this->estaFacturada($peticion);
        $dias = null;
        $resultado = [];

        foreach ($peticion->peticionProductos as $linea) {
            // Ya facturado: se respeta lo guardado
            if ($congelada) {
                if ((float) $linea->importe_alquiler > 0) {
                    $resultado[$linea->id] = [
                        'precio'   => (float) $linea->precio_alquiler,
                        'por'      => $linea->alquiler_por ?? AlquilerPor::Curso,
                        'dias'     => $linea->dias_alquiler,
                        'unidades' => $linea->cantidad_servida,
                        'importe'  => (float) $linea->importe_alquiler,
                    ];
                }
                continue;
            }

            $articulo = $linea->articulo;
            if (! $articulo || $articulo->retornable !== LOPD::Si) {
                continue;
            }

            $precio = $linea->precio_alquiler ?? $articulo->precio_alquiler;
            if ($precio === null || (float) $precio <= 0) {
                continue;
            }

            $por = $linea->alquiler_por ?? $articulo->alquiler_por ?? AlquilerPor::Curso;
            $diasLinea = null;
            if ($por === AlquilerPor::Dia) {
                $dias ??= $this->diasDeCurso($peticion->curso);
                $diasLinea = $dias;
            }

            $resultado[$linea->id] = [
                'precio'   => (float) $precio,
                'por'      => $por,
                'dias'     => $diasLinea,
                'unidades' => $linea->cantidad_servida,
                'importe'  => round((float) $precio * $linea->cantidad_servida * ($diasLinea ?? 1), 2),
            ];
        }

        return $resultado;
    }

    // Guarda el cálculo en las líneas del pedido (al servir y al facturar)
    public function guardar(PeticionesLogistica $peticion): void
    {
        if ($this->estaFacturada($peticion)) {
            return;
        }

        $desglose = $this->desglose($peticion);

        foreach ($peticion->peticionProductos as $linea) {
            $d = $desglose[$linea->id] ?? null;
            $haSalido = $d && $linea->cantidad_servida > 0;

            $linea->forceFill([
                // El precio solo se fija cuando ya ha salido algo
                'precio_alquiler'  => $haSalido ? $d['precio'] : $linea->precio_alquiler,
                'alquiler_por'     => $haSalido ? $d['por'] : $linea->alquiler_por,
                'dias_alquiler'    => $d['dias'] ?? null,
                'importe_alquiler' => $d['importe'] ?? 0,
            ])->save();
        }
    }

    /**
     * Reparto entre las empresas cliente del curso, ordenadas por id.
     * [empresa_id => ['empresa' => Empresa, 'alumnos' => int, 'parte' => float (0-1)]]
     */
    public function reparto(Curso $curso): array
    {
        $empresas = $curso->empresas()->orderBy('empresa.id')->get()->unique('id');
        if ($empresas->isEmpty()) {
            return [];
        }

        $alumnos = DB::table('curso_alumno')->where('curso_id', $curso->id)
            ->selectRaw('empresa_id, COUNT(*) AS total')->groupBy('empresa_id')
            ->pluck('total', 'empresa_id');
        $total = $empresas->sum(fn ($e) => (int) ($alumnos[$e->id] ?? 0));

        // Con alumnos, una empresa sin ninguno no paga parte
        if ($total > 0) {
            $empresas = $empresas->filter(fn ($e) => (int) ($alumnos[$e->id] ?? 0) > 0);
        }

        return $empresas->mapWithKeys(fn (Empresa $e) => [$e->id => [
            'empresa' => $e,
            'alumnos' => (int) ($alumnos[$e->id] ?? 0),
            'parte'   => $total > 0 ? (int) ($alumnos[$e->id] ?? 0) / $total : 1 / $empresas->count(),
        ]])->all();
    }

    // Parte de un importe que paga cada empresa; la última se queda los céntimos sueltos
    private function repartirImporte(float $importe, array $reparto): array
    {
        $partes = [];
        $acumulado = 0.0;
        $ids = array_keys($reparto);

        foreach ($ids as $i => $id) {
            $parte = $i === count($ids) - 1
                ? round($importe - $acumulado, 2)
                : round($importe * $reparto[$id]['parte'], 2);
            $partes[$id] = $parte;
            $acumulado += $parte;
        }

        return $partes;
    }

    // Empresas que ya tienen facturado el alquiler de este pedido
    private function empresasFacturadas(PeticionesLogistica $peticion): Collection
    {
        return FacturaLinea::where('peticiones_logistica_id', $peticion->id)
            ->join('factura', 'factura.id', '=', 'factura_linea.factura_id')
            ->distinct()->pluck('factura.empresa_id');
    }

    /**
     * Situación de facturación de un pedido para la vista:
     * ['reparto' => [...], 'facturas' => Collection<Factura>, 'pendientes' => Collection<Empresa>]
     */
    public function situacion(PeticionesLogistica $peticion): array
    {
        $peticion->loadMissing('curso', 'lineasFacturaAlquiler.factura.serie', 'lineasFacturaAlquiler.factura.empresa');
        $reparto = $peticion->curso ? $this->reparto($peticion->curso) : [];
        $facturadas = $this->empresasFacturadas($peticion);

        return [
            'reparto'    => $reparto,
            'facturas'   => $peticion->lineasFacturaAlquiler->pluck('factura')->filter()->unique('id')->values(),
            'pendientes' => collect($reparto)->reject(fn ($r, $id) => $facturadas->contains($id))->pluck('empresa')->values(),
        ];
    }

    // Pedidos de un curso con alquiler pendiente de facturar a una empresa
    public function peticionesPendientes(Curso $curso, int $empresaId): Collection
    {
        return PeticionesLogistica::with('peticionProductos.articulo', 'curso')
            ->where('curso_id', $curso->id)
            ->whereNull('almacen_destino_id')
            ->where('estado', '!=', EstadoLogistica::Cancelada->value)
            ->whereDoesntHave('lineasFacturaAlquiler', fn ($q) => $q
                ->whereHas('factura', fn ($f) => $f->where('empresa_id', $empresaId)))
            ->get()
            ->filter(fn ($p) => array_sum(array_column($this->desglose($p), 'importe')) > 0)
            ->values();
    }

    /**
     * Líneas de la factura de alquiler de un curso para una empresa, con el formato de
     * FacturaController::reglasFactura() más peticiones_logistica_id.
     */
    public function lineasFactura(Curso $curso, int $empresaId, ?Collection $peticiones = null): array
    {
        $reparto = $this->reparto($curso);
        if (! isset($reparto[$empresaId])) {
            return [];
        }

        $peticiones ??= $this->peticionesPendientes($curso, $empresaId);
        $compartido = count($reparto) > 1;
        $totalAlumnos = array_sum(array_column($reparto, 'alumnos'));
        $periodo = $curso->fecha_inicio && $curso->fecha_fin
            ? ' (' . $curso->fecha_inicio->format('d/m/Y') . ' - ' . $curso->fecha_fin->format('d/m/Y') . ')'
            : '';
        $lineas = [];

        foreach ($peticiones as $peticion) {
            foreach ($this->desglose($peticion) as $lineaId => $d) {
                if ($d['importe'] <= 0) {
                    continue;
                }
                $articulo = $peticion->peticionProductos->firstWhere('id', $lineaId)->articulo;
                $porDia = $d['por'] === AlquilerPor::Dia;

                $detalle = $d['unidades'] . ' ud.' . ($porDia ? ' x ' . $d['dias'] . ' días de clase' : '')
                    . ' x ' . number_format($d['precio'], 2, ',', '.') . ' €';
                $concepto = 'Alquiler de ' . mb_strtolower($articulo->nombre)
                    . ' · curso ' . $curso->codigo_accion . '/' . $curso->codigo_grupo . $periodo . ' · ' . $detalle;

                if ($compartido) {
                    $r = $reparto[$empresaId];
                    $concepto .= ' · parte proporcional: '
                        . ($totalAlumnos > 0 ? $r['alumnos'] . ' de ' . $totalAlumnos . ' alumnos' : '1 de ' . count($reparto) . ' empresas')
                        . ' (total ' . number_format($d['importe'], 2, ',', '.') . ' €)';
                    $cantidad = 1;
                    $precio = $this->repartirImporte($d['importe'], $reparto)[$empresaId];
                } else {
                    $cantidad = $d['unidades'] * ($porDia ? $d['dias'] : 1);
                    $precio = $d['precio'];
                }

                if ($precio <= 0) {
                    continue; // empresa sin alumnos en el reparto
                }

                $lineas[] = [
                    'concepto'                => mb_substr($concepto, 0, 200),
                    'tipo_coste'              => TipoCoste::Directo->value,
                    'curso_id'                => $curso->id,
                    'articulo_id'             => $articulo->id,
                    'peticiones_logistica_id' => $peticion->id,
                    'cantidad'                => $cantidad,
                    'precio_unitario'         => $precio,
                    'tipo_iva'                => (float) $articulo->tipo_iva,
                ];
            }
        }

        return $lineas;
    }
}
