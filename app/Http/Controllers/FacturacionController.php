<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Curso;
use App\Models\Enums\EstadoFactura;
use App\Models\Enums\FormaPago;
use App\Models\Enums\TipoCoste;
use App\Models\Factura;
use App\Models\SerieFactura;
use App\Services\AlquilerService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pantallas de facturación (administrador y comercial).
 *
 * No repite lógica: llama a FacturaController (la API), que ya numera, encadena la huella,
 * registra cobros y hace rectificativas, y convierte sus respuestas JSON en avisos de pantalla.
 */
class FacturacionController extends Controller
{
    use DatosUsuario;

    private const PESTANAS = ['pendientes', 'borradores', 'cobro', 'todas'];

    // Exención que usáis en las facturas de formación (igual que en los datos de ejemplo)
    private const EXENCION_FORMACION = 'Exenta de IVA (art. 20.Uno.9º Ley 37/1992)';

    public function __construct(private FacturaController $api) {}

    // ?pestana=pendientes|borradores|cobro|todas, ?anio=
    public function index(Request $request)
    {
        [$rol, $nombre] = $this->rolYNombre();
        $pestana = in_array($request->query('pestana'), self::PESTANAS, true) ? $request->query('pestana') : 'pendientes';
        $anio = (int) $request->query('anio', today()->year);

        $cursos = collect($this->api->pendientesFacturar()->getData(true));
        $alquiler = collect($this->api->alquileresPendientes(app(AlquilerService::class))->getData(true));
        $cargos = collect($this->api->cargosPendientes()->getData(true));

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

        $series = $this->seriesOrdinarias();
        $borradoresCurso = $this->borradoresDeCurso();
        $anios = Factura::whereNotNull('fecha_emision')->selectRaw('DISTINCT ' . $this->anioSql() . ' AS anio')->pluck('anio')
            ->push(today()->year)->map(fn ($a) => (int) $a)->unique()->sortDesc()->values();

        return view('facturacion.index', compact('rol', 'nombre', 'pestana', 'pestanas', 'cursos', 'alquiler', 'cargos', 'facturas', 'series', 'anio', 'anios', 'borradoresCurso'));
    }

    public function ver($id)
    {
        [$rol, $nombre] = $this->rolYNombre();

        $factura = Factura::with(['serie', 'empresa', 'curso.formacion', 'lineas', 'cobros', 'facturaRectificada.serie', 'rectificativas.serie', 'persona'])
            ->findOrFail($id);
        $formasPago = collect(FormaPago::cases())->mapWithKeys(fn ($f) => [$f->value => ucfirst(strtolower($f->value))])->all();

        return view('facturacion.ver', compact('rol', 'nombre', 'factura', 'formasPago'));
    }

    public function imprimir($id)
    {
        $factura = Factura::with(['serie', 'empresa', 'curso.formacion', 'curso.empresa', 'lineas', 'facturaRectificada.serie'])->findOrFail($id);

        return view('facturacion.imprimir', compact('factura'));
    }

    /* =========================================================
     *  CREAR BORRADORES
     * ========================================================= */

    // Factura del curso a una empresa con sus costes (directos, indirectos, organización)
    public function crearCurso(Request $request, $cursoId, $empresaId)
    {
        $request->validate(['serie_factura_id' => 'required|integer|exists:serie_factura,id']);

        $fila = collect($this->api->pendientesFacturar()->getData(true))
            ->first(fn ($f) => (int) $f['curso_id'] === (int) $cursoId && (int) $f['empresa_id'] === (int) $empresaId);
        if (! $fila) {
            return back()->withErrors(['factura' => 'Ese curso ya está facturado a esa empresa.']);
        }
        if ($borrador = $this->borradoresDeCurso()[$cursoId . '-' . $empresaId] ?? null) {
            return redirect()->route('facturacion.ver', $borrador)->withErrors(['factura' => 'Ya hay un borrador de esta factura: revísalo y emítelo.']);
        }

        $concepto = 'Formación «' . ($fila['formacion'] ?? 'curso') . "» (acción {$fila['codigo_accion']}, grupo {$fila['codigo_grupo']}): ";
        $lineas = collect([
            ['directos', 'costes directos', TipoCoste::Directo],
            ['indirectos', 'costes indirectos', TipoCoste::Indirecto],
            ['organizacion', 'costes de organización', TipoCoste::Organizacion],
        ])->filter(fn ($c) => (float) ($fila[$c[0]] ?? 0) > 0)->map(fn ($c) => [
            'concepto'        => $concepto . $c[1],
            'tipo_coste'      => $c[2]->value,
            'curso_id'        => (int) $cursoId,
            'cantidad'        => 1,
            'precio_unitario' => (float) $fila[$c[0]],
            'tipo_iva'        => 0,
            'exento'          => 'SI',
            'motivo_exencion' => self::EXENCION_FORMACION,
        ])->values()->all();

        if (! $lineas) {
            return back()->withErrors(['factura' => 'El curso no tiene costes registrados para esa empresa: no hay nada que facturar.']);
        }

        return $this->crear(fn () => $this->api->agregarFactura($this->peticion([
            'serie_factura_id' => $request->serie_factura_id,
            'empresa_id'       => (int) $empresaId,
            'curso_id'         => (int) $cursoId,
            'lineas'           => $lineas,
        ])));
    }

