<?php

namespace App\Models\Enums;

// Nivel de la formación para el módulo económico de FUNDAE
enum NivelFormacion: string
{
    case Basico   = 'BASICO';
    case Superior = 'SUPERIOR';

    public function texto(): string
    {
        return match ($this) {
            self::Basico   => 'Básico',
            self::Superior => 'Superior',
        };
    }
}
