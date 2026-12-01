<?php

namespace App\Models\Enums;

<<<<<<< HEAD
// Estado del curso: cerrado y cancelado se guardan; el resto sale de las fechas
enum EstadoCurso: string
{
    case Planificado = 'PLANIFICADO';
    case EnMarcha    = 'EN_MARCHA';
    case Terminado   = 'TERMINADO';   // ya ha acabado, falta cerrar el grupo
    case Cerrado     = 'CERRADO';     // grupo cerrado: finalizados, costes y comunicación de fin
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

    // Color de x-interfaz.panel.etiqueta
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
}
=======
enum EstadoCurso: string
{
    case NO_INICIADO = 'NO_INICIADO';
    case EN_PROCESO  = 'EN_PROCESO';
    case FINALIZADO  = 'FINALIZADO';
    case CANCELADO   = 'CANCELADO';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NO_INICIADO => 'No iniciado',
            self::EN_PROCESO  => 'En proceso',
            self::FINALIZADO  => 'Finalizado',
            self::CANCELADO   => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NO_INICIADO => 'bg-stone-200 text-slate-700',
            self::EN_PROCESO  => 'bg-blue-100 text-blue-800',
            self::FINALIZADO  => 'bg-emerald-100 text-emerald-800',
            self::CANCELADO   => 'bg-red-100 text-red-800',
        };
    }

    /** Para los desplegables: ['NO_INICIADO' => 'No iniciado', ...] */
    public static function opciones(): array
    {
        $opciones = [];
        foreach (self::cases() as $caso) {
            $opciones[$caso->value] = $caso->etiqueta();
        }
        return $opciones;
    }
}
>>>>>>> parent of d717457 (Merge pull request #124 from javierjurado-ai/arreglando-cosas-varias)
