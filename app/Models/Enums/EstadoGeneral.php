<?php

namespace App\Models\Enums;

enum EstadoGeneral: string
{
    case Cancelado  = 'CANCELADO';
    case Cerrado    = 'CERRADO';
    case Pendiente  = 'PENDIENTE';
    case EnCurso    = 'EN CURSO';
    case Finalizado = 'FINALIZADO';

    public function texto(): string
    {
        return match ($this) {
            self::Cancelado  => 'Cancelado',
            self::Cerrado    => 'Cerrado',
            self::Pendiente  => 'Pendiente de inicio',
            self::EnCurso    => 'En curso',
            self::Finalizado => 'Finalizado',
        };
    }

    // Ajusta estos valores a los que acepte <x-interfaz.panel.etiqueta>
    public function color(): string
    {
        return match ($this) {
            self::Cancelado  => 'red',
            self::Cerrado    => 'gray',
            self::Pendiente  => 'amber',
            self::EnCurso    => 'green',
            self::Finalizado => 'blue',
        };
    }
}