<?php
namespace App\Models\Enums;

// Estado del curso: cerrado y cancelado se guardan; el resto sale de las fechas
enum EstadoCurso: string
{
    case Planificado = 'PLANIFICADO';
    case EnMarcha    = 'EN_MARCHA';
    case Terminado   = 'TERMINADO';
    case Cerrado     = 'CERRADO';
    case Cancelado   = 'CANCELADO';

    public function texto(): string
    {
        return match ($this) {
            self::Planificado => 'Planificado',
            self::EnMarcha    => 'En marcha',
            self::Terminado   => 'Pendiente de cierre',
            self::Cerrado     => 'Cerrado',
            self::Cancelado   => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planificado => 'azul',
            self::EnMarcha    => 'verde',
            self::Terminado   => 'ambar',
            self::Cerrado     => 'gris',
            self::Cancelado   => 'rojo',
        };
    }

    public static function opciones(): array
    {
        $opciones = [];

        foreach (self::cases() as $caso) {
            $opciones[$caso->value] = $caso->texto();
        }

        return $opciones;
    }
}
