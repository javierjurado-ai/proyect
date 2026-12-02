<?php

namespace App\Services;

use App\Models\Coste;
use App\Models\CreditoFormativo;
use App\Models\Empresa;
use App\Models\Enums\RolEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Listado, alta, edición y baja de los créditos formativos.
 *
 * Si la BD impide borrar (claves foráneas), eliminar() deja pasar la QueryException.
 */
class CreditoFormativoService
{
    public function __construct(private ComercialService $comercialService) {}

    /* ------------------------------------------------------------------ */
    /*  Listado y formularios                                              */
    /* ------------------------------------------------------------------ */

    // Datos de la vista credito.index
    public function datosIndex(int $anio): array
    {
        $anioActual = today()->year;

        $creditos = CreditoFormativo::with('empresa')->where('año', $anio)->get();
        $imputado = $this->imputadoEnCursos($anio);

        // Una fila por crédito, ordenadas por lo que le queda a cada empresa (oportunidades arriba)
        // Estimado = crédito − lo ya gastado (o imputado en cursos) − presupuestos aceptados sin curso todavía
        $filas = $creditos
            ->map(function (CreditoFormativo $c) use ($imputado, $anio) {
                $fila = $this->fila($c, $imputado);
                $est = $c->empresa ? $this->comercialService->credito($c->empresa, $anio) : null;
                $fila->comprometido = $est['comprometido'] ?? 0;
                $fila->estimado = max(0, $est['disponible'] ?? $fila->disponible);

                return $fila;
            })
            ->sortByDesc('estimado')
            ->values();

        // Clientes activos que todavía no tienen crédito registrado ese año
        $empresasSinCredito = Empresa::conRol(RolEmpresa::Cliente)
            ->where('activo', true)
            ->whereNotIn('id', $creditos->pluck('empresa_id'))
            ->orderBy('nombre')
            ->get();

        // Años para el selector: los que tienen créditos + el actual y el siguiente
        $anios = CreditoFormativo::query()->distinct()->pluck('año')
            ->map(fn($a) => (int) $a)
            ->merge([$anioActual, $anioActual + 1, $anio])
            ->unique()->sortDesc()->values();

        // El crédito caduca el 31 de diciembre
        $diasParaCaducar = $anio === $anioActual
            ? (int) today()->diffInDays(Carbon::create($anio, 12, 31)->startOfDay())
            : null;

        $resumen = [
            'total'      => $filas->sum('total'),
            'consumido'  => $filas->sum('consumido'),
            'disponible' => $filas->sum('disponible'),
            'estimado'   => $filas->sum('estimado'),
        ];
        $resumen['porcentaje'] = $resumen['total'] > 0 ? round(100 * $resumen['consumido'] / $resumen['total']) : 0;

        return compact('anio', 'anioActual', 'anios', 'filas', 'empresasSinCredito', 'diasParaCaducar', 'resumen');
    }

    // Datos del formulario de edición, con lo imputado en cursos de ese año como referencia
    public function datosEdicion(CreditoFormativo $credito): array
    {
        $credito->load('empresa');
        $fila = $this->fila($credito, $this->imputadoEnCursos((int) $credito->año, $credito->empresa_id));

        return [
            'credito'  => $credito,
            'fila'     => $fila,
            'empresas' => $this->opcionesEmpresas($credito->empresa),
        ];
    }

    // Empresas cliente activas para el desplegable (y la del crédito, aunque ya no lo sea)
    public function opcionesEmpresas(?Empresa $incluir = null, ?int $anio = null): array
    {
        $anio ??= now()->year;

        $empresas = Empresa::conRol(RolEmpresa::Cliente)
            ->where('activo', true)
            ->whereDoesntHave('creditosFormativos', fn($q) => $q->where('año', $anio))
            ->orderBy('nombre')
            ->get();

        // Al editar, la empresa del crédito tiene ya crédito, así que se añade a mano
        if ($incluir && ! $empresas->contains('id', $incluir->id)) {
            $empresas->push($incluir);
        }

        return $empresas->mapWithKeys(fn($e) => [$e->id => $e->nombre . ' (' . $e->cif . ')'])->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Crear, actualizar y eliminar                                       */
    /* ------------------------------------------------------------------ */

    public function crear(array $datos): CreditoFormativo
    {
        return CreditoFormativo::create($datos);
    }

    public function actualizar(CreditoFormativo $credito, array $datos): void
    {
        $credito->update($datos);
    }

    public function eliminar(CreditoFormativo $credito): void
    {
        $credito->delete();
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Suma de la tabla coste por empresa, en los cursos que empiezan ese año.
    // OJO: el alias no puede ser "total" porque Coste tiene un accessor getTotalAttribute que lo taparía.
    private function imputadoEnCursos(int $anio, ?int $empresaId = null): Collection
    {
        return Coste::query()
            ->join('curso', 'curso.id', '=', 'coste.curso_id')
            ->whereYear('curso.fecha_inicio', $anio)
            ->when($empresaId, fn($q) => $q->where('coste.empresa_id', $empresaId))
            ->groupBy('coste.empresa_id')
            ->selectRaw('coste.empresa_id,
                SUM(coste.directos + coste.indirectos + coste.organizacion + coste.salariales) AS importe_cursos,
                COUNT(*) AS cursos')
            ->get()
            ->keyBy('empresa_id');
    }

    // Datos ya calculados de un crédito para la tabla y el formulario
    private function fila(CreditoFormativo $c, Collection $imputado): object
    {
        $total      = (float) $c->importe_total;
        $consumido  = (float) $c->importe_consumido;
        $porcentaje = $total > 0 ? round(100 * $consumido / $total) : 0;
        $enCursos   = (float) ($imputado[$c->empresa_id]->importe_cursos ?? 0);

        $estado = match (true) {
            $total > 0 && $consumido >= $total => ['Agotado', 'rojo'],
            $porcentaje >= 80                  => ['Casi agotado', 'ambar'],
            $consumido <= 0                    => ['Sin usar', 'azul'],
            default                            => ['En uso', 'verde'],
        };

        // Avisos cuando lo guardado no cuadra con los costes de los cursos
        $aviso = match (true) {
            $enCursos > $total + 0.005                => 'Los cursos (' . $this->euros($enCursos) . ') superan el crédito',
            abs($enCursos - $consumido) > 0.005       => 'En cursos hay ' . $this->euros($enCursos) . ' imputados',
            default                                   => null,
        };

        return (object) [
            'credito'    => $c,
            'empresa'    => $c->empresa,
            'total'      => $total,
            'consumido'  => $consumido,
            'disponible' => max(0, $total - $consumido),
            'porcentaje' => $porcentaje,
            'enCursos'   => $enCursos,
            'numCursos'  => (int) ($imputado[$c->empresa_id]->cursos ?? 0),
            'estado'     => $estado,
            'aviso'      => $aviso,
        ];
    }

    private function euros(float $n): string
    {
        return number_format($n, 2, ',', '.') . ' €';
    }
}