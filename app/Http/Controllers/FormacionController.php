<?php

namespace App\Http\Controllers;

use App\Services\FormacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Vistas web y API REST de las formaciones. La lógica está en FormacionService.
 */
class FormacionController extends Controller
{
    public function __construct(private FormacionService $formacionService) {}

    ///////////////////Listado y formularios (web)////////////////////////

    // Listado de formaciones (vista formacion/indice.blade.php)
    public function indice(Request $request)
    {
        try {
            $usuario = $this->formacionService->rolYNombre(Auth::user()->persona_id);
            if (! $usuario) {
                return $this->sinAcceso($request);
            }
            [$rol, $nombre] = $usuario;

            // Filtros de la barra (formacion_nombre, codigo_accion, activo, fecha_inicio, fecha_fin, empresa_formadora, modalidad)
            $filtros     = $this->formacionService->filtrosDe($request);
            $formaciones = $this->formacionService->paginar($filtros);
            $opciones    = $this->formacionService->opcionesFiltro();
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de formaciones.');
        }

        // La vista recibe cada filtro y cada lista de opciones como variable propia ($fInicio, $formacionesFiltro...)
        return view('formacion.indice', array_merge(compact('formaciones', 'rol', 'nombre'), $filtros, $opciones));
    }

    // Ficha de solo lectura: datos de la acción, sus cursos y sus presupuestos
    public function visualizar(Request $request, $id)
    {
        try {
            $usuario = $this->formacionService->rolYNombre(Auth::user()->persona_id);
            $datos   = $this->formacionService->datosFicha($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la formación.');
        }

        if (! $usuario) {
            return $this->sinAcceso($request);
        }
        abort_if($datos === null, 404);
        [$rol, $nombre] = $usuario;

        return view('formacion.visualizar', $datos + compact('rol', 'nombre'));
    }

    // Formulario de alta
    public function crearFormulario(Request $request)
    {
        try {
            $usuario = $this->formacionService->rolYNombre(Auth::user()->persona_id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de la formación.');
        }

        if (! $usuario) {
            return $this->sinAcceso($request);
        }
        [$rol, $nombre] = $usuario;

        return view('formacion.formulario', compact('rol', 'nombre') + $this->formacionService->opcionesFormulario());
    }

    // Formulario de edición con los datos de la formación
    public function editarFormacionFormulario(Request $request, $id)
    {
        try {
            $usuario   = $this->formacionService->rolYNombre(Auth::user()->persona_id);
            $formacion = $this->formacionService->buscar($id);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de la formación.');
        }

        if (! $usuario) {
            return $this->sinAcceso($request);
        }
        abort_if($formacion === null, 404);
        [$rol, $nombre] = $usuario;

        return view('formacion.formulario', compact('formacion', 'rol', 'nombre') + $this->formacionService->opcionesFormulario());
    }

    // Guarda lo enviado desde el formulario y vuelve a la tabla
    public function store(Request $request)
    {
        $datos = $request->validate(FormacionService::reglas(), FormacionService::mensajes());
        // El checkbox sin marcar no se envía: se guarda como 0
        $datos['activo'] = $request->has('activo') ? 1 : 0;

        try {
            $this->formacionService->crear($datos);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar la formación.');
        }

        return redirect()->route('formacion.indice')->with('ok', 'Formación guardada correctamente.');
    }

    // Actualiza la formación enviada desde el formulario web
    public function actualizarFormacionWeb(Request $request, $id)
    {
        $formacion = $this->formacionService->buscar($id);
        abort_if($formacion === null, 404);

        $datos = $request->validate(FormacionService::reglas($formacion->id), FormacionService::mensajes());
        // El checkbox sin marcar no se envía: se guarda como 0
        $datos['activo'] = $request->has('activo') ? 1 : 0;

        try {
            $this->formacionService->actualizar($formacion, $datos);
        } catch (\DomainException $e) {
            // Regla de FUNDAE (grupos ya comunicados): el formulario la enseña arriba
            return back()->withInput()->withErrors(['api' => $e->getMessage()]);
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar la formación.');
        }

        return redirect()->route('formacion.indice')->with('ok', 'Formación actualizada correctamente.');
    }

    // Elimina la formación desde la tabla web
    public function eliminarFormacionWeb($id)
    {
        $formacion = $this->formacionService->buscar($id);
        abort_if($formacion === null, 404);

        try {
            $this->formacionService->eliminar($formacion);
        } catch (QueryException $e) {
            report($e);

            return redirect()->route('formacion.indice')->with('error', 'No se puede eliminar: la formación tiene cursos asociados.');
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('formacion.indice')->with('error', 'No se ha podido eliminar la formación.');
        }

        return redirect()->route('formacion.indice')->with('ok', 'Formación eliminada correctamente.');
    }

    ///////////////////API REST////////////////////////

    public function listarFormacion()
    {
        try {
            return response()->json($this->formacionService->listar());
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se han podido listar las formaciones.');
        }
    }

    public function obtenerFormacionPorID($id)
    {
        try {
            $formacion = $this->formacionService->buscar($id);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido obtener la formación.');
        }

        if (! $formacion) {
            return response()->json(['mensaje' => 'Formación no encontrada'], 404);
        }

        return response()->json($formacion);
    }

    public function crearFormacion(Request $request)
    {
        $datos = $request->validate(FormacionService::reglas());

        try {
            // Sin los campos vacíos: si no se envía 'activo', la BD pone 1 por defecto
            $formacion = $this->formacionService->crear(array_filter($datos, fn ($v) => $v !== null));
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido crear la formación.');
        }

        return response()->json($formacion, 201);
    }

    public function actualizarFormacion(Request $request, $id)
    {
        try {
            $formacion = $this->formacionService->buscar($id);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido actualizar la formación.');
        }

        if (! $formacion) {
            return response()->json(['mensaje' => 'Formación no encontrada'], 404);
        }

        $datos = $request->validate(FormacionService::reglas($formacion->id), FormacionService::mensajes());

        try {
            return response()->json($this->formacionService->actualizar($formacion, $datos));
        } catch (\DomainException $e) {
            return response()->json(['mensaje' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido actualizar la formación.');
        }
    }

    public function eliminarFormacion($id)
    {
        try {
            $formacion = $this->formacionService->buscar($id);
            if (! $formacion) {
                return response()->json(['mensaje' => 'Formación no encontrada'], 404);
            }

            $this->formacionService->eliminar($formacion);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['mensaje' => 'No se puede eliminar: la formación tiene cursos asociados'], 409);
        } catch (Throwable $e) {
            return $this->errorJson($e, 'No se ha podido eliminar la formación.');
        }

        return response()->json(['mensaje' => 'Formación eliminada']);
    }

    ///////////////////Auxiliares////////////////////////

    // Usuario sin rol o sin persona: se cierra la sesión y se manda al login
    private function sinAcceso(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
    }

    // Error en un formulario: se registra y se vuelve atrás conservando lo escrito
    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    // Error en la API: se registra y 500 con el mensaje
    private function errorJson(Throwable $e, string $mensaje): JsonResponse
    {
        report($e);

        return response()->json(['mensaje' => $mensaje], 500);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}