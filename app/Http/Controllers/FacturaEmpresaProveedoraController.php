<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Services\FacturaEmpresaProveedoraService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Facturas RECIBIDAS de proveedores, formadoras o docentes autónomos (compras).
 * La lógica, en FacturaEmpresaProveedoraService. Sirve a la vez la web y la API (JSON):
 * cada acción responde según $request->expectsJson().
 *
 * Las validaciones y los abort() van fuera del try.
 */
class FacturaEmpresaProveedoraController extends Controller
{
    use DatosUsuario;

    public function __construct(private FacturaEmpresaProveedoraService $compras) {}

    ///////////////////Vistas web////////////////////////

    // Listado de compras (?estado=pendientes|pagadas|anuladas). Un LOGISTA solo ve las suyas.
    public function indice(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            // Filtros de la barra (fecha_desde, fecha_hasta, numero_factura, proveedor, concepto, vencimiento)
            $datos = $this->compras->datosindice((string) $request->query('estado', 'todas'), $this->compras->filtrosDe($request));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de compras.');
        }

        return view('compras.indice', compact('rol', 'nombre') + $datos);
    }

    // Formulario para registrar una compra (factura de proveedor con entrada en almacén)
    public function crearFormulario(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->compras->datosFormulario($request->integer('almacen_id') ?: $this->misAlmacenes()->first()?->id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de compra.');
        }

        return view('compras.formulario', compact('rol', 'nombre') + $datos);
    }

    // Detalle de una compra. Un LOGISTA solo puede abrir las suyas (si no es suya, 404).
    public function vistaCompra($id)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $compra = $this->compras->compraParaVer($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la compra.');
        }

        abort_if($compra === null, 404);

        return view('compras.visualizar', compact('rol', 'nombre', 'compra'));
    }

    ///////////////////Consulta (API)////////////////////////

    // ?estado=, ?empresa_id=, ?docente_id=, ?curso_id=, ?vencidas=1
    public function listarFacturasProveedora(Request $request)
    {
        try {
            return response()->json($this->compras->listar(
                $request->only('estado', 'empresa_id', 'docente_id', 'curso_id') + ['vencidas' => $request->boolean('vencidas')]
            ));
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se han podido listar las facturas.');
        }
    }

    public function obtenerFacturaProveedoraPorID(Request $request, $id)
    {
        try {
            return response()->json($this->compras->obtener($id));
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se ha podido obtener la factura.');
        }
    }

    ///////////////////Alta, modificación y baja////////////////////////

    // Registra una factura recibida. Con generar_entrada y almacen_id da entrada al material.
    // Para artículos con nº de serie, cada unidad se indica en lineas.*.numeros_serie[].
    public function agregarFacturaProveedora(Request $request)
    {
        $this->prepararFormulario($request);
        $datos = $request->validate(FacturaEmpresaProveedoraService::reglasAlta());

        try {
            $factura = $this->compras->crear($datos);
        } catch (Throwable $e) {
            // Los errores de emisor se enseñan junto al campo de la empresa
            return $this->error($request, $e, 'No se ha podido registrar la compra.', 'empresa_id');
        }

        if (! $request->expectsJson()) {
            return redirect()->route('compra.indice')->with('exito', 'Compra ' . $factura->numero_factura . ' registrada'
                . ($factura->movimientos->isNotEmpty() ? ' y material dado de entrada en el almacén.' : '.'));
        }

        return response()->json($factura, 201);
    }

    // Actualiza una factura PENDIENTE (sustituye sus líneas). Si ya generó entrada de almacén, no.
    public function actualizarFacturaProveedora(Request $request, $id)
    {
        try {
            $reglas = $this->compras->reglasActualizacion($id);
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se ha podido actualizar la factura.');
        }

        $datos = $request->validate($reglas);

        try {
            return response()->json($this->compras->actualizar($id, $datos));
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se ha podido actualizar la factura.');
        }
    }

    public function marcarPagada(Request $request, $id)
    {
        $datos = $request->validate(FacturaEmpresaProveedoraService::reglasPago());

        try {
            $factura = $this->compras->marcarPagada($id, $datos);
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se ha podido marcar la compra como pagada.');
        }

        if (! $request->expectsJson()) {
            return back()->with('exito', 'Compra ' . $factura->numero_factura . ' marcada como pagada.');
        }

        return response()->json($factura);
    }

    // Anula una factura registrada por error (se conserva, no se borra)
    public function anularFacturaProveedora(Request $request, $id)
    {
        $datos = $request->validate(
            ['observaciones' => 'required|string|max:300'],
            ['observaciones.required' => 'Indica el motivo de la anulación.', 'observaciones.max' => 'Máximo :max caracteres.']
        );

        try {
            ['factura' => $factura, 'aviso' => $aviso] = $this->compras->anular($id, $datos['observaciones']);
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se ha podido anular la compra.');
        }

        if (! $request->expectsJson()) {
            return redirect()
                ->route('compra.visualizar', $factura->id)
                ->with('exito', 'Compra ' . $factura->numero_factura . ' anulada.' . ($aviso ? ' ' . $aviso : ''));
        }

        return response()->json(['factura' => $factura, 'aviso' => $aviso]);
    }

    // Solo PENDIENTE y sin entrada de almacén. Si ya está pagada, se anula.
    public function eliminarFacturaProveedora(Request $request, $id)
    {
        try {
            $this->compras->eliminar($id);
        } catch (Throwable $e) {
            return $this->error($request, $e, 'No se ha podido eliminar la factura.');
        }

        return response()->json(['mensaje' => 'Factura eliminada']);
    }

    ///////////////////Auxiliares////////////////////////

    // Desde el formulario web: limpia las líneas y convierte el checkbox de entrada en booleano
    private function prepararFormulario(Request $request): void
    {
        if ($request->expectsJson() || ! is_array($request->input('lineas'))) {
            return;
        }

        $request->merge([
            'lineas'          => $this->compras->lineasDeFormulario($request->input('lineas')),
            'generar_entrada' => $request->boolean('generar_entrada'),
        ]);
    }

    // Error en una acción, en JSON o volviendo al formulario según quién llame:
    // - validación (p. ej. números de serie que no cuadran) → se relanza: Laravel la trata como siempre
    // - regla de negocio (DomainException) → su mensaje (y su status en JSON)
    // - error técnico → se registra y mensaje genérico (500 en JSON)
    private function error(Request $request, Throwable $e, string $mensaje, string $campo = 'compra')
    {
        if ($e instanceof ValidationException) {
            throw $e;
        }

        if ($e instanceof DomainException) {
            $status = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 422;

            return $request->expectsJson()
                ? response()->json(['mensaje' => $e->getMessage()], $status)
                : back()->withInput()->withErrors([$campo => $e->getMessage()]);
        }

        report($e);

        return $request->expectsJson()
            ? response()->json(['mensaje' => $mensaje], 500)
            : back()->withInput()->withErrors(['compra' => $mensaje]);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}