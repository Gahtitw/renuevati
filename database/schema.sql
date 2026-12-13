-- RenuevaTI · Esquema de base de datos (MVP)
-- MySQL 8 o MariaDB 10.4+ (XAMPP). Codificación utf8mb4.
-- Esquema del diseño (docs/06_datos) más las tablas de database/migraciones.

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
  correo_pendiente VARCHAR(120) COMMENT 'Correo nuevo aún sin confirmar',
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
  sensor_llave CHAR(64) COMMENT 'SHA-256 de la llave del sensor; la llave se muestra una sola vez',
  ultimo_retiro_en DATETIME,
  requiere_retiro BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'Lo marca la tarea diaria',
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id),
  UNIQUE KEY uq_punto_acopio_sensor_llave (sensor_llave)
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
  material_kg INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP que se recuperan por kilo al reciclar',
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
  puntos_ofrecidos VARCHAR(60) COMMENT 'Mínimos vigentes al declararlo (categoria:funciona/reparar/reciclaje): se respetan',
  pedido_id INT UNSIGNED COMMENT 'Pedido que eligió quien lo donó',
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
  CONSTRAINT fk_equipo_retiro_id FOREIGN KEY (retiro_id) REFERENCES retiro (id),
  CONSTRAINT fk_equipo_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedido (id)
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
  firma VARCHAR(120) COMMENT 'Firma digital ECDSA P-256 (SHA-256) del contenido, en base64',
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
  precio_estimado INT UNSIGNED COMMENT 'CLP a que se vendería: si se vende, o si da puntos y se dona',
  costo_reparacion INT UNSIGNED COMMENT 'CLP que cuesta dejarlo en condiciones',
  puntos_sugeridos INT UNSIGNED NOT NULL DEFAULT 0,
  ajuste INT NOT NULL DEFAULT 0,
  motivo_ajuste VARCHAR(255),
  pedido_id INT UNSIGNED COMMENT 'Pedido al que se entrega',
  motivo_pedido VARCHAR(255) COMMENT 'Por qué se eligió otro pedido que el del reparto',
  fondo_pedido INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP de la reparación que pagaron los puntos donados a ese pedido',
  fondo_comun INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP que pagó lo que sobró de otros pedidos',
  acta_id INT UNSIGNED COMMENT 'Acta con que se entregó',
  puntos_finales INT UNSIGNED NOT NULL DEFAULT 0,
  confirmado_por INT UNSIGNED,
  confirmado_en DATETIME,
  salida ENUM('donado', 'vendido', 'reciclado'),
  salida_en DATETIME,
  PRIMARY KEY (id),
  UNIQUE KEY uq_destino_equipo_id (equipo_id),
  CONSTRAINT fk_destino_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id),
  CONSTRAINT fk_destino_confirmado_por FOREIGN KEY (confirmado_por) REFERENCES trabajador (id),
  CONSTRAINT fk_destino_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedido (id),
  CONSTRAINT fk_destino_acta_id FOREIGN KEY (acta_id) REFERENCES acta (id)
) ENGINE=InnoDB COMMENT='Destino, puntos y salida del equipo';

-- Pedido al supervisor por ajuste > ±20 %, alto valor o un destino con el que RenuevaTI pierde
DROP TABLE IF EXISTS solicitud_aprobacion;
CREATE TABLE solicitud_aprobacion (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  equipo_id INT UNSIGNED NOT NULL,
  motivo ENUM('ajuste', 'alto_valor', 'perdida') NOT NULL,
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
) ENGINE=InnoDB COMMENT='Pedido al supervisor por ajuste > ±20 %, alto valor o pérdida';

-- Puntos de una persona por un equipo
DROP TABLE IF EXISTS movimiento_puntos;
CREATE TABLE movimiento_puntos (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  usuario_id INT UNSIGNED NOT NULL,
  equipo_id INT UNSIGNED NOT NULL,
  puntos INT NOT NULL DEFAULT 0,
  bono INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Puntos de bienvenida, con el primer equipo',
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
  secuencia INT UNSIGNED COMMENT 'Lugar en la cadena; se asigna al sellar',
  hash CHAR(64) COMMENT 'SHA-256 del movimiento junto con el hash del anterior',
  PRIMARY KEY (id),
  UNIQUE KEY uq_registro_actividad_secuencia (secuencia),
  KEY ix_registro_actividad_entidad_entidad_id (entidad, entidad_id),
  KEY ix_registro_actividad_creado_en (creado_en)
) ENGINE=InnoDB COMMENT='Registro de todo lo que pasa; solo se agregan filas, encadenadas con SHA-256';

