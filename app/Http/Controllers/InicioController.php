<?php

namespace App\Http\Controllers;

use App\Services\InicioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Página de inicio: cada rol tiene su propio panel (views/<rol>/indice.blade.php).
 * El superadministrador puede ver cualquiera con ?vista=ROL.
 * La lógica, en InicioService.
 */
class InicioController extends Controller
{
    private const SUPERADMIN = 'SUPERADMINISTRADOR';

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

        $esSuperadmin = $rol === self::SUPERADMIN;

        if ($esSuperadmin) {
            $rol = $this->vistaElegida($request);
        }

        // Lo usa el layout para mostrar el selector de paneles
        view()->share('esSuperadmin', $esSuperadmin);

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

    // Panel que quiere ver el superadministrador (por defecto, el de administrador)
    private function vistaElegida(Request $request): string
    {
        $vista = $request->query('vista');

        return is_string($vista) && isset(self::VISTAS[$vista]) ? $vista : 'SUPERADMINISTRADOR';
    }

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