<?php

namespace App\Http\Middleware;

use App\Models\Curso;
use App\Models\Enums\EstadoCurso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea las rutas que modifican un curso finalizado o cancelado.
 * Lee el curso igual que CursoDelCoordinador: {curso} o, en las rutas curso.*, {id}.
 */
class CursoEditable
{
    public function handle(Request $request, Closure $next): Response
    {
        $ruta = $request->route();
        if (! $ruta) {
            return $next($request);
        }

        $curso = $ruta->parameter('curso');
        if ($curso === null && str_starts_with((string) $ruta->getName(), 'curso.')) {
            $curso = $ruta->parameter('id');
        }
        if ($curso === null) {
            return $next($request);
        }

        if (! $curso instanceof Curso) {
            $curso = Curso::find((int) $curso);
        }

        if ($curso && in_array($curso->estado(), [EstadoCurso::Finalizado, EstadoCurso::Cancelado], true)) {
            $mensaje = 'El curso está ' . mb_strtolower($curso->estado()->texto()) . ': no se puede modificar.';

            if ($request->expectsJson()) {
                abort(403, $mensaje);
            }

            return redirect()->route('curso.visualizar', $curso)->with('error', $mensaje);
        }

        return $next($request);
    }
}