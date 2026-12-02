<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Rol;
use App\Services\DocenteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Vistas web de los docentes (la lógica, en DocenteService).
 * Solo para administrador y coordinador.
 */
class DocenteController extends Controller
{
    public function __construct(private DocenteService $docenteService) {}

    ///////////////////Listado y ficha////////////////////////

    // Listado con buscador y filtro por curso
    public function index(Request $request)
    {
        $this->soloAdministradorYCoordinador();

        try {
            return view('docente.index', $this->docenteService->datosIndex(
                trim((string) $request->query('buscar', '')),
                $request->integer('curso') ?: null
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de docentes.');
        }
    }

    // Ficha de un docente: datos, cursos que imparte, horario, tutorías y retribución
    public function visualizar(Persona $persona)
    {
        $this->soloAdministradorYCoordinador();

        try {
            $datos = $this->docenteService->datosVisualizar($persona);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del docente.');
        }

        // Si no imparte ningún curso no es docente
        abort_if($datos['asignaciones']->isEmpty(), 404);

        return view('docente.visualizar', $datos);
    }

    ///////////////////Auxiliares////////////////////////

    private function soloAdministradorYCoordinador(): void
    {
        $rol = Rol::principal(Auth::user()->persona_id);
        abort_unless(in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true), 403, 'No tienes acceso a los datos de los docentes.');
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}