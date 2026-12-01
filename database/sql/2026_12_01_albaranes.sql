-- Albaranes de entrega, devolución y traspaso (MySQL)
-- Cada movimiento de almacén SALIDA_CURSO / DEVOLUCION_CURSO / TRASPASO es un albarán.
-- Aquí se guarda la copia firmada que se sube escaneada o en foto.

ALTER TABLE movimiento_almacen
    ADD COLUMN documento_firmado VARCHAR(255) NULL AFTER observaciones,
    ADD COLUMN firmado_por VARCHAR(100) NULL AFTER documento_firmado,
    ADD COLUMN fecha_firma DATE NULL AFTER firmado_por;

-- Deshacer:
-- ALTER TABLE movimiento_almacen
--     DROP COLUMN documento_firmado, DROP COLUMN firmado_por, DROP COLUMN fecha_firma;
