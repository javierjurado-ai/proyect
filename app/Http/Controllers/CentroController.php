<?php

namespace App\Http\Controllers;

use App\Models\Centro;
use App\Models\Enums\Contacto;
use App\Models\Enums\TipoCentro;
use App\Models\Persona;
use App\Models\Rol;
use App\Services\CentroGestionService;
use App\Services\CentroService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Routing\Controller;

/**
 * Vistas web de los centros y sus contactos (la lógica, en CentroGestionService).
 */
class CentroController extends Controller
{
    public function __construct(private CentroService $centroService) {}

    ///////////////////Listado y ficha////////////////////////

    // Muestra el listado de centros (vista centro/indice.blade.php)
    public function indice(Request $request)
    {
        try {
            ['rol' => $rol, 'nombre' => $nombre] = $this->datosUsuario();

            // Sin rol o sin persona asociada: se cierra la sesión
            if (! $rol || $nombre === '') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()
                    ->route('login')
                    ->withErrors(['usuario' => 'No tienes acceso a la página.']);
            }

            // Filtros de la barra (centro_nombre, empresa, provincia, municipio, codigo_postal, tipo_centro)
            $filtros  = $this->centroService->filtrosDe($request);
            $centros  = $this->centroService->listado($filtros);
            $opciones = $this->centroService->opcionesFiltro();

            // La vista recibe cada filtro y cada lista de opciones como variable propia ($centroNombre, $centrosFiltro...)
            return view('centro.indice', array_merge(compact('centros', 'rol', 'nombre'), $filtros, $opciones));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los centros.');
        }
    }

    // Muestra la vista con pestañas (Información y Aulas) de un centro
    public function visualizarCentro(Centro $centro)
    {
        try {
            return view('centro.visualizar', array_merge(
                $this->centroService->datosFicha($centro),
                $this->datosUsuario()
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del centro.');
        }
    }

    // Devuelve la sub-tabla de aulas asociadas a este centro (para la pestaña "Aulas")
    public function crearTablaPorAula($id)
    {
        $centro = Centro::findOrFail($id);

        try {
            return view('centro.aulas-tabla', $this->centroService->datosAulas($centro));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar las aulas del centro.');
        }
    }

    ///////////////////Formulario de centro////////////////////////

    // Muestra el formulario de alta
    public function crearFormulario()
    {
        try {
            $usuario = $this->datosUsuario();

            return view('centro.formulario', array_merge(
                $this->centroService->desplegables($usuario['rol']),
                $usuario
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del centro.');
        }
    }

    // Guarda lo enviado desde el formulario y vuelve a la tabla
    public function crearCentro(Request $request)
    {
        $datos = $request->validate($this->reglas(), $this->mensajes());

        try {
            $this->centroService->crear($datos, $request->user()->persona_id);

            return redirect()
                ->route('centro.indice')
                ->with('ok', 'Centro guardado correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el centro.');
        }
    }

    // Muestra el formulario de edición con los datos del centro
    public function editarCentroFormulario($id)
    {
        $centro = Centro::findOrFail($id);

        try {
            $usuario = $this->datosUsuario();

            return view('centro.formulario', array_merge(
                compact('centro'),
                $this->centroService->desplegables($usuario['rol']),
                $usuario
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario del centro.');
        }
    }

    // Actualiza el centro desde el formulario web
    public function actualizarCentroWeb(Request $request, $id)
    {
        $centro = Centro::findOrFail($id);
        $datos = $request->validate($this->reglas(), $this->mensajes());

        try {
            $this->centroService->actualizar($centro, $datos, $request->user()->persona_id);

            return redirect()
                ->route('centro.indice')
                ->with('ok', 'Centro actualizado correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido actualizar el centro.');
        }
    }

    // Elimina el centro desde la tabla web
    public function eliminarCentroWeb($id)
    {
        $centro = Centro::findOrFail($id);

        try {
            $this->centroService->eliminar($centro);

            return redirect()
                ->route('centro.indice')
                ->with('ok', 'Centro eliminado correctamente.');
        } catch (QueryException $e) {
            report($e);

            return redirect()
                ->route('centro.indice')
                ->with('error', 'No se puede eliminar: el centro tiene cursos o contactos asociados.');
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('centro.indice')
                ->with('error', 'No se ha podido eliminar el centro.');
        }
    }

    ///////////////////Contactos de centro////////////////////////

    // Muestra el formulario de alta de contacto de centro
    public function crearContactoFormulario()
    {
        try {
            return view('centro_contactos.formulario', $this->centroService->desplegablesContacto());
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido abrir el formulario de contacto.');
        }
    }

    // Guarda el contacto enviado desde el formulario y vuelve con mensaje
    public function crearContacto(Request $request)
    {
        $datos = $request->validate($this->reglasContacto(), $this->mensajes());

        try {
            $this->centroService->crearContacto($datos);

            return redirect()
                ->route('centro_contactos.crearCentro')
                ->with('success', 'Contacto del centro guardado correctamente.');
        } catch (Throwable $e) {
            return $this->errorAtras($e, 'No se ha podido guardar el contacto del centro.');
        }
    }

    ///////////////////Validación////////////////////////

    private function reglas(): array
    {
        return [
            // Los centros internos son propios; los externos pertenecen a una empresa cliente
            'empresa_id'        => 'nullable|required_if:tipo_centro,EXTERNO|integer|exists:empresa,id',
            'nombre'            => 'required|string|max:45',
            'tipo_centro'       => ['required', Rule::enum(TipoCentro::class)],
            'direccion'         => 'required|string|max:45',
            'municipio'         => 'required|string|max:45',
            'provincia'         => 'required|string|max:45',
            'codigo_postal'     => 'required|digits:5',
            'telefono'          => 'required|string|max:45',
            'email'             => 'required|email|max:45',   // NOT NULL en la BD
            'numero_total_aula' => 'nullable|integer|min:0',
        ];
    }

    private function reglasContacto(): array
    {
        return [
            'centro_id'         => 'required|integer|exists:centro,id',
            'curso_id'          => 'nullable|integer|exists:curso,id',
            'nombre'            => 'required|string|max:45',
            'contacto'          => ['required', Rule::enum(Contacto::class)],
            'telefono_personal' => 'required|string|max:45',   // NOT NULL en la BD
            'email_personal'    => 'required|email|max:45',    // NOT NULL en la BD
        ];
    }

    private function mensajes(): array
    {
        return [
            'required'              => 'Este campo es obligatorio.',
            'max'                   => 'Máximo :max caracteres.',
            'email'                 => 'El email no es válido.',
            'integer'               => 'Debe ser un número entero.',
            'enum'                  => 'El valor elegido no es válido.',
            'empresa_id.exists'     => 'La empresa elegida no existe.',
            'empresa_id.required_if' => 'Un centro externo debe pertenecer a una empresa.',
            'codigo_postal.digits'  => 'El código postal debe tener 5 números.',
            'min'                   => 'El valor mínimo es :min.',
            'centro_id.exists'      => 'El centro elegido no existe.',
            'curso_id.exists'       => 'El curso elegido no existe.',
        ];
    }

    ///////////////////Auxiliares////////////////////////

    // Rol y nombre del usuario conectado (menú y barra superior)
    private function datosUsuario(): array
    {
        $personaId = Auth::user()->persona_id;

        $rol     = Rol::principal($personaId);
        $persona = Persona::select('nombre', 'primer_apellido', 'segundo_apellido')->find($personaId);

        $nombre = collect([$persona?->nombre, $persona?->primer_apellido, $persona?->segundo_apellido])
            ->filter()
            ->implode(' ');

        return compact('rol', 'nombre');
    }

    // Error en un formulario o acción: se registra y se vuelve atrás conservando lo escrito
    private function errorAtras(Throwable $e, string $mensaje): RedirectResponse
    {
        report($e);

        return back()->withInput()->with('error', $mensaje);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}