-- ---------------------------------------------------------------------------
-- Tablas agregadas al programar (ver database/migraciones)
-- ---------------------------------------------------------------------------

-- Mensajes que llegan por el formulario de contacto
DROP TABLE IF EXISTS mensaje_contacto;
CREATE TABLE mensaje_contacto (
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
DROP TABLE IF EXISTS limite_intento;
CREATE TABLE limite_intento (
  id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  accion VARCHAR(40) NOT NULL COMMENT 'Ej.: ingreso, recuperar, verificar_certificado, contacto',
  huella CHAR(64) NOT NULL COMMENT 'Huella de la IP firmada con la clave del sitio; no se guarda la IP',
  creado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_limite_intento (accion, huella, creado_en)
) ENGINE=InnoDB COMMENT='Intentos recientes por conexión; se limpia sola';

-- Lo que una persona puede canjear con sus puntos
DROP TABLE IF EXISTS recompensa;
CREATE TABLE recompensa (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  nombre VARCHAR(80) NOT NULL,
  descripcion VARCHAR(200) NOT NULL,
  categoria VARCHAR(40) NOT NULL COMMENT 'Ej.: Cafetería, Tienda RenuevaTI',
  costo INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP que le cuesta a RenuevaTI: puntos = costo / valor del punto',
  puntos INT UNSIGNED NOT NULL COMMENT 'Puntos que cuesta canjearla',
  icono VARCHAR(40) NOT NULL DEFAULT 'gift' COMMENT 'Nombre del ícono (Bootstrap Icons)',
  foto VARCHAR(255) COMMENT 'Ruta de la foto, dentro de archivos/recompensas',
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Posición en la lista pública',
  activo BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'Se desactiva, no se elimina',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_recompensa_activo (activo, orden)
) ENGINE=InnoDB COMMENT='Catálogo de recompensas canjeables con puntos';

-- Cada vez que una persona cambia puntos por una recompensa
DROP TABLE IF EXISTS canje;
CREATE TABLE canje (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-K-XXXXXXXX: se muestra en el comercio',
  usuario_id INT UNSIGNED NOT NULL,
  recompensa_id INT UNSIGNED NOT NULL,
  recompensa_nombre VARCHAR(80) NOT NULL COMMENT 'Nombre de la recompensa al momento del canje',
  puntos INT UNSIGNED NOT NULL COMMENT 'Puntos descontados',
  estado ENUM('emitido', 'usado', 'anulado') NOT NULL DEFAULT 'emitido' COMMENT 'Anulado devuelve los puntos',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  usado_en DATETIME,
  anulado_en DATETIME,
  atendido_por INT UNSIGNED COMMENT 'Trabajador que lo marcó usado o lo anuló',
  motivo VARCHAR(200) COMMENT 'Por qué se anuló',
  PRIMARY KEY (id),
  UNIQUE KEY uq_canje_codigo (codigo),
  KEY ix_canje_usuario (usuario_id, estado),
  CONSTRAINT fk_canje_atendido_por FOREIGN KEY (atendido_por) REFERENCES trabajador (id),
  CONSTRAINT fk_canje_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_canje_recompensa_id FOREIGN KEY (recompensa_id) REFERENCES recompensa (id)
) ENGINE=InnoDB COMMENT='Canjes de puntos por recompensas';

-- Nivel de llenado de cada punto: lo envía el sensor o lo anota el administrador
DROP TABLE IF EXISTS lectura_nivel;
CREATE TABLE lectura_nivel (
  id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  punto_id INT UNSIGNED NOT NULL,
  nivel TINYINT UNSIGNED NOT NULL COMMENT 'Porcentaje de llenado, de 0 a 100',
  origen ENUM('sensor', 'manual', 'retiro', 'simulado') NOT NULL COMMENT 'retiro = el tacho se vació; simulado = datos de prueba',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_lectura_nivel_punto (punto_id, creado_en),
  CONSTRAINT fk_lectura_nivel_punto_id FOREIGN KEY (punto_id) REFERENCES punto_acopio (id)
) ENGINE=InnoDB COMMENT='Lecturas del nivel de llenado de cada punto de acopio';

-- Llaves de acceso (passkeys): ingreso con huella, rostro o PIN (migración 008)
DROP TABLE IF EXISTS llave_acceso;
CREATE TABLE llave_acceso (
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

-- Alertas inteligentes: lo que se sale de lo normal y qué decidió el supervisor (migración 007)
DROP TABLE IF EXISTS alerta;
CREATE TABLE alerta (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  tipo VARCHAR(30) NOT NULL COMMENT 'Detector: peso, peso_repetido, serie_repetida, serie_parecida, rafaga, declara_mal, borrado_rapido, ajuste',
  clave VARCHAR(80) NOT NULL COMMENT 'A qué se refiere, para no repetirla. Ej.: equipo-44',
  puntaje TINYINT UNSIGNED NOT NULL COMMENT 'Qué tan raro es, de 0 a 99',
  equipo_id INT UNSIGNED,
  usuario_id INT UNSIGNED,
  trabajador_id INT UNSIGNED,
  explicacion VARCHAR(500) NOT NULL COMMENT 'Por qué se sale de lo normal, en palabras',
  datos TEXT COMMENT 'JSON con los valores para el gráfico',
  estado ENUM('nueva', 'normal', 'confirmada') NOT NULL DEFAULT 'nueva',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revisada_por INT UNSIGNED,
  revisada_en DATETIME,
  nota VARCHAR(255),
  PRIMARY KEY (id),
  UNIQUE KEY uq_alerta_tipo_clave (tipo, clave),
  KEY ix_alerta_estado (estado),
  CONSTRAINT fk_alerta_equipo_id FOREIGN KEY (equipo_id) REFERENCES equipo (id) ON DELETE CASCADE,
  CONSTRAINT fk_alerta_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id) ON DELETE CASCADE,
  CONSTRAINT fk_alerta_trabajador_id FOREIGN KEY (trabajador_id) REFERENCES trabajador (id),
  CONSTRAINT fk_alerta_revisada_por FOREIGN KEY (revisada_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Alertas inteligentes: lo que se sale de lo normal y qué decidió el supervisor';

-- Pasaporte digital del equipo que se reacondiciona y dona, o se vende (migración 006)
DROP TABLE IF EXISTS pasaporte;
CREATE TABLE pasaporte (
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

-- Ayuda a la comunidad (migración 010): lo que pide una organización. El contacto, el correo, el RUT y la dirección nunca son públicos
DROP TABLE IF EXISTS pedido;
CREATE TABLE pedido (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-A-XXXXXXXX: lo recibe la organización por correo y con él sigue su pedido',
  organizacion VARCHAR(120) NOT NULL,
  tipo ENUM('escuela', 'jardin', 'junta_vecinos', 'biblioteca', 'adulto_mayor', 'fundacion', 'otra') NOT NULL,
  rut VARCHAR(12) NOT NULL COMMENT 'RUT de la organización, con dígito verificador válido',
  comuna VARCHAR(60) NOT NULL,
  direccion VARCHAR(200) NOT NULL COMMENT 'Dónde se entregan los equipos',
  contacto VARCHAR(80) NOT NULL COMMENT 'Quién responde por la organización',
  correo VARCHAR(120) NOT NULL,
  personas SMALLINT UNSIGNED NOT NULL COMMENT 'Cuántas personas usarán los equipos',
  motivo VARCHAR(600) NOT NULL COMMENT 'Para qué los necesitan: se publica',
  estado ENUM('sin_confirmar', 'pendiente', 'publicado', 'completo', 'rechazado', 'cerrado') NOT NULL DEFAULT 'sin_confirmar' COMMENT 'sin_confirmar hasta abrir el enlace del correo',
  token_hash CHAR(64) COMMENT 'SHA-256 del enlace de confirmación; el enlace real solo va en el correo',
  token_vence_en DATETIME,
  acepto_politica_en DATETIME NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmado_en DATETIME COMMENT 'Cuándo confirmó su correo',
  decidido_por INT UNSIGNED COMMENT 'Administrador que lo publicó o lo rechazó',
  decidido_en DATETIME COMMENT 'Desde cuándo está publicado',
  motivo_decision VARCHAR(255) COMMENT 'Por qué se rechazó o se cerró',
  terminado_en DATETIME COMMENT 'Cuándo se completó o se cerró',
  PRIMARY KEY (id),
  UNIQUE KEY uq_pedido_codigo (codigo),
  KEY ix_pedido_estado (estado, decidido_en),
  KEY ix_pedido_rut (rut),
  CONSTRAINT fk_pedido_decidido_por FOREIGN KEY (decidido_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Equipos que pide una escuela, junta de vecinos u otra organización';

-- Cuántos equipos de cada categoría pide
DROP TABLE IF EXISTS pedido_item;
CREATE TABLE pedido_item (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  pedido_id INT UNSIGNED NOT NULL,
  categoria_id INT UNSIGNED NOT NULL,
  cantidad SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pedido_item (pedido_id, categoria_id),
  CONSTRAINT fk_pedido_item_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedido (id) ON DELETE CASCADE,
  CONSTRAINT fk_pedido_item_categoria_id FOREIGN KEY (categoria_id) REFERENCES categoria (id)
) ENGINE=InnoDB COMMENT='Cantidad de cada categoría en un pedido';

-- Cada entrega a una organización, firmada, y la confirmación de quien la recibió
DROP TABLE IF EXISTS acta;
CREATE TABLE acta (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  codigo VARCHAR(16) NOT NULL COMMENT 'RTI-D-XXXXXXXX: va impreso con un QR y cualquiera lo puede comprobar',
  pedido_id INT UNSIGNED NOT NULL,
  organizacion VARCHAR(120) NOT NULL COMMENT 'Nombre al entregar: forma parte de lo firmado',
  comuna VARCHAR(60) NOT NULL COMMENT 'Comuna al entregar: forma parte de lo firmado',
  entregada_por INT UNSIGNED NOT NULL,
  entregada_en DATETIME NOT NULL,
  firma VARCHAR(120) COMMENT 'Firma digital ECDSA P-256 (SHA-256) del contenido, en base64',
  recibida_por VARCHAR(80) COMMENT 'Quién confirmó que los equipos llegaron; no es público',
  recibida_en DATETIME,
  mensaje VARCHAR(400) COMMENT 'Lo que la organización les dice a quienes donaron',
  mensaje_oculto BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'El administrador lo quitó de la vista',
  PRIMARY KEY (id),
  UNIQUE KEY uq_acta_codigo (codigo),
  KEY ix_acta_pedido (pedido_id, entregada_en),
  CONSTRAINT fk_acta_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedido (id),
  CONSTRAINT fk_acta_entregada_por FOREIGN KEY (entregada_por) REFERENCES trabajador (id)
) ENGINE=InnoDB COMMENT='Acta firmada de los equipos entregados a una organización';

-- Puntos que una persona dona a un pedido: pagan la reparación de sus equipos
DROP TABLE IF EXISTS aporte;
CREATE TABLE aporte (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  usuario_id INT UNSIGNED COMMENT 'Nulo si la persona eliminó su cuenta',
  pedido_id INT UNSIGNED NOT NULL,
  puntos INT UNSIGNED NOT NULL,
  pesos INT UNSIGNED NOT NULL COMMENT 'CLP que valían esos puntos al donarlos',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_aporte_usuario (usuario_id),
  KEY ix_aporte_pedido (pedido_id),
  CONSTRAINT fk_aporte_usuario_id FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  CONSTRAINT fk_aporte_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedido (id)
) ENGINE=InnoDB COMMENT='Puntos donados a un pedido de la comunidad';

SET FOREIGN_KEY_CHECKS = 1;

-- Datos iniciales
INSERT INTO categoria (nombre, guarda_datos, material_kg) VALUES
  ('Computador', TRUE, 700), ('Celular o tablet', TRUE, 4000), ('Pantalla', FALSE, 50), ('Audio', FALSE, 200),
  ('Periférico', FALSE, 200), ('Cables', FALSE, 2000), ('Otro', FALSE, 100);
INSERT INTO parametro (clave, valor, descripcion) VALUES
  ('umbral_empresa', '20', 'Equipos desde los que se retira en la empresa'),
  ('nivel_retiro', '80', 'Nivel (%) que marca un punto para retiro'),
  ('dias_sin_retiro', '14', 'Días sin retiro que marcan un punto'),
  ('ajuste_maximo', '20', 'Ajuste de puntos (%) sin aprobación'),
  ('monto_alto_valor', '300000', 'Precio estimado (CLP) que requiere aprobación'),
  ('plazo_empresas_h', '72', 'Horas para responder a una empresa'),
  ('pedido_maximo', '30', 'Equipos que puede pedir una organización en un mismo pedido'),
  ('valor_punto', '10', 'Pesos que vale un punto al canjear, igual en todas las recompensas'),
  ('parte_persona', '25', 'Parte (%) del valor del equipo que recibe la persona en puntos'),
  ('bono_primera', '100', 'Puntos de bienvenida con el primer equipo que da puntos'),
  ('costo_equipo', '2500', 'Costo (CLP) de retirar, recibir y clasificar un equipo'),
  ('costo_borrado', '5000', 'Costo (CLP) de diagnosticar, borrar y certificar un equipo con datos'),
  ('costo_venta', '10', 'Costo (%) de vender: limpieza, garantía y comisión');
