<?php

namespace App\Notifications;

use App\Models\Empresa;
use Illuminate\Notifications\Notification;

/**
 * Aviso al administrador: un comercial ha dado de alta una empresa con el formulario rápido
 * (solo nombre, dirección y CP) y falta completar el resto de datos (CIF, plantilla, CCC…).
 * Se guarda en la tabla notifications y se marca como leída cuando el administrador guarda la empresa.
 */
class EmpresaPendienteDeCompletar extends Notification
{
    public function __construct(
        private Empresa $empresa,
        private ?string $creadaPor = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'empresa_id' => $this->empresa->id,
            'titulo'     => 'Empresa por completar: ' . $this->empresa->nombre,
            'detalle'    => 'Creada desde el formulario rápido' . ($this->creadaPor ? ' por ' . $this->creadaPor : ''),
            'url'        => route('empresa.editar', $this->empresa->id),
        ];
    }
}
