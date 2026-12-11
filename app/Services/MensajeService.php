<?php

namespace App\Services;

use App\Events\EnviarMensaje;
use App\Models\Curso;
use App\Models\PeticionTicket;
use Illuminate\Database\Eloquent\Model;

/**
 * Chat de los tickets de logística de un curso: conversaciones, mensajes y aviso en tiempo real.
 */
class MensajeService
{
    /* ------------------------------------------------------------------ */
    /*  Conversaciones                                                     */
    /* ------------------------------------------------------------------ */

    // Datos de la vista ticket.indice: tickets del curso y, si hay uno abierto, sus mensajes
    public function datosTicket(Curso $curso, ?PeticionTicket $ticket, int $personaId): array
    {
        $conversaciones = PeticionTicket::with('ultimoMensaje')
            ->whereHas('peticionLogistica', fn ($q) => $q->where('curso_id', $curso->id))
            ->get();

        $mensajes = $ticket
            ? $ticket->mensajes()->with('persona')->orderBy('fecha_creada')->orderBy('hora_creada')->orderBy('id')->get()
            : collect();

        return [
            'curso'              => $curso,
            'conversaciones'     => $conversaciones,
            'conversacionActiva' => $ticket,
            'mensajes'           => $mensajes,
            'personaId'          => $personaId,
        ];
    }

    // ¿El ticket es de una petición de logística de este curso?
    public function ticketDelCurso(Curso $curso, PeticionTicket $ticket): bool
    {
        return $ticket->peticionLogistica()->where('curso_id', $curso->id)->exists();
    }

    /* ------------------------------------------------------------------ */
    /*  Mensajes                                                           */
    /* ------------------------------------------------------------------ */

    // Guarda el mensaje con la fecha y hora de ahora (con su autor cargado)
    public function guardar(PeticionTicket $ticket, string $contenido, int $personaId): Model
    {
        $ahora = now();

        $mensaje = $ticket->mensajes()->create([
            'mensaje'      => $contenido,
            'fecha_creada' => $ahora->toDateString(),
            'hora_creada'  => $ahora->format('H:i:s'),
            'persona_id'   => $personaId,
        ]);

        return $mensaje->load('persona');
    }

    // Lo envía a los demás que tienen este ticket abierto, pero no a quien lo escribe
    public function avisar(Model $mensaje): void
    {
        broadcast(new EnviarMensaje($mensaje))->toOthers();
    }

    // El mensaje con el mismo formato que reciben los demás por el canal
    public function formato(Model $mensaje): array
    {
        return (new EnviarMensaje($mensaje))->broadcastWith();
    }
}