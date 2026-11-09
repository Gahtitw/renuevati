# CLAUDE.md · Proyecto RenuevaTI

Este archivo es la memoria del proyecto. Léelo completo al empezar cada sesión. Es un documento vivo:
cuando el alcance, una decisión o el estado del trabajo cambie, actualízalo (ver sección 12).

---

## 1. Contexto

**RenuevaTI** es una plataforma web para que personas, pymes y colegios de la Región Metropolitana de Chile
entreguen sus computadores y celulares dados de baja de forma segura. Cada equipo se registra con un
sticker QR, se sigue en cada etapa, se le borran los datos con un certificado verificable (según NIST
SP 800-88) y se le asigna un destino: **donar, vender reacondicionado o por partes, o reciclar**. La idea
del negocio es que nada se bote.

Es el proyecto de título de **Juan Diego Zapata Pacheco**, estudiante de Ingeniería Informática (AIEP),
para el Taller de Proyecto de Especialidad. Trabaja solo. El diseño ya está terminado y está en `docs/`.
Ahora toca programar la **aplicación funcional** (se prueba con datos, equipos propios y usuarios de
prueba, no en operación real).

Juan sabe PHP, HTML, CSS, JavaScript y MySQL (XAMPP). Trabaja con PHP puro sin framework, páginas HTML con
plantillas PHP y un CSS propio. **Prototipo no significa código descartable:** hay que construirlo bien
desde el principio, porque Juan lo tiene que defender ante su profesor y usarlo en una demostración real.

---

## 2. Cómo trabajar con Juan

- Responde siempre en **español de Chile**, claro y sin tecnicismos innecesarios.
- Trabaja en **pasos pequeños**. Al terminar cada paso: explica en pocas líneas qué hiciste y por qué, dile
  cómo probarlo (URL en el navegador) y espera su confirmación antes de seguir con lo siguiente grande.
- Cuando uses algo de PHP que Juan no conozca bien (PDO, sesiones, consultas preparadas, generación de
  PDF/QR, tokens, CSRF), explícalo en 2 o 3 líneas la primera vez. Nada de clases magistrales.
- **Pregunta antes de decidir** cuando algo cambie el alcance, el modelo de datos, el flujo de estados o
  agregue una dependencia nueva. Para detalles menores, decide tú y anótalo en `docs/CAMBIOS.md`.
- **No inventes requisitos.** Si algo no está en `docs/` o es ambiguo, pregunta. Si encuentras una
  contradicción entre documentos, avísale y propone cuál seguir.
- Prefiere lo simple y explicable a lo elegante y complejo. Nada de React, Node.js, ni patrones avanzados
  si no hacen falta. PHP puro + plantillas + JavaScript simple.
- Juan usa **Windows con XAMPP**. Da los comandos para PowerShell o CMD.
- Haz un **commit de Git por cada avance que funcione**, con mensajes en español, cortos y claros
  (ej. `Módulo 1: vincular sticker a un equipo`). Nunca subas `config/.env.php` ni contraseñas.
- Comenta el código en español solo donde ayude a entender una regla de negocio. Nombres del dominio en
  español (`Equipo`, `Entrega`, `Sticker`), siguiendo el diccionario de datos.

---

## 3. Fuentes de verdad (en `docs/`)

Antes de programar una función, revisa lo que dicen estos archivos sobre ella:

| Archivo | Qué contiene | Cuándo usarlo |
|---|---|---|
| `docs/01_requisitos.md` | 72 requisitos funcionales (RF), 24 no funcionales (RNF), los 13 estados, la tabla de transiciones y el diccionario de datos | Siempre. Es el documento principal |
| `docs/02_casos_de_uso.md` | 42 casos de uso (CU-01 a CU-42) con actor y pasos | Para entender quién hace qué |
| `docs/03_estados.puml` (+ `.png`) | Diagrama de estados del equipo | Al tocar cualquier cambio de estado |
| `docs/04_actividades.puml` (+ `.png`) | Flujo completo del sistema por actor | Para entender el proceso de punta a punta |
| `docs/05_proceso.bpmn` (+ `.png`) | Proceso de negocio en BPMN (Bizagi) | Contexto del negocio |
| `docs/06_datos/` | `schema.sql` (26 tablas, probado en MariaDB), `diccionario.json`, diagrama ER | Al crear o cambiar tablas |
| `docs/07_casos_de_uso_diagramas/` | Diagramas UML de casos de uso por actor | Contexto |
| `docs/08_wireframes/` | Las pantallas en HTML (se abren en el navegador). El código de cada pantalla (P01, U02a, O01a, TE02b…) es el que citan los requisitos | Al construir cada vista: respeta campos, textos y orden |
| `docs/09_compromisos_academicos.md` | Alcance, objetivos, metas y fechas que Juan comprometió ante su profesor | Para priorizar |
| `docs/CAMBIOS.md` | Registro de decisiones y cambios respecto del diseño | Léelo al empezar; escríbelo al decidir algo |

