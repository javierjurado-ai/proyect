-- Parte comercial: presupuestos completos, CRM, encomienda y objetivos (MySQL)
-- Se puede ejecutar varias veces: lo que ya existe se salta.
USE cursos_bonificados;

DROP PROCEDURE IF EXISTS com_columna;
DROP PROCEDURE IF EXISTS com_fk;
DELIMITER //
CREATE PROCEDURE com_columna(IN tabla VARCHAR(64), IN columna VARCHAR(64), IN definicion VARCHAR(500))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabla AND COLUMN_NAME = columna) THEN
        SET @sql = CONCAT('ALTER TABLE `', tabla, '` ADD COLUMN `', columna, '` ', definicion);
        PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
    END IF;
END //
CREATE PROCEDURE com_fk(IN tabla VARCHAR(64), IN nombre VARCHAR(64), IN columna VARCHAR(64), IN referencia VARCHAR(64))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabla AND CONSTRAINT_NAME = nombre) THEN
        SET @sql = CONCAT('ALTER TABLE `', tabla, '` ADD CONSTRAINT `', nombre, '` FOREIGN KEY (`', columna, '`) REFERENCES `', referencia, '` (id)');
        PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
    END IF;
END //
DELIMITER ;

-- ===== Presupuesto: cliente, condiciones y desglose de costes =====
CALL com_columna('presupuesto', 'empresa_id', 'INT NULL AFTER id');
CALL com_columna('presupuesto', 'contacto_id', 'INT NULL AFTER empresa_id');
CALL com_columna('presupuesto', 'modalidad', "ENUM('PRESENCIAL','TELEFORMACION','MIXTA') NULL AFTER formacion_id");
CALL com_columna('presupuesto', 'nivel', "ENUM('BASICO','SUPERIOR') NULL AFTER modalidad");
CALL com_columna('presupuesto', 'horas_teleformacion', 'DOUBLE NULL AFTER horas_totales');
CALL com_columna('presupuesto', 'fecha_inicio_prevista', 'DATE NULL AFTER fecha_bonificado');
CALL com_columna('presupuesto', 'fecha_fin_prevista', 'DATE NULL AFTER fecha_inicio_prevista');
CALL com_columna('presupuesto', 'validez_hasta', 'DATE NULL AFTER fecha_fin_prevista');
CALL com_columna('presupuesto', 'coste_directos', 'DECIMAL(10,2) NULL AFTER importe_bonificado');
CALL com_columna('presupuesto', 'coste_indirectos', 'DECIMAL(10,2) NULL AFTER coste_directos');
CALL com_columna('presupuesto', 'coste_organizacion', 'DECIMAL(10,2) NULL AFTER coste_indirectos');
CALL com_columna('presupuesto', 'fecha_envio', 'DATE NULL AFTER estado_presupuesto');
CALL com_columna('presupuesto', 'fecha_respuesta', 'DATE NULL AFTER fecha_envio');
CALL com_columna('presupuesto', 'motivo_rechazo', 'VARCHAR(200) NULL AFTER fecha_respuesta');
CALL com_columna('presupuesto', 'observaciones', 'VARCHAR(500) NULL AFTER motivo_rechazo');
CALL com_fk('presupuesto', 'fk_presupuesto_empresa', 'empresa_id', 'empresa');

-- ===== Empresa: datos comerciales y contrato de encomienda =====
CALL com_columna('empresa', 'sector', 'VARCHAR(80) NULL AFTER total_trabajadores');
CALL com_columna('empresa', 'estado_comercial', "ENUM('POTENCIAL','CLIENTE','PERDIDO') NOT NULL DEFAULT 'CLIENTE' AFTER sector");
CALL com_columna('empresa', 'comercial_id', 'INT NULL AFTER estado_comercial');
CALL com_columna('empresa', 'encomienda_fecha', 'DATE NULL AFTER comercial_id');
CALL com_columna('empresa', 'encomienda_documento', 'VARCHAR(255) NULL AFTER encomienda_fecha');
CALL com_columna('empresa', 'encomienda_baja', 'DATE NULL AFTER encomienda_documento');
CALL com_fk('empresa', 'fk_empresa_comercial', 'comercial_id', 'persona');

