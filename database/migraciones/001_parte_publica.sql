-- RenuevaTI · Migración 001: tablas que agrega la parte pública.
-- Se puede ejecutar más de una vez sin problemas (usa IF NOT EXISTS).
-- No borra ni cambia nada de lo que ya existe.

USE renuevati;

-- Mensajes que llegan por el formulario de contacto
CREATE TABLE IF NOT EXISTS mensaje_contacto (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  nombre VARCHAR(80) NOT NULL,
  correo VARCHAR(120) NOT NULL,
  motivo ENUM('consulta', 'empresa', 'punto_acopio', 'certificado', 'datos_personales', 'otro') NOT NULL,
  mensaje TEXT NOT NULL,
  estado ENUM('nuevo', 'respondido') NOT NULL DEFAULT 'nuevo',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_mensaje_contacto_estado (estado, creado_en)
) ENGINE=InnoDB COMMENT='Mensajes del formulario de contacto';

-- Conteo de intentos por conexión, para frenar abusos (fuerza bruta, spam)
CREATE TABLE IF NOT EXISTS limite_intento (
  id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  accion VARCHAR(40) NOT NULL COMMENT 'Ej.: ingreso, recuperar, verificar_certificado, contacto',
  huella CHAR(64) NOT NULL COMMENT 'Huella de la IP firmada con la clave del sitio; no se guarda la IP',
  creado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_limite_intento (accion, huella, creado_en)
) ENGINE=InnoDB COMMENT='Intentos recientes por conexión; se limpia sola';