**Orden de prioridad si hay conflicto:** lo que Juan diga en la conversación > `docs/CAMBIOS.md` >
`docs/09_compromisos_academicos.md` > `docs/01_requisitos.md` > wireframes > demás diagramas.

Los wireframes son una guía de estructura y contenido, no un diseño final. Sus estilos (gris sobrio,
botones oscuros, tarjetas con borde) sirven de base para el CSS del proyecto. Los datos entre corchetes
(`[n]`, `[fecha]`) son marcadores.

---

## 4. Alcance

El diseño completo (72 RF) es más grande que lo que Juan comprometió para el semestre. Trabaja por
prioridades. **Esta sección puede cambiar en cualquier momento** (ver sección 12).

### 4.1 Prioridad 1: comprometido ante el profesor (objetivo específico 1, vence el 4-12-2026)

Base del sistema (necesaria para todo lo demás):
- Proyecto PHP, conexión a MySQL/MariaDB con PDO, configuración por `config/.env.php` (no sube al repo),
  zona horaria America/Santiago, idioma español con formatos chilenos (RNF-16, RNF-21).
- Cuentas y roles: persona, empresa, operario, técnico, supervisor y administrador.
  RF-01, RF-02, RF-03 (correo de confirmación: en desarrollo se guarda en un archivo de log o se muestra
  en pantalla), RF-04, RF-05, RF-08, RF-09.
- Contraseñas con `password_hash()` usando `PASSWORD_ARGON2ID` o `PASSWORD_BCRYPT` (RNF-01), tokens CSRF
  en todos los formularios POST (RNF-03), expiración de sesión PHP (RNF-04), tokens de un solo uso
  guardados como hash en la base (RNF-05).
- Registro de actividad de solo agregar (RF-71, RNF-10) y validación de transiciones en un solo lugar
  (RF-70, RNF-23).
- El **administrador tendrá páginas propias en `admin/`** para lo que no tenga pantalla en otro módulo
  (puntos de acopio, trabajadores, empresas pendientes, parámetros, categorías, reportes).

**Módulo 1 · Registro de equipos con QR** (pantallas U01, U02a, U02b, U02c, U03, U04):
RF-16 (versión simple del panel), RF-17, RF-18, RF-19 (solo agregar a mano; el CSV va en prioridad 2),
RF-21, RF-22, RF-23, RF-24, RF-25. Necesita stickers: RF-31 y RF-32 (generar lote de stickers con códigos
únicos y PDF para imprimir con QR).

**Módulo 2 · Recepción por lote** (pantallas O01a, O01b, O01c, O01d, O02, parte de A04):
RF-36 y RF-38 (programar y confirmar el retiro de un punto: crea el lote y pasa equipos a En traslado),
RF-39, RF-40, RF-41, RF-42, RF-43, RF-44, RF-45, RF-46, RF-47, RF-48, RF-66 (reportes en página admin),
RF-59 y RF-60 (supervisor resuelve retenidos, pantalla S02).

**Módulo 3 · Borrado con certificado** (pantallas TE01, TE02a, TE02b, TE02d, P02):
RF-49, RF-50 (formulario manual), RF-51, RF-52 (certificado con código único, QR y PDF), RF-53,
RF-12 (verificación pública), RF-26 (descarga del PDF), RNF-07, RNF-11, RNF-12.
**Importante:** el sistema **no borra discos**. El técnico usa una herramienta externa y el sistema
registra el método, la técnica, la herramienta y el resultado, y emite el certificado.

**Módulo 4 · Definición del destino** (pantallas TE02c, TE02e, S01):
RF-54, RF-56 (aprobación por precio de alto valor), RF-58, RF-61. Reglas: Donar no se vende; cuenta
bloqueada o disco destruido solo va a Reciclar; nadie aprueba sus propias solicitudes.

