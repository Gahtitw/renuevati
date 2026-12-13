-- RenuevaTI · Migración 007: alertas inteligentes.
-- El sistema aprende lo normal con sus propios datos (pesos, series, tiempos,
-- declaraciones) y guarda aquí lo que se sale de eso, para que un supervisor lo revise.
-- Se puede ejecutar más de una vez sin problemas en MariaDB (XAMPP).
-- No borra ni cambia nada de lo que ya existe.
-- Ejecutar con: mysql -u root --default-character-set=utf8mb4 < database/migraciones/007_alertas.sql

USE renuevati;

-- No guarda nombres: solo a qué equipo, cuenta o trabajador se refiere. Si ese equipo
-- o esa cuenta se elimina, su alerta también.
CREATE TABLE IF NOT EXISTS alerta (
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
