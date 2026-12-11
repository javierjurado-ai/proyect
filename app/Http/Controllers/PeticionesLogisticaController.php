<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DatosUsuario;
use App\Models\Enums\TipoRol;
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

class PeticionesLogisticaController extends Controller
{
    use DatosUsuario;

    public function __construct(private PeticionesLogisticaService $logistica) {}

    public function indice(Request $request)
    {
        try {
            $usuario = $this->logistica->usuario(Auth::user()->persona_id);

            if (! $usuario) {
                return $this->sinAcceso($request);
            }

            $coordinadorId = ($usuario['rol'] ?? null) === TipoRol::Coordinador->value
                ? (int) Auth::user()->persona_id
                : null;

            $datos = $this->logistica->datosindice($coordinadorId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el inicio de logística.');
        }

        return view('logistica.indice', $usuario + $datos);
    }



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

    public function devolverPeticion(Request $request, $id)
    {
        if (is_array($request->input('incidencias'))) {
            $request->merge(['incidencias' => array_values(array_filter(
                $request->input('incidencias'),
                fn($inc) => ! empty($inc['peticion_producto_id']) && ! empty($inc['tipo'])
            ))]);
        }
        $hayIncidencias = ! empty($request->input('incidencias'));

        $sinDevolucion = false;
        if (is_array($request->input('lineas'))) {
            $conCantidad = array_values(array_filter($request->input('lineas'), fn($l) => (int) ($l['cantidad'] ?? 0) > 0));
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


    public function vistaPedidos(Request $request)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosPedidos(
                (string) $request->query('estado', 'servir'),
                $request->query('almacen_id'),
                $this->logistica->filtrosPedidosDe($request)
            );
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los pedidos.');
        }

        return view('pedidosLogistica.indice', compact('rol', 'nombre') + $datos);
    }

    public function vistaPeticion($id)
    {
        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosPeticion($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la petición.');
        }

        abort_if($datos === null, 404);

        return view('pedidosLogistica.visualizar', compact('rol', 'nombre') + $datos);
    }


    public function asignarArticulo(Request $request, $id, $lineaId)
    {
        $datos = $request->validate(
            ['articulo_id' => ['required', 'integer', Rule::exists('articulo', 'id')->where('activo', true)]],
            ['articulo_id.required' => 'Elige el artículo.']
        );

        try {
            [$texto, $articulo] = $this->logistica->asignarArticulo($id, $lineaId, (int) $datos['articulo_id']);
        } catch (Throwable $e) {
            return $this->errorAccion($request, $e, 'No se ha podido asignar el artículo.');
        }

        return back()->with('exito', "«{$texto}» queda como {$articulo->nombre}.");
    }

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


    public function vistaTraspasos(Request $request)
    {
        $lado = $request->query('lado') === 'pedido' ? 'pedido' : 'mepiden';

        try {
            [$rol, $nombre] = $this->rolYNombre();
            $datos = $this->logistica->datosTraspasos(
                $this->misAlmacenes(),
                $request->query('almacen_id'),
                $lado,
                $this->logistica->filtrosTraspasosDe($request)
            );
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los traspasos.');
        }

        return view('traspasos.indice', compact('rol', 'nombre') + $datos);
    }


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

    public function guardarTraspaso(Request $request)
    {
        $request->merge(['productos' => array_values(array_filter(
            $request->input('productos', []),
            fn($p) => ! empty($p['articulo_id']) && (int) ($p['cantidad'] ?? 0) > 0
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
            ->route('traspaso.indice', ['almacen_id' => $datos['almacen_destino_id'], 'lado' => 'pedido'])
            ->with('exito', 'Petición enviada. El otro almacén la verá en «Me piden».');
    }


    private function quitarLineasVacias(Request $request)
    {
        if (! is_array($request->input('lineas'))) {
            return null;
        }
        $lineas = array_values(array_filter($request->input('lineas'), fn($l) => (int) ($l['cantidad'] ?? 0) > 0));
        if (empty($lineas)) {
            return $this->error($request, 'Indica la cantidad de al menos un artículo', 422);
        }
        $request->merge(['lineas' => $lineas]);

        return null;
    }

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

    private function sinAcceso(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
    }

    private function errorVista(Throwable $e, string $mensaje): never
    {
        if ($e instanceof ModelNotFoundException || $e instanceof HttpExceptionInterface) {
            throw $e;
        }

        report($e);

        abort(500, $mensaje);
    }
}