    public function crearAlquiler(Request $request, $cursoId)
    {
        $request->validate(['serie_factura_id' => 'required|integer|exists:serie_factura,id', 'empresa_id' => 'nullable|integer']);

        return $this->crear(fn () => $this->api->facturarAlquiler(
            $this->peticion($request->only('serie_factura_id', 'empresa_id')), app(AlquilerService::class), $cursoId
        ));
    }

    public function crearCargos(Request $request, $cursoId)
    {
        $request->validate(['serie_factura_id' => 'required|integer|exists:serie_factura,id', 'empresa_id' => 'nullable|integer']);

        return $this->crear(fn () => $this->api->facturarCargos($this->peticion($request->only('serie_factura_id', 'empresa_id')), $cursoId));
    }

    /* =========================================================
     *  ACCIONES SOBRE UNA FACTURA
     * ========================================================= */

    public function emitir(Request $request, $id)
    {
        $request->validate(['fecha_emision' => 'nullable|date|before_or_equal:today'], ['fecha_emision.before_or_equal' => 'No se puede emitir con fecha futura.']);

        return $this->accion(fn () => $this->api->emitirFactura($this->peticion($request->only('fecha_emision')), $id), 'Factura emitida.');
    }

    public function eliminar($id)
    {
        $r = $this->llamar(fn () => $this->api->eliminarFactura($id));
        if ($r->getStatusCode() >= 400) {
            return back()->withErrors(['factura' => $r->getData(true)['mensaje'] ?? 'No se ha podido eliminar.']);
        }

        return redirect()->route('facturacion.index', ['pestana' => 'borradores'])->with('exito', 'Borrador eliminado: lo que facturaba vuelve a estar pendiente.');
    }

    public function cobrar(Request $request, $id)
    {
        return $this->accion(fn () => $this->api->registrarCobro($this->peticion($request->only('fecha', 'importe', 'forma_pago', 'referencia')), $id), 'Cobro registrado.');
    }

    public function eliminarCobro($id, $cobroId)
    {
        return $this->accion(fn () => $this->api->eliminarCobro($id, $cobroId), 'Cobro eliminado.');
    }

    public function rectificar(Request $request, $id)
    {
        $r = $this->llamar(fn () => $this->api->rectificarFactura($this->peticion($request->only('motivo_rectificacion')), $id));
        if ($r->getStatusCode() >= 400) {
            return back()->withErrors(['factura' => $r->getData(true)['mensaje'] ?? 'No se ha podido rectificar.']);
        }

        return redirect()->route('facturacion.ver', $r->getData(true)['id'])
            ->with('exito', 'Rectificativa creada en borrador con las líneas en negativo. Revísala y emítela.');
    }

    /* =========================================================
     *  AYUDAS
     * ========================================================= */

    // Petición interna para la API (sus validaciones y mensajes se usan tal cual)
    private function peticion(array $datos): Request
    {
        $request = Request::create('/', 'POST', $datos);
        $request->setUserResolver(fn () => request()->user());
        $request->setLaravelSession(request()->session());

        return $request;
    }

    // Algunas funciones de la API cortan con abort(response()->json(...)): se recoge esa respuesta
    private function llamar(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (HttpResponseException $e) {
            return $e->getResponse();
        }
    }

    private function accion(callable $fn, string $exito)
    {
        $r = $this->llamar($fn);
        if ($r->getStatusCode() >= 400) {
            return back()->withErrors(['factura' => $r->getData(true)['mensaje'] ?? 'No se ha podido hacer.']);
        }

        return back()->with('exito', $exito);
    }

    // Crea uno o varios borradores y lleva al primero (o al listado si son varios)
    private function crear(callable $fn)
    {
        $r = $this->llamar($fn);
        $datos = $r->getData(true);
        if ($r->getStatusCode() >= 400) {
            return back()->withErrors(['factura' => $datos['mensaje'] ?? 'No se ha podido crear.']);
        }

        $facturas = array_is_list($datos) ? $datos : [$datos];
        if (count($facturas) === 1) {
            return redirect()->route('facturacion.ver', $facturas[0]['id'])->with('exito', 'Borrador creado. Revísalo y emítelo.');
        }

        return redirect()->route('facturacion.index', ['pestana' => 'borradores'])
            ->with('exito', count($facturas) . ' borradores creados (uno por empresa). Revísalos y emítelos.');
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
    private function seriesOrdinarias()
    {
        return SerieFactura::where('codigo', '!=', 'R')->orderByDesc('anio')->orderBy('codigo')->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->codigo . '-' . $s->anio . ' · ' . $s->descripcion]);
    }

    private function anioSql(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%Y', fecha_emision) AS INTEGER)" : 'YEAR(fecha_emision)';
    }
}
