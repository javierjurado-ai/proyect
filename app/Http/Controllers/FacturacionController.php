<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Curso;
use App\Models\Enums\TipoRol;
use App\Models\Factura;
use App\Services\FacturacionService;
use App\Services\FacturaService;
use DomainException;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Pantallas de facturación (el coordinador, solo con sus cursos). La lógica, en FacturacionService,
 * que usa FacturaService (el mismo que la API).
 *
 * Las validaciones y los abort() van fuera del try. Las reglas de validación son las de
 * FacturaService, así que la pantalla y la API validan igual.
 */
class FacturacionController extends Controller
{
    use DatosUsuario;

    private const PESTANAS = ['pendientes', 'borradores', 'cobro', 'todas'];

    public function __construct(private FacturacionService $facturacion) {}

    ///////////////////Pantallas////////////////////////

    // ?pestana=pendientes|borradores|cobro|todas, ?anio=
    public function index(Request $request)
    {
        $pestana = in_array($request->query('pestana'), self::PESTANAS, true) ? $request->query('pestana') : 'pendientes';
        $anio    = (int) $request->query('anio', today()->year);

        try {
            [$rol, $nombre] = $this->rolYNombre();

            // Si es coordinador, solo ve sus facturas (null = sin restricción)
            $coordinadorId = $rol === TipoRol::Coordinador->value
                ? (int) Auth::user()->persona_id
                : null;

            // Filtros de la barra (empresa, formacion_nombre, codigo_accion, codigo_grupo, fecha_desde, fecha_hasta, numero, vencidas)
            $datos = $this->facturacion->datosIndex($pestana, $anio, $this->facturacion->filtrosDe($request), $coordinadorId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la facturación.');
        }

        return view('facturacion.index', compact('rol', 'nombre') + $datos);
    }

    public function ver($id)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->facturacion->datosVer($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la factura.');
        }

        abort_if($datos === null, 404);
        $this->comprobarCoordinador($datos['factura']->curso_id);

        return view('facturacion.ver', compact('rol', 'nombre') + $datos);
    }

