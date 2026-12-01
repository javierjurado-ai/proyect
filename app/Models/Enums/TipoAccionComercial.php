<?php

namespace App\Models\Enums;

enum TipoAccionComercial: string
{
    case Llamada = 'LLAMADA';
    case Visita  = 'VISITA';
    case Email   = 'EMAIL';
    case Reunion = 'REUNION';
    case Otro    = 'OTRO';

    public function texto(): string
    {
        return match ($this) {
            self::Llamada => 'Llamada',
            self::Visita  => 'Visita',
            self::Email   => 'Correo',
            self::Reunion => 'Reunión',
            self::Otro    => 'Otro',
        };
    }

    public static function opciones(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->texto()])->all();
    }
}
