<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Enums\TipoRol;
use App\Services\FacturacionService;
use App\Services\FacturaService;
use DomainException;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/**
 * Pantallas de facturación (administrador y comercial). La lógica, en FacturacionService,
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
    public function indice(Request $request)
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
            $datos = $this->facturacion->datosindice($pestana, $anio, $this->facturacion->filtrosDe($request), $coordinadorId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la facturación.');
        }

        return view('facturacion.indice', compact('rol', 'nombre') + $datos);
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

        return view('facturacion.imprimir', compact('factura'));
    }

    ///////////////////Crear borradores////////////////////////

    // Factura del curso a una empresa con sus costes (directos, indirectos, organización)
    public function crearCurso(Request $request, $cursoId, $empresaId)
    {
        $request->validate(['serie_factura_id' => 'required|integer|exists:serie_factura,id']);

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

        return redirect()->route('facturacion.indice', ['pestana' => 'borradores'])->with('exito', 'Borrador eliminado: lo que facturaba vuelve a estar pendiente.');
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

    ///////////////////Auxiliares////////////////////////

    // Lleva al borrador creado o, si son varios, al listado de borradores
    private function irABorradores(array $facturas)
    {
        if (count($facturas) === 1) {
            return redirect()->route('facturacion.ver', $facturas[0]['id'])->with('exito', 'Borrador creado. Revísalo y emítelo.');
        }

        return redirect()->route('facturacion.indice', ['pestana' => 'borradores'])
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
