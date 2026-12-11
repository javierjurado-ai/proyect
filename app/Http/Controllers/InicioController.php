<?php

namespace App\Http\Controllers;

use App\Services\InicioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Página de inicio: cada rol tiene su propio panel (views/<rol>/indice.blade.php).
 * La lógica, en InicioService.
 */
class InicioController extends Controller
{
    // Vista del panel de cada rol (los demás roles ven panel.inicio)
    private const VISTAS = [
        'ADMINISTRADOR' => 'administrador.indice',
        'COORDINADOR'   => 'coordinador.indice',
        'COMERCIAL'     => 'comercial.indice',
        'LOGISTA'       => 'logistica.indice',
    ];

    public function __construct(private InicioService $inicioService) {}

    ///////////////////Inicio////////////////////////

    public function mostrarPaginaInicio(Request $request)
    {
        $personaId = Auth::user()->persona_id;

        try {
            $usuario = $this->inicioService->usuario($personaId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se ha podido cargar la página de inicio.');
        }

        if (! $usuario) {
            return $this->sinAcceso($request);
        }

        $rol    = $usuario['rol'];
        $nombre = $usuario['nombre'];

        // Rol sin panel propio: inicio genérico
        if (! isset(self::VISTAS[$rol])) {
            return view('panel.inicio', compact('rol', 'nombre'));
        }

        try {
            $datos = $this->inicioService->datosPanel($rol, $personaId);
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los datos del panel.');
        }

        return view(self::VISTAS[$rol], compact('rol', 'nombre') + ['primerNombre' => $usuario['primerNombre']] + $datos);
    }

    ///////////////////Auxiliares////////////////////////

    // Usuario sin rol o sin persona: se cierra la sesión y se manda al login
    private function sinAcceso(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => 'No tienes acceso a la página.']);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}