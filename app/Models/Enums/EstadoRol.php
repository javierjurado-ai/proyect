<?php

namespace App\Models\Enums;

/** Estado de un rol de la persona (rol_persona.estado). La baja no borra nada: es histórico. */
enum EstadoRol: string
{
    case Alta = 'ALTA';
    case Baja = 'BAJA';

    public function texto(): string
    {
        return match ($this) {
            self::Alta => 'De alta',
            self::Baja => 'De baja',
        };
    }
}
