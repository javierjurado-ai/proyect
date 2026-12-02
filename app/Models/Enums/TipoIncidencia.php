<?php

namespace App\Models\Enums;

enum TipoIncidencia: string
{
    case Danado     = 'DANADO';
    case Incompleto = 'INCOMPLETO';
    case Perdido    = 'PERDIDO';

    public function texto(): string
    {
        return match ($this) {
            self::Danado     => 'Dañado',
            self::Incompleto => 'Incompleto',
            self::Perdido    => 'Perdido / no devuelto',
        };
    }

    public static function opciones(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->texto()])->all();
    }
}