**Pruebas** (sección 10): plan de 30 casos y pruebas automáticas de las reglas principales (RNF-24).

### 4.2 Prioridad 2: si sobra tiempo (no comprometido)

RF-06 (recuperar contraseña), RF-07 (ingreso en dos pasos), RF-19 con CSV, RF-20 y RF-37 (retiro en
empresas), RF-28 (editar cuenta), RF-30 (sello de empresa), RF-33 y RF-34 (anular stickers, nivel de
llenado), RF-62 (panel de impacto), RF-63 y RF-64 con pantalla propia, RF-68 (exportar CSV), RF-69
(búsqueda), RF-72 completo.

### 4.3 Fuera del alcance del semestre (no programar salvo que Juan lo pida)

Puntos y canje (RF-16 saldo, RF-27, RF-55, RF-57, pantalla U05), mapa de puntos de acopio (RF-10),
cifras en vivo del inicio (RF-11), noticias (RF-13, RF-67), RecyclenBot (RF-14), "Empresas que donan"
(RF-15), eliminar cuenta (RF-29), tarea diaria de retiros (RF-35), tienda en línea, pagos, integración
con Mercado Libre, aplicación móvil y despliegue en producción con HTTPS.

Aunque estén fuera, **el modelo de datos los considera** (por ejemplo, `modalidad` donar o ganar puntos
se guarda igual). No borres tablas ni campos por estar fuera del alcance.

---

## 5. Stack y decisiones técnicas

- **PHP 8.1 o superior** con extensiones `pdo_mysql`, `gd`, `mbstring` (todas vienen con XAMPP).
- **Base de datos:** MySQL 8 o MariaDB con `utf8mb4` (RNF-21). Juan usa XAMPP. Antes de crear la base,
  confirmar la versión de MariaDB de su XAMPP (`SELECT VERSION()` en phpMyAdmin).
- Conexión: PDO con consultas preparadas. **Nunca SQL armado concatenando strings.**
- Configuración y secretos en `config/.env.php` (no se sube al repo). Incluye un `config/.env.example.php`
  con las mismas claves pero sin valores reales.
- Hash de contraseñas: `password_hash()` con `PASSWORD_ARGON2ID`. Si Argon2 no está disponible en el
  XAMPP de Juan, usar `PASSWORD_BCRYPT`. Nunca MD5 ni SHA-1.
- QR: librería `phpqrcode` (un solo archivo PHP, sin Composer, se copia en `libs/phpqrcode/`).
- PDF (stickers y certificado): `FPDF` (sin Composer, se copia en `libs/fpdf/`).
- Lectura de QR con la cámara (U02b): librería JS `html5-qrcode`, copiada en `assets/js/` (sin depender
  de internet). La cámara exige HTTPS salvo en `localhost`.
- Lector de código de barras USB en recepción (O01a): actúa como teclado, basta un `<input>` con foco
  (RNF-20).
- Frontend: HTML con plantillas PHP (`include 'includes/header.php'`), un CSS propio basado en los
  wireframes y JavaScript simple. Responsivo desde 360 px (RNF-14). Accesible: etiquetas en campos,
  contraste, navegación con teclado (RNF-15).
- Librerías en `libs/` (sin Composer), para que Juan pueda copiar la carpeta a cualquier XAMPP sin pasos
  extra.
- **Sin frameworks de PHP** (ni Laravel, ni Slim, ni Symfony). Arquitectura de páginas simples: cada URL
  corresponde a un archivo `.php`. Lógica compartida en `includes/`.

**Decisiones de diseño permitidas** (regístralas en `docs/CAMBIOS.md` cuando las tomes):
- Adaptar el modelo de datos al ORM de PHP (PDO). Usar una tabla `usuario` con campo `tipo` y `rol` en vez
  de tablas separadas por actor, para simplificar el login. Mantener los mismos datos y reglas del
  diccionario.
- Crear las tablas ejecutando `docs/06_datos/schema.sql` en phpMyAdmin, o con un script PHP de instalación.
- El `schema.sql` del diseño es la referencia; si hay que adaptar algo para PHP/PDO, anotarlo en
  `CAMBIOS.md`.

---

## 6. Estructura sugerida

Propónsela a Juan al inicio y ajústala si él prefiere otra:

