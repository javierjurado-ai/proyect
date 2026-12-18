<?php

namespace App\Http\Middleware;

use App\Models\Rol;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class VerificarPermiso
{
    private const ROLES_SIN_RESTRICCION = ['SUPERADMINISTRADOR', 'ADMINISTRADOR'];

    public function handle(Request $request, Closure $next)
    {
        $personaId = $request->user()->persona_id;
        $ruta = $request->route()?->getName();

        if (Rol::dePersona($personaId)->intersect(self::ROLES_SIN_RESTRICCION)->isNotEmpty()) {
            return $next($request);
        }

        $tiene = $ruta && DB::table('rol_persona')
            ->join('rol_permiso', 'rol_permiso.rol_id', '=', 'rol_persona.rol_id')
            ->join('permiso', 'permiso.id', '=', 'rol_permiso.permiso_id')
            ->where('rol_persona.persona_id', $personaId)
            ->where('permiso.permiso', $ruta)
            ->exists();

        abort_unless($tiene, 403, 'No tienes permiso para acceder a esta página.');

        return $next($request);
    }
}
