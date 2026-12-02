<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Articulo;
use App\Models\ArticuloSerie;
use App\Models\Enums\EstadoSerie;
use App\Models\Enums\LOPD;
use App\Models\Enums\TipoMovimiento;
use App\Models\Incidencia;
use App\Models\Stock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajustes, bajas y recuentos de un almacén.
 *
 * - Ajuste +: aparece material que no constaba (con nº de serie: alta de números nuevos
 *   o recuperar una unidad dada de baja, p. ej. un equipo perdido que aparece).
 * - Ajuste −: corrección porque no estaba (con nº de serie, la unidad pasa a BAJA).
 * - Baja: existe pero ya no sirve.
 * - Recuento: se cuenta todo el almacén y se generan los ajustes de las diferencias.
 * Las unidades que salen así cierran sus incidencias y mantenimientos en curso.
 *
 * Los errores de datos se lanzan como ValidationException (el controlador la deja pasar
 * para que Laravel la muestre junto al campo). El resto de fallos los captura el controlador.
 */
class InventarioService
{
    public const MOTIVOS = [
        'sumar'  => ['Encontrado', 'Error de recuento', 'Donación o regalo', 'Otro'],
        'restar' => ['No se encuentra', 'Error de recuento', 'Robo', 'Otro'],
        'baja'   => ['Roto sin arreglo', 'Obsoleto', 'Caducado', 'Otro'],
    ];

