<?php

namespace App\Http\Middleware;

use App\Models\Enums\EstadoUsuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ComprobarUsuarioActivo
{
    public function handle(Request $request, Closure $next)
{
    if (Auth::user()?->estado_usuario === EstadoUsuario::Baja) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => 'Tu usuario está dado de baja.']);
    }

    return $next($request);
}
}
