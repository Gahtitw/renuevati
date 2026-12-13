-- RenuevaTI · Migración 009: puntos justos para la persona y para la empresa.
-- 1 punto vale siempre lo mismo, los puntos siguen al valor del equipo, cada recompensa cuesta lo que
-- vale y los canjes se pueden marcar como usados o anular.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP). No borra datos.
-- Ejecutar con: mysql -u root --default-character-set=utf8mb4 < database/migraciones/009_puntos_justos.sql

USE renuevati;

-- Lo que se necesita para calcular los puntos y la cuenta de cada equipo.
ALTER TABLE destino
  MODIFY COLUMN precio_estimado INT UNSIGNED NULL COMMENT 'CLP a que se vendería: si se vende, o si da puntos y se dona',
  ADD COLUMN IF NOT EXISTS costo_reparacion INT UNSIGNED NULL COMMENT 'CLP que cuesta dejarlo en condiciones' AFTER precio_estimado;

ALTER TABLE movimiento_puntos
  ADD COLUMN IF NOT EXISTS bono INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Puntos de bienvenida, con el primer equipo' AFTER puntos;

ALTER TABLE equipo
  ADD COLUMN IF NOT EXISTS puntos_ofrecidos VARCHAR(60) NULL COMMENT 'Mínimos vigentes al declararlo (categoria:funciona/reparar/reciclaje): se respetan' AFTER modalidad;

ALTER TABLE categoria
  ADD COLUMN IF NOT EXISTS material_kg INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP que se recuperan por kilo al reciclar';

-- Cuánto le cuesta cada recompensa a RenuevaTI: de ahí salen los puntos.
ALTER TABLE recompensa
  ADD COLUMN IF NOT EXISTS costo INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'CLP que le cuesta a RenuevaTI: puntos = costo / valor del punto' AFTER categoria;

-- Quién atendió un canje, cuándo y por qué.
ALTER TABLE canje
  ADD COLUMN IF NOT EXISTS anulado_en DATETIME NULL AFTER usado_en,
  ADD COLUMN IF NOT EXISTS atendido_por INT UNSIGNED NULL COMMENT 'Trabajador que lo marcó usado o lo anuló' AFTER anulado_en,
  ADD COLUMN IF NOT EXISTS motivo VARCHAR(200) NULL COMMENT 'Por qué se anuló' AFTER atendido_por;
ALTER TABLE canje
  ADD CONSTRAINT fk_canje_atendido_por FOREIGN KEY IF NOT EXISTS (atendido_por) REFERENCES trabajador (id);

-- Nuevo motivo: con esos puntos RenuevaTI quedaría perdiendo.
ALTER TABLE solicitud_aprobacion
  MODIFY COLUMN motivo ENUM('ajuste', 'alto_valor', 'perdida') NOT NULL;

-- Valores de partida. Son supuestos: el administrador los cambia en «Economía de los puntos».
INSERT IGNORE INTO parametro (clave, valor, descripcion) VALUES
  ('valor_punto',   '10',   'Pesos que vale un punto al canjear, igual en todas las recompensas'),
  ('parte_persona', '25',   'Parte (%) del valor del equipo que recibe la persona en puntos'),
  ('bono_primera',  '100',  'Puntos de bienvenida con el primer equipo que da puntos'),
  ('costo_equipo',  '2500', 'Costo (CLP) de retirar, recibir y clasificar un equipo'),
  ('costo_borrado', '5000', 'Costo (CLP) de diagnosticar, borrar y certificar un equipo con datos'),
  ('costo_venta',   '10',   'Costo (%) de vender: limpieza, garantía y comisión');

UPDATE categoria SET material_kg = CASE nombre
    WHEN 'Computador' THEN 700 WHEN 'Celular o tablet' THEN 4000 WHEN 'Pantalla' THEN 50
    WHEN 'Audio' THEN 200 WHEN 'Periférico' THEN 200 WHEN 'Cables' THEN 2000 ELSE 100 END
 WHERE material_kg = 0;

-- Recompensas: cada una cuesta en puntos lo que vale (costo / 10). Solo se tocan las que siguen con su precio anterior.
UPDATE recompensa SET costo = 3000, puntos = 300 WHERE nombre = 'Café de grano' AND costo = 0;
UPDATE recompensa SET costo = 7000, puntos = 700 WHERE nombre = 'Árbol nativo plantado' AND costo = 0;
UPDATE recompensa SET costo = 5500, puntos = 550 WHERE nombre = 'Entrada al cine' AND costo = 0;
UPDATE recompensa SET costo = 5000, puntos = 500 WHERE nombre = 'Gift card de $5.000' AND costo = 0;
UPDATE recompensa SET costo = 12000, puntos = 1200 WHERE nombre = 'Audífonos reacondicionados' AND costo = 0;
UPDATE recompensa SET nombre = 'Vale de $10.000 en la tienda', descripcion = 'Descuento en un computador o celular reacondicionado por RenuevaTI.', costo = 10000, puntos = 1000
 WHERE nombre = '20 % en equipos reacondicionados' AND costo = 0;
UPDATE recompensa SET costo = puntos * 10 WHERE costo = 0;

-- Dos recompensas chicas, para que la primera entrega ya alcance para algo (en una instalación nueva las carga datos_demo.php).
INSERT INTO recompensa (nombre, descripcion, categoria, costo, puntos, icono, orden)
  SELECT 'Carga Bip! de $2.000', 'Para el Metro y los buses de Santiago.', 'Transporte', 2000, 200, 'bus-front', 0 FROM DUAL
   WHERE NOT EXISTS (SELECT 1 FROM recompensa WHERE nombre = 'Carga Bip! de $2.000') AND EXISTS (SELECT 1 FROM recompensa WHERE nombre = 'Café de grano');
INSERT INTO recompensa (nombre, descripcion, categoria, costo, puntos, icono, orden)
  SELECT 'Aporta a un equipo donado', 'Pones $1.000 para reparar un computador que se dona a un estudiante.', 'Solidaria', 1000, 100, 'heart', 9 FROM DUAL
   WHERE NOT EXISTS (SELECT 1 FROM recompensa WHERE nombre = 'Aporta a un equipo donado') AND EXISTS (SELECT 1 FROM recompensa WHERE nombre = 'Café de grano');

-- Orden de la lista: de la más barata a la más cara (solo si nadie lo cambió antes).
UPDATE recompensa SET orden = 1 WHERE nombre = 'Carga Bip! de $2.000' AND orden = 0;
UPDATE recompensa SET orden = 2 WHERE nombre = 'Café de grano' AND orden = 1;
UPDATE recompensa SET orden = 3 WHERE nombre = 'Gift card de $5.000' AND orden = 5;
UPDATE recompensa SET orden = 4 WHERE nombre = 'Entrada al cine' AND orden = 3;
UPDATE recompensa SET orden = 5 WHERE nombre = 'Árbol nativo plantado' AND orden = 2;
UPDATE recompensa SET orden = 6 WHERE nombre = 'Vale de $10.000 en la tienda' AND orden = 4;
UPDATE recompensa SET orden = 7 WHERE nombre = 'Audífonos reacondicionados' AND orden = 6;
UPDATE recompensa SET orden = 8 WHERE nombre = 'Aporta a un equipo donado' AND orden = 9;