```
renuevati/                ← esta carpeta va dentro de htdocs/ de XAMPP
├─ CLAUDE.md
├─ docs/                  ← diseño (no se borra; se actualiza si cambia algo)
├─ config/
│   ├─ db.php             ← conexión PDO
│   ├─ sesion.php         ← iniciar sesión, verificar rol, expiración
│   ├─ constantes.php     ← prefijos de códigos, rutas, etc.
│   └─ .env.php           ← credenciales reales (NO va al repo)
├─ includes/
│   ├─ header.php
│   ├─ footer.php
│   ├─ funciones.php      ← helpers: generar código, formatear RUT, etc.
│   └─ transiciones.php   ← máquina de estados central (ver sección 7)
├─ cuentas/               ← login.php, logout.php, registro.php, confirmar.php
├─ equipos/               ← declarar.php, mis-equipos.php, detalle.php, sticker.php
├─ logistica/             ← lotes-stickers.php, generar-pdf-stickers.php, retiros.php
├─ recepcion/             ← recibir.php, sin-sticker.php, clasificar.php, pendientes.php
├─ tecnico/               ← cola.php, diagnostico.php, borrado.php, certificado.php, destino.php
├─ supervisor/            ← aprobaciones.php, retenidos.php
├─ admin/                 ← panel.php, trabajadores.php, empresas.php, puntos-acopio.php,
│                            parametros.php, categorias.php, reportes.php, reportados.php
├─ publico/               ← index.php (inicio), verificar.php
├─ assets/
│   ├─ css/estilos.css
│   ├─ js/main.js
│   ├─ js/html5-qrcode.min.js
│   └─ img/
├─ libs/
│   ├─ phpqrcode/         ← generación de QR
│   └─ fpdf/              ← generación de PDF
├─ scripts/
│   └─ cargar_demo.php    ← datos de prueba
├─ tests/                 ← pruebas automáticas (PHPUnit)
├─ config/.env.example.php
├─ .gitignore
└─ README.md
```

---

## 7. Máquina de estados del equipo (regla central)

Todo cambio de estado pasa por **`includes/transiciones.php`** que:
1. revisa que la transición esté en esta tabla y que el rol pueda hacerla,
2. cambia el estado en la base de datos,
3. guarda una fila en `historial_estado`,
4. guarda una fila en `registro_actividad`.

Ninguna página cambia `equipo.estado` directamente. El servidor rechaza cualquier transición que no esté
aquí, aunque llegue una petición armada a mano (RF-70).

| Desde | Acción [condición] | Hacia | Pantalla |
|---|---|---|---|
| (inicio) | Declarar equipo | Declarado | U02a |
| (inicio) | Registrar sin sticker [sin coincidencia de serie] | Recibido | O01d |
| Declarado | Vincular sticker | En punto de acopio | U02b |
| Declarado | Confirmar retiro de empresa | En traslado | A04 |
| Declarado | Eliminar [sin sticker] | (se borra) | U03 |
| En punto de acopio | Confirmar retiro del punto | En traslado | A04 |
| En traslado | Escanear sticker | Recibido | O01a |
| Declarado, En punto de acopio o En traslado | Llega sin sticker [la serie calza] | Recibido | O01d |
| En traslado | Cerrar recepción [no escaneado] | No recibido (final) | O01a |
| Recibido | Coincide con reporte, o retener a mano | Retenido | O01a, O01b, O01c |
| Retenido | Liberar (con motivo) | Recibido | S02 |
| Retenido | Entregar a Carabineros o PDI (N° de parte) | Entregado a la policía (final) | S02 |
| Recibido | Clasificar [la categoría guarda datos] | Por diagnosticar | O01b |
| Recibido | Clasificar [la categoría no guarda datos] | Por definir destino | O01b |
| Por diagnosticar | Coincide con reporte, o retener a mano | Retenido | TE02a |
| Por diagnosticar | Guardar diagnóstico [tiene disco con datos] | Por borrar | TE02a |
| Por diagnosticar | Guardar diagnóstico [sin disco] | Por definir destino | TE02a |
| Por borrar | Borrado completo → generar certificado | Por definir destino | TE02b |
| Por borrar | Borrado falló → solo se permite Destruir | Por borrar | TE02b |
| Por definir destino | Confirmar [ajuste > ±20 % o precio de alto valor] | Esperando aprobación | TE02c |
| Por definir destino | Confirmar [dentro de la regla] | Con destino | TE02c |
| Esperando aprobación | Aprobar | Con destino | S01 |
| Esperando aprobación | Rechazar (supervisor) o cancelar (técnico) | Por definir destino | S01, TE02e |
| Con destino | Marcar salida (donado, vendido o reciclado) | Finalizado (final) | TE02c |

