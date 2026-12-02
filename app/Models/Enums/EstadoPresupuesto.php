<?php

namespace App\Models\Enums;

// Estados de presupuesto. "Caducado" no es un estado: es un pendiente o enviado con la validez vencida.
enum EstadoPresupuesto: string
{
    case Pendiente = 'PENDIENTE';   // en preparación, sin enviar
    case Enviado   = 'ENVIADO';     // enviado al cliente, esperando respuesta
    case Aceptado  = 'ACEPTADO';
    case Rechazado = 'RECHAZADO';
    case Cancelado = 'CANCELADO';
    case Pagado    = 'PAGADO';      // antiguo: el cobro ahora se lleva en Facturas

    public function texto(): string
    {
        return match ($this) {
            self::Pendiente => 'Sin enviar',
            self::Enviado   => 'Enviado',
            self::Aceptado  => 'Aceptado',
            self::Rechazado => 'Rechazado',
            self::Cancelado => 'Cancelado',
            self::Pagado    => 'Pagado',
        };
    }

    // Clases de Tailwind para el chip de estado
    public function chip(): string
    {
        return match ($this) {
            self::Pendiente => 'bg-stone-200 text-stone-700',
            self::Enviado   => 'bg-amber-100 text-amber-800',
            self::Aceptado  => 'bg-blue-100 text-blue-800',
            self::Rechazado => 'bg-red-100 text-red-800',
            self::Pagado    => 'bg-emerald-100 text-emerald-800',
            self::Cancelado => 'bg-stone-200 text-stone-600',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pendiente, self::Cancelado => 'gris',
            self::Enviado   => 'ambar',
            self::Aceptado  => 'azul',
            self::Rechazado => 'rojo',
            self::Pagado    => 'verde',
        };
    }

    // Sigue vivo: se puede aceptar o rechazar
    public function abierto(): bool
    {
        return in_array($this, [self::Pendiente, self::Enviado], true);
    }

    public function puedeEnviarse(): bool
    {
        return $this === self::Pendiente;
    }

    public function puedeAceptarse(): bool
    {
        return $this->abierto();
    }

    public function puedeRechazarse(): bool
    {
        return $this->abierto();
    }

    public function puedePagarse(): bool
    {
        return $this === self::Aceptado;
    }

    public function puedeCancelarse(): bool
    {
        return in_array($this, [self::Pendiente, self::Enviado, self::Aceptado], true);
    }

    // Se puede editar mientras no tenga respuesta
    public function editable(): bool
    {
        return $this->abierto();
    }
}
