-- RenuevaTI · Migración 004: lo que agrega la etapa del administrador.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP).
-- No borra ni cambia nada de lo que ya existe.

USE renuevati;

-- Foto opcional de cada recompensa del canje (la sube el administrador).
ALTER TABLE recompensa
  ADD COLUMN IF NOT EXISTS foto VARCHAR(255) NULL
  COMMENT 'Ruta de la foto, dentro de archivos/recompensas' AFTER icono;