Lo que ve el usuario (U03, U04): igual que el estado, salvo **Retenido → "En revisión"** (sin motivo,
RNF-08), **Entregado a la policía → "Proceso cerrado"** y **Esperando aprobación → "Por definir destino"**.
La cuenta bloqueada (iCloud o Google) no es un estado: es un atributo del equipo que obliga a reciclar.
Mientras un equipo está Retenido no se clasifica, diagnostica, borra ni recibe destino (RF-48).

---

## 8. Reglas de negocio que no se pueden olvidar

- **Valores configurables, nunca fijos en el código (RNF-22):** tabla `parametro` con `umbral_empresa`
  (20), `nivel_retiro` (80), `dias_sin_retiro` (14), `ajuste_maximo` (20), `monto_alto_valor` (300000) y
  `plazo_empresas_h` (72). Categorías iniciales: Computador y Celular o tablet guardan datos; Pantalla,
  Audio, Periférico, Cables y Otro no.
- **Códigos únicos (RNF-11):** sticker `RTI-ST-`, sticker interno `RTI-IN-`, certificado `RTI-C-`, entrega
  `E-`, lote `L-`. Sin caracteres que se confundan (0, O, 1, I).
- **Empresas:** siempre modalidad Donar. Quedan Pendientes tras confirmar el correo y no pueden declarar
  equipos hasta que el administrador las apruebe (RF-04). RUT con dígito verificador válido y no repetido.
- **Sticker (RF-21):** debe existir, estar libre y no estar anulado. El punto de acopio sale del lote del
  sticker.
- **Equipos reportados (RF-44):** comparar serie o IMEI con los reportes vigentes al recibir, al registrar
  sin sticker y al diagnosticar. Si coincide: Retenido, alerta en pantalla y aviso al supervisor. Al
  usuario solo se le muestra "En revisión".
- **Sin sticker (RF-42):** si la serie calza con un equipo declarado que aún no llega, se asocia a esa
  entrega y se anula su sticker anterior; si no calza, se crea como donación anónima (sin dueño, sin
  correos).
- **Borrado (RF-51):** métodos NIST SP 800-88 Rev. 2: Limpiar, Purgar o Destruir. Si falla, solo se permite
  Destruir. Con resultado completo se genera el certificado y se avisa al dueño (RF-52).
- **Verificación pública (RF-12, RNF-07):** muestra código, fecha, equipo, serie parcialmente oculta,
  método, técnica y técnico. Nunca datos del dueño.
- **Destino (RF-54):** Donar no se vende. Cuenta bloqueada o disco destruido → solo Reciclar. Si el destino
  es Vender, se pide precio estimado; sobre `monto_alto_valor` necesita aprobación del supervisor.
- **Aprobaciones (RF-61):** nadie aprueba sus propias solicitudes.
- **Registro de actividad (RF-71, RNF-10):** quién, rol, acción, sobre qué, valor antes y después, IP,
  fecha y hora. Solo se agregan filas: ni el admin puede editarlas ni borrarlas.
- **Privacidad (RNF-06):** pedir solo los datos necesarios. Política de privacidad aceptada al registrarse.

---

## 9. Seguridad en el proyecto

- Permisos validados **en el servidor en cada página** según el rol (RF-08). Usar una función central
  `verificar_rol($roles_permitidos)` en `config/sesion.php` que llama cada página al inicio.
- **Solo consultas preparadas con PDO.** Nunca SQL armado concatenando strings del usuario.
- Tokens CSRF en todos los formularios POST: generar en la sesión y validar en el servidor al recibir.
- Variables de configuración (contraseña de BD, claves secretas) solo en `config/.env.php`. Nunca
  credenciales en el repositorio.
- `ini_set('display_errors', 0)` y logs en archivo en producción. En desarrollo se puede dejar encendido
  para depurar, pero no en la demo.
