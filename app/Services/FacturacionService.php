<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Enums\EstadoCurso;
use App\Models\Enums\EstadoFactura;
use App\Models\Enums\FormaPago;
use App\Models\Enums\TipoCoste;
use App\Models\Factura;
use App\Models\Formacion;
use App\Models\Presupuesto;
use App\Models\SerieFactura;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pantallas de facturación (administrador y comercial).
 *
 * No repite lógica: la numeración, la huella, los cobros y las rectificativas están en FacturaService.
 * Aquí solo se preparan los datos de las vistas y la factura del curso a partir de sus costes.
 * Las reglas de negocio llegan como DomainException con el mensaje para la pantalla.
 */
class FacturacionService
{
    // Exención que usáis en las facturas de formación (igual que en los datos de ejemplo)
    private const EXENCION_FORMACION = 'Exenta de IVA (art. 20.Uno.9º Ley 37/1992)';

    public function __construct(private FacturaService $facturas) {}

    /* ------------------------------------------------------------------ */
    /*  Pantallas                                                          */
    /* ------------------------------------------------------------------ */

    public function datosIndex(string $pestana, int $anio, array $filtros = [], ?int $coordinadorId = null): array
    {
        $f = $filtros + [
            'empresaNombre' => '',
            'formacionNombre' => '',
            'codigoAccion' => '',
            'codigoGrupo' => '',
            'fDesde' => '',
            'fHasta' => '',
            'numeroTexto' => '',
            'soloVencidas' => false
        ];

        // Si es coordinador, solo sus facturas (null = sin restricción)
        $delCoordinador = fn($q) => $q->when(
            $coordinadorId !== null,
            fn($q) => $q->where('persona_id', $coordinadorId)
        );

        $cursos   = $this->comoArrays($this->facturas->pendientesFacturar());
        $alquiler = $coordinadorId === null ? $this->comoArrays($this->facturas->alquileresPendientes()) : collect();
        $cargos   = $coordinadorId === null ? $this->comoArrays($this->facturas->cargosPendientes()) : collect();

        // De los pendientes: cursos no cancelados, finalizados (por la columna o por las fechas),
        // con presupuesto y, si es coordinador, los que tiene en curso_contacto
        $modelos = Curso::with('presupuesto')
            ->whereIn('curso.id', $cursos->pluck('curso_id'))
            ->whereNull('curso.cancelado_at')
            ->where(fn($q) => $q
                ->where('curso.estado_curso', EstadoCurso::Finalizado->value)
                ->orWhere(fn($q) => $q->enEstado(EstadoCurso::Finalizado)))
            ->whereHas('presupuesto')
            ->when($coordinadorId !== null, fn($q) => $q->whereHas(
                'contactos',
                fn($c) => $c->where('persona_id', $coordinadorId)
            ))
            ->get()
            ->keyBy('id');

        $cursos = $cursos
            ->filter(fn($x) => $modelos->has($x['curso_id']))
            ->map(function ($x) use ($modelos) {
                $p = $modelos[$x['curso_id']]->presupuesto;

                $x['presupuesto_numero'] = $p->numero;
                $x['presupuesto_estado'] = $p->estado_presupuesto?->value ?? '';

                return $x;
            })
            ->values();

        // Opciones de los desplegables (antes de filtrar)
        $empresasFiltro = $cursos->pluck('empresa')
            ->merge($alquiler->flatMap(fn($c) => collect($c['empresas'])->pluck('empresa')))
            ->merge($cargos->pluck('empresa'))
            ->merge($delCoordinador(Factura::with('empresa:id,nombre'))
                ->get(['id', 'empresa_id', 'cliente_nombre'])
                ->map(fn($x) => $x->cliente_nombre ?? $x->empresa?->nombre))
            ->filter()->unique()->sort()->values();

        $formacionesFiltro = $cursos->pluck('formacion')
            ->merge($alquiler->pluck('formacion'))
            ->merge($cargos->pluck('formacion'))
            ->merge(Formacion::whereHas('cursos', fn($c) => $c->whereIn(
                'id',
                $delCoordinador(Factura::whereNotNull('curso_id'))->select('curso_id')
            ))->pluck('nombre'))
            ->filter()->unique()->sort()->values();

        // Por facturar: se filtran las listas que ya devuelve FacturaService
        $contiene = fn($texto, $buscado) => $buscado === '' || mb_stripos((string) $texto, $buscado) !== false;
        $delCurso = fn(array $x) => $contiene($x['formacion'] ?? '', $f['formacionNombre'])
            && $contiene($x['codigo_accion'] ?? '', $f['codigoAccion'])
            && $contiene($x['codigo_grupo'] ?? '', $f['codigoGrupo']);

        $cursos = $cursos->filter(fn($x) => $delCurso($x) && $contiene($x['empresa'] ?? '', $f['empresaNombre']))->values();
        $cargos = $cargos->filter(fn($x) => $delCurso($x) && $contiene($x['empresa'] ?? '', $f['empresaNombre']))->values();

        // Alquiler: un curso con varias empresas; se quitan las que no coinciden y el curso si se queda sin ninguna
        $alquiler = $alquiler->filter($delCurso)
            ->map(function ($c) use ($contiene, $f) {
                $c['empresas'] = collect($c['empresas'])
                    ->filter(fn($e) => $contiene($e['empresa'] ?? '', $f['empresaNombre']))
                    ->values()->all();

                return $c;
            })
            ->filter(fn($c) => count($c['empresas']) > 0)->values();

        // Pestañas de facturas: los mismos filtros se usan en el listado y en los contadores
        $numeroDigitos = preg_match('/(\d+)\s*$/', $f['numeroTexto'], $m) ? (int) $m[1] : null;

        $filtrar = fn($q) => $delCoordinador($q)
            ->when($f['empresaNombre'] !== '', fn($q) => $q->where(fn($w) => $w
                ->where('cliente_nombre', 'like', "%{$f['empresaNombre']}%")
                ->orWhereHas('empresa', fn($e) => $e->where('nombre', 'like', "%{$f['empresaNombre']}%"))))
            ->when($f['formacionNombre'] !== '', fn($q) => $q->whereHas('curso.formacion', fn($x) => $x->where('nombre', 'like', "%{$f['formacionNombre']}%")))
            ->when($f['codigoAccion'] !== '', fn($q) => $q->whereHas('curso', fn($c) => $c->where('codigo_accion', 'like', "%{$f['codigoAccion']}%")))
            ->when($f['codigoGrupo'] !== '', fn($q) => $q->whereHas('curso', fn($c) => $c->where('codigo_grupo', 'like', "%{$f['codigoGrupo']}%")))
            ->when($f['fDesde'] !== '', fn($q) => $q->whereDate('fecha_emision', '>=', $f['fDesde']))
            ->when($f['fHasta'] !== '', fn($q) => $q->whereDate('fecha_emision', '<=', $f['fHasta']))
            // Nº factura (F-2026-00012 se calcula): número de la serie o, en los borradores, el id ("Borrador #12")
            ->when($f['numeroTexto'] !== '', fn($q) => $numeroDigitos === null
                ? $q->whereRaw('1 = 0')
                : $q->where(fn($w) => $w->where('numero', $numeroDigitos)
                    ->orWhere(fn($b) => $b->whereNull('numero')->where('id', $numeroDigitos))))
            ->when($f['soloVencidas'], fn($q) => $q
                ->whereIn('estado', [EstadoFactura::Emitida->value, EstadoFactura::CobradaParcial->value])
                ->whereDate('fecha_vencimiento', '<', today()));

        $facturas = $filtrar(Factura::with(['serie', 'empresa', 'curso.formacion'])->withSum('cobros as cobrado', 'importe'))
            ->when($pestana === 'borradores', fn($q) => $q->where('estado', EstadoFactura::Borrador->value))
            ->when($pestana === 'cobro', fn($q) => $q->whereIn('estado', [EstadoFactura::Emitida->value, EstadoFactura::CobradaParcial->value]))
            ->when($pestana === 'todas', fn($q) => $q->where(fn($w) => $w->whereYear('fecha_emision', $anio)->orWhereNull('fecha_emision')))
            ->orderByRaw('fecha_emision IS NULL DESC')
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->get();

        $contar = fn(array $estados) => $filtrar(Factura::whereIn('estado', $estados))->count();

        $pestanas = [
            'pendientes' => ['Por facturar', $cursos->count() + $alquiler->sum(fn($c) => count($c['empresas'])) + $cargos->count()],
            'borradores' => ['Borradores', $contar([EstadoFactura::Borrador->value])],
            'cobro'      => ['Pendientes de cobro', $contar([EstadoFactura::Emitida->value, EstadoFactura::CobradaParcial->value])],
            'todas'      => ['Todas', null],
        ];

        $series          = $this->seriesOrdinarias();
        $borradoresCurso = $this->borradoresDeCurso();
        $anios           = $this->aniosConFacturas();

        return array_merge(
            compact('pestana', 'pestanas', 'cursos', 'alquiler', 'cargos', 'facturas', 'series', 'anio', 'anios', 'borradoresCurso', 'empresasFiltro', 'formacionesFiltro'),
            $f
        );
    }

