-- Incidencias en la devolución del material (MySQL)
-- Ejecutar con la base seleccionada:
USE cursos_bonificados;

-- Material dañado, incompleto o perdido en un pedido de curso
CREATE TABLE incidencia (
    id INT NOT NULL AUTO_INCREMENT,
    peticiones_logistica_id INT NOT NULL,
    peticion_producto_id INT NOT NULL,
    movimiento_almacen_id INT NULL,            -- devolución en la que se registró (null si solo se declararon pérdidas)
    articulo_id INT NOT NULL,
    articulo_serie_id INT NULL,                -- unidad concreta si el artículo lleva nº de serie
    cantidad INT NOT NULL DEFAULT 1,
    tipo ENUM('DANADO','INCOMPLETO','PERDIDO') NOT NULL,
    baja TINYINT(1) NOT NULL DEFAULT 0,        -- 1 = el material sale del inventario (siempre en PERDIDO)
    descripcion VARCHAR(300) NULL,
    importe_cargo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    empresa_id INT NULL,                       -- empresa a la que se cobra el cargo
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    persona_id INT NOT NULL,                   -- quién la registró
    resuelta_at DATETIME NULL,                 -- null = unidad en reparación pendiente
    resuelta_por INT NULL,
    PRIMARY KEY (id),
    indice fk_incid_peticion_idx (peticiones_logistica_id),
    indice fk_incid_producto_idx (peticion_producto_id),
    indice fk_incid_mov_idx (movimiento_almacen_id),
    indice fk_incid_articulo_idx (articulo_id),
    indice fk_incid_serie_idx (articulo_serie_id),
    indice fk_incid_empresa_idx (empresa_id),
    indice fk_incid_persona_idx (persona_id),
    indice fk_incid_resuelta_idx (resuelta_por),
    CONSTRAINT fk_incid_peticion FOREIGN KEY (peticiones_logistica_id) REFERENCES peticiones_logistica (id),
    CONSTRAINT fk_incid_producto FOREIGN KEY (peticion_producto_id) REFERENCES peticion_producto (id),
    CONSTRAINT fk_incid_mov FOREIGN KEY (movimiento_almacen_id) REFERENCES movimiento_almacen (id),
    CONSTRAINT fk_incid_articulo FOREIGN KEY (articulo_id) REFERENCES articulo (id),
    CONSTRAINT fk_incid_serie FOREIGN KEY (articulo_serie_id) REFERENCES articulo_serie (id),
    CONSTRAINT fk_incid_empresa FOREIGN KEY (empresa_id) REFERENCES empresa (id),
    CONSTRAINT fk_incid_persona FOREIGN KEY (persona_id) REFERENCES persona (id),
    CONSTRAINT fk_incid_resuelta FOREIGN KEY (resuelta_por) REFERENCES persona (id)
);

-- Unidades que no han vuelto (perdidas): ya no cuentan como "fuera"
ALTER TABLE peticion_producto
    ADD COLUMN cantidad_perdida INT NOT NULL DEFAULT 0 AFTER cantidad_devuelta;

-- Línea de factura que cobra el cargo de una incidencia
ALTER TABLE factura_linea
    ADD COLUMN incidencia_id INT NULL AFTER peticiones_logistica_id,
    ADD indice fk_flin_incidencia_idx (incidencia_id),
    ADD CONSTRAINT fk_flin_incidencia FOREIGN KEY (incidencia_id) REFERENCES incidencia (id);

-- Deshacer:
-- ALTER TABLE factura_linea DROP FOREIGN KEY fk_flin_incidencia, DROP indice fk_flin_incidencia_idx, DROP COLUMN incidencia_id;
-- ALTER TABLE peticion_producto DROP COLUMN cantidad_perdida;
-- DROP TABLE incidencia;
