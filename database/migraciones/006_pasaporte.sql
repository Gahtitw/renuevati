-- RenuevaTI · Migración 006: pasaporte digital del equipo.
-- Cada equipo que se reacondiciona y dona, o se vende, sale con una etiqueta QR.
-- Quien lo recibe ve su historia verificada (firmada y anclada en el registro
-- encadenado), sin datos del dueño anterior.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP).
-- No borra ni cambia nada de lo que ya existe.
-- Ejecutar con: mysql -u root --default-character-set=utf8mb4 < database/migraciones/006_pasaporte.sql
-- Después, para los equipos que ya salieron: C:\xampp\php\php.exe tareas\emitir-pasaportes.php

USE renuevati;

-- El código se reserva al imprimir la etiqueta (equipo Con destino) y el pasaporte
-- se firma al marcar la salida, cuando su historia ya no cambia.
CREATE TABLE IF NOT EXISTS pasaporte (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-P-XXXXXXXX: va en el QR que se pega al equipo',
  equipo_id INT UNSIGNED NOT NULL,
  firma VARCHAR(120) COMMENT 'Firma digital ECDSA P-256 (SHA-256) del contenido, en base64; vacía hasta que el equipo sale',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Se reservó el código (etiqueta impresa)',
  emitido_en DATETIME COMMENT 'Se firmó y se ancló en el registro, al salir el equipo',
  PRIMARY KEY (id),
  UNIQUE KEY uq_pasaporte_codigo (codigo),
  UNIQUE KEY uq_pasaporte_equipo_id (equipo_id),
  CONSTRAINT fk_pasaporte_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id)
) ENGINE=InnoDB COMMENT='Pasaporte digital del equipo reutilizado: historia firmada y anclada en el registro';
