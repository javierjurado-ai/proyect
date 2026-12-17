<?php

namespace App\Http\Controllers;

use App\Models\CursoAlumno;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Enums\TipoRol;
use Illuminate\Support\Facades\DB;
use App\Services\AlumnoGestionService;
use App\Services\AlumnoService;
use App\Services\CursoService;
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
            $personaId = $request->user()->persona_id;
            $coordinadorId = \App\Models\Rol::principal($personaId) === 'COORDINADOR' ? $personaId : null;

            return view('alumno.indice', $this->alumnoService->datosindice(
                trim((string) $request->query('buscar', '')),
                $request->integer('curso') ?: null,
                $this->alumnoService->filtrosDe($request),
                $coordinadorId
            ));
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar el listado de alumnos.');
        }
    }

    public function visualizar(Persona $persona)
    {
        $this->soloAdministradorYCoordinador();

        $personaId = Auth::user()->persona_id;
        $coordinadorId = \App\Models\Rol::principal($personaId) === 'COORDINADOR' ? $personaId : null;

        try {
            $inscripciones = $this->alumnoService->inscripciones($persona, $coordinadorId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la ficha del alumno.');
        }

        // Si el alumno no está en ningún curso del coordinador, da 404
        abort_if($inscripciones->isEmpty(), 404);

        $bajaEnMisCursos = $coordinadorId && $inscripciones->every(
            fn($i) => ($i->baja_alumno->value ?? $i->baja_alumno) === 'SI'
        );

        return view('alumno.visualizar', compact('persona', 'inscripciones', 'bajaEnMisCursos'));
    }



    /* ------------------------------------------------------------------ */
    /*  Alta y baja (se puede dar de baja en cualquier momento)            */
    /* ------------------------------------------------------------------ */

    public function darDeBaja(Persona $persona, EstadoRolService $estados, CursoService $cursos): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();

        $personaId = Auth::user()->persona_id;

        // Administrador: baja general
        if (Rol::principal($personaId) !== 'COORDINADOR') {
            return $this->cambiarEstado(
                fn() => $estados->darDeBaja($persona, TipoRol::Alumno),
                'Alumno dado de baja. Sus cursos se conservan y ya no aparecerá para añadirlo a cursos nuevos.'
            );
        }

        // Coordinador: solo sus cursos vigentes en los que el alumno sigue de alta
        $inscripciones = CursoAlumno::where('persona_id', $persona->id)
            ->where('baja_alumno', '!=', 'SI')
            ->whereHas('curso', fn($c) => $c->vigentes()
                ->whereHas('contactos', fn($x) => $x->where('persona_id', $personaId)))
            ->get();

        abort_if($inscripciones->isEmpty(), 403, 'El alumno no está de alta en ningún curso vigente que coordines.');

        return $this->cambiarEstado(
            fn() => DB::transaction(function () use ($inscripciones, $cursos) {
                foreach ($inscripciones as $i) {
                    $cursos->desmatricularAlumno($i->curso_id, $i->id);
                }
            }),
            'Alumno dado de baja en tus cursos.'
        );
    }

    public function reactivar(Persona $persona, EstadoRolService $estados): RedirectResponse
    {
        $this->soloAdministradorYCoordinador();

        $personaId = Auth::user()->persona_id;

        // Administrador: alta general
        if (Rol::principal($personaId) !== 'COORDINADOR') {
            return $this->cambiarEstado(
                fn() => $estados->darDeAlta($persona, TipoRol::Alumno),
                'Alumno dado de alta de nuevo.'
            );
        }

        // Coordinador: solo sus cursos vigentes en los que el alumno está de baja
        $inscripciones = CursoAlumno::where('persona_id', $persona->id)
            ->where('baja_alumno', 'SI')
            ->whereHas('curso', fn($c) => $c->vigentes()
                ->whereHas('contactos', fn($x) => $x->where('persona_id', $personaId)))
            ->get();

        abort_if($inscripciones->isEmpty(), 403, 'El alumno no está de baja en ningún curso vigente que coordines.');

        return $this->cambiarEstado(
            fn() => DB::transaction(function () use ($inscripciones) {
                foreach ($inscripciones as $i) {
                    $i->forceFill(['baja_alumno' => 'NO'])->save();
                }
            }),
            'Alumno dado de alta en tus cursos.'
        );
    }


    private function soloAdministradorYCoordinador(): void
    {
        $rol = Rol::principal(Auth::user()->persona_id);
        abort_unless(in_array($rol, ['ADMINISTRADOR', 'COORDINADOR','SUPERADMINISTRADOR'], true), 403, 'No tienes acceso a los datos de los alumnos.');
    }

    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
    private function cambiarEstado(\Closure $accion, string $mensaje): RedirectResponse
    {
        $accion();

        return back()->with('ok', $mensaje);
    }
}
