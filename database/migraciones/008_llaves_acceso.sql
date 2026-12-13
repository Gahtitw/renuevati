-- RenuevaTI · Migración 008: llaves de acceso (passkeys).
-- Ingreso con huella, rostro o PIN del dispositivo, sin contraseña (estándar WebAuthn / FIDO2).
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP).
-- No borra ni cambia nada de lo que ya existe.
-- Ejecutar con: mysql -u root --default-character-set=utf8mb4 < database/migraciones/008_llaves_acceso.sql

USE renuevati;

-- Aquí solo queda la clave pública: la privada nunca sale del dispositivo.
CREATE TABLE IF NOT EXISTS llave_acceso (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  usuario_id INT UNSIGNED COMMENT 'Si es de una persona o empresa',
  trabajador_id INT UNSIGNED COMMENT 'Si es de un trabajador',
  credencial VARBINARY(700) NOT NULL COMMENT 'Identificador que da el dispositivo, en base64url',
  clave_publica TEXT NOT NULL COMMENT 'Clave pública en formato PEM',
  algoritmo SMALLINT NOT NULL COMMENT '-7 = ECDSA P-256, -257 = RSA, ambas con SHA-256',
  contador INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Usos según el dispositivo: si retrocede, alguien copió la llave',
  sincronizada BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Se respalda en la cuenta del dispositivo (Google, Apple, Microsoft)',
  nombre VARCHAR(60) NOT NULL COMMENT 'Cómo la reconoce su dueño',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  usado_en DATETIME,
  PRIMARY KEY (id),
  UNIQUE KEY uq_llave_acceso_credencial (credencial),
  KEY ix_llave_acceso_usuario_id (usuario_id),
  KEY ix_llave_acceso_trabajador_id (trabajador_id),
  CONSTRAINT fk_llave_acceso_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id) ON DELETE CASCADE,
  CONSTRAINT fk_llave_acceso_trabajador_id FOREIGN KEY (trabajador_id) REFERENCES trabajador (id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Llaves de acceso (passkeys): ingreso con huella, rostro o PIN';
