<?php

namespace App\Models\Enums;

// Estados de presupuesto
enum EstadoPresupuesto: string
{
    case Pendiente = 'PENDIENTE';
    case Aceptado  = 'ACEPTADO';
    case Pagado    = 'PAGADO';
    case Cancelado = 'CANCELADO';

    // Texto para mostrar en la vista
    public function texto(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Aceptado  => 'Aceptado',
            self::Pagado    => 'Pagado',
            self::Cancelado => 'Cancelado',
        };
    }

    // Clases de Tailwind para el chip de estado
    public function chip(): string
    {
        return match ($this) {
            self::Pendiente => 'bg-amber-100 text-amber-800',
            self::Aceptado  => 'bg-blue-100 text-blue-800',
            self::Pagado    => 'bg-emerald-100 text-emerald-800',
            self::Cancelado => 'bg-stone-200 text-stone-600',
        };
    }

    public function puedeAceptarse(): bool
    {
        return $this === self::Pendiente;
    }

    public function puedePagarse(): bool
    {
        return $this === self::Aceptado;
    }

    public function puedeCancelarse(): bool
    {
        return in_array($this, [self::Pendiente, self::Aceptado], true);
    }
}