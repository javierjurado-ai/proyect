<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\PeticionTicket;
use App\Services\MensajeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Illuminate\Routing\Controller;
/**
 * Chat de los tickets de logística de un curso (la lógica, en MensajeService).
 *
 * Las validaciones y los abort() van fuera del try.
 */
class MensajeController extends Controller
{
    public function __construct(private MensajeService $mensajeService) {}

    ///////////////////Conversaciones////////////////////////

    public function visualizarTicket(Request $request, Curso $curso, ?PeticionTicket $ticket = null)
    {
        try {
            $delCurso = ! $ticket || $this->mensajeService->ticketDelCurso($curso, $ticket);
            $datos    = $delCurso ? $this->mensajeService->datosTicket($curso, $ticket, Auth::user()->persona_id) : null;
        } catch (Throwable $e) {
            $this->errorVista($e, 'No se han podido cargar los mensajes.');
        }

        // Un ticket de otro curso no se abre desde este
        abort_unless($delCurso, 404);

        return view('ticket.indice', $datos);
    }

    ///////////////////Mensajes////////////////////////

    public function enviarMensaje(Request $request, Curso $curso, PeticionTicket $ticket)
    {
        $datos = $request->validate(['contenido' => 'required|string|max:2000']);

        try {
            $delCurso = $this->mensajeService->ticketDelCurso($curso, $ticket);
        } catch (Throwable $e) {
            return $this->errorEnvio($request, $e);
        }

        abort_unless($delCurso, 404);

        try {
            $mensaje = $this->mensajeService->guardar($ticket, $datos['contenido'], Auth::user()->persona_id);
        } catch (Throwable $e) {
            return $this->errorEnvio($request, $e);
        }

        // El mensaje ya está guardado: si falla el aviso en tiempo real, se registra pero no se da por fallido
        // (los demás lo verán al recargar)
        try {
            $this->mensajeService->avisar($mensaje);
        } catch (Throwable $e) {
            report($e);
        }

        if ($request->expectsJson()) {
            return response()->json($this->mensajeService->formato($mensaje));
        }

        return redirect()->route('ticket.indice', [$curso, $ticket]);
    }

    ///////////////////Auxiliares////////////////////////

    // Error al enviar: JSON (chat en tiempo real) o vuelta al formulario conservando el texto
    private function errorEnvio(Request $request, Throwable $e)
    {
        report($e);
        $mensaje = 'No se ha podido enviar el mensaje.';

        return $request->expectsJson()
            ? response()->json(['mensaje' => $mensaje], 500)
            : back()->withInput()->withErrors(['contenido' => $mensaje]);
    }

    // Error al cargar una página: 500 (redirigir atrás podría provocar un bucle)
    private function errorVista(Throwable $e, string $mensaje): never
    {
        report($e);

        abort(500, $mensaje);
    }
}