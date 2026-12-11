<?php

namespace App\Http\Controllers;

use App\Models\Enums\EstadoUsuario;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Routing\Controller;

class AuthController extends Controller
{
    public function mostrarInicioSesion()
    {
        return view('auth.inicioSesion');
    }

    public function iniciarSesion(Request $request)
    {
        $credenciales = $request->validate([
            'usuario'    => ['required', 'string'],
            'contrasena' => ['required', 'string'],
        ]);

        $usuario = Usuario::where('usuario', $credenciales['usuario'])->first();

        if (!$usuario || !Hash::check($credenciales['contrasena'], $usuario->contrasena)) {
            return response()->json(['message' => 'Usuario o contraseña incorrectos.'], 401);
        }

        // Usuario dado de baja: no puede entrar
        if ($usuario->estado_usuario === EstadoUsuario::Baja) {
            return response()->json(['message' => 'Tu usuario está dado de baja.'], 403);
        }

        Auth::login($usuario, $request->boolean('recordar'));
        $request->session()->regenerate();

        $expira = now()->addMinutes(30)->timestamp;

        $token = Crypt::encryptString(json_encode([
            'usuario_id' => $usuario->id,
            'expira'     => $expira,
        ]));
        return response()->json([
            'token'    => $token,
            'expira'   => $expira,
            'redirect' => '/view/inicio/',
        ]);
    }


    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Vuelve al login (antes iba a /iniciarSesion, que no existe → 404)
        return redirect()->route('login');
    }
}