    public function __construct(
        private AlmacenService $almacenService,
        private MantenimientoService $mantenimientoService,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Ajuste o baja de un artículo                                       */
    /* ------------------------------------------------------------------ */

    // Datos de la vista inventario.ajuste (menos rol y nombre)
    public function datosFormularioAjuste(Almacen $almacen, int $articuloId): array
    {
        $articulos = Articulo::where('activo', true)->orderBy('nombre')->get();
        $articulo = $articulos->firstWhere('id', $articuloId);

        $enAlmacen = 0;
        $unidades = collect();
        $deBaja = collect();

        if ($articulo) {
            $enAlmacen = (int) Stock::where('almacen_id', $almacen->id)->where('articulo_id', $articulo->id)->value('cantidad');

            if ($articulo->controla_serie === LOPD::Si) {
                $unidades = ArticuloSerie::where('articulo_id', $articulo->id)->where('almacen_id', $almacen->id)
                    ->whereIn('estado', [EstadoSerie::Disponible->value, EstadoSerie::EnReparacion->value])
                    ->orderBy('numero_serie')->get();
                $deBaja = ArticuloSerie::where('articulo_id', $articulo->id)->where('estado', EstadoSerie::Baja->value)
                    ->orderBy('numero_serie')->get();
            }
        }

        return [
            'almacen'   => $almacen,
            'articulos' => $articulos,
            'articulo'  => $articulo,
            'enAlmacen' => $enAlmacen,
            'unidades'  => $unidades,
            'deBaja'    => $deBaja,
            'motivos'   => self::MOTIVOS,
        ];
    }

    // Registra el ajuste o la baja (datos ya validados). Devuelve el mensaje de confirmación.
    public function registrarAjuste(Almacen $almacen, array $datos, int $personaId): string
    {
        $articulo = Articulo::findOrFail($datos['articulo_id']);
        $operacion = $datos['operacion'];

        if (! in_array($datos['motivo'], self::MOTIVOS[$operacion], true)) {
            throw ValidationException::withMessages(['motivo' => 'El motivo no corresponde a la operación.']);
        }

        $lineas = $articulo->controla_serie === LOPD::Si
            ? $this->lineasConSerie($articulo, $almacen, $operacion, $datos)
            : $this->lineasSinSerie($articulo, $datos);

        $tipo = $operacion === 'baja' ? TipoMovimiento::Baja : TipoMovimiento::Ajuste;
        $observaciones = 'Motivo: ' . $datos['motivo'] . (! empty($datos['observaciones']) ? ' · ' . $datos['observaciones'] : '');

        DB::transaction(function () use ($almacen, $tipo, $operacion, $lineas, $observaciones, $personaId) {
            $this->almacenService->registrarMovimiento([
                'tipo'               => $tipo,
                'almacen_origen_id'  => $operacion === 'sumar' ? null : $almacen->id,
                'almacen_destino_id' => $operacion === 'sumar' ? $almacen->id : null,
                'persona_id'         => $personaId,
                'observaciones'      => $observaciones,
            ], $lineas);

            if ($operacion !== 'sumar') {
                $this->cerrarIncidencias(array_filter(array_column($lineas, 'articulo_serie_id')), $personaId);
            }
        });

        $unidades = array_sum(array_column($lineas, 'cantidad'));
        $texto = ['sumar' => 'Añadidas', 'restar' => 'Restadas', 'baja' => 'Dadas de baja'][$operacion];

        return "$texto $unidades " . ($unidades === 1 ? 'unidad' : 'unidades') . " de «{$articulo->nombre}».";
    }

    // Línea del movimiento para un artículo sin nº de serie
    private function lineasSinSerie(Articulo $articulo, array $datos): array
    {
        $cantidad = $datos['cantidad']
            ?? throw ValidationException::withMessages(['cantidad' => 'Indica la cantidad.']);

        return [['articulo_id' => $articulo->id, 'cantidad' => (int) $cantidad]];
    }

    // Líneas del movimiento para un artículo con nº de serie
    private function lineasConSerie(Articulo $articulo, Almacen $almacen, string $operacion, array $datos): array
    {
        $lineas = [];

        if ($operacion === 'sumar') {
            // Números nuevos (uno por línea o separados por comas)
            $nuevos = collect(preg_split('/[\s,;]+/', (string) ($datos['numeros_serie'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))
                ->map(fn ($ns) => mb_strtoupper(trim($ns)))->unique()->values();

            foreach ($nuevos as $ns) {
                if (mb_strlen($ns) > 60) {
                    throw ValidationException::withMessages(['numeros_serie' => "El nº de serie $ns es demasiado largo."]);
                }
                $lineas[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'numero_serie' => $ns];
            }

            // Unidades dadas de baja que vuelven
            foreach (ArticuloSerie::whereIn('id', $datos['recuperar_ids'] ?? [])->get() as $u) {
                if ($u->articulo_id !== $articulo->id || $u->estado !== EstadoSerie::Baja) {
                    throw ValidationException::withMessages(['recuperar_ids' => "La unidad {$u->numero_serie} no está dada de baja."]);
                }
                $lineas[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'articulo_serie_id' => $u->id];
            }

            if (! $lineas) {
                throw ValidationException::withMessages(['numeros_serie' => 'Escribe los nº de serie nuevos o marca las unidades que han aparecido.']);
            }

            return $lineas;
        }

        foreach (ArticuloSerie::whereIn('id', $datos['serie_ids'] ?? [])->get() as $u) {
            if ($u->articulo_id !== $articulo->id || $u->almacen_id !== $almacen->id
                || ! in_array($u->estado, [EstadoSerie::Disponible, EstadoSerie::EnReparacion], true)) {
                throw ValidationException::withMessages(['serie_ids' => "La unidad {$u->numero_serie} no está en este almacén."]);
            }
            $lineas[] = ['articulo_id' => $articulo->id, 'cantidad' => 1, 'articulo_serie_id' => $u->id];
        }

        if (! $lineas) {
            throw ValidationException::withMessages(['serie_ids' => 'Marca las unidades.']);
        }

        return $lineas;
    }

    /* ------------------------------------------------------------------ */
    /*  Recuento de un almacén                                             */
    /* ------------------------------------------------------------------ */

    // Datos de la vista inventario.recuento (menos rol y nombre)
    public function datosRecuento(Almacen $almacen): array
    {
        [$sinSerie, $conSerie] = $this->contenido($almacen);

        return compact('almacen', 'sinSerie', 'conSerie');
    }

    // Guarda el recuento (datos ya validados) y genera los ajustes de las diferencias.
    // Devuelve el mensaje de confirmación.
    public function registrarRecuento(Almacen $almacen, array $datos, int $personaId): string
    {
        [$sobran, $faltan] = DB::transaction(function () use ($almacen, $datos, $personaId) {
            [$sinSerie, $conSerie] = $this->contenido($almacen, true);
            $mas = [];
            $menos = [];

            // Sin nº de serie: contado − lo que hay
            foreach ($datos['contado'] ?? [] as $articuloId => $contado) {
                if ($contado === null || $contado === '') {
                    continue; // sin contar: no se toca
                }

                $actual = (int) ($sinSerie->firstWhere('articulo.id', (int) $articuloId)['cantidad'] ?? 0);
                $visto = (int) ($datos['sistema'][$articuloId] ?? $actual);

                if ($visto !== $actual) {
                    $nombre = Articulo::find($articuloId)?->nombre;
                    throw ValidationException::withMessages(['contado' => "El stock de «{$nombre}» ha cambiado mientras contabas (había $visto y ahora $actual). Vuelve a abrir el recuento."]);
                }

                $diferencia = (int) $contado - $actual;
                if ($diferencia > 0) {
                    $mas[] = ['articulo_id' => (int) $articuloId, 'cantidad' => $diferencia];
                } elseif ($diferencia < 0) {
                    $menos[] = ['articulo_id' => (int) $articuloId, 'cantidad' => -$diferencia];
                }
            }

            // Con nº de serie: las esperadas que no se han marcado no están
            $esperadas = collect($datos['unidades'] ?? [])->map(fn ($id) => (int) $id);
            $estan = collect($datos['estan'] ?? [])->map(fn ($id) => (int) $id);
            $ahora = $conSerie->flatMap(fn ($g) => $g['unidades'])->keyBy('id');

            foreach ($esperadas->diff($estan) as $id) {
                $u = $ahora->get($id);
                if (! $u) {
                    throw ValidationException::withMessages(['estan' => 'Alguna unidad ha cambiado de sitio mientras contabas. Vuelve a abrir el recuento.']);
                }
                $menos[] = ['articulo_id' => $u->articulo_id, 'cantidad' => 1, 'articulo_serie_id' => $u->id];
            }

            $obs = 'Recuento del ' . now()->format('d/m/Y') . (! empty($datos['observaciones']) ? ' · ' . $datos['observaciones'] : '');
            $cabecera = ['tipo' => TipoMovimiento::Ajuste, 'persona_id' => $personaId, 'referencia' => 'RECUENTO', 'observaciones' => $obs];

            if ($mas) {
                $this->almacenService->registrarMovimiento($cabecera + ['almacen_destino_id' => $almacen->id], $mas);
            }
            if ($menos) {
                $this->almacenService->registrarMovimiento($cabecera + ['almacen_origen_id' => $almacen->id], $menos);
                $this->cerrarIncidencias(array_filter(array_column($menos, 'articulo_serie_id')), $personaId);
            }

            return [array_sum(array_column($mas, 'cantidad')), array_sum(array_column($menos, 'cantidad'))];
        });

        if (! $sobran && ! $faltan) {
            return 'Recuento guardado: todo cuadra, no hay diferencias.';
        }

        return "Recuento guardado: $sobran " . ($sobran === 1 ? 'unidad añadida' : 'unidades añadidas')
            . " y $faltan " . ($faltan === 1 ? 'restada' : 'restadas') . '.';
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Lo que dice el sistema que hay en el almacén.
     * [sinSerie: [['articulo', 'cantidad']], conSerie: [['articulo', 'unidades' => Collection<ArticuloSerie>]]]
     */
    private function contenido(Almacen $almacen, bool $bloquear = false): array
    {
        $stock = Stock::with('articulo')->where('almacen_id', $almacen->id)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->get()->keyBy('articulo_id');

        $sinSerie = Articulo::where('activo', true)->where('controla_serie', LOPD::No->value)->orderBy('nombre')->get()
            ->map(fn ($a) => ['articulo' => $a, 'cantidad' => (int) ($stock->get($a->id)?->cantidad ?? 0)])
            ->filter(fn ($f) => $f['cantidad'] > 0 || $f['articulo']->activo)
            ->values();

        $conSerie = ArticuloSerie::with('articulo')->where('almacen_id', $almacen->id)
            ->whereIn('estado', [EstadoSerie::Disponible->value, EstadoSerie::EnReparacion->value])
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->orderBy('numero_serie')->get()
            ->groupBy('articulo_id')
            ->map(fn ($g) => ['articulo' => $g->first()->articulo, 'unidades' => $g])
            ->sortBy(fn ($g) => $g['articulo']->nombre)->values();

        return [$sinSerie, $conSerie];
    }

    // Unidades que salen del inventario: sus incidencias "en reparación" quedan cerradas
    private function cerrarIncidencias(array $serieIds, int $personaId): void
    {
        if (! $serieIds) {
            return;
        }

        Incidencia::whereIn('articulo_serie_id', $serieIds)->whereNull('resuelta_at')
            ->update(['resuelta_at' => now(), 'resuelta_por' => $personaId]);

        $this->mantenimientoService->cerrar($serieIds, 'Dado de baja');
    }
}