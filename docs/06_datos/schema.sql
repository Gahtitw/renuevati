-- RenuevaTI · Esquema de base de datos (MVP)
-- MySQL 8 o MariaDB 10.4+ (XAMPP). Codificación utf8mb4.
-- Generado desde modelo.py: si cambias el modelo, cambia ese archivo y vuelve a generar.

CREATE DATABASE IF NOT EXISTS renuevati CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE renuevati;

SET FOREIGN_KEY_CHECKS = 0;

-- Persona o empresa con cuenta en la web
DROP TABLE IF EXISTS usuario;
CREATE TABLE usuario (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  tipo ENUM('persona', 'empresa') NOT NULL COMMENT 'Tipo de cuenta',
  nombres VARCHAR(80) COMMENT 'Nombres (persona) o nombre de contacto (empresa)',
  apellidos VARCHAR(80) COMMENT 'Apellidos (persona)',
  correo VARCHAR(120) NOT NULL COMMENT 'Correo de ingreso, único',
  hash_contrasena VARCHAR(255) NOT NULL COMMENT 'Hash bcrypt o Argon2, nunca la contraseña',
  estado ENUM('sin_confirmar', 'pendiente', 'activa', 'rechazada') NOT NULL COMMENT 'sin_confirmar hasta el enlace; pendiente = empresa esperando aprobación',
  correo_confirmado_en DATETIME COMMENT 'Cuándo confirmó el correo',
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Intentos de ingreso seguidos',
  bloqueado_hasta DATETIME COMMENT 'Bloqueo de 15 min tras 5 intentos',
  acepto_politica_en DATETIME NOT NULL COMMENT 'Aceptación de términos y política de privacidad',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  eliminado_en DATETIME COMMENT 'Si eliminó su cuenta: datos personales borrados',
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuario_correo (correo)
) ENGINE=InnoDB COMMENT='Persona o empresa con cuenta en la web';

