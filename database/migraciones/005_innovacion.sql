-- RenuevaTI · Migración 005: innovación técnica.
-- 1) Firma digital de los certificados, 2) registro de actividad encadenado con
-- SHA-256 y 3) sensores de llenado en los puntos de acopio.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP).
-- No borra ni cambia nada de lo que ya existe.
-- Ejecutar con: mysql -u root --default-character-set=utf8mb4 < database/migraciones/005_innovacion.sql

USE renuevati;

-- 1) Cada certificado queda firmado con la clave privada de RenuevaTI (ECDSA P-256 + SHA-256).
--    Si alguien cambia en la base el método, la serie o la fecha, la firma deja de calzar.
ALTER TABLE certificado
  ADD COLUMN IF NOT EXISTS firma VARCHAR(120) NULL
  COMMENT 'Firma digital ECDSA P-256 (SHA-256) del contenido, en base64' AFTER pdf_ruta;

-- 2) Cada movimiento del registro guarda su lugar en la cadena y un hash que incluye el del anterior:
--    modificar o borrar un movimiento rompe la cadena desde ese punto.
ALTER TABLE registro_actividad
  ADD COLUMN IF NOT EXISTS secuencia INT UNSIGNED NULL
  COMMENT 'Lugar en la cadena; se asigna al sellar' AFTER creado_en,
  ADD COLUMN IF NOT EXISTS hash CHAR(64) NULL
  COMMENT 'SHA-256 del movimiento junto con el hash del anterior' AFTER secuencia;
ALTER TABLE registro_actividad
  ADD UNIQUE KEY IF NOT EXISTS uq_registro_actividad_secuencia (secuencia);

-- 3) Sensor de llenado de cada punto. Se guarda solo el SHA-256 de su llave, nunca la llave.
ALTER TABLE punto_acopio
  ADD COLUMN IF NOT EXISTS sensor_llave CHAR(64) NULL
  COMMENT 'SHA-256 de la llave del sensor; la llave se muestra una sola vez' AFTER nivel_pct;
ALTER TABLE punto_acopio
  ADD UNIQUE KEY IF NOT EXISTS uq_punto_acopio_sensor_llave (sensor_llave);

-- Historial del nivel de cada punto: lo envía el sensor o lo anota el administrador.
-- Con este historial se estima cuándo se llenará cada punto.
CREATE TABLE IF NOT EXISTS lectura_nivel (
  id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  punto_id INT UNSIGNED NOT NULL,
  nivel TINYINT UNSIGNED NOT NULL COMMENT 'Porcentaje de llenado, de 0 a 100',
  origen ENUM('sensor', 'manual', 'retiro', 'simulado') NOT NULL COMMENT 'retiro = el tacho se vació; simulado = datos de prueba',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_lectura_nivel_punto (punto_id, creado_en),
  CONSTRAINT fk_lectura_nivel_punto_id FOREIGN KEY (punto_id) REFERENCES punto_acopio (id)
) ENGINE=InnoDB COMMENT='Lecturas del nivel de llenado de cada punto de acopio';