-- ===== Contactos de la empresa =====
CREATE TABLE IF NOT EXISTS empresa_contacto (
    id INT NOT NULL AUTO_INCREMENT,
    empresa_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    cargo VARCHAR(80) NULL,
    email VARCHAR(100) NULL,
    telefono VARCHAR(20) NULL,
    principal TINYINT(1) NOT NULL DEFAULT 0,
    observaciones VARCHAR(255) NULL,
    PRIMARY KEY (id),
    INDEX fk_contacto_empresa_idx (empresa_id),
    CONSTRAINT fk_contacto_empresa FOREIGN KEY (empresa_id) REFERENCES empresa (id)
);
CALL com_fk('presupuesto', 'fk_presupuesto_contacto', 'contacto_id', 'empresa_contacto');

-- ===== Seguimiento comercial (llamadas, visitas...) y próximas acciones =====
CREATE TABLE IF NOT EXISTS accion_comercial (
    id INT NOT NULL AUTO_INCREMENT,
    empresa_id INT NOT NULL,
    persona_id INT NOT NULL,
    contacto_id INT NULL,
    tipo ENUM('LLAMADA','VISITA','EMAIL','REUNION','OTRO') NOT NULL,
    fecha DATETIME NOT NULL,
    resumen VARCHAR(500) NOT NULL,
    proxima_fecha DATE NULL,
    proxima_accion VARCHAR(200) NULL,
    proxima_hecha_at DATETIME NULL,
    PRIMARY KEY (id),
    INDEX idx_accion_proxima (proxima_fecha),
    CONSTRAINT fk_accion_empresa FOREIGN KEY (empresa_id) REFERENCES empresa (id),
    CONSTRAINT fk_accion_persona FOREIGN KEY (persona_id) REFERENCES persona (id),
    CONSTRAINT fk_accion_contacto FOREIGN KEY (contacto_id) REFERENCES empresa_contacto (id)
);

-- ===== Objetivo anual de venta por comercial =====
CREATE TABLE IF NOT EXISTS objetivo_comercial (
    id INT NOT NULL AUTO_INCREMENT,
    persona_id INT NOT NULL,
    anio SMALLINT NOT NULL,
    importe DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE INDEX uq_objetivo_persona_anio (persona_id, anio),
    CONSTRAINT fk_objetivo_persona FOREIGN KEY (persona_id) REFERENCES persona (id)
);

-- ===== RLT por curso y empresa: si la empresa no tiene representación, el resto no aplica =====
ALTER TABLE empresa_rlt
    MODIFY valor_informe ENUM('F','D') NULL,
    MODIFY fecha_dis DATE NULL,
    MODIFY resuelto_15 ENUM('SI','NO') NULL;

-- ===== Empresas de cada curso: las de sus alumnos que faltaran =====
INSERT INTO grupo_empresa (empresa_id, curso_id)
SELECT DISTINCT ca.empresa_id, ca.curso_id
FROM curso_alumno ca
WHERE ca.empresa_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM grupo_empresa ge WHERE ge.curso_id = ca.curso_id AND ge.empresa_id = ca.empresa_id);

DROP PROCEDURE IF EXISTS com_columna;
DROP PROCEDURE IF EXISTS com_fk;

-- Comprobación: debe salir 15, 6 y 3
SELECT
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'presupuesto'
        AND COLUMN_NAME IN ('empresa_id','contacto_id','modalidad','nivel','horas_teleformacion','fecha_inicio_prevista','fecha_fin_prevista',
            'validez_hasta','coste_directos','coste_indirectos','coste_organizacion','fecha_envio','fecha_respuesta','motivo_rechazo','observaciones')) AS columnas_presupuesto,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'empresa'
        AND COLUMN_NAME IN ('sector','estado_comercial','comercial_id','encomienda_fecha','encomienda_documento','encomienda_baja')) AS columnas_empresa,
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME IN ('empresa_contacto','accion_comercial','objetivo_comercial')) AS tablas_nuevas;
