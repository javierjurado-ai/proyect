-- Mantenimiento de equipos con nº de serie (MySQL)
USE cursos_bonificados;

-- Partes de mantenimiento: mientras hay uno abierto (fecha_fin NULL) la unidad está EN_REPARACION
CREATE TABLE mantenimiento (
    id INT NOT NULL AUTO_INCREMENT,
    articulo_serie_id INT NOT NULL,
    tipo ENUM('REVISION','REPARACION','REINSTALACION','LIMPIEZA','OTRO') NOT NULL,
    descripcion VARCHAR(300) NULL,
    fecha_inicio DATE NOT NULL,
    fecha_prevista DATE NULL,                 -- cuándo se espera que vuelva a estar disponible
    fecha_fin DATE NULL,                      -- NULL = en curso
    resultado VARCHAR(300) NULL,
    coste DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    proveedor_id INT NULL,                    -- taller o servicio técnico externo (empresa)
    incidencia_id INT NULL,                   -- incidencia de devolución que lo originó
    persona_id INT NOT NULL,                  -- quién lo abrió
    cerrado_por INT NULL,
    PRIMARY KEY (id),
    indice fk_mant_serie_idx (articulo_serie_id),
    indice fk_mant_proveedor_idx (proveedor_id),
    indice fk_mant_incidencia_idx (incidencia_id),
    indice fk_mant_persona_idx (persona_id),
    indice fk_mant_cerrado_idx (cerrado_por),
    CONSTRAINT fk_mant_serie FOREIGN KEY (articulo_serie_id) REFERENCES articulo_serie (id),
    CONSTRAINT fk_mant_proveedor FOREIGN KEY (proveedor_id) REFERENCES empresa (id),
    CONSTRAINT fk_mant_incidencia FOREIGN KEY (incidencia_id) REFERENCES incidencia (id),
    CONSTRAINT fk_mant_persona FOREIGN KEY (persona_id) REFERENCES persona (id),
    CONSTRAINT fk_mant_cerrado FOREIGN KEY (cerrado_por) REFERENCES persona (id)
);

-- Cada cuántos días hay que revisar las unidades de un artículo (NULL = sin revisión periódica)
ALTER TABLE articulo
    ADD COLUMN revision_dias SMALLINT NULL AFTER stock_minimo;

-- Deshacer:
-- ALTER TABLE articulo DROP COLUMN revision_dias;
-- DROP TABLE mantenimiento;
