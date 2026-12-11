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
use App\Services\EstadoRolService;
use Illuminate\Http\RedirectResponse;
use Throwable;
use Illuminate\Routing\Controller;

class AlumnoController extends Controller
{
    public function __construct(private AlumnoService $alumnoService) {}


    public function indice(Request $request)
    {
        $this->soloAdministradorYCoordinador();

        try {
            return view('alumno.indice', $this->alumnoService->datosindice(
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



    /* ------------------------------------------------------------------ */
    /*  Alta y baja (se puede dar de baja en cualquier momento)            */
    /* ------------------------------------------------------------------ */

    public function darDeBaja(Persona $persona, EstadoRolService $estados): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();

        return $this->cambiarEstado(fn () => $estados->darDeBaja($persona, TipoRol::Alumno),
            'Alumno dado de baja. Sus cursos se conservan y ya no aparecerá para añadirlo a cursos nuevos.');
    }

    public function reactivar(Persona $persona, EstadoRolService $estados): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();

        return $this->cambiarEstado(fn () => $estados->darDeAlta($persona, TipoRol::Alumno),
            'Alumno dado de alta de nuevo.');
    }

    private function cambiarEstado(\Closure $accion, string $ok): RedirectResponse
    {
        try {
            $accion();

            return back()->with('ok', $ok);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'No se ha podido cambiar el estado.');
        }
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