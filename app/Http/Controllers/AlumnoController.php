<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Rol;
use App\Services\AlumnoGestionService;
use App\Services\AlumnoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Vistas web de los alumnos (la lógica, en AlumnoGestionService).
 * Solo para administrador y coordinador.
 */
class AlumnoController extends Controller
{
    public function __construct(private AlumnoService $alumnoService) {}

    ///////////////////Listado y ficha////////////////////////

    // Listado con buscador y filtro por curso
    public function index(Request $request)
    {
        $this->soloAdministradorYCoordinador();

        try {
            return view('alumno.index', $this->alumnoService->datosIndex(
                trim((string) $request->query('buscar', '')),
                $request->integer('curso') ?: null
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de alumnos.');
        }
    }

    // Ficha de un alumno: datos personales y sus cursos
    public function visualizar(Persona $persona)
    {
        $this->soloAdministradorYCoordinador();

        try {
            $inscripciones = $this->alumnoService->inscripciones($persona);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del alumno.');
        }

        // Si no está en ningún curso no es alumno
        abort_if($inscripciones->isEmpty(), 404);

        return view('alumno.visualizar', compact('persona', 'inscripciones'));
    }

    ///////////////////Auxiliares////////////////////////

    private function soloAdministradorYCoordinador(): void
    {
        $rol = Rol::principal(Auth::user()->persona_id);
        abort_unless(in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true), 403, 'No tienes acceso a los datos de los alumnos.');
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}