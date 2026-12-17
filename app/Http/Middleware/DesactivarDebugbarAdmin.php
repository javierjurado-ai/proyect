<?php

namespace App\Http\Middleware;

use App\Models\Rol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DesactivarDebugbarAdmin
{
    public function handle(Request $request, Closure $next)
{
    $usuario = $request->user();

    if (
        class_exists(\Fruitcake\LaravelDebugbar\Facades\Debugbar::class)
        && (! $usuario || Rol::principal($usuario->persona_id) !== 'SUPERADMINISTRADOR')
    ) {
        \Fruitcake\LaravelDebugbar\Facades\Debugbar::disable();
    }

    return $next($request);
}
}