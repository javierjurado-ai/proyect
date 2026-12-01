<?php

namespace App\Models\Enums;

enum TipoMantenimiento: string
{
    case Revision      = 'REVISION';
    case Reparacion    = 'REPARACION';
    case Reinstalacion = 'REINSTALACION';
    case Limpieza      = 'LIMPIEZA';
    case Otro          = 'OTRO';

    public function texto(): string
    {
        return match ($this) {
            self::Revision      => 'Revisión',
            self::Reparacion    => 'Reparación',
            self::Reinstalacion => 'Reinstalar / formatear',
            self::Limpieza      => 'Limpieza / desinfección',
            self::Otro          => 'Otro',
        };
    }

    public static function opciones(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->texto()])->all();
    }
}
