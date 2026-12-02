<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Services\IncidenciaService;
use App\Services\PeticionesLogisticaService;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Logística: pedidos de material de los cursos y traspasos entre almacenes.
 * La lógica, en PeticionesLogisticaService. Servir y devolver responden en JSON o a la página
 * según $request->expectsJson().
 *
 * Las validaciones y los abort() van fuera del try. Los helpers de error dejan pasar las
 * ValidationException (errores de las líneas) y los 404 (findOrFail), que Laravel trata como siempre.
 */
class PeticionesLogisticaController extends Controller
{
    use DatosUsuario;

    public function __construct(private PeticionesLogisticaService $logistica) {}

    ///////////////////Inicio de logística////////////////////////

    public function index(Request $request)
    {
        try {
            $usuario = $this->logistica->usuario(Auth::user()->persona_id);
            $datos   = $usuario ? $this->logistica->datosIndex() : [];
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el inicio de logística.');
        }

        if (! $usuario) {
            return $this->sinAcceso($request);
        }

        return view('logistica.index', $usuario + $datos);
    }

    ///////////////////Servir y devolver material////////////////////////

    // Sirve el material. Sin "lineas" sirve todo lo pendiente.
    // lineas: [{peticion_producto_id, cantidad, articulo_serie_ids?: []}]
    public function servirPeticion(Request $request, $id)
    {
        if ($error = $this->quitarLineasVacias($request)) {
            return $error;
        }

        $datos = $request->validate(PeticionesLogisticaService::reglasMovimiento() + [
            'transportista' => 'nullable|string|max:45',
            'seguimiento'   => 'nullable|string|max:45',
            'coste_envio'   => 'nullable|numeric|min:0|max:99999999',
        ], ['coste_envio.min' => 'El coste del envío no puede ser negativo.', 'coste_envio.numeric' => 'El coste del envío tiene que ser un número.']);

        try {
            $peticion = $this->logistica->servir($id, $datos, Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAccion($request, $e, 'No se ha podido servir el material.');
        }

        return $this->ok(
            $request,
            $peticion,
            $peticion->esTraspaso() ? 'Traspaso enviado: el material ya está en el almacén de destino.' : 'Material servido.'
        );
    }

    // Devuelve el material retornable. Sin "lineas" devuelve todo lo pendiente (menos lo perdido).
    // lineas: [{peticion_producto_id, cantidad, articulo_serie_ids?: []}]
    // incidencias: [{peticion_producto_id, tipo: DANADO|INCOMPLETO|PERDIDO, cantidad?, articulo_serie_id?,
    //               baja?, descripcion?, importe_cargo?, empresa_id?}]
    public function devolverPeticion(Request $request, $id)
    {
        // Quita las filas de incidencia vacías del formulario
        if (is_array($request->input('incidencias'))) {
            $request->merge(['incidencias' => array_values(array_filter(
                $request->input('incidencias'),
                fn ($inc) => ! empty($inc['peticion_producto_id']) && ! empty($inc['tipo'])
            ))]);
        }
        $hayIncidencias = ! empty($request->input('incidencias'));

        // Todo a 0 con incidencias = solo se declaran pérdidas, no vuelve nada
        $sinDevolucion = false;
        if (is_array($request->input('lineas'))) {
            $conCantidad = array_values(array_filter($request->input('lineas'), fn ($l) => (int) ($l['cantidad'] ?? 0) > 0));
            if (empty($conCantidad) && $hayIncidencias) {
                $request->request->remove('lineas');
                $sinDevolucion = true;
            } elseif ($error = $this->quitarLineasVacias($request)) {
                return $error;
            }
        }

        $datos = $request->validate(PeticionesLogisticaService::reglasMovimiento() + IncidenciaService::reglas() + [
            'almacen_id' => 'nullable|integer|exists:almacen,id',
        ]);

        try {
            ['peticion' => $peticion, 'incidencias' => $creadas] = $this->logistica->devolver($id, $datos, $sinDevolucion, Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAccion($request, $e, 'No se ha podido registrar la devolución.');
        }

        $mensaje = 'Devolución registrada.' . ($creadas->isNotEmpty()
            ? ' ' . $creadas->count() . ($creadas->count() === 1 ? ' incidencia registrada.' : ' incidencias registradas.')
            : '');

        return $this->ok($request, $peticion, $mensaje);
    }

    ///////////////////Vistas de pedidos////////////////////////

    // Pedidos de material de los cursos (?estado=servir|fuera|cerradas|todas, ?almacen_id=)
    public function vistaPedidos(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosPedidos((string) $request->query('estado', 'servir'), $request->query('almacen_id'));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los pedidos.');
        }

        return view('pedidosLogistica.index', compact('rol', 'nombre') + $datos);
    }

    // Ficha de una petición (de curso o traspaso) con los formularios de servir y devolver
    public function vistaPeticion($id)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosPeticion($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la petición.');
        }

        // Un carrito sin enviar todavía es cosa del coordinador
        abort_if($datos === null, 404);

        return view('pedidosLogistica.visualizar', compact('rol', 'nombre') + $datos);
    }