- Bloqueo de 15 minutos tras 5 intentos fallidos de ingreso (RF-05): guardar intentos y tiempo en la BD.
- HTTPS y respaldos (RNF-02, RNF-13) quedan documentados para producción; en XAMPP local no aplican.

---

## 10. Pruebas (compromiso del objetivo específico 1)

- Mantén `docs/pruebas/plan_de_pruebas.md` con **30 casos de prueba** que cubran los cuatro módulos. Cada
  caso: ID (CP-01…), requisito que prueba (RF), pasos, resultado esperado, resultado obtenido, estado
  (Aprobado / Fallido) y fecha. La meta comprometida es **aprobar al menos el 90 % (27 de 30)**.
- Escribe los casos a medida que terminas cada módulo, no al final.
- **Pruebas automáticas (RNF-24)** con **PHPUnit** para: transiciones de estado (permitidas y rechazadas),
  validación de stickers, RUT, generación de códigos, reglas de destino y aprobaciones. Los archivos van
  en `tests/`. Comando: `php vendor/bin/phpunit tests/` (con Composer) o `php phpunit.phar tests/`.
- Un caso clave para el informe: intentar pasar un equipo de "Por borrar" a "Por definir destino" sin
  certificado debe fallar.
- Crea un script de datos de prueba (`php scripts/cargar_demo.php`) con categorías, parámetros, un punto
  de acopio, un lote de stickers, un usuario de cada rol y algunos equipos en distintos estados.

**Validación con usuarios (objetivo específico 2, del 7 al 11-12-2026):** cuando el proyecto esté listo,
ayuda a Juan a preparar `docs/pruebas/guion_usuarios.md`: las dos tareas (declarar un equipo y verificar un
certificado), la hoja de observación (completó sin ayuda: sí/no) y la pregunta de facilidad de uso (1 a 5).
Metas: 80 % sin ayuda y promedio de 4 o más con al menos 5 usuarios.

---

## 11. Plan de trabajo (ajustable)

| Semana | Qué |
|---|---|
| 9 al 15-11 | Entorno, proyecto PHP en XAMPP, Git, conexión a la BD, schema SQL, cuentas y roles, script cargar_demo |
| 16 al 22-11 | Módulo 1: declarar equipos, stickers con PDF y QR, vincular sticker, mis entregas y recorrido |
| 23 al 29-11 | Módulo 2: retiro y lote, recepción, sin sticker, reportes, retención, clasificación. Inicio del Módulo 3 |
| 30-11 al 4-12 | Módulo 3: diagnóstico, borrado, certificado y verificación. Módulo 4: destino y aprobaciones. Ejecutar los 30 casos de prueba |
| 7 al 11-12 | Validación con usuarios y correcciones |

Si una semana se atrasa, avísale a Juan y propón qué recortar de la prioridad 2, nunca de la prioridad 1
sin preguntarle.

---

## 12. Cómo manejar cambios (agregar, quitar o modificar)

El proyecto puede cambiar: el profesor puede pedir algo, Juan puede quitar una función o agregar otra.
Cuando Juan pida un cambio:

1. **Entiende el impacto antes de tocar código.** Dile qué partes afecta: tablas, lógica PHP, páginas,
   CSS, pruebas y documentos. Si afecta la prioridad 1 o las fechas, avísale.
2. **Pide confirmación** si el cambio toca el modelo de datos, la máquina de estados o el alcance.
3. **Haz el cambio de forma ordenada:**
   - Tablas: con un script SQL nuevo o ejecutándolo en phpMyAdmin. Nunca borres datos sin avisar.
   - Estados: modifica solo la tabla central de transiciones (sección 7 y `includes/transiciones.php`) y
     sus pruebas.
   - Valores de negocio: si es un número o umbral, que quede en la tabla `parametro`, no en el código.
   - Funciones que se quitan: sácalas del menú primero. Si Juan confirma que no van más, elimínalas junto
     con sus pruebas y rutas, sin dejar código muerto.
4. **Actualiza la documentación:**
   - Agrega una entrada en `docs/CAMBIOS.md` (fecha, qué cambió, por qué, a qué RF, CU o pantalla afecta).
   - Actualiza las secciones 4, 7, 8 u 11 de este archivo si corresponde.
   - Si el cambio contradice `docs/01_requisitos.md` o los wireframes, no edites esos documentos: anótalo
     en `CAMBIOS.md` y avísale a Juan, porque esos documentos también se entregan en su informe.
