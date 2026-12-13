-- RenuevaTI · Migración 003: lo que agrega la etapa Usuario.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP).
-- No borra ni cambia nada de lo que ya existe.

USE renuevati;

-- Correo nuevo que la persona pidió usar y todavía no confirma.
-- Mientras no abra el enlace que se envía a esa dirección, sigue valiendo el correo anterior.
ALTER TABLE usuario
  ADD COLUMN IF NOT EXISTS correo_pendiente VARCHAR(120) NULL
  COMMENT 'Correo nuevo aún sin confirmar' AFTER correo;

-- Cada vez que una persona cambia puntos por una recompensa
CREATE TABLE IF NOT EXISTS canje (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-K-XXXXXXXX: se muestra en el comercio',
  usuario_id INT UNSIGNED NOT NULL,
  recompensa_id INT UNSIGNED NOT NULL,
  recompensa_nombre VARCHAR(80) NOT NULL COMMENT 'Nombre de la recompensa al momento del canje',
  puntos INT UNSIGNED NOT NULL COMMENT 'Puntos descontados',
  estado ENUM('emitido', 'usado', 'anulado') NOT NULL DEFAULT 'emitido' COMMENT 'Anulado devuelve los puntos',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  usado_en DATETIME,
  PRIMARY KEY (id),
  UNIQUE KEY uq_canje_codigo (codigo),
  KEY ix_canje_usuario (usuario_id, estado),
  CONSTRAINT fk_canje_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_canje_recompensa_id FOREIGN KEY (recompensa_id) REFERENCES recompensa (id)
) ENGINE=InnoDB COMMENT='Canjes de puntos por recompensas';
