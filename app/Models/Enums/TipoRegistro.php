<?php

namespace App\Models\Enums;

// movimiento_almacen.tipo
enum TipoRegistro: string
{
    case Modificacion   = 'MODIFICACION';
    case Alta     = 'ALTA';
    case Baja     = 'BAJA';
    case Confirmado = 'CONFIRAMDO';
    case Pedido = 'PEDIDO';
    case Devuelto = 'DEVUELTO';
    case SolicitarTranspaso = 'SOLICITAR_TRANSPASO';
    case Servido = 'SERVIDO';
    case Pendiente = 'PENDIENTE';
    case Asistencia = 'ASISTENCIA';
    case SubirExpediente = 'SUBIR_EXPEDIENTE';
    case Entregado = 'ENTREGADO';
}
