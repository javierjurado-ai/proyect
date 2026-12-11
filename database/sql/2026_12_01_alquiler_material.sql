-- Alquiler del material a las empresas cliente del curso (MySQL)

-- Tarifa de alquiler del artículo
ALTER TABLE articulo
    ADD COLUMN precio_alquiler DECIMAL(10,2) NULL AFTER precio_venta,
    ADD COLUMN alquiler_por ENUM('CURSO','DIA') NOT NULL DEFAULT 'CURSO' AFTER precio_alquiler;

-- Lo que se cobra por cada línea del pedido (se fija al servir)
ALTER TABLE peticion_producto
    ADD COLUMN precio_alquiler DECIMAL(10,2) NULL AFTER cantidad_devuelta,
    ADD COLUMN alquiler_por ENUM('CURSO','DIA') NULL AFTER precio_alquiler,
    ADD COLUMN dias_alquiler SMALLINT NULL AFTER alquiler_por,
    ADD COLUMN importe_alquiler DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER dias_alquiler;

-- Pedido cuyo alquiler cobra cada línea de factura
ALTER TABLE factura_linea
    ADD COLUMN peticiones_logistica_id INT NULL AFTER articulo_id,
    ADD indice fk_flin_peticion_idx (peticiones_logistica_id),
    ADD CONSTRAINT fk_flin_peticion FOREIGN KEY (peticiones_logistica_id)
        REFERENCES peticiones_logistica (id);

-- Deshacer:
-- ALTER TABLE factura_linea DROP FOREIGN KEY fk_flin_peticion, DROP indice fk_flin_peticion_idx, DROP COLUMN peticiones_logistica_id;
-- ALTER TABLE peticion_producto DROP COLUMN precio_alquiler, DROP COLUMN alquiler_por, DROP COLUMN dias_alquiler, DROP COLUMN importe_alquiler;
-- ALTER TABLE articulo DROP COLUMN precio_alquiler, DROP COLUMN alquiler_por;
