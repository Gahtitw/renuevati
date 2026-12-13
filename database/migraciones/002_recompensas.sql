-- RenuevaTI · Migración 002: catálogo de recompensas para el canje de puntos.
-- Se puede ejecutar más de una vez sin problemas (usa IF NOT EXISTS).
-- No borra ni cambia nada de lo que ya existe.

USE renuevati;

-- Lo que una persona puede canjear con sus puntos
CREATE TABLE IF NOT EXISTS recompensa (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  nombre VARCHAR(80) NOT NULL,
  descripcion VARCHAR(200) NOT NULL,
  categoria VARCHAR(40) NOT NULL COMMENT 'Ej.: Cafetería, Tienda RenuevaTI',
  puntos INT UNSIGNED NOT NULL COMMENT 'Puntos que cuesta canjearla',
  icono VARCHAR(40) NOT NULL DEFAULT 'gift' COMMENT 'Nombre del ícono (Bootstrap Icons)',
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Posición en la lista pública',
  activo BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'Se desactiva, no se elimina',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_recompensa_activo (activo, orden)
) ENGINE=InnoDB COMMENT='Catálogo de recompensas canjeables con puntos';
