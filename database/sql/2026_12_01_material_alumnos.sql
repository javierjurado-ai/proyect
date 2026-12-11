-- Material que se queda el alumno: entrega y recibí firmado (MySQL)
USE cursos_bonificados;

-- Qué alumno ha recibido el material de su curso (el material sale de lo servido no retornable)
CREATE TABLE entrega_material (
    id INT NOT NULL AUTO_INCREMENT,
    curso_id INT NOT NULL,
    persona_id INT NOT NULL,                  -- alumno
    fecha_entrega DATE NOT NULL,
    observaciones VARCHAR(200) NULL,
    registrado_por INT NOT NULL,
    PRIMARY KEY (id),
    UNIQUE indice uq_entrega_curso_alumno (curso_id, persona_id),
    indice fk_entrega_persona_idx (persona_id),
    indice fk_entrega_registrado_idx (registrado_por),
    CONSTRAINT fk_entrega_curso FOREIGN KEY (curso_id) REFERENCES curso (id),
    CONSTRAINT fk_entrega_persona FOREIGN KEY (persona_id) REFERENCES persona (id),
    CONSTRAINT fk_entrega_registrado FOREIGN KEY (registrado_por) REFERENCES persona (id)
);

-- Hojas de recibí firmadas por los alumnos (escaneadas). Puede haber varias por curso.
CREATE TABLE recibi_material (
    id INT NOT NULL AUTO_INCREMENT,
    curso_id INT NOT NULL,
    documento VARCHAR(255) NOT NULL,
    fecha_firma DATE NOT NULL,
    observaciones VARCHAR(200) NULL,
    subido_por INT NOT NULL,
    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    indice fk_recibi_curso_idx (curso_id),
    indice fk_recibi_subido_idx (subido_por),
    CONSTRAINT fk_recibi_curso FOREIGN KEY (curso_id) REFERENCES curso (id),
    CONSTRAINT fk_recibi_subido FOREIGN KEY (subido_por) REFERENCES persona (id)
);

-- Deshacer:
-- DROP TABLE recibi_material;
-- DROP TABLE entrega_material;