    ///////////////////Cambios en pedidos pendientes////////////////////////

    // Asigna un artículo del catálogo a una línea de texto libre (p. ej. "otro" del coordinador)
    public function asignarArticulo(Request $request, $id, $lineaId)
    {
        $datos = $request->validate(['articulo_id' => ['required', 'integer', Rule::exists('articulo', 'id')->where('activo', true)]],
            ['articulo_id.required' => 'Elige el artículo.']);

        try {
            [$texto, $articulo] = $this->logistica->asignarArticulo($id, $lineaId, (int) $datos['articulo_id']);
        } catch (Throwable $e) {
            return $this->errorAccion($request, $e, 'No se ha podido asignar el artículo.');
        }

        return back()->with('exito', "«{$texto}» queda como {$articulo->nombre}.");
    }

    // Cambia el almacén del que sale un pedido que todavía no ha empezado a servirse
    public function cambiarAlmacen(Request $request, $id)
    {
        $datos = $request->validate(['almacen_id' => ['required', 'integer', Rule::exists('almacen', 'id')->where('activo', true)]]);

        try {
            $almacen = $this->logistica->cambiarAlmacen($id, (int) $datos['almacen_id']);
        } catch (Throwable $e) {
            return $this->errorAccion($request, $e, 'No se ha podido cambiar el almacén.');
        }

        return back()->with('exito', 'Ahora sale de ' . $almacen->nombre . '.');
    }

    ///////////////////Traspasos entre almacenes////////////////////////

    // Los que me piden (salen de mi almacén) y los que he pedido (llegan a él)
    public function vistaTraspasos(Request $request)
    {
        $lado = $request->query('lado') === 'pedido' ? 'pedido' : 'mepiden';

        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosTraspasos($this->misAlmacenes(), $request->query('almacen_id'), $lado);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los traspasos.');
        }

