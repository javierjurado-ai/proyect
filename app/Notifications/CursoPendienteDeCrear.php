<?php

namespace App\Notifications;

use App\Models\Presupuesto;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;

/**
 * Aviso al coordinador: un presupuesto se ha aceptado (se ha subido el firmado) y hay que crear su curso.
 * Se marca como leída en cuanto se crea (o se edita) un curso con ese presupuesto.
 */
class CursoPendienteDeCrear extends Notification
{
    public function __construct(private Presupuesto $presupuesto) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $p = $this->presupuesto->loadMissing(['empresa:id,nombre', 'formacion:id,nombre']);

        return [
            'presupuesto_id' => $p->id,
            'titulo'         => 'Crear curso: ' . $p->formacion?->nombre,
            'detalle'        => 'Presupuesto ' . $p->numero . ' aceptado' . ($p->empresa ? ' · ' . $p->empresa->nombre : ''),
            'url'            => route('curso.crearFormulario', ['presupuesto' => $p->id]),
        ];
    }

    // El curso ya está creado: el aviso deja de estar pendiente para todos los coordinadores
    public static function marcarHecho(?int $presupuestoId): int
    {
        if (! $presupuestoId) {
            return 0;
        }

        return DatabaseNotification::query()
            ->where('type', self::class)
            ->whereNull('read_at')
            ->where('data->presupuesto_id', $presupuestoId)
            ->update(['read_at' => now()]);
    }
}
