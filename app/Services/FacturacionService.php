<?php

namespace App\Services;

use App\Models\Enums\EstadoFactura;
use App\Models\Enums\FormaPago;
use App\Models\Enums\TipoCoste;
use App\Models\Factura;
use App\Models\SerieFactura;
use DomainException;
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

    // Datos de la vista facturacion.index ($pestana ya validada: pendientes|borradores|cobro|todas)
    public function datosIndex(string $pestana, int $anio): array
    {
        $cursos   = $this->comoArrays($this->facturas->pendientesFacturar());
        $alquiler = $this->comoArrays($this->facturas->alquileresPendientes());
        $cargos   = $this->comoArrays($this->facturas->cargosPendientes());

        $facturas = Factura::with(['serie', 'empresa', 'curso.formacion'])->withSum('cobros as cobrado', 'importe')
            ->when($pestana === 'borradores', fn ($q) => $q->where('estado', EstadoFactura::Borrador->value))
            ->when($pestana === 'cobro', fn ($q) => $q->whereIn('estado', [EstadoFactura::Emitida->value, EstadoFactura::CobradaParcial->value]))
            ->when($pestana === 'todas', fn ($q) => $q->where(fn ($w) => $w->whereYear('fecha_emision', $anio)->orWhereNull('fecha_emision')))
            ->orderByRaw('fecha_emision IS NULL DESC')->orderByDesc('fecha_emision')->orderByDesc('id')
            ->get();

        $contar = fn (array $estados) => Factura::whereIn('estado', $estados)->count();
        $pestanas = [
            'pendientes' => ['Por facturar', $cursos->count() + $alquiler->sum(fn ($c) => count($c['empresas'])) + $cargos->count()],
            'borradores' => ['Borradores', $contar([EstadoFactura::Borrador->value])],
            'cobro'      => ['Pendientes de cobro', $contar([EstadoFactura::Emitida->value, EstadoFactura::CobradaParcial->value])],
            'todas'      => ['Todas', null],
        ];

        $series          = $this->seriesOrdinarias();
        $borradoresCurso = $this->borradoresDeCurso();
        $anios           = $this->aniosConFacturas();

        return compact('pestana', 'pestanas', 'cursos', 'alquiler', 'cargos', 'facturas', 'series', 'anio', 'anios', 'borradoresCurso');
    }

    // Datos de la vista facturacion.ver (null si la factura no existe)
    public function datosVer($id): ?array
    {
        $factura = Factura::with(['serie', 'empresa', 'curso.formacion', 'lineas', 'cobros', 'facturaRectificada.serie', 'rectificativas.serie', 'persona'])
            ->find($id);
        if (! $factura) {
            return null;
        }

        $formasPago = collect(FormaPago::cases())->mapWithKeys(fn ($f) => [$f->value => ucfirst(strtolower($f->value))])->all();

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
            ->first(fn ($f) => (int) $f['curso_id'] === $cursoId && (int) $f['empresa_id'] === $empresaId);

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
        ])->filter(fn ($c) => (float) ($fila[$c[0]] ?? 0) > 0)->map(fn ($c) => [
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
            ->whereDoesntHave('lineas', fn ($q) => $q->whereNotNull('peticiones_logistica_id')->orWhereNotNull('incidencia_id'))
            ->get(['id', 'curso_id', 'empresa_id'])
            ->mapWithKeys(fn ($f) => [$f->curso_id . '-' . $f->empresa_id => $f->id])->all();
    }

    // Series de facturas ordinarias, la del año en curso primero
    private function seriesOrdinarias(): Collection
    {
        return SerieFactura::where('codigo', '!=', 'R')->orderByDesc('anio')->orderBy('codigo')->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->codigo . '-' . $s->anio . ' · ' . $s->descripcion]);
    }

    // Años con facturas emitidas, más el actual, del más reciente al más antiguo
    private function aniosConFacturas(): Collection
    {
        return Factura::whereNotNull('fecha_emision')->selectRaw('DISTINCT ' . $this->anioSql() . ' AS anio')->pluck('anio')
            ->push(today()->year)->map(fn ($a) => (int) $a)->unique()->sortDesc()->values();
    }

    private function anioSql(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%Y', fecha_emision) AS INTEGER)" : 'YEAR(fecha_emision)';
    }
}