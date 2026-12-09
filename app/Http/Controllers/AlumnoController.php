<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Enums\TipoRol;
use Illuminate\Support\Facades\DB;
use App\Services\AlumnoGestionService;
use App\Services\AlumnoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Illuminate\Routing\Controller;

class AlumnoController extends Controller
{
    public function __construct(private AlumnoService $alumnoService) {}


    public function index(Request $request)
    {
        $this->soloAdministradorYCoordinador();

        try {
            return view('alumno.index', $this->alumnoService->datosIndex(
                trim((string) $request->query('buscar', '')),
                $request->integer('curso') ?: null,
                // Filtros nuevos de la barra (fechas, formación, empresa...)
                $this->alumnoService->filtrosDe($request)
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de alumnos.');
        }
    }

    public function visualizar(Persona $persona)
    {
        $this->soloAdministradorYCoordinador();

        try {
            $inscripciones = $this->alumnoService->inscripciones($persona);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del alumno.');
        }

        abort_if($inscripciones->isEmpty(), 404);

        return view('alumno.visualizar', compact('persona', 'inscripciones'));
    }



    public function cambiarEstado(Request $request, Persona $persona)
    {
        $this->soloAdministradorYCoordinador();
        $datos = $request->validate(['estado' => ['required', 'in:ALTA,BAJA']]);
        $rolId = Rol::idDePersona(TipoRol::Alumno);

        DB::table('rol_persona')->updateOrInsert(
            ['persona_id' => $persona->id, 'rol_id' => $rolId],
            ['estado' => $datos['estado']]
        );

        return back()->with('ok', 'Estado de alumno actualizado a ' . $datos['estado'] . '.');
    }

    private function soloAdministradorYCoordinador(): void
    {
        $rol = Rol::principal(Auth::user()->persona_id);
        abort_unless(in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true), 403, 'No tienes acceso a los datos de los alumnos.');
    }

    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}