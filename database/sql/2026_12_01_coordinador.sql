-- Coordinador: comunicaciones FUNDAE dentro del curso, asistencia, cierre del grupo,
-- diplomas, cuestionarios de calidad y expediente (MySQL).
-- Se puede ejecutar varias veces: lo que ya existe se salta.
USE cursos_bonificados;

DROP PROCEDURE IF EXISTS coord_columna;
DELIMITER //
CREATE PROCEDURE coord_columna(IN tabla VARCHAR(64), IN columna VARCHAR(64), IN definicion VARCHAR(500))
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabla AND COLUMN_NAME = columna) THEN
        SET @sql = CONCAT('ALTER TABLE `', tabla, '` ADD COLUMN `', columna, '` ', definicion);
        PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
    END IF;
END //
DELIMITER ;

-- ===== Comunicaciones FUNDAE: pendientes (sin fecha de envío), qué cambió y justificante =====
ALTER TABLE comunicacion_fundae MODIFY fecha_envio DATE NULL;
CALL coord_columna('comunicacion_fundae', 'detalle', 'VARCHAR(500) NULL');            -- qué hay que comunicar (cambios, motivo...)
CALL coord_columna('comunicacion_fundae', 'justificante', 'VARCHAR(255) NULL');      -- PDF descargado de la aplicación de FUNDAE
CALL coord_columna('comunicacion_fundae', 'persona_id', 'INT NULL');                 -- quién la marcó como enviada

-- ===== Curso: cierre y cancelación (el resto del estado sale de las fechas) =====
CALL coord_columna('curso', 'cerrado_at', 'DATETIME NULL');
CALL coord_columna('curso', 'cancelado_at', 'DATETIME NULL');
CALL coord_columna('curso', 'motivo_cancelacion', 'VARCHAR(200) NULL');

-- ===== Alumno en el curso: datos FUNDAE, resultado, diploma y cuestionario =====
CALL coord_columna('curso_alumno', 'grupo_cotizacion', 'TINYINT NULL');              -- 1 a 11
CALL coord_columna('curso_alumno', 'porcentaje_teleformacion', 'DECIMAL(5,2) NULL'); -- actividades/conexión en la plataforma
CALL coord_columna('curso_alumno', 'finalizado', "ENUM('SI','NO') NULL");            -- se fija al cerrar el grupo (75 % o más)
CALL coord_columna('curso_alumno', 'apto', "ENUM('SI','NO') NULL");                  -- evaluación superada: diploma; si no, certificado de asistencia
CALL coord_columna('curso_alumno', 'diploma_entregado', 'DATE NULL');
CALL coord_columna('curso_alumno', 'cuestionario_entregado', 'DATE NULL');
CALL coord_columna('curso_alumno', 'cuestionario_recibido', 'DATE NULL');

-- ===== Hoja de firmas firmada de cada sesión =====
CALL coord_columna('curso_calendario', 'firmas_documento', 'VARCHAR(255) NULL');

-- ===== Asistencia de cada alumno a cada sesión =====
CREATE TABLE IF NOT EXISTS curso_asistencia (
    id INT NOT NULL AUTO_INCREMENT,
    curso_calendario_id INT NOT NULL,
    curso_alumno_id INT NOT NULL,
    asiste TINYINT(1) NOT NULL DEFAULT 1,
    horas DECIMAL(5,2) NULL,                       -- si llegó tarde o se fue antes; vacío = toda la sesión
    observaciones VARCHAR(200) NULL,
    PRIMARY KEY (id),
    UNIQUE indice uq_asistencia_sesion_alumno (curso_calendario_id, curso_alumno_id),
    indice fk_asistencia_alumno_idx (curso_alumno_id),
    CONSTRAINT fk_asistencia_sesion FOREIGN KEY (curso_calendario_id) REFERENCES curso_calendario (id) ON DELETE CASCADE,
    CONSTRAINT fk_asistencia_alumno FOREIGN KEY (curso_alumno_id) REFERENCES curso_alumno (id) ON DELETE CASCADE
);

-- ===== Documentos del expediente del grupo (se guardan 4 años) =====
CREATE TABLE IF NOT EXISTS curso_documento (
    id INT NOT NULL AUTO_INCREMENT,
    curso_id INT NOT NULL,
    tipo ENUM('CV_DOCENTE','CUESTIONARIOS','FIRMAS','EVALUACION','OTRO') NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    persona_id INT NULL,                           -- en CV_DOCENTE, el docente
    subido_por INT NOT NULL,
    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    indice fk_documento_curso_idx (curso_id),
    CONSTRAINT fk_documento_curso FOREIGN KEY (curso_id) REFERENCES curso (id)
);

DROP PROCEDURE IF EXISTS coord_columna;

-- Comprobación: debe salir 3, 3, 7, 1 y 2
SELECT
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comunicacion_fundae' AND COLUMN_NAME IN ('detalle','justificante','persona_id')) AS fundae,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curso' AND COLUMN_NAME IN ('cerrado_at','cancelado_at','motivo_cancelacion')) AS curso,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curso_alumno'
        AND COLUMN_NAME IN ('grupo_cotizacion','porcentaje_teleformacion','finalizado','apto','diploma_entregado','cuestionario_entregado','cuestionario_recibido')) AS alumno,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curso_calendario' AND COLUMN_NAME = 'firmas_documento') AS calendario,
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('curso_asistencia','curso_documento')) AS tablas;

-- Deshacer:
-- DROP TABLE curso_documento; DROP TABLE curso_asistencia;
-- ALTER TABLE curso_calendario DROP COLUMN firmas_documento;
-- ALTER TABLE curso_alumno DROP COLUMN grupo_cotizacion, DROP COLUMN porcentaje_teleformacion, DROP COLUMN finalizado,
--     DROP COLUMN apto, DROP COLUMN diploma_entregado, DROP COLUMN cuestionario_entregado, DROP COLUMN cuestionario_recibido;
-- ALTER TABLE curso DROP COLUMN cerrado_at, DROP COLUMN cancelado_at, DROP COLUMN motivo_cancelacion;
-- ALTER TABLE comunicacion_fundae DROP COLUMN detalle, DROP COLUMN justificante, DROP COLUMN persona_id;
-- (fecha_envio vuelve a NOT NULL solo si no quedan pendientes)
