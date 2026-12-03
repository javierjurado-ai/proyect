<?php

namespace App\Models\Enums;

// Estado del curso. Los valores son los del ENUM de la columna curso.estado_curso.
// "Cerrado" no es un estado: se consulta con Curso::estaCerrado() (cerrado_at).
enum EstadoCurso: string
{
    case NoIniciado = 'NO_INICIADO';
    case EnProceso  = 'EN_PROCESO';
    case Finalizado = 'FINALIZADO';
    case Cancelado  = 'CANCELADO';

    public function texto(): string
    {
        return match ($this) {
            self::NoIniciado => 'NO INICIADO',
            self::EnProceso  => 'EN PROCESO',
            self::Finalizado => 'FINALIZADO',
            self::Cancelado  => 'CANCELADO',
        };
    }

    // Colores de <x-interfaz.panel.etiqueta>
    public function color(): string
    {
        return match ($this) {
            self::NoIniciado => 'azul',
            self::EnProceso  => 'verde',
            self::Finalizado => 'ambar',
            self::Cancelado  => 'rojo',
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