    // Filtros de la barra (la pestaña y el año ya los recibe datosIndex), ya limpios
    public function filtrosDe(Request $request): array
    {
        $fecha = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'empresaNombre'   => trim((string) $request->query('empresa', '')),
            'formacionNombre' => trim((string) $request->query('formacion_nombre', '')),
            'codigoAccion'    => trim((string) $request->query('codigo_accion', '')),
            'codigoGrupo'     => trim((string) $request->query('codigo_grupo', '')),
            'fDesde'          => $fecha($request->query('fecha_desde')),
            'fHasta'          => $fecha($request->query('fecha_hasta')),
            'numeroTexto'     => trim((string) $request->query('numero', '')),
            'soloVencidas'    => $request->boolean('vencidas'),
        ];
    }

    // Datos de la vista facturacion.ver (null si la factura no existe)
    public function datosVer($id): ?array
    {
        $factura = Factura::with(['serie', 'empresa', 'curso.formacion', 'lineas', 'cobros', 'facturaRectificada.serie', 'rectificativas.serie', 'persona'])
            ->find($id);
        if (! $factura) {
            return null;
        }

        $formasPago = collect(FormaPago::cases())->mapWithKeys(fn($f) => [$f->value => ucfirst(strtolower($f->value))])->all();

        return compact('factura', 'formasPago');
    }

    // Factura para la vista facturacion.imprimir (null si no existe)
    public function facturaParaImprimir($id): ?Factura
    {
        return Factura::with(['serie', 'empresa', 'curso.formacion', 'curso.empresa', 'lineas', 'facturaRectificada.serie'])->find($id);
    }

    /* ------------------------------------------------------------------ */
    /*  Crear borradores (devuelven la lista de facturas creadas)          */
    /* ------------------------------------------------------------------ */

    // Fila del curso-empresa en "pendientes de facturar"
    public function filaPendiente(int $cursoId, int $empresaId): array
    {
        $fila = $this->comoArrays($this->facturas->pendientesFacturar())
            ->first(fn($f) => (int) $f['curso_id'] === $cursoId && (int) $f['empresa_id'] === $empresaId);

        if (! $fila) {
            throw new DomainException('Ese curso ya está facturado a esa empresa.');
        }

        return $fila;
    }

    // Id del borrador que ya existe para la factura del curso a esa empresa (null si no hay)
    public function borradorDeCurso(int $cursoId, int $empresaId): ?int
    {
        return $this->borradoresDeCurso()[$cursoId . '-' . $empresaId] ?? null;
    }

    // Factura del curso a una empresa con sus costes (directos, indirectos, organización)
    public function crearCurso(array $fila, int $cursoId, int $empresaId, int $serieId): array
    {
        $concepto = 'Formación «' . ($fila['formacion'] ?? 'curso') . "» (acción {$fila['codigo_accion']}, grupo {$fila['codigo_grupo']}): ";

        $lineas = collect([
            ['directos', 'costes directos', TipoCoste::Directo],
            ['indirectos', 'costes indirectos', TipoCoste::Indirecto],
            ['organizacion', 'costes de organización', TipoCoste::Organizacion],
        ])->filter(fn($c) => (float) ($fila[$c[0]] ?? 0) > 0)->map(fn($c) => [
            'concepto'        => $concepto . $c[1],
            'tipo_coste'      => $c[2]->value,
            'curso_id'        => $cursoId,
            'cantidad'        => 1,
            'precio_unitario' => (float) $fila[$c[0]],
            'tipo_iva'        => 0,
            'exento'          => 'SI',
            'motivo_exencion' => self::EXENCION_FORMACION,
        ])->values()->all();

        if (! $lineas) {
            throw new DomainException('El curso no tiene costes registrados para esa empresa: no hay nada que facturar.');
        }

        return [$this->facturas->crear([
            'serie_factura_id' => $serieId,
            'empresa_id'       => $empresaId,
            'curso_id'         => $cursoId,
            'lineas'           => $lineas,
        ])];
    }

    // $datos validados con FacturaService::reglasAlquilerCargos()
    public function crearAlquiler($cursoId, array $datos): array
    {
        return $this->facturas->facturarAlquiler($cursoId, $datos)->all();
    }

    // $datos validados con FacturaService::reglasAlquilerCargos()
    public function crearCargos($cursoId, array $datos): array
    {
        return $this->facturas->facturarCargos($cursoId, $datos)->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Acciones sobre una factura                                         */
    /* ------------------------------------------------------------------ */

    public function emitir($id, ?string $fechaEmision): void
    {
        $this->facturas->emitir($id, $fechaEmision);
    }

    public function eliminar($id): void
    {
        $this->facturas->eliminar($id);
    }

    // $datos validados con FacturaService::reglasCobro()
    public function cobrar($id, array $datos): void
    {
        $this->facturas->registrarCobro($id, $datos);
    }

    public function eliminarCobro($id, $cobroId): void
    {
        $this->facturas->eliminarCobro($id, $cobroId);
    }

    // Crea la rectificativa en borrador y devuelve su id
    public function rectificar($id, array $datos): int
    {
        return $this->facturas->rectificar($id, $datos)->id;
    }

    /* ------------------------------------------------------------------ */
    /*  Auxiliares                                                         */
    /* ------------------------------------------------------------------ */

    // Las vistas trabajan con arrays (como cuando estos datos llegaban en JSON de la API)
    private function comoArrays(Collection $datos): Collection
    {
        return collect(json_decode(json_encode($datos), true));
    }

    // Borradores de la factura del curso (sin alquiler ni cargos): ['curso-empresa' => factura_id]
    private function borradoresDeCurso(): array
    {
        return Factura::where('estado', EstadoFactura::Borrador->value)->where('tipo', 'ORDINARIA')->whereNotNull('curso_id')
            ->whereDoesntHave('lineas', fn($q) => $q->whereNotNull('peticiones_logistica_id')->orWhereNotNull('incidencia_id'))
            ->get(['id', 'curso_id', 'empresa_id'])
            ->mapWithKeys(fn($f) => [$f->curso_id . '-' . $f->empresa_id => $f->id])->all();
    }

    // Series de facturas ordinarias, la del año en curso primero
    private function seriesOrdinarias(): Collection
    {
        return SerieFactura::where('codigo', '!=', 'R')->orderByDesc('anio')->orderBy('codigo')->get()
            ->mapWithKeys(fn($s) => [$s->id => $s->codigo . '-' . $s->anio . ' · ' . $s->descripcion]);
    }

    // Años con facturas emitidas, más el actual, del más reciente al más antiguo
    private function aniosConFacturas(): Collection
    {
        return Factura::whereNotNull('fecha_emision')->selectRaw('DISTINCT ' . $this->anioSql() . ' AS anio')->pluck('anio')
            ->push(today()->year)->map(fn($a) => (int) $a)->unique()->sortDesc()->values();
    }

    private function anioSql(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%Y', fecha_emision) AS INTEGER)" : 'YEAR(fecha_emision)';
    }
}