-- Datos extra de una cuenta de empresa
DROP TABLE IF EXISTS empresa;
CREATE TABLE empresa (
  usuario_id INT UNSIGNED NOT NULL COMMENT 'Cuenta de la empresa',
  razon_social VARCHAR(150) NOT NULL,
  rut VARCHAR(12) NOT NULL COMMENT 'RUT con dígito verificador válido, único',
  direccion_retiro VARCHAR(200) NOT NULL COMMENT 'Dirección para retiros de 20 o más equipos',
  aparece_en_lista BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Acepta aparecer en Empresas que donan',
  logo VARCHAR(255) COMMENT 'Ruta del logo para la lista pública',
  decidida_por INT UNSIGNED COMMENT 'Administrador que aprobó o rechazó',
  decidida_en DATETIME,
  motivo_rechazo VARCHAR(255),
  PRIMARY KEY (usuario_id),
  UNIQUE KEY uq_empresa_rut (rut),
  CONSTRAINT fk_empresa_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_empresa_decidida_por FOREIGN KEY (decidida_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Datos extra de una cuenta de empresa';

-- Cuenta interna: operario, técnico, supervisor o administrador
DROP TABLE IF EXISTS trabajador;
CREATE TABLE trabajador (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  nombre VARCHAR(120) NOT NULL,
  correo VARCHAR(120) NOT NULL COMMENT 'Correo de trabajo, único',
  hash_contrasena VARCHAR(255) COMMENT 'Nulo hasta que fija su contraseña',
  rol ENUM('operario', 'tecnico', 'supervisor', 'administrador') NOT NULL,
  activo BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'Se desactiva, no se elimina',
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta DATETIME,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trabajador_correo (correo)
) ENGINE=InnoDB COMMENT='Cuenta interna: operario, técnico, supervisor o administrador';

-- Enlaces de un solo uso enviados por correo
DROP TABLE IF EXISTS token;
CREATE TABLE token (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  tipo ENUM('confirmar_correo', 'recuperar_contrasena', 'fijar_contrasena') NOT NULL,
  usuario_id INT UNSIGNED,
  trabajador_id INT UNSIGNED,
  token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 del token; el token real solo va en el correo',
  vence_en DATETIME NOT NULL COMMENT '24 h (confirmar, fijar) o 30 min (recuperar)',
  usado_en DATETIME,
  PRIMARY KEY (id),
  UNIQUE KEY uq_token_token_hash (token_hash),
  CONSTRAINT fk_token_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_token_trabajador_id FOREIGN KEY (trabajador_id) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Enlaces de un solo uso enviados por correo';

-- Código de 6 dígitos del ingreso interno en dos pasos
DROP TABLE IF EXISTS codigo_ingreso;
CREATE TABLE codigo_ingreso (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  trabajador_id INT UNSIGNED NOT NULL,
  codigo_hash CHAR(64) NOT NULL,
  vence_en DATETIME NOT NULL COMMENT '10 minutos',
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Máximo 5',
  usado_en DATETIME,
  PRIMARY KEY (id),
  CONSTRAINT fk_codigo_ingreso_trabajador_id FOREIGN KEY (trabajador_id) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Código de 6 dígitos del ingreso interno en dos pasos';

-- Lugar con tacho donde se dejan equipos
DROP TABLE IF EXISTS punto_acopio;
CREATE TABLE punto_acopio (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  nombre VARCHAR(100) NOT NULL,
  comuna VARCHAR(60) NOT NULL,
  direccion VARCHAR(200) NOT NULL,
  latitud DECIMAL(9,6) NOT NULL,
  longitud DECIMAL(9,6) NOT NULL,
  horario VARCHAR(120) NOT NULL,
  nivel_pct TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Nivel anotado por el administrador',
  ultimo_retiro_en DATETIME,
  requiere_retiro BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Lo marca la tarea diaria',
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id)
) ENGINE=InnoDB COMMENT='Lugar con tacho donde se dejan equipos';

-- Grupo de stickers generados juntos
DROP TABLE IF EXISTS lote_sticker;
CREATE TABLE lote_sticker (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  tipo ENUM('punto', 'empresa', 'interno') NOT NULL COMMENT 'Para un punto, para un retiro de empresa o interno de planta',
  punto_id INT UNSIGNED,
  solicitud_id INT UNSIGNED,
  cantidad SMALLINT UNSIGNED NOT NULL,
  creado_por INT UNSIGNED,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_lote_sticker_punto_id FOREIGN KEY (punto_id) REFERENCES punto_acopio (id),
  CONSTRAINT fk_lote_sticker_solicitud_id FOREIGN KEY (solicitud_id) REFERENCES solicitud_retiro (id),
  CONSTRAINT fk_lote_sticker_creado_por FOREIGN KEY (creado_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Grupo de stickers generados juntos';

-- Código de barras único que identifica a un equipo
DROP TABLE IF EXISTS sticker;
CREATE TABLE sticker (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-ST-XXXXXXXX o RTI-IN-XXXXXXXX, sin 0, O, 1 ni I',
  lote_id INT UNSIGNED,
  estado ENUM('libre', 'vinculado', 'anulado') NOT NULL DEFAULT 'libre',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sticker_codigo (codigo),
  CONSTRAINT fk_sticker_lote_id FOREIGN KEY (lote_id) REFERENCES lote_sticker (id)
) ENGINE=InnoDB COMMENT='Código de barras único que identifica a un equipo';

-- Uno o más equipos declarados juntos (o un equipo anónimo)
DROP TABLE IF EXISTS entrega;
CREATE TABLE entrega (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(12) NOT NULL COMMENT 'E-00000',
  usuario_id INT UNSIGNED COMMENT 'Nulo si es donación anónima',
  canal ENUM('tacho', 'retiro_empresa', 'anonima') NOT NULL,
  creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_entrega_codigo (codigo),
  CONSTRAINT fk_entrega_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id)
) ENGINE=InnoDB COMMENT='Uno o más equipos declarados juntos (o un equipo anónimo)';

-- Categoría de equipo y si guarda datos
DROP TABLE IF EXISTS categoria;
CREATE TABLE categoria (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  nombre VARCHAR(40) NOT NULL COMMENT 'Computador, Celular o tablet, Pantalla, Audio, Periférico, Cables, Otro',
  guarda_datos BOOLEAN NOT NULL COMMENT 'Define si pasa por diagnóstico y borrado',
  PRIMARY KEY (id),
  UNIQUE KEY uq_categoria_nombre (nombre)
) ENGINE=InnoDB COMMENT='Categoría de equipo y si guarda datos';

-- Equipo físico: la entidad central del sistema
DROP TABLE IF EXISTS equipo;
CREATE TABLE equipo (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  entrega_id INT UNSIGNED NOT NULL,
  sticker_id INT UNSIGNED COMMENT 'Único: un sticker, un equipo',
  categoria_id INT UNSIGNED NOT NULL,
  marca_modelo VARCHAR(120),
  serie_declarada VARCHAR(40) COMMENT 'Serie o IMEI que escribió el usuario',
  serie_leida VARCHAR(40) COMMENT 'Serie o IMEI que leyó el operario o el técnico',
  modalidad ENUM('donar', 'ganar_puntos') NOT NULL COMMENT 'Empresa y anónimo: siempre donar',
  quito_cuenta ENUM('si', 'no', 'no_aplica') NOT NULL DEFAULT 'no_aplica' COMMENT 'Respuesta del usuario para celulares y Mac',
  cuenta_bloqueada BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'La confirma el técnico; limita destino a Reciclar',
  peso_kg DECIMAL(6,2),
  foto_usuario VARCHAR(255) COMMENT 'Se borra 6 meses después de Finalizado',
  foto_recepcion VARCHAR(255),
  punto_id INT UNSIGNED COMMENT 'Punto del sticker',
  retiro_id INT UNSIGNED COMMENT 'Lote del camión',
  ubicacion_bodega VARCHAR(40) COMMENT 'Estante, si está Retenido',
  estado ENUM('declarado', 'en_punto_acopio', 'en_traslado', 'no_recibido', 'recibido', 'retenido', 'entregado_policia', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'esperando_aprobacion', 'con_destino', 'finalizado') NOT NULL DEFAULT 'declarado' COMMENT 'Uno de los 13 estados; solo cambia por la tabla de transiciones',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_equipo_sticker_id (sticker_id),
  KEY ix_equipo_estado (estado),
  KEY ix_equipo_serie_leida (serie_leida),
  KEY ix_equipo_serie_declarada (serie_declarada),
  CONSTRAINT fk_equipo_entrega_id FOREIGN KEY (entrega_id) REFERENCES entrega (id),
  CONSTRAINT fk_equipo_sticker_id FOREIGN KEY (sticker_id) REFERENCES sticker (id),
  CONSTRAINT fk_equipo_categoria_id FOREIGN KEY (categoria_id) REFERENCES categoria (id),
  CONSTRAINT fk_equipo_punto_id FOREIGN KEY (punto_id) REFERENCES punto_acopio (id),
  CONSTRAINT fk_equipo_retiro_id FOREIGN KEY (retiro_id) REFERENCES retiro (id)
) ENGINE=InnoDB COMMENT='Equipo físico: la entidad central del sistema';

-- Cada cambio de estado de un equipo (el recorrido que ve el usuario)
DROP TABLE IF EXISTS historial_estado;
CREATE TABLE historial_estado (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  estado_anterior ENUM('declarado', 'en_punto_acopio', 'en_traslado', 'no_recibido', 'recibido', 'retenido', 'entregado_policia', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'esperando_aprobacion', 'con_destino', 'finalizado'),
  estado_nuevo ENUM('declarado', 'en_punto_acopio', 'en_traslado', 'no_recibido', 'recibido', 'retenido', 'entregado_policia', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'esperando_aprobacion', 'con_destino', 'finalizado') NOT NULL,
  usuario_id INT UNSIGNED COMMENT 'Si lo hizo el usuario',
  trabajador_id INT UNSIGNED COMMENT 'Si lo hizo un trabajador',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_historial_estado_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_historial_estado_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_historial_estado_trabajador_id FOREIGN KEY (trabajador_id) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Cada cambio de estado de un equipo (el recorrido que ve el usuario)';

-- Pedido de una empresa para retirar 20 o más equipos
DROP TABLE IF EXISTS solicitud_retiro;
CREATE TABLE solicitud_retiro (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  entrega_id INT UNSIGNED NOT NULL,
  empresa_id INT UNSIGNED NOT NULL,
  direccion VARCHAR(200) NOT NULL,
  fecha_preferida_1 DATE NOT NULL,
  fecha_preferida_2 DATE,
  estado ENUM('pendiente', 'programada', 'retirada', 'cancelada') NOT NULL DEFAULT 'pendiente',
  creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_solicitud_retiro_entrega_id (entrega_id),
  CONSTRAINT fk_solicitud_retiro_entrega_id FOREIGN KEY (entrega_id) REFERENCES entrega (id),
  CONSTRAINT fk_solicitud_retiro_empresa_id FOREIGN KEY (empresa_id) REFERENCES empresa (usuario_id)
) ENGINE=InnoDB COMMENT='Pedido de una empresa para retirar 20 o más equipos';

-- Retiro programado y su lote de camión
DROP TABLE IF EXISTS retiro;
CREATE TABLE retiro (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(10) NOT NULL COMMENT 'L-0000',
  tipo ENUM('punto', 'empresa') NOT NULL,
  punto_id INT UNSIGNED,
  solicitud_id INT UNSIGNED,
  fecha_programada DATE NOT NULL,
  programado_por INT UNSIGNED NOT NULL,
  confirmado_por INT UNSIGNED,
  confirmado_en DATETIME COMMENT 'Al confirmar: equipos a En traslado',
  recepcion_cerrada_por INT UNSIGNED,
  recepcion_cerrada_en DATETIME COMMENT 'Al cerrar: no escaneados a No recibido',
  PRIMARY KEY (id),
  UNIQUE KEY uq_retiro_codigo (codigo),
  CONSTRAINT fk_retiro_punto_id FOREIGN KEY (punto_id) REFERENCES punto_acopio (id),
  CONSTRAINT fk_retiro_solicitud_id FOREIGN KEY (solicitud_id) REFERENCES solicitud_retiro (id),
  CONSTRAINT fk_retiro_programado_por FOREIGN KEY (programado_por) REFERENCES trabajador (id),
  CONSTRAINT fk_retiro_confirmado_por FOREIGN KEY (confirmado_por) REFERENCES trabajador (id),
  CONSTRAINT fk_retiro_recepcion_cerrada_por FOREIGN KEY (recepcion_cerrada_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Retiro programado y su lote de camión';

-- Equipo reportado como robado (lista que mantiene el administrador)
DROP TABLE IF EXISTS reporte;
CREATE TABLE reporte (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  serie_imei VARCHAR(40) NOT NULL,
  equipo_descrito VARCHAR(120),
  origen VARCHAR(80) NOT NULL COMMENT 'Por ejemplo: denuncia del dueño',
  n_denuncia VARCHAR(30) NOT NULL,
  fecha DATE NOT NULL,
  estado ENUM('vigente', 'cerrado') NOT NULL DEFAULT 'vigente',
  creado_por INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY ix_reporte_serie_imei (serie_imei),
  CONSTRAINT fk_reporte_creado_por FOREIGN KEY (creado_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Equipo reportado como robado (lista que mantiene el administrador)';

-- Equipo retenido y la decisión del supervisor
DROP TABLE IF EXISTS caso_retencion;
CREATE TABLE caso_retencion (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  reporte_id INT UNSIGNED COMMENT 'Nulo si la retención fue manual',
  motivo VARCHAR(255),
  retenido_por INT UNSIGNED COMMENT 'Nulo si lo retuvo el sistema',
  retenido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decision ENUM('entregado_policia', 'liberado'),
  institucion ENUM('carabineros', 'pdi'),
  n_parte VARCHAR(30),
  notas TEXT,
  decidido_por INT UNSIGNED,
  decidido_en DATETIME,
  PRIMARY KEY (id),
  CONSTRAINT fk_caso_retencion_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_caso_retencion_reporte_id FOREIGN KEY (reporte_id) REFERENCES reporte (id),
  CONSTRAINT fk_caso_retencion_retenido_por FOREIGN KEY (retenido_por) REFERENCES trabajador (id),
  CONSTRAINT fk_caso_retencion_decidido_por FOREIGN KEY (decidido_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Equipo retenido y la decisión del supervisor';

-- Diagnóstico del técnico (script o manual)
DROP TABLE IF EXISTS diagnostico;
CREATE TABLE diagnostico (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  tecnico_id INT UNSIGNED NOT NULL,
  origen ENUM('script', 'manual') NOT NULL,
  datos_script JSON COMMENT 'JSON que entrega el script',
  modelo VARCHAR(120),
  cpu VARCHAR(80),
  ram VARCHAR(20),
  disco VARCHAR(40),
  sistema VARCHAR(40),
  estado_equipo ENUM('funciona', 'se_puede_reparar', 'solo_reciclaje') NOT NULL,
  falla VARCHAR(255),
  tiene_datos BOOLEAN NOT NULL COMMENT 'Si es falso, se salta el borrado',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_diagnostico_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_diagnostico_tecnico_id FOREIGN KEY (tecnico_id) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Diagnóstico del técnico (script o manual)';

-- Cada intento de borrado (NIST SP 800-88)
DROP TABLE IF EXISTS borrado;
CREATE TABLE borrado (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  tecnico_id INT UNSIGNED NOT NULL,
  metodo ENUM('limpiar', 'purgar', 'destruir') NOT NULL,
  tecnica VARCHAR(80) NOT NULL COMMENT 'Ej.: sobrescritura, borrado criptográfico, restablecimiento de fábrica',
  herramienta VARCHAR(80) NOT NULL,
  resultado ENUM('completo', 'fallo') NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_borrado_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_borrado_tecnico_id FOREIGN KEY (tecnico_id) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Cada intento de borrado (NIST SP 800-88)';

-- Certificado de borrado verificable
DROP TABLE IF EXISTS certificado;
CREATE TABLE certificado (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-C-XXXXXXXX',
  equipo_id INT UNSIGNED NOT NULL,
  borrado_id INT UNSIGNED NOT NULL COMMENT 'Borrado con resultado completo',
  pdf_ruta VARCHAR(255) NOT NULL,
  emitido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_certificado_codigo (codigo),
  UNIQUE KEY uq_certificado_equipo_id (equipo_id),
  CONSTRAINT fk_certificado_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_certificado_borrado_id FOREIGN KEY (borrado_id) REFERENCES borrado (id)
) ENGINE=InnoDB COMMENT='Certificado de borrado verificable';

-- Destino, puntos y salida del equipo
DROP TABLE IF EXISTS destino;
CREATE TABLE destino (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  tipo ENUM('reacondicionar_donar', 'vender', 'reciclar') NOT NULL,
  estado_equipo ENUM('funciona', 'se_puede_reparar', 'solo_reciclaje') NOT NULL COMMENT 'Para buscar en la tabla de puntos',
  precio_estimado INT UNSIGNED COMMENT 'CLP, solo si es vender',
  puntos_sugeridos INT UNSIGNED NOT NULL DEFAULT 0,
  ajuste INT NOT NULL DEFAULT 0,
  motivo_ajuste VARCHAR(255),
  puntos_finales INT UNSIGNED NOT NULL DEFAULT 0,
  confirmado_por INT UNSIGNED,
  confirmado_en DATETIME,
  salida ENUM('donado', 'vendido', 'reciclado'),
  salida_en DATETIME,
  PRIMARY KEY (id),
  UNIQUE KEY uq_destino_equipo_id (equipo_id),
  CONSTRAINT fk_destino_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_destino_confirmado_por FOREIGN KEY (confirmado_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Destino, puntos y salida del equipo';

-- Pedido al supervisor por ajuste > ±20 % o alto valor
DROP TABLE IF EXISTS solicitud_aprobacion;
CREATE TABLE solicitud_aprobacion (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  motivo ENUM('ajuste', 'alto_valor') NOT NULL,
  pedida_por INT UNSIGNED NOT NULL,
  pedida_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado ENUM('pendiente', 'aprobada', 'rechazada', 'cancelada') NOT NULL DEFAULT 'pendiente',
  comentario VARCHAR(255),
  decidida_por INT UNSIGNED COMMENT 'No puede ser quien la pidió',
  decidida_en DATETIME,
  PRIMARY KEY (id),
  CONSTRAINT fk_solicitud_aprobacion_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_solicitud_aprobacion_pedida_por FOREIGN KEY (pedida_por) REFERENCES trabajador (id),
  CONSTRAINT fk_solicitud_aprobacion_decidida_por FOREIGN KEY (decidida_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Pedido al supervisor por ajuste > ±20 % o alto valor';

-- Puntos de una persona por un equipo
DROP TABLE IF EXISTS movimiento_puntos;
CREATE TABLE movimiento_puntos (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  usuario_id INT UNSIGNED NOT NULL,
  equipo_id INT UNSIGNED NOT NULL,
  puntos INT NOT NULL DEFAULT 0,
  estado ENUM('por_confirmar', 'confirmado', 'en_pausa') NOT NULL DEFAULT 'por_confirmar',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_movimiento_puntos_equipo_id (equipo_id),
  CONSTRAINT fk_movimiento_puntos_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_movimiento_puntos_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id)
) ENGINE=InnoDB COMMENT='Puntos de una persona por un equipo';

-- Puntos por categoría y estado del equipo
DROP TABLE IF EXISTS tabla_puntos;
CREATE TABLE tabla_puntos (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  categoria_id INT UNSIGNED NOT NULL,
  estado_equipo ENUM('funciona', 'se_puede_reparar', 'solo_reciclaje') NOT NULL,
  puntos INT UNSIGNED NOT NULL,
  por_kg BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Cables: puntos por kilo',
  actualizado_por INT UNSIGNED,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tabla_puntos_categoria_id_estado_equipo (categoria_id, estado_equipo),
  CONSTRAINT fk_tabla_puntos_categoria_id FOREIGN KEY (categoria_id) REFERENCES categoria (id),
  CONSTRAINT fk_tabla_puntos_actualizado_por FOREIGN KEY (actualizado_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Puntos por categoría y estado del equipo';

-- Valores configurables (umbral 20, 80 %, 14 días, ±20 %, monto alto valor, 72 h)
DROP TABLE IF EXISTS parametro;
CREATE TABLE parametro (
  clave VARCHAR(40) NOT NULL COMMENT 'Ej.: umbral_empresa, nivel_retiro, dias_sin_retiro',
  valor VARCHAR(40) NOT NULL,
  descripcion VARCHAR(150) NOT NULL,
  actualizado_por INT UNSIGNED,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (clave),
  CONSTRAINT fk_parametro_actualizado_por FOREIGN KEY (actualizado_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Valores configurables (umbral 20, 80 %, 14 días, ±20 %, monto alto valor, 72 h)';

-- Noticia publicada en la web
DROP TABLE IF EXISTS noticia;
CREATE TABLE noticia (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  titulo VARCHAR(150) NOT NULL,
  resumen VARCHAR(300) NOT NULL,
  texto TEXT NOT NULL,
  foto VARCHAR(255),
  empresa_id INT UNSIGNED COMMENT 'Empresa relacionada',
  estado ENUM('borrador', 'publicada') NOT NULL DEFAULT 'borrador',
  publicada_en DATETIME,
  creado_por INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  CONSTRAINT fk_noticia_empresa_id FOREIGN KEY (empresa_id) REFERENCES empresa (usuario_id),
  CONSTRAINT fk_noticia_creado_por FOREIGN KEY (creado_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Noticia publicada en la web';

-- Registro de todo lo que pasa; solo se agregan filas
DROP TABLE IF EXISTS registro_actividad;
CREATE TABLE registro_actividad (
  id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  actor_tipo ENUM('usuario', 'trabajador', 'sistema') NOT NULL,
  actor_id INT UNSIGNED,
  accion VARCHAR(60) NOT NULL COMMENT 'Ej.: genero_certificado, libero_equipo',
  entidad VARCHAR(40) NOT NULL COMMENT 'Ej.: equipo, tabla_puntos',
  entidad_id VARCHAR(40),
  antes VARCHAR(255),
  despues VARCHAR(255),
  ip VARCHAR(45),
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_registro_actividad_entidad_entidad_id (entidad, entidad_id),
  KEY ix_registro_actividad_creado_en (creado_en)
) ENGINE=InnoDB COMMENT='Registro de todo lo que pasa; solo se agregan filas';

SET FOREIGN_KEY_CHECKS = 1;

-- Datos iniciales
INSERT INTO categoria (nombre, guarda_datos) VALUES
  ('Computador', TRUE), ('Celular o tablet', TRUE), ('Pantalla', FALSE), ('Audio', FALSE),
  ('Periférico', FALSE), ('Cables', FALSE), ('Otro', FALSE);
INSERT INTO parametro (clave, valor, descripcion) VALUES
  ('umbral_empresa', '20', 'Equipos desde los que se retira en la empresa'),
  ('nivel_retiro', '80', 'Nivel (%) que marca un punto para retiro'),
  ('dias_sin_retiro', '14', 'Días sin retiro que marcan un punto'),
  ('ajuste_maximo', '20', 'Ajuste de puntos (%) sin aprobación'),
  ('monto_alto_valor', '300000', 'Precio estimado (CLP) que requiere aprobación'),
  ('plazo_empresas_h', '72', 'Horas para responder a una empresa');
