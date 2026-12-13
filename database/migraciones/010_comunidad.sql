-- RenuevaTI · Migración 010: ayuda a la comunidad.
-- Una escuela, una junta de vecinos u otra organización pide los equipos que necesita. El administrador revisa
-- el pedido y lo publica; la gente dona equipos o puntos para él, y cada entrega queda en un acta firmada que
-- la organización confirma.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP). No borra datos.
-- Ejecutar con: mysql -u root --default-character-set=utf8mb4 < database/migraciones/010_comunidad.sql

USE renuevati;

-- Lo que pide una organización. El contacto, el correo, el RUT y la dirección nunca son públicos.
CREATE TABLE IF NOT EXISTS pedido (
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

-- Cuántos equipos de cada categoría pide.
CREATE TABLE IF NOT EXISTS pedido_item (
  id INT UNSIGNED AUTO_INCREMENT NOT NULL COMMENT 'Identificador',
  pedido_id INT UNSIGNED NOT NULL,
  categoria_id INT UNSIGNED NOT NULL,
  cantidad SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pedido_item (pedido_id, categoria_id),
  CONSTRAINT fk_pedido_item_pedido_id FOREIGN KEY (pedido_id) REFERENCES pedido (id) ON DELETE CASCADE,
  CONSTRAINT fk_pedido_item_categoria_id FOREIGN KEY (categoria_id) REFERENCES categoria (id)
) ENGINE=InnoDB COMMENT='Cantidad de cada categoría en un pedido';

-- Cada entrega a una organización: los equipos que llevó, firmada, y la confirmación de quien los recibió.
CREATE TABLE IF NOT EXISTS acta (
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

-- Puntos que una persona dona a un pedido: pagan la reparación de sus equipos.
CREATE TABLE IF NOT EXISTS aporte (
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

-- A qué pedido quiere ayudar quien dona el equipo.
ALTER TABLE equipo
  ADD COLUMN IF NOT EXISTS pedido_id INT UNSIGNED NULL COMMENT 'Pedido que eligió quien lo donó' AFTER puntos_ofrecidos;
ALTER TABLE equipo
  ADD CONSTRAINT fk_equipo_pedido_id FOREIGN KEY IF NOT EXISTS (pedido_id) REFERENCES pedido (id);

-- A qué pedido se entrega, con qué acta salió y cuánto de su reparación pagaron los puntos donados.
ALTER TABLE destino
  ADD COLUMN IF NOT EXISTS pedido_id INT UNSIGNED NULL COMMENT 'Pedido al que se entrega' AFTER motivo_ajuste,
  ADD COLUMN IF NOT EXISTS motivo_pedido VARCHAR(255) NULL COMMENT 'Por qué se eligió otro pedido que el del reparto' AFTER pedido_id,
  ADD COLUMN IF NOT EXISTS fondo_pedido INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP de la reparación que pagaron los puntos donados a ese pedido' AFTER motivo_pedido,
  ADD COLUMN IF NOT EXISTS fondo_comun INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP que pagó lo que sobró de otros pedidos' AFTER fondo_pedido,
  ADD COLUMN IF NOT EXISTS acta_id INT UNSIGNED NULL COMMENT 'Acta con que se entregó' AFTER fondo_comun;
ALTER TABLE destino
  ADD CONSTRAINT fk_destino_pedido_id FOREIGN KEY IF NOT EXISTS (pedido_id) REFERENCES pedido (id);
ALTER TABLE destino
  ADD CONSTRAINT fk_destino_acta_id FOREIGN KEY IF NOT EXISTS (acta_id) REFERENCES acta (id);

-- La recompensa «Aporta a un equipo donado» queda reemplazada por donar puntos a un pedido, que dice a quién
-- ayudan. Se oculta una sola vez y solo si nadie la canjeó; el administrador puede volver a mostrarla.
UPDATE recompensa r SET r.activo = 0
 WHERE r.nombre = 'Aporta a un equipo donado'
   AND NOT EXISTS (SELECT 1 FROM canje c WHERE c.recompensa_id = r.id)
   AND NOT EXISTS (SELECT 1 FROM parametro p WHERE p.clave = 'pedido_maximo');

INSERT IGNORE INTO parametro (clave, valor, descripcion) VALUES
  ('pedido_maximo', '30', 'Equipos que puede pedir una organización en un mismo pedido');
