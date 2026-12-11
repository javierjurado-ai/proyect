<?php

namespace App\Http\Middleware;

use App\Models\Curso;
use App\Models\Rol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El coordinador solo entra en sus cursos (los que tiene en curso_contacto).
 * Mira el parámetro {curso} de cualquier ruta y el {id} de las rutas de curso con nombre (curso.editarCurso…).
 * El administrador (aunque sea también coordinador) y el resto de roles no se ven afectados.
 */
class CursoDelCoordinador
{
    public function handle(Request $request, Closure $next): Response
    {
        $personaId = $request->user()?->persona_id;
        $ruta = $request->route();
        if (! $personaId || ! $ruta) {
            return $next($request);
        }

        $curso = $ruta->parameter('curso');
        if ($curso === null && str_starts_with((string) $ruta->getName(), 'curso.')) {
            $curso = $ruta->parameter('id');
        }
        if ($curso === null) {
            return $next($request);
        }

        $roles = Rol::dePersona($personaId);
        if ($roles->contains('COORDINADOR') && ! $roles->contains('ADMINISTRADOR')) {
            $cursoId = $curso instanceof Curso ? $curso->id : (int) $curso;
            abort_unless(Curso::esDelCoordinador($cursoId, $personaId), 404);
        }

        return $next($request);
    }
}