5. **Prueba de nuevo:** corre las pruebas automáticas y actualiza los casos de prueba afectados.
6. **Commit** con un mensaje que diga el cambio.

---

## 13. Estado actual del proyecto

> Actualiza esta sección al final de cada sesión de trabajo: qué quedó listo, qué falta y el próximo paso.

- **Fecha de la última actualización:** 09-11-2026
- **Listo:**
  - Estructura completa del proyecto PHP en XAMPP (MariaDB 10.4.32, PHP 8.2.12)
  - `config/` (bootstrap, db, sesion, constantes, .env.php — este último fuera del repo)
  - `includes/` (header con sidebar por rol, footer, funciones, transiciones — máquina de estados completa)
  - `assets/css/estilos.css` (diseño completo con tokens de marca verde/carbón, layout sidebar, auth dos columnas)
  - `assets/js/main.js` (sidebar mobile, pills de categoría, template de equipo, sticker uppercase)
  - `cuentas/` (login, registro, confirmar, logout) — diseño de dos columnas con lateral de marca
  - `publico/` (index con hero + pasos, verificar.php mejorado — búsqueda por GET y POST, serie parcialmente oculta)
  - **Módulo 1 completo:** declarar.php, vincular-sticker.php, declarar-listo.php, detalle.php, mis-equipos.php
  - **Logística stickers:** lotes-stickers.php, generar-pdf-stickers.php (PDF A4 con QR, 20 por página)
  - `libs/` (phpqrcode + FPDF instalados sin Composer)
  - `scripts/cargar_demo.php` (parámetros, categorías, punto de acopio, 4 trabajadores, 1 usuario, 30 stickers)
  - `admin/panel.php`
  - Git inicializado, commits hechos (Módulos 1, 2, 3, 4 y admin)
  - Base de datos importada y datos de demo cargados (verificado en XAMPP)
  - Flujo login → mis-equipos → declarar funcionando (probado en navegador)
  - **Módulo 2 completo:** logistica/retiros.php (RF-36, RF-38), recepcion/recibir.php (RF-39 a RF-48),
    recepcion/sin-sticker.php (RF-42), recepcion/clasificar.php (RF-45 a RF-47),
    recepcion/pendientes.php (O02), supervisor/retenidos.php (RF-59, RF-60)
  - **Módulo 3 completo:** tecnico/cola.php (TE01), tecnico/ficha.php (TE02a+b+c — diagnóstico, borrado,
    certificado PDF con QR), tecnico/descargar-certificado.php, publico/verificar.php (P02, RF-12)
  - **Módulo 4 completo:** destino en tecnico/ficha.php paso 3 (RF-54, RF-56, RF-58),
    supervisor/aprobaciones.php (S01, RF-61)
  - **Páginas admin completas:** trabajadores, empresas, puntos-acopio, parametros (RNF-22),
    categorias, reportados (RF-44), reportes/KPIs (RF-66)
  - storage/certificados/ (directorio para PDFs de certificados, excluido del repo)
- **Próximo paso:** revisar el sistema en el navegador, corregir errores que aparezcan,
  y escribir `docs/pruebas/plan_de_pruebas.md` con los 30 casos de prueba.
- **Pendientes:**
  - `cuentas/registro.php` — actualizar al nuevo diseño de dos columnas (igual que login)
  - `equipos/eliminar.php` — eliminar equipo declarado sin sticker
  - `docs/pruebas/plan_de_pruebas.md` — 30 casos de prueba (compromiso objetivo específico 1)
  - Tests PHPUnit en `tests/`
  - Logos: guardar en `assets/img/logo-marca.png` y `assets/img/logo-completo.png`

---

## 14. Comandos útiles (completar cuando el proyecto exista)

```
# Iniciar XAMPP (Apache + MySQL) desde panel de control XAMPP
# Abrir phpMyAdmin: http://localhost/phpmyadmin

# Crear la base de datos
# Importar docs/06_datos/schema.sql en phpMyAdmin

# Cargar datos de prueba
php scripts/cargar_demo.php

# Ver el proyecto en el navegador
# http://localhost/renuevati/publico/

# Pruebas automáticas (PHPUnit)
php vendor/bin/phpunit tests/

# Git: estado y commit
git status
git add <archivo>
git commit -m "Módulo X: descripción corta"
```
