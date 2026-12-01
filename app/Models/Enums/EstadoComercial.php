<?php

namespace App\Models\Enums;

enum EstadoComercial: string
{
    case Potencial = 'POTENCIAL';
    case Cliente   = 'CLIENTE';
    case Perdido   = 'PERDIDO';

    public function texto(): string
    {
        return match ($this) {
            self::Potencial => 'Posible cliente',
            self::Cliente   => 'Cliente',
            self::Perdido   => 'Perdido',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Potencial => 'ambar',
            self::Cliente   => 'verde',
            self::Perdido   => 'gris',
        };
    }
}
