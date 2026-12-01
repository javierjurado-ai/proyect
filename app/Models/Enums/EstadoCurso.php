<?php

namespace App\Models\Enums;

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