<?php

namespace App\Models\Enums;

// Área funcional del participante en su empresa (dato de FUNDAE; confirmar con el XSD del ejercicio)
enum AreaFuncional: string
{
    case Direccion      = 'DIRECCION';
    case Administracion = 'ADMINISTRACION';
    case Comercial      = 'COMERCIAL';
    case Mantenimiento  = 'MANTENIMIENTO';
    case Produccion     = 'PRODUCCION';

    public function texto(): string
    {
        return match ($this) {
            self::Direccion      => 'Dirección',
            self::Administracion => 'Administración',
            self::Comercial      => 'Comercial',
            self::Mantenimiento  => 'Mantenimiento',
            self::Produccion     => 'Producción',
        };
    }

    // [valor => texto] para los desplegables
    public static function opciones(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->texto()])->all();
    }
}