    public function imprimir($id)
    {
        try {
            $factura = $this->facturacion->facturaParaImprimir($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido preparar la factura para imprimir.');
        }

        abort_if($factura === null, 404);
        $this->comprobarCoordinador($factura->curso_id);

        return view('facturacion.imprimir', compact('factura'));
    }

    ///////////////////Crear borradores////////////////////////

    // Factura del curso a una empresa con sus costes (directos, indirectos, organización)
    public function crearCurso(Request $request, $cursoId, $empresaId)
    {
        $request->validate(['serie_factura_id' => 'required|integer|exists:serie_factura,id']);
        $this->comprobarCoordinador((int) $cursoId);

        try {
            $fila = $this->facturacion->filaPendiente((int) $cursoId, (int) $empresaId);

            if ($borrador = $this->facturacion->borradorDeCurso((int) $cursoId, (int) $empresaId)) {
                return redirect()->route('facturacion.ver', $borrador)->withErrors(['factura' => 'Ya hay un borrador de esta factura: revísalo y emítelo.']);
            }

            $facturas = $this->facturacion->crearCurso($fila, (int) $cursoId, (int) $empresaId, (int) $request->serie_factura_id);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido crear la factura del curso.');
        }

        return $this->irABorradores($facturas);
    }

    public function crearAlquiler(Request $request, $cursoId)
    {
        $datos = $request->validate(FacturaService::reglasAlquilerCargos());

        try {
            $facturas = $this->facturacion->crearAlquiler($cursoId, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido crear la factura del alquiler.');
        }

        return $this->irABorradores($facturas);
    }

    public function crearCargos(Request $request, $cursoId)
    {
        $datos = $request->validate(FacturaService::reglasAlquilerCargos());

        try {
            $facturas = $this->facturacion->crearCargos($cursoId, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido crear la factura de los cargos.');
        }

        return $this->irABorradores($facturas);
    }

    ///////////////////Acciones sobre una factura////////////////////////

    public function emitir(Request $request, $id)
    {
        $datos = $request->validate(['fecha_emision' => 'nullable|date|before_or_equal:today'], ['fecha_emision.before_or_equal' => 'No se puede emitir con fecha futura.']);

        try {
            $this->facturacion->emitir($id, $datos['fecha_emision'] ?? null);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido emitir la factura.');
        }

        return back()->with('exito', 'Factura emitida.');
    }

    public function eliminar($id)
    {
        try {
            $this->facturacion->eliminar($id);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido eliminar el borrador.');
        }

        return redirect()->route('facturacion.index', ['pestana' => 'borradores'])->with('exito', 'Borrador eliminado: lo que facturaba vuelve a estar pendiente.');
    }

    public function cobrar(Request $request, $id)
    {
        $datos = $request->validate(FacturaService::reglasCobro());

        try {
            $this->facturacion->cobrar($id, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido registrar el cobro.');
        }

        return back()->with('exito', 'Cobro registrado.');
    }

    public function eliminarCobro($id, $cobroId)
    {
        try {
            $this->facturacion->eliminarCobro($id, $cobroId);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido eliminar el cobro.');
        }

        return back()->with('exito', 'Cobro eliminado.');
    }

    public function rectificar(Request $request, $id)
    {
        $datos = $request->validate(FacturaService::reglasRectificar());

        try {
            $rectificativaId = $this->facturacion->rectificar($id, $datos);
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido crear la rectificativa.');
        }

        return redirect()->route('facturacion.ver', $rectificativaId)
            ->with('exito', 'Rectificativa creada en borrador con las líneas en negativo. Revísala y emítela.');
    }

    ///////////////////Documento firmado (se guarda en el presupuesto)////////////////////////

    public function subirFirmado(Request $request, $id)
    {
        $presupuesto = $this->presupuestoDeFactura($id);

        $request->validate(
            ['documento' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240'],
            [
                'documento.required' => 'Selecciona un documento.',
                'documento.mimes'    => 'El documento debe ser PDF, JPG o PNG.',
                'documento.max'      => 'El documento no puede superar los 10 MB.',
            ]
        );

        try {
            $archivo  = $request->file('documento');
            $anterior = $presupuesto->documento_firmado;
            $ruta     = $archivo->store('presupuestos/' . $presupuesto->id, 'local');

            if ($ruta === false) {
                throw new \RuntimeException('No se ha podido escribir el archivo.');
            }

            $presupuesto->documento_firmado        = $ruta;
            $presupuesto->documento_firmado_nombre = $archivo->getClientOriginalName();
            $presupuesto->save();

            if ($anterior) {
                Storage::disk('local')->delete($anterior);
            }
        } catch (Throwable $e) {
            return $this->errorAccion($e, 'No se ha podido guardar el documento.');
        }

        return back()->with('exito', 'Documento firmado guardado en el presupuesto.');
    }

    public function descargarFirmado($id)
    {
        $presupuesto = $this->presupuestoDeFactura($id);
        $ruta = $presupuesto->documento_firmado;

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disco */
        $disco = Storage::disk('local');

        abort_unless($ruta && $disco->exists($ruta), 404);

        return $disco->download($ruta, $presupuesto->documento_firmado_nombre);
    }

    ///////////////////Auxiliares////////////////////////

    // Presupuesto del curso de la factura (404 si no hay), comprobando el acceso del coordinador
    private function presupuestoDeFactura($id)
    {
        $factura = Factura::with('curso.presupuesto')->findOrFail($id);
        $this->comprobarCoordinador($factura->curso_id);

        $presupuesto = $factura->curso?->presupuesto;
        abort_if($presupuesto === null, 404);

        return $presupuesto;
    }

    // El coordinador solo puede crear y ver facturas de los cursos que tiene en curso_contacto
    private function comprobarCoordinador(?int $cursoId): void
    {
        [$rol] = $this->rolYNombre();

        if ($rol === TipoRol::Coordinador->value) {
            abort_unless($cursoId && Curso::esDelCoordinador($cursoId, (int) Auth::user()->persona_id), 403);
        }
    }

    // Lleva al borrador creado o, si son varios, al listado de borradores
    private function irABorradores(array $facturas)
    {
        if (count($facturas) === 1) {
            return redirect()->route('facturacion.ver', $facturas[0]['id'])->with('exito', 'Borrador creado. Revísalo y emítelo.');
        }

        return redirect()->route('facturacion.index', ['pestana' => 'borradores'])
            ->with('exito', count($facturas) . ' borradores creados (uno por empresa). Revísalos y emítelos.');
    }

    // Error en una acción: regla de negocio (DomainException) → su mensaje; error técnico → se registra y mensaje genérico
    private function errorAccion(Throwable $e, string $mensaje)
    {
        if ($e instanceof DomainException) {
            return back()->withErrors(['factura' => $e->getMessage()]);
        }

        report($e);

        return back()->withErrors(['factura' => $mensaje]);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}