        return view('traspasos.index', compact('rol', 'nombre') + $datos);
    }

    // Formulario para pedir material a otro almacén.
    // Admite ?origen=, ?destino=, ?articulo_id=, ?cantidad=, ?curso_id= para venir rellenado desde una petición
    public function formularioTraspaso(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosFormularioTraspaso(
                $request->query('origen'),
                $request->query('destino'),
                $this->misAlmacenes()->first()?->id,
                $request->only('articulo_id', 'cantidad', 'curso_id') + ['articulo_id' => null, 'cantidad' => null, 'curso_id' => null]
            );
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de traspaso.');
        }

        return view('traspasos.formulario', compact('rol', 'nombre') + $datos);
    }

    // Guarda el traspaso pedido desde el formulario
    public function guardarTraspaso(Request $request)
    {
        // Quita las filas vacías del formulario
        $request->merge(['productos' => array_values(array_filter(
            $request->input('productos', []),
            fn ($p) => ! empty($p['articulo_id']) && (int) ($p['cantidad'] ?? 0) > 0
        ))]);

        $datos = $request->validate([
            'almacen_id'              => 'required|integer|exists:almacen,id',
            'almacen_destino_id'      => 'required|integer|exists:almacen,id|different:almacen_id',
            'curso_id'                => 'nullable|integer|exists:curso,id',
            'fecha_necesaria'         => 'nullable|date',
            'observaciones'           => 'nullable|string|max:200',
            'productos'               => 'required|array|min:1',
            'productos.*.articulo_id' => 'required|integer|exists:articulo,id|distinct',
            'productos.*.cantidad'    => 'required|integer|min:1',
        ], [
            'almacen_destino_id.different'     => 'El almacén de origen y el de destino no pueden ser el mismo.',
            'productos.required'               => 'Añade al menos un artículo con su cantidad.',
            'productos.*.articulo_id.distinct' => 'Has repetido un artículo: pon toda la cantidad en una sola fila.',
        ]);

        try {
            $this->logistica->guardarTraspaso($datos, Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorAccion($request, $e, 'No se ha podido guardar el traspaso.');
        }

        return redirect()
            ->route('traspaso.index', ['almacen_id' => $datos['almacen_destino_id'], 'lado' => 'pedido'])
            ->with('exito', 'Petición enviada. El otro almacén la verá en «Me piden».');
    }

    ///////////////////Auxiliares////////////////////////

    // Desde un formulario llegan todas las líneas, también las que se dejan a 0: se quitan.
    // Si todas estaban a 0 no se hace nada (sin líneas se serviría todo lo pendiente).
    private function quitarLineasVacias(Request $request)
    {
        if (! is_array($request->input('lineas'))) {
            return null;
        }
        $lineas = array_values(array_filter($request->input('lineas'), fn ($l) => (int) ($l['cantidad'] ?? 0) > 0));
        if (empty($lineas)) {
            return $this->error($request, 'Indica la cantidad de al menos un artículo', 422);
        }
        $request->merge(['lineas' => $lineas]);

        return null;
    }

    // Respuesta de éxito: JSON para la API, o volver a la página con un aviso si viene de un formulario
    private function ok(Request $request, $datos, string $mensaje, int $codigo = 200)
    {
        return $request->expectsJson()
            ? response()->json($datos, $codigo)
            : back()->with('exito', $mensaje);
    }

    private function error(Request $request, string $mensaje, int $codigo)
    {
        return $request->expectsJson()
            ? response()->json(['mensaje' => $mensaje], $codigo)
            : back()->withInput()->withErrors(['peticion' => $mensaje]);
    }

    // Error en una acción:
    // - validación de las líneas o 404 (findOrFail) → se relanzan: Laravel los trata como siempre
    // - regla de negocio (DomainException) → su mensaje y su status
    // - error técnico → se registra y mensaje genérico (500 en JSON)
    private function errorAccion(Request $request, Throwable $e, string $mensaje)
    {
        if ($e instanceof ValidationException || $e instanceof ModelNotFoundException || $e instanceof HttpExceptionInterface) {
            throw $e;
        }

        if ($e instanceof DomainException) {
            $status = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 422;

            return $this->error($request, $e->getMessage(), $status);
        }

        report($e);

        return $this->error($request, $mensaje, 500);
    }

    // Usuario sin rol o sin persona: se cierra la sesión y se manda al login
    private function sinAcceso(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle). Los 404 siguen siendo 404
    private function errorVista(Throwable $e, string $mensaje): never
    {
        if ($e instanceof ModelNotFoundException || $e instanceof HttpExceptionInterface) {
            throw $e;
        }

        report($e);

        abort(500, $mensaje);
    }
}