<?php

namespace App\Models\Enums;

// Estados de peticiones_logistica
enum EstadoPresupuesto: string
{
    case Pendiente  = 'PENDIENTE';
    case Aceptado  = 'ACEPTADO';
    case Pagado    = 'PAGADO';
    case Cancelado = 'CANCELADO';
}
