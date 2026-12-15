<?php

namespace App\Models\Enums;

// movimiento_almacen.tipo
enum TipoRegistro: string
{
    case Modificacion   = 'MODIFICACION';
    case Alta     = 'ALTA';
}
