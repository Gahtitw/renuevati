# RenuevaTI

Plataforma web que recibe computadores y celulares en desuso, borra sus datos con un certificado
verificable y les da una segunda vida. Proyecto de título. PHP 8.2 puro, MySQL/MariaDB (XAMPP),
HTML, CSS y JavaScript sin frameworks.

## ¿Dónde está…? (mapa rápido)

La regla es simple: **cada carpeta es un rol**, y la lógica de todos está en `app/`. En el código, mis notas empiezan
con `// --`: busca eso y encuentras qué hace cada archivo y cada sección.

| Carpeta | Qué hay |
|---|---|
| (raíz) | Las páginas públicas: `index.php` (portada), `verificar.php`, `pasaporte.php`, `acta.php`, `comunidad.php`, `laboratorio.php`… |
| `cuenta/` | Crear cuenta, ingresar, recuperar la contraseña |
| `usuario/` | Lo que ve la persona o la empresa: su panel, nueva entrega, mis entregas, mis puntos, mi cuenta |
| `operario/` · `tecnico/` · `supervisor/` · `admin/` | Las pantallas de cada trabajador |
| `interno/` | Lo común de los trabajadores: ingreso en dos pasos, buscador, guía del rol |
| `app/` | El motor: `nucleo/` (arranque, base de datos, seguridad), `servicios/` (la lógica de cada tema), `vistas/` (cómo se dibujan las páginas), `config/` (configuración y lo que sabe el bot), `voz/` (la voz del bot) |
| `api/` | Lo que piden las páginas por detrás: el bot, la voz, los sensores |
| `assets/` | Estilos (`css/`), JavaScript (`js/`), imágenes y librerías |
| `database/` | La base de datos: estructura, datos de prueba, ejemplos (planillas, fotos) y las cuentas de prueba |
| `tareas/` · `pruebas/` · `herramientas/` | Lo que se corre por consola, las pruebas automáticas y el instalador |
| `storage/` | Lo que el sistema guarda: fotos, certificados, correos de prueba, la clave de firma |
| `documentacion/` | Las guías (uso, defensa, instalación) y sus capturas |

| Si me preguntan por… | Pantalla | Lógica |
|---|---|---|
| Declarar un equipo | `usuario/nueva-entrega.php` y `usuario/sticker.php` | `app/servicios/equipos.php` |
| La recepción en la planta | `operario/recepcion.php` | `app/servicios/recepcion.php` |
| El borrado y el certificado | `tecnico/equipo.php` (paso 2) | `app/servicios/taller.php` y `app/servicios/firma.php` |
| Los puntos | `tecnico/equipo.php` (paso 3), `usuario/puntos.php` | `app/servicios/economia.php` y `app/servicios/puntos.php` |
| Los estados del equipo | — | `app/servicios/transiciones.php` |
| Verificar un certificado | `verificar.php` | `app/servicios/firma.php` |
| El pasaporte digital | `pasaporte.php` | `app/servicios/pasaporte.php` |
| La ayuda a la comunidad | `comunidad.php`, `admin/comunidad.php`, `tecnico/entregas.php` | `app/servicios/comunidad.php`, `reparto.php`, `actas.php` |
| El registro encadenado | `admin/registro.php` | `app/nucleo/registro.php` |
| RecyclenBot | `app/vistas/bot.php`, `assets/js/asistente.js` | `app/servicios/asistente.php` (lo que sabe: `app/config/asistente.php`) |
| La voz del bot | — | `app/servicios/voz.php`, `api/voz.php` |
| Las alertas inteligentes | `supervisor/alertas.php` | `app/servicios/alertas.php` |
| El laboratorio forense | `laboratorio.php` | `assets/js/laboratorio.js` y `forense-motor.js` |
| El menú de cada rol | — | `app/vistas/interno.php` |
| La configuración | — | `app/config/config.php` |

## Cómo instalarlo en otro computador

**Con el instalador (Windows).** En este computador, con MySQL encendido:
`powershell -ExecutionPolicy Bypass -File herramientas\armar-instalador.ps1`. Deja en el Escritorio
`RenuevaTI-instalador.zip` con el sitio, la base con los datos de demostración y `INSTALAR.bat` (unos 85 MB). Con
`-Liviano` deja `RenuevaTI-liviano.zip`, de unos 25 MB: igual, pero sin la voz neuronal del bot, para plataformas que
piden menos de 30 MB. En el otro
computador, con XAMPP 8.2 instalado, se descomprime y se hace doble clic en `INSTALAR.bat`: busca XAMPP, le agrega a
MySQL el ajuste de estabilidad (`console` en `my.ini`), enciende MySQL y Apache, carga la base, copia el sitio a
`htdocs\renuevati`, pone al día las fechas y corre las pruebas. Si ya había uno, pregunta y guarda una copia antes de
reemplazarlo. El paso a paso para quien lo instala está en `documentacion/COMO_INSTALAR.md` (va en el paquete como
`LEEME-COMO-INSTALAR.html`); el instalador es `herramientas/instalador/instalar.ps1`.

**En Mac**, el mismo paquete trae `INSTALAR-MAC.command` (bash, para XAMPP de macOS): se ejecuta en la Terminal con `bash INSTALAR-MAC.command` y hace lo mismo, salvo la voz natural del bot, que es solo para Windows.

**A mano, con la base vacía o en Linux:**

1. Copia la carpeta dentro de `C:\xampp\htdocs\` (o crea un enlace) y enciende Apache y MySQL.
2. Crea la base: en phpMyAdmin, pestaña Importar, elige `database/schema.sql`.
   **Cuidado:** ese archivo borra y vuelve a crear las tablas. Úsalo solo en una instalación
   nueva; si ya tienes datos, haz antes un respaldo (`tareas/respaldo.php`).
   (Si la base ya existía del diseño original, importa en orden los archivos de `database/migraciones/`.)
3. Copia `app/config/config.local.ejemplo.php` como `app/config/config.local.php` y completa
   los datos de la base y la clave secreta.
4. Elige cómo partir:
   - Con datos de demostración (cuentas de todos los roles, equipos, certificados, noticias y pedidos de la comunidad):
     `C:\xampp\php\php.exe database\datos_demo.php`
   - Con la base vacía, crea el primer administrador y luego, desde su cuenta, los demás
     trabajadores y la tabla de puntos:
     `C:\xampp\php\php.exe tareas\crear-administrador.php "Nombre Apellido" correo@empresa.cl`
5. Abre <http://localhost/renuevati/> y revisa que todo esté en orden en
   <http://localhost/renuevati/herramientas/comprobar.php>.

Al mover el proyecto a otro computador, copia también `storage/claves/`: ahí está la clave con
que se firman los certificados y los pasaportes (no se sube a git). Si se pierde, los ya emitidos
dejan de poder comprobarse.

## Estructura

```
renuevati/
├─ index.php, verificar.php, pasaporte.php, laboratorio.php, noticias.php, noticia.php   páginas públicas
├─ puntos-acopio.php, recompensas.php, empresas.php        el detalle que antes cargaba la portada
├─ comunidad.php, pedir-ayuda.php, seguir-pedido.php, acta.php, ayudar.php   ayuda a la comunidad
├─ contacto.php, privacidad.php, terminos.php, accesibilidad.php, error.php
├─ manifest.webmanifest, sw.js, sin-conexion.php           app instalable (PWA)
├─ api/           sensores de llenado (sensor.php), asistente RecyclenBot (asistente.php), revisión
│                 de series (serie.php) y llaves de acceso (llave.php)
├─ cuenta/        ingresar, crear, confirmar, reenviar, recuperar, restablecer, salir
├─ interno/       ingreso de trabajadores en dos pasos (contraseña + código) o con llave de acceso,
│                 buscador, ficha interna del equipo y mis llaves
├─ operario/      recepción en planta: leer stickers, equipos sin sticker, retener,
│                 clasificar, pendientes y cierre del lote
├─ tecnico/       taller: cola de trabajo, ficha del equipo (diagnóstico, borrado, destino
│                 y puntos), entregas a la comunidad, retener, certificado y etiqueta del pasaporte en PDF
├─ supervisor/    aprobaciones de los técnicos, equipos retenidos y alertas inteligentes
├─ admin/         pantallas del administrador: panel de impacto, trabajadores, empresas,
│                 puntos y configuración, economía de los puntos, canjes, ayuda a la comunidad, acopio/stickers/retiros,
│                 reportados, noticias y registro
├─ usuario/       zona de persona y empresa: panel, nueva entrega (3 pasos), mis entregas,
│                 detalle del equipo, certificado, mis puntos, canje, donar puntos y mi cuenta
├─ herramientas/  bandeja de correos simulados (solo en desarrollo y desde este computador), comprobación de la
│                 instalación y guiones para llevar el proyecto a otro computador
├─ tareas/        consola: revisión diaria, respaldo de la base, crear el primer administrador,
│                 firmar certificados antiguos, emitir pasaportes, simular sensores y poner al día los
│                 datos de prueba antes de una presentación
├─ pruebas/       pruebas automáticas de las reglas principales (consola)
├─ archivos/      fotos subidas de noticias y recompensas (solo se sirven imágenes)
├─ app/           código que NO se sirve por la web
│   ├─ config/    configuración, preguntas frecuentes y conocimiento del asistente (asistente.php)
│   ├─ nucleo/    arranque, base de datos, sesión, seguridad, validación, correo, registro
│   ├─ servicios/ lógica de negocio: cuentas, mi_cuenta, equipos, transiciones (estados),
│   │             puntos (saldo y canje), economia (cuánto da cada equipo y la cuenta de la empresa), empresas, logistica (puntos de acopio, stickers y
│   │             retiros), recepcion (operario), taller (técnico), supervision, admin, imagenes, pdf y publico (consultas
│   │             del sitio público); comunidad (pedidos y puntos donados), reparto (a quién va cada equipo) y actas;
│   │             firma (certificados), pasaporte, webauthn (llaves de acceso), alertas,
│   │             estadistica, series, sensores (lecturas y predicción), rutas, gemelo y asistente (RecyclenBot)
│   ├─ libs/      FPDF y phpqrcode, para las hojas de stickers y etiquetas en PDF
│   └─ vistas/    plantilla pública, marco de la zona de usuario (app.php), marco interno
│                 (interno.php), RecyclenBot y correos
├─ assets/        css (renuevati = base, publico, app = zona de usuario, interno), js e imágenes
├─ database/      schema.sql, migraciones y datos de demostración
└─ storage/       correos simulados, registros de errores, certificados, fotos de equipos, respaldos
                  y la clave de firma (claves/)
```

Los cambios de estado de un equipo pasan siempre por `equipo_cambiar_estado()` en
`app/servicios/transiciones.php`, que revisa la tabla de transiciones permitidas.

## Innovación técnica

Piezas chicas que, juntas, hacen que el sistema sea **inteligente** (entiende preguntas escritas
con palabras propias, sabe cuándo pasar el camión y por dónde) y **verificable** (nadie puede
alterar un certificado o el registro sin que se note). Todas están probadas en `pruebas/ejecutar.php`.

| Pieza | Qué hace | Dónde verla |
|---|---|---|
| **Ayuda a la comunidad** (reparto justo con método de divisores, actas firmadas y fondo de puntos) | Una escuela, una junta de vecinos u otra organización pide los equipos que necesita, sin crear cuenta; confirma su correo, el administrador revisa y el pedido se publica con su avance. La gente dona su equipo o sus puntos para ella. El sistema decide a quién va cada equipo con una regla que se puede calcular a mano: lo que eligió quien dona; si no, quien todavía no tiene ninguno de ese tipo; si no, personas ÷ (equipos que ya tiene + 1), sin pasar de lo que pidió (D'Hondt con tope). El técnico puede elegir otra, con un motivo que queda registrado. Cada entrega sale con un acta que lleva la huella del pasaporte de cada equipo, se firma con ECDSA P-256, se ancla en el registro encadenado y la organización la confirma con un mensaje que les llega a quienes ayudaron. Los puntos donados son un fondo que paga las reparaciones; lo que sobra ayuda a otro pedido. | `comunidad.php`, `pedir-ayuda.php`, `seguir-pedido.php`, `acta.php`, `usuario/aportar.php`, `admin/comunidad.php` y `tecnico/entregas.php` |
| **Laboratorio forense** (FAT16, file carving, entropía, chi cuadrado, AES y muestreo estadístico) | Demuestra en vivo que formatear no borra. Un disco FAT16 real de 16 MB dentro del navegador se llena con archivos (también los de quien mira), se elimina o formatea como lo hace Windows, y se recupera por el directorio y por firmas (JPG, PNG, GIF, PDF, Office, MP4 y texto, siguiendo la estructura de cada formato). Muestra cada bloque según su entropía, sus bytes en hexadecimal y los datos personales que quedan a la vista (RUT con dígito verificador, correos, claves, tarjetas con Luhn), siempre tapados. Después aplica Limpiar (ceros) o Purgar (cifrado AES-256 con la clave destruida) y lo comprueba con muestreo al azar y su cota de confianza, chi cuadrado y SHA-256. También abre imágenes de un pendrive real. Todo en un Web Worker, sin librerías ni servidor. | `laboratorio.php`. No está en el menú: se abre desde «Míralo en vivo», en la portada, y desde las preguntas sobre el borrado |
| **Economía de los puntos** (modelo económico y simulador) | Puntos justos para la persona sin que la empresa pierda: 1 punto vale siempre lo mismo, la persona recibe una parte fija del valor de su equipo con un mínimo garantizado, se respeta lo ofrecido al declararlo y cada recompensa cuesta lo que vale. El técnico ve la cuenta del equipo mientras escribe y, si RenuevaTI pierde, lo aprueba un supervisor. El administrador ve el reparto real, el punto de equilibrio y prueba otra parte con los equipos ya entregados. | `recompensas.php`, `admin/economia.php` y `tecnico/equipo.php` |
| **Asistente con IA propia** (RecyclenBot, procesamiento de lenguaje natural) | Entiende preguntas escritas con palabras propias, con errores de tipeo, sinónimos y chilenismos, y responde con datos reales: verifica un certificado y su firma, busca el punto de acopio más cercano (por comuna o ubicación), calcula los puntos de un equipo, lista recompensas y, si la persona ingresó, resume sus equipos. Recuerda el tema ("¿y en Maipú?"). Programado en PHP sin servicios externos: normalización, expresiones, corrección por distancia de Levenshtein, sinónimos, enmascarado de entidades, TF-IDF con palabras y trigramas, y similitud coseno combinando vecino más cercano y centroide (Rocchio). Cada respuesta muestra «¿Cómo lo entendí?» paso a paso. **Se le puede hablar**: la pregunta se dicta con el micrófono (reconocimiento de voz del navegador, Web Speech API) y la respuesta se escucha con una **voz neuronal natural, sin internet**: Piper (red neuronal VITS, MIT) corre en el servidor con la voz es_MX-claude-high (Apache 2.0); `api/voz.php` arma el audio y lo guarda en caché (`app/servicios/voz.php`, `app/voz/`). Con internet también se pueden elegir las voces naturales de Edge (como Catalina, de Chile); si algo falla, lee con las voces del navegador. **Entrenamiento**: 42 temas (uno es «fuera de tema», para no inventar respuestas), 482 frases de ejemplo, sinónimos de marcas y chilenismos. Se mide con baterías que nunca se usaron para entrenar (`tareas/evaluar-asistente.php`): en la segunda ronda (dic. 2026) pasó del 64 % al 86 % en una, y en la validación final acertó el 82 % de 49 preguntas nuevas. | El botón «¿Tienes dudas?» de cualquier página pública o de usuario (el micrófono aparece en Chrome y Edge) |
| **La IA reconoce el equipo en una foto** (visión por computador, red neuronal convolucional) | Al declarar un equipo, la persona toca «Reconocer con una foto» y la IA sugiere la categoría (la marca sola si está segura; si ya eligió otra, le avisa). El operario la usa al registrar un equipo que llegó sin sticker y, al clasificar, la IA revisa la foto guardada y avisa si no calza con lo declarado (marca con «IA» la categoría que ve). Corre en el mismo navegador con TensorFlow.js y MobileNet v2 entrenada con ImageNet (3,5 millones de parámetros): la foto no se envía a ningún servidor para analizarla, y la librería y el modelo se sirven desde el propio sitio. Las clases de ImageNet que son equipos (laptop, cellular telephone, monitor, loudspeaker, computer keyboard…) se traducen a las categorías de RenuevaTI sumando sus probabilidades entre las 5 más altas. «¿Qué vio la red neuronal?» muestra esas 5 clases. | «Reconocer con una foto» en `usuario/nueva-entrega.php` · foto de `operario/sin-sticker.php` · sección «Fotos» de `operario/clasificar.php` |
| **Firma digital de certificados** (ECDSA P-256 + SHA-256, OpenSSL) | Cada certificado se firma al emitirse con la clave privada de RenuevaTI. Si alguien cambia un dato en la base (el método, la serie, una fecha), la verificación pública lo detecta. Cualquiera puede comprobar la firma por su cuenta con OpenSSL, y quien tiene el equipo puede confirmar que el certificado es suyo escribiendo la serie, sin que el sitio la muestre (se compara su HMAC). | `verificar.php` → «Firma digital válida» · el PDF del certificado |
| **Pasaporte digital del equipo** (firma ECDSA + anclaje en la cadena + QR) | Cada equipo que se dona o se vende sale con una etiqueta QR. Quien lo recibe (un estudiante, un colegio, un comprador) la escanea y ve su historia verificada en una sola página: cuándo llegó, su diagnóstico, cómo se borraron sus datos (NIST SP 800-88) y a qué destino fue, sin datos del dueño anterior. El técnico imprime la etiqueta antes de la salida (se reserva el código `RTI-P-`) y, al marcar la salida, el pasaporte se firma y la huella SHA-256 de su contenido se ancla como un movimiento del registro encadenado. La página comprueba las tres cosas: la firma, el anclaje (que el movimiento calce con el anterior y guarde la misma huella) y el certificado de borrado; si alguien cambia un dato en la base, lo muestra en rojo. Cualquiera lo comprueba con OpenSSL y `sha256sum`, o lo lee en JSON. Es la idea del Pasaporte Digital de Producto que la Unión Europea crea con el [Reglamento (UE) 2024/1781](https://eur-lex.europa.eu/eli/reg/2024/1781) de Ecodiseño. | `pasaporte.php` · etiqueta en `tecnico/equipo.php` · `usuario/equipo.php` · pegar un código `RTI-P-` en RecyclenBot |
| **Alertas inteligentes** (detección de anomalías, estadística bayesiana) | El sistema aprende lo normal con sus propios datos y avisa lo que se sale, explicando por qué: un peso que no calza con su categoría, pesos copiados en un lote, series repetidas o a un carácter de una reportada, muchas declaraciones en un día, cuentas que declaran una cosa y entregan otra, borrados demasiado rápidos y ajustes de puntos llamativos. Usa la distribución predictiva (t de Student, modelo normal-gamma inverso) sobre el logaritmo de cada medida, con filtro robusto por mediana y MAD, y colas binomial y beta-geométrica; las series se comparan con Damerau-Levenshtein. Se actualiza solo con cada movimiento (escucha el registro de actividad) y aparece en el panel en vivo. El supervisor marca cada alerta como normal o la confirma y el sistema aprende de eso; nada se bloquea solo y nadie revisa una alerta sobre sí mismo. Al operario le avisa mientras escribe el peso. | `supervisor/alertas.php` · aviso en `operario/recepcion.php` y `operario/sin-sticker.php` |
| **Gemelo digital de los retiros** (simulación Monte Carlo y optimización) | Una copia simulada de los tachos y el camión con los niveles, ritmos y variación que miden los sensores. El administrador mueve la regla (a qué nivel retirar, cada cuántos días, cuánto adelantar) y ve, con 300 futuros simulados, los kilómetros, las horas y el riesgo de que un tacho se llene, comparados con la regla de hoy. «Buscar la mejor regla» prueba 240 combinaciones y propone la que recorre menos sin pasar el riesgo aceptado (frontera de Pareto), y «Reproducir» muestra un futuro en el mapa. Corre en el navegador en un Web Worker; las rutas son exactas (Held-Karp) y todas las reglas se prueban con los mismos números aleatorios. | `admin/gemelo.php`, desde `admin/logistica.php` |
| **Leer la serie con una foto** (OCR con red LSTM y códigos de barras) | El operario, o la persona al declarar, fotografía la etiqueta y el sitio lee la serie o el IMEI en el navegador (la foto no se sube). Primero busca un código de barras; si no hay, quita ruido, aplica un umbral local, endereza y lee el texto en varias pasadas que votan. Un IMEI se reconoce con su dígito verificador (algoritmo de Luhn) y una serie, por lo que tiene al lado («S/N», «Serial»…). Solo la pone sola si está confirmada. Al anotarla avisa si el IMEI no es válido, si calza con la declarada, si ya está en otro equipo o si se parece a la de un equipo reportado. | «Leer con una foto» en `operario/recepcion.php`, `operario/sin-sticker.php` y `usuario/nueva-entrega.php` |
| **Ingreso con huella, rostro o PIN** (passkeys, WebAuthn / FIDO2) — **apagado** desde dic. 2026 (`seguridad.llaves_acceso` en `app/config/config.php`): no se pudo probar sin lector de huella; el código queda listo | Personas, empresas y trabajadores entran sin contraseña; un trabajador, tampoco con el código del correo, porque la llave ya son dos factores. Programado en PHP sin librerías: lectura de CBOR y COSE, claves ECDSA P-256 y RSA (la de Windows Hello), y revisión del desafío de un solo uso, origen, dominio, presencia, verificación de la persona, firma y contador contra copias. La clave privada nunca sale del dispositivo. | `cuenta/ingresar.php`, `interno/ingresar.php`, «Entrar sin contraseña» en `usuario/cuenta.php` e `interno/llaves.php` |
| **Registro de actividad encadenado** (SHA-256) | Cada movimiento guarda un hash calculado con sus datos y el hash del anterior, como una cadena de bloques. Modificar o borrar un movimiento directamente en la base rompe la cadena y el sistema indica cuál. La revisión diaria lo comprueba y avisa a los administradores. | `admin/registro.php` (aviso arriba y sello de cada fila) |
| **Sensores de llenado (IoT)** | Cada punto de acopio puede tener un sensor (por ejemplo, un ESP32 con sensor ultrasónico) que envía su nivel a una API REST con su propia llave, guardada solo como hash. Hay un programa de ejemplo para ESP32. | `admin/punto.php` → «Sensor de llenado» · `api/sensor.php` |
| **Predicción del llenado** (regresión lineal) | Con el historial de cada punto se estima el ritmo de llenado y el día en que llegará al nivel de retiro. Un retiro o una caída brusca reinicia la serie. | `admin/logistica.php`, bajo cada nivel |
| **Ruta óptima del camión** | Ordena las paradas (puntos que requieren retiro y los que se llenarán en 2 días) para recorrer la menor distancia desde la planta: ruta exacta con programación dinámica (Held-Karp) hasta 11 paradas y vecino más cercano + 2-opt con más. Se dibuja en un mapa y se programa con un botón. | `admin/logistica.php` → «Ruta sugerida» |
| **App instalable** (PWA) | El sitio se instala en el celular como una app (manifiesto + service worker). Carga más rápido y, sin conexión, muestra un aviso. Por seguridad nunca guarda páginas con datos personales. | Botón «Instalar la app» en el pie (Chrome o Edge) |
| **Panel en tiempo real** (Server-Sent Events) | El panel del administrador recibe cada movimiento del sistema y cada lectura de un sensor apenas ocurren, sin recargar: la lista «Ahora mismo» crece sola y las cifras del día cambian con una animación. El canal se reconecta solo desde el último evento, no bloquea la sesión mientras está abierto y no la alarga: si nadie usa el panel, la sesión igual vence. | `admin/panel.php` → «Ahora mismo» · `admin/en-vivo.php` |

**Para la defensa** (un solo notebook, en local y sin internet): `documentacion/GUIA_DEFENSA.md` trae el orden sugerido, cómo
comprobar cada pieza y la lista de lo que no se puede probar. Lo que no se ve tiene su prueba en vivo:
cambiar una letra de un certificado, un pasaporte o un acta («Cómo comprobarla»), simular que alguien altera el registro
(«Pruébalo», en `admin/registro.php`) y enviar una lectura de sensor (`admin/punto.php`).

**Sin internet.** Letras, íconos, Leaflet y el lector de códigos son copias locales (`assets/vendor/LEEME.txt`).
Lo único externo son las imágenes del mapa; si no llegan, `assets/js/mapa-base.js` dibuja uno simplificado. El sitio
esconde solo lo que no funcionaría (`data-necesita-internet`): dictado, ubicación y enlaces a Google Maps. Se probó
en Edge cortando la resolución de nombres: 41 páginas y el recorrido completo de la comunidad, sin errores.

**Llevarlo a otro computador:** `herramientas/armar-instalador.ps1` empaqueta el proyecto, la base y la clave de
firma en un .zip; su `INSTALAR.bat` lo deja funcionando en otro XAMPP y corre las pruebas (ver «Cómo instalarlo en
otro computador»).

Para probarlas sin hardware:

```
C:\xampp\php\php.exe tareas\simular-sensores.php     historial de lecturas de prueba (se marcan como simuladas)
C:\xampp\php\php.exe tareas\firmar-certificados.php  una sola vez, para certificados anteriores a la firma
C:\xampp\php\php.exe tareas\emitir-pasaportes.php    una sola vez, para equipos que salieron antes del pasaporte
C:\xampp\php\php.exe tareas\preparar-defensa.php    antes de una presentación: retiros, pedido por revisar y lecturas, al día
C:\xampp\php\php.exe tareas\generar-guia.php        vuelve a armar GUIA_DE_USO.html después de cambiar la guía o sus capturas
```

Enviar una lectura como lo haría un sensor (la llave se crea en la ficha del punto):

```
Invoke-RestMethod -Method Post -Uri 'http://localhost/renuevati/api/sensor.php' `
  -Headers @{ Authorization = 'Bearer rti_s_…' } -ContentType 'application/json' -Body '{"nivel": 72}'
```

Comprobar la firma de un certificado con OpenSSL (los tres archivos se descargan desde la
verificación pública): `openssl dgst -sha256 -verify renuevati-clave-publica.pem -signature RTI-C-XXXXXXXX.firma RTI-C-XXXXXXXX.txt`

**Cómo se mide el asistente.** `pruebas/asistente-bateria.php` tiene dos grupos de preguntas
escritas como las escribe la gente: el de *ajuste* (108 preguntas, se usaron para afinar sinónimos y
frases) y el de *validación* (37 preguntas que nunca se usaron para afinarlo, como el conjunto de
validación de un modelo de aprendizaje automático). La validación es la medida honesta: el
asistente acierta **34 de 37 (92 %)**, en menos de un milisegundo por pregunta. Las 3 fallas
muestran sus límites: preguntas ambiguas ("quiero borrar mis datos de la página") o temas que
no conoce ("dame una receta de pan"). Para enseñarle algo nuevo se agregan frases de ejemplo en `app/config/asistente.php`.

```
C:\xampp\php\php.exe tareas\evaluar-asistente.php     aciertos de cada pregunta y de cada grupo
C:\xampp\php\php.exe tareas\evaluar-alertas.php       errores inyectados que detectan las alertas
```

**Cómo se probó la IA de fotos.** Con tres fotos del propio sitio, en un navegador Chromium con WebGL: un
notebook sobre una mesa (la IA dice notebook, 77 % → Computador), un curso trabajando con
notebooks (78 % → Computador) y unos contenedores de reciclaje (no reconoce un equipo y pide
elegir a mano). La primera vez descarga unos 15 MB (librería y modelo; después quedan en el
navegador 30 días) y prepara la tarjeta de video en unos 3 segundos; desde ahí analiza una foto
en 20 a 200 ms. Sus límites: ImageNet no tiene clases para cables ni cargadores, así que esos se
eligen a mano, y con fotos poco claras solo sugiere ("Podría ser…") sin marcar nada. La decisión
siempre es de la persona o del operario. Origen, licencias y huellas SHA-256 de lo descargado:
`assets/modelos/LEEME.txt` y `assets/vendor/tfjs/LEEME.txt`.

**Cómo se miden las alertas.** `tareas/evaluar-alertas.php` inyecta errores típicos en los datos
reales, aprendiendo el modelo cada vez sin el equipo que evalúa. Con los datos de demostración
detecta el 88 % de las comas corridas hacia arriba y el 89 % hacia abajo, y el 62 % de los equipos
que eran de otra categoría (solo por el peso), sin falsas alarmas en 65 equipos; todos los borrados
registrados en segundos; y todas las series con un carácter mal leído, sin falsas alarmas en 2.000
series al azar. Es débil en Periféricos (un mouse y una impresora pesan muy distinto y hay pocos).

**Cómo se probó el gemelo.** Las rutas coinciden con las del servidor, la simulación
calza con otra implementación independiente en las 4 reglas comparadas y el azar tiene la media y
la varianza esperadas. Supone que el camión sale de lunes a viernes y que la calle mide 1,3 veces la
línea recta; si no hay lecturas suficientes de un punto, se usa el ritmo del punto del medio.

**Cómo se probó la lectura de series.** Con 30 etiquetas simuladas nuevas (fuentes, giro, desenfoque,
luz despareja y ruido al azar) leyó exacta la primera opción en 20 y la tuvo entre las opciones en
24; de los IMEI, 9 de 10. De las 9 que puso sola, todas estaban bien. Los códigos de barras, 4 de 4
(desde el 23-11-2026 también sin internet). Siempre hay que comparar con la etiqueta.

**Cómo se probó el laboratorio.** En Edge, con 21 comprobaciones del motor: los 6 archivos puestos se recuperan byte
por byte después del formato rápido y después de eliminarlos (con su nombre); después de limpiar o purgar, nada; en
16 MB de azar no inventa archivos; la huella del disco limpio es la de 16 MB de ceros; y las cotas del muestreo calzan con
1 − (1 − C)^(1/n). Una imagen de 128 MB con fotos sueltas y 40 MB de ruido se revisa en menos de un segundo. El programa
que copia un pendrive abre la unidad solo para leer y rechaza las que no son USB; falta probarlo con un pendrive real.

**Cómo se probaron los puntos.** 39 comprobaciones de punta a punta en una copia de la base (ofrecer, vender, donar,
reciclar, aprobar, canjear y anular) y 32 pruebas automáticas. Los precios de las recompensas son de referencia y los
costos, supuestos: el administrador los cambia en «Economía de los puntos».

**Cómo se probaron las llaves.** Con un autenticador simulado en `pruebas/ejecutar.php` (ECDSA y RSA)
y en Edge con un autenticador virtual: registrar, entrar, rechazar sin huella, con una copia de
contador atrasado o con una llave eliminada. Para usarlas en un computador con Windows hay que tener
Windows Hello (un PIN basta: Configuración, Cuentas, Opciones de inicio de sesión) y abrir el sitio en
`localhost` o con https; con la IP del computador no funcionan, por regla del estándar.

**Cómo se prueba el pasaporte.** Con los datos de demostración ya hay equipos que salieron con
pasaporte: en `interno/equipo.php` de un equipo donado o vendido está su código `RTI-P-`. Para
verlo de punta a punta: entra como técnico, abre un equipo Con destino (donar o vender),
imprime la etiqueta, márcale la salida y escanea el QR. Para ver que detecta alteraciones,
cambia en phpMyAdmin la marca de ese equipo, recarga su pasaporte (se pone en rojo) y devuélvela
a su valor. El QR lleva la dirección con que se abrió el sitio: para escanearlo con un celular,
abre el sitio con la IP del computador (`ipconfig`, «Dirección IPv4») con los dos equipos en la
misma red Wi-Fi e imprime la etiqueta desde ahí. Comprobar la firma con OpenSSL (los archivos se
descargan desde el mismo pasaporte):
`openssl dgst -sha256 -verify renuevati-clave-publica.pem -signature RTI-P-XXXXXXXX.firma RTI-P-XXXXXXXX.txt`

## Ayuda para usuarios y trabajadores

El sitio explica cada paso a quien no sabe nada; el tono y los principios están en `documentacion/PRODUCT.md`.

- **Portada:** dice qué es RenuevaTI, que es gratis, los cuatro pasos de la persona y lo que hacemos nosotros. Lo demás
  tiene su página: puntos de acopio, recompensas (con la calculadora), comunidad, empresas y noticias. No hay una lista de
  preguntas frecuentes: las responde RecyclenBot (RF-14), con los mismos textos de `app/config/preguntas.php`.
- **Personas y empresas:** el panel muestra «Tus primeros pasos» hasta que su primer equipo termina
  el recorrido: qué hizo, qué le toca ahora (con el botón para hacerlo) y qué viene. Se puede
  ocultar. La lógica está en `guia_usuario()` (`app/vistas/app.php`). La página `usuario/ayuda.php`
  explica cómo entregar, qué significa cada estado, los puntos y el certificado.
- **Trabajadores:** cada pantalla trae «¿Para qué sirve y cómo se usa?», cerrado bajo el título: para qué sirve, qué cambia
  en el sistema al usarla, los pasos y lo que conviene saber. El menú
  tiene «Guía de mi rol» (`interno/ayuda.php`), con el recorrido de un equipo y la parte de cada rol.
  Todos esos textos salen de un solo archivo, `app/config/ayuda_interna.php`: si una pantalla
  cambia, se corrige ahí.
- Si alguien oculta la guía de primeros pasos, se recuerda con una cookie del navegador
  (`rti_guia_<id>`); no se guarda nada en la base.
- **Cómo se mantiene ordenado:** una pantalla, una tarea. Lo que no se mira siempre va en pestañas (`vista_pestanas()`, enlaces con
  `?ver=`), en plegables (`<details class="plegable">`) o en páginas (`vista_paginas()`). El menú del administrador tiene 7
  entradas; las pantallas de un mismo tema se agrupan en `interno_grupos()` (`app/vistas/interno.php`).

## Probar el recorrido completo

La guía paso a paso para usar todo, rol por rol y con sus variantes, está en `documentacion/GUIA_DE_USO.html`: se abre con doble
clic, sin servidor ni internet, y trae capturas con el botón de cada paso marcado. Su texto se escribe en
`documentacion/GUIA_DE_USO.md` y las capturas están en `documentacion/guia-de-uso/`; si cambias algo, vuelve a armarla con
`C:\xampp\php\php.exe tareas\generar-guia.php`. Por la web no se sirven (`.htaccess`).

No hay camión ni planta reales: para que un equipo avance hay que entrar con cada rol. Las
cuentas están en `database/cuentas_demo.md`. En modo desarrollo, la ficha del equipo del usuario
muestra una nota con el siguiente paso y el rol que debe hacerlo.

| Paso | Quién | Dónde | El equipo queda |
|---|---|---|---|
| 1 | Persona | Nueva entrega: declara el equipo | Declarado |
| 2 | Persona | Vincular sticker (en desarrollo se ofrecen códigos libres) | En punto de acopio |
| 3 | Administrador | Acopio y retiros: **Programar** con la fecha de hoy y, en la pestaña Retiros, **Confirmar retiro**. Equivale a que pasó el camión | En traslado |
| 4 | Operario | Recepción: lee el sticker, anota serie y peso | Recibido |
| 5 | Operario | Pendientes de clasificar | Por diagnosticar (o Por definir destino si no guarda datos) |
| 6 | Técnico | Cola de trabajo: diagnóstico | Por borrar |
| 7 | Técnico | Borrado completo: se emite el certificado | Por definir destino |
| 8 | Técnico | Destino y puntos | Con destino (o Esperando aprobación) |
| 9 | Supervisor | Aprobaciones, solo si el paso 8 quedó esperando | Con destino |
| 10 | Técnico | Marcar salida | Finalizado |
| 11 | Persona | Mis entregas, certificado, Mis puntos y canje | — |

Con una empresa cambia el inicio: declara 20 equipos o más (hay una planilla en
`database/ejemplos/`) y pide el retiro; el administrador lo programa para hoy y lo confirma, y
desde el paso 4 todo sigue igual. Cada sticker de la empresa se ve en la ficha de su equipo.

## Ayuda a la comunidad

| Pantalla | Quién | Qué hace |
|---|---|---|
| `comunidad.php` | Pública | Quién necesita equipos, cuánto le falta, el mapa por comuna y lo que ya llegó. Con `?pedido=` muestra uno, con sus entregas, su fondo y la división del reparto |
| `pedir-ayuda.php` | Organización | Formulario sin cuenta. Confirma el correo con un enlace de un solo uso |
| `seguir-pedido.php` | Organización | Con su código `RTI-A-`: cómo va, confirmar cada entrega con un mensaje o cerrar el pedido |
| `acta.php` | Pública | Comprueba un acta `RTI-D-`: firma, anclaje, equipos con su pasaporte, prueba de cambiar una letra y PDF con QR |
| `usuario/nueva-entrega.php`, `usuario/entrega-empresa.php` | Persona y empresa | Al donar se elige a qué organización va, o «a quien más lo necesite» |
| `usuario/aportar.php` | Persona | Donar puntos a un pedido |
| `admin/comunidad.php` | Administrador | Publicar (puede corregir texto y cantidades), no publicar con un motivo, cerrar, reenviar el enlace y moderar los mensajes |
| `tecnico/equipo.php`, `tecnico/entregas.php` | Técnico | A quién va cada equipo y por qué; repartir los que esperan y entregar con acta y etiquetas |

Reglas que aplica el sistema:

- **Reparto** (`app/servicios/reparto.php`): manda lo que eligió quien dona, si ese pedido todavía lo necesita. Si no eligió, va
  primero a quien no tiene ninguno de ese tipo y después a quien más personas lo comparten: personas ÷ (equipos que ya tiene + 1).
  En un empate, el pedido más antiguo. Lo asignado cuenta como si ya lo tuviera. El cupo se revisa con el pedido bloqueado.
- **Quién puede pedir:** con RUT de organización (no de persona), correo confirmado y la revisión del administrador. Un pedido en
  curso por RUT y hasta 30 equipos (parámetro `pedido_maximo`). Los que nadie confirma se borran en la revisión diaria.
- **Lo público:** nombre, comuna, cantidades, personas y el texto. Nunca el RUT, la dirección, el contacto, el correo ni quién donó.
  El texto y los mensajes no aceptan correos, celulares ni RUT. El código de seguimiento solo se envía por correo: ni el
  administrador lo ve.
- **Puntos donados** (tabla `aporte`): cada uno vale lo mismo que en un canje y se descuenta del saldo en una transacción. Pagan la
  reparación de los equipos que van a ese pedido; lo que sobra de los terminados es un fondo común que se calcula, sin mover nada.
- **Acta** (`app/servicios/actas.php`): se emite al entregar; en la misma operación cada equipo queda Finalizado y con su pasaporte
  firmado. Lo asignado a un pedido no se puede sacar de otra forma. Confirmarla no cambia lo firmado.

**Cómo se probó.** 112 comprobaciones de punta a punta en una copia de la base (pedir, publicar, donar, repartir, entregar,
confirmar, alterar un dato, cerrar y eliminar la cuenta de quien ayudó), dos procesos a la vez sobre el mismo cupo, la misma entrega y el
mismo saldo (solo pasa uno), 33 pruebas automáticas y el recorrido completo con clics en Edge, también sin internet. El sistema no
consulta en línea si una organización existe: eso lo revisa el administrador.

## Entregas de empresas

Las empresas declaran en `usuario/entrega-empresa.php`: a mano o con una planilla CSV de hasta
500 filas (columnas `categoria`, `marca_modelo` y `serie`). Si la planilla trae errores no se
agrega ninguna fila: se listan para corregir el archivo. Con 20 equipos o más (parámetro
`umbral_empresa`) se crea una solicitud de retiro; con menos, los equipos se llevan a un punto
de acopio. En `database/ejemplos/` hay dos planillas para probar: una válida y una con errores.

Una empresa nueva queda pendiente hasta que el administrador la aprueba o la rechaza (con
motivo) en `admin/empresas.php`. Las solicitudes de retiro se programan en
`admin/logistica.php`: al programar, cada equipo recibe un sticker y se puede imprimir la hoja
de etiquetas en PDF. Si el camión no puede pasar, «Cambiar fecha» mueve el retiro y avisa a la empresa.

## Zona interna y administrador

Los trabajadores ingresan en `interno/ingresar.php` con contraseña y un código que llega al
correo (en desarrollo, a la bandeja de correos simulados). La sesión interna vence a los 30
minutos sin uso. Cada pantalla revisa el rol con `exigir_sesion()` y cada rol ve solo su menú:
administrador, operario, técnico y supervisor. En el menú del administrador, «Cuentas» reúne empresas y trabajadores; «Puntos
y canjes», economía, recompensas, canjes y valores; y «Seguridad», alertas, reportados y registro. Sus pantallas:

| Pantalla | Qué hace |
|---|---|
| `admin/panel.php` | Cifras de impacto por periodo, equipos por mes, destinos y estados de hoy |
| `admin/trabajadores.php` | Crea trabajadores (fijan su contraseña con un enlace), cambia rol, activa y desactiva |
| `admin/empresas.php` | Aprueba o rechaza empresas pendientes |
| `admin/configuracion.php` | Tabla de puntos (mínimos), parámetros del sistema y recompensas del canje (con foto y costo) |
| `admin/economia.php` | Reparto real, punto de equilibrio, simulador, justicia de cada caso y recompensa, y supuestos |
| `admin/canjes.php` | Revisa un código de canje, lo marca usado o lo anula y devuelve los puntos |
| `admin/comunidad.php` | Pedidos de escuelas y otras organizaciones: revisar, publicar, cerrar y moderar mensajes |
| `admin/logistica.php` | Puntos de acopio y sus niveles, lotes de stickers en PDF, retiros de puntos y de empresas |
| `admin/reportados.php` | Lista de series o IMEI reportados; retiene los equipos que coinciden |
| `admin/noticias.php` | Noticias del sitio público, con borrador y foto |
| `admin/registro.php` | Registro de actividad con filtros y exportación a CSV |

La revisión diaria marca los puntos que requieren retiro, avisa a los administradores, borra las fotos de
equipos finalizados hace más de 6 meses, revisa la cadena del registro y las alertas, y borra los pedidos de la
comunidad que nadie confirmó. Se ejecuta a mano o con el Programador de tareas de Windows:

```
C:\xampp\php\php.exe tareas\diaria.php
```

## Respaldo y pruebas

El respaldo diario (RNF-13) guarda la base comprimida en `storage/respaldos/` y borra los
archivos con más de 30 días. Se programa una vez al día, igual que la revisión diaria:

```
C:\xampp\php\php.exe tareas\respaldo.php
```

Las pruebas automáticas (RNF-24, 247 en total) revisan el RUT, las contraseñas, los códigos de
sticker y de certificado, la máquina de estados, los destinos permitidos, los puntos y cuándo hace
falta la aprobación del supervisor; además, la firma de los certificados, la cadena del registro,
la predicción del llenado, la ruta (contra fuerza bruta), las llaves de los sensores, el reparto y las actas de la
comunidad, y el asistente
(lenguaje natural, contexto y aciertos de la batería). No dejan
datos en la base:

```
C:\xampp\php\php.exe pruebas\ejecutar.php
```

Las tareas de consola arman los enlaces de los correos con el nombre de la carpeta del proyecto
(`http://localhost/renuevati`). En un servidor, define `url_publica` en `config.local.php`.

## Recepción en planta (operario)

Cuando el administrador confirma un retiro, sus equipos quedan En traslado dentro de un lote
(`L-0000`) y el lote aparece en `operario/recepcion.php`.

| Pantalla | Qué hace |
|---|---|
| `operario/recepcion.php` | Lista los lotes en traslado, lee stickers (lector USB o teclado), guarda serie leída y peso, y cierra el lote |
| `operario/sin-sticker.php` | Registra un equipo que llegó sin sticker; si la serie calza con uno declarado lo asocia, si no queda como donación anónima |
| `operario/retener.php` | Retiene a mano un equipo Recibido (motivo y ubicación) o anota dónde quedó uno ya retenido |
| `operario/pendientes.php` | Equipos Recibidos que falta clasificar |
| `operario/clasificar.php` | Verifica que el equipo sea lo que declaró el dueño y, si no lo es, corrige la categoría (queda registrado y lo ven el técnico y el dueño). Si guarda datos pasa a Por diagnosticar; si no, a Por definir destino |
| `operario/sticker-pdf.php` | Etiqueta en PDF del sticker interno (`RTI-IN-`) |

Reglas que aplica el sistema:

- Al recibir o registrar un equipo, su serie se compara con los reportes vigentes. Si coincide,
  queda Retenido de inmediato y se avisa a los supervisores. Al dueño solo le aparece «En revisión».
- Un equipo Retenido no se puede clasificar.
- Al cerrar la recepción de un lote, los equipos que no se leyeron pasan a No recibido (estado
  final) y se envía un correo a cada dueño. El cierre pide confirmación y no se deshace.
- El operario ve el nombre corto del dueño, nunca su correo ni su RUT.

## Taller (técnico)

Los equipos clasificados entran a una cola compartida por todos los técnicos.

| Pantalla | Qué hace |
|---|---|
| `tecnico/cola.php` | Cola de trabajo con filtros por siguiente paso |
| `tecnico/entregas.php` | Reparte los equipos que se donan entre los pedidos abiertos y los entrega con un acta |
| `tecnico/equipo.php` | Ficha con los tres pasos: diagnóstico, borrado y destino con puntos; pedir o cancelar aprobación y marcar la salida |
| `tecnico/retener.php` | Retiene a mano un equipo Por diagnosticar |
| `tecnico/certificado-pdf.php` | Certificado de borrado en PDF, para el personal interno |
| `tecnico/pasaporte-pdf.php` | Etiqueta QR del pasaporte digital, para pegarla antes de que el equipo salga |

Reglas que aplica el sistema:

- **Diagnóstico:** se completa a mano o cargando el `.json` del script
  `assets/descargas/renuevati-diagnostico.ps1` (solo lee datos del equipo). En
  `database/ejemplos/diagnostico-ejemplo.json` hay un archivo para probar. Al guardar, la serie se
  compara otra vez con los equipos reportados.
- **Borrado (NIST SP 800-88):** Limpiar, Purgar o Destruir. Si un intento falla, solo se permite
  Destruir. Con la cuenta bloqueada solo sirve el restablecimiento de fábrica o Destruir.
- **Certificado:** con el borrado completo se emite el código `RTI-C-`, se guarda el PDF con su QR
  en `storage/certificados/` y se avisa al dueño. Si el PDF falta, se genera al pedirlo.
- **Destino:** una donación nunca se vende; con la cuenta bloqueada, el disco destruido o el
  estado Solo reciclaje, el único destino es Reciclar. Vender pide un precio estimado.
- **Puntos** (`app/servicios/economia.php`): la parte de la persona (`parte_persona`, 25 %) sobre lo que vale el
  equipo tal como llegó (precio menos reparación), nunca menos que el mínimo de la tabla o lo ofrecido al
  declararlo. Da lo mismo si se vende o se dona. Si solo se puede reciclar (no sirve, cuenta bloqueada o disco que
  falló), los puntos de reciclaje; los cables, por kilo. Con el primer equipo, un bono. Las donaciones y las entregas de
  empresas dan 0. Se suman al dueño cuando el equipo queda Con destino.
- **Aprobación:** un ajuste sobre el ±20 %, un precio sobre el monto de alto valor (parámetros `ajuste_maximo` y
  `monto_alto_valor`) o un equipo reutilizable con el que RenuevaTI pierde deja el equipo Esperando aprobación.
- **Salida:** donado, vendido o reciclado, según el destino. El equipo queda Finalizado. Lo que va a un pedido sale con su acta.
- **Pasaporte digital:** si se dona o se vende, al marcar la salida su historia se firma y se ancla
  en el registro (lo reciclado no lleva pasaporte). Su código es el de la etiqueta impresa.

## Supervisión

| Pantalla | Qué hace |
|---|---|
| `supervisor/aprobaciones.php` | Aprueba o rechaza las solicitudes de los técnicos (ajuste de puntos, precio de alto valor o pérdida) |
| `supervisor/retenidos.php` | Resuelve los equipos retenidos: entrega a Carabineros o la PDI, o liberación |
| `supervisor/alertas.php` | Lo que se sale de lo normal, con su explicación: es normal o se confirma |
| `admin/registro.php` | Registro de actividad, compartido con el administrador |

Reglas que aplica el sistema:

- Nadie responde una solicitud que pidió él mismo. Rechazar exige un comentario, que el técnico
  ve en la ficha. Al aprobar, el equipo queda Con destino y se suman los puntos al dueño.
- Entregar a la policía exige institución y N° de parte; es un estado final y el dueño ve
  «Proceso cerrado». Liberar exige un motivo y devuelve el equipo a Recibido.
- Un equipo liberado no vuelve a retenerse por el mismo reporte.
- Al dueño se le avisa que la revisión terminó, sin decirle el motivo ni que hubo un reporte.

## Probar una entrega sin stickers impresos

En modo desarrollo, la pantalla "Vincular sticker" muestra tres códigos libres para usar.
La cámara solo funciona en `localhost` o con HTTPS; desde otro dispositivo de la red hay que
escribir el código a mano.

Cada página incluye `app/nucleo/arranque.php`, lee el formulario, llama a una función de
`app/servicios/` y dibuja el resultado con `app/vistas/plantilla.php`.

## Correos en desarrollo

XAMPP no envía correos. Cada correo se guarda en `storage/correos/` y se lee en
<http://localhost/renuevati/herramientas/correos.php>. Ahí aparecen los enlaces de confirmación,
los de recuperación y los códigos del ingreso interno.

## Cuentas de prueba

Las crea `database/datos_demo.php`: los correos y la contraseña común están en ese archivo
(constante `CLAVE_DEMO`). Son solo para pruebas locales; no las uses en un servidor público.
Un administrador puede crear más trabajadores desde `admin/trabajadores.php`.

## Seguridad aplicada

- Consultas preparadas con PDO, salida escapada y política CSP sin scripts ni estilos en línea. Solo se cargan
  archivos propios; la única excepción son las imágenes del mapa (OpenStreetMap).
- Contraseñas con Argon2id; tokens y códigos guardados como hash, de un solo uso y con vencimiento.
- Protección CSRF en todos los formularios; cookie de sesión HttpOnly y SameSite.
- Bloqueo de 15 minutos tras 5 intentos fallidos y límite de intentos por conexión.
- Las respuestas de registro y recuperación no revelan si un correo tiene cuenta.
- Sesiones que vencen por inactividad y se invalidan al cambiar la contraseña.
- Registro de actividad de solo agregar, encadenado con SHA-256: una alteración se detecta.
- Certificados y pasaportes firmados con ECDSA P-256; la clave privada no se sirve por la web ni se sube a git.
- El pasaporte público nunca muestra al dueño anterior ni la serie: la serie solo se compara (HMAC),
  con límite de intentos por conexión. Eliminar la cuenta del dueño no rompe el pasaporte.
- La API de los sensores usa una llave por punto, guardada como hash, con límite de lecturas.
- Pedidos de la comunidad: enlace de confirmación guardado como hash, con vencimiento y de un solo uso; límite de envíos y de
  códigos por conexión; nada de lo privado se publica y el registro no guarda nombres de quienes piden o reciben.
- El asistente no guarda lo que se escribe (solo el tema de la conversación), pide token CSRF,
  tiene límite de preguntas por conexión y solo muestra los equipos de quien ingresó a su cuenta.
  El micrófono solo se permite a este sitio (Permissions-Policy) y se usa únicamente al tocar el
  botón; el dictado lo hace el navegador (en Chrome, con servidores de Google), y el bot lo avisa.
- La IA de fotos analiza la imagen en el navegador: no la envía a ningún servidor para eso.
  TensorFlow.js intenta usar `Function()` al cargarse; en vez de abrir la CSP con
  `'unsafe-eval'`, `assets/js/vision.js` crea antes la variable global que busca.
- Llaves de acceso (WebAuthn): desafío de un solo uso que vence en 5 minutos, origen y dominio exactos,
  verificación obligatoria de la persona y contador contra copias. Se avisa por correo al agregar una, se
  eliminan al borrar la cuenta o desactivar al trabajador, y no funcionan en un sitio falso.
- Las alertas no guardan nombres y ninguna decisión es automática: siempre la revisa una persona.
- La lectura de series corre en el navegador; el WebAssembly del lector se compila en un Web Worker, que
  no hereda la CSP de la página, así que no hubo que relajarla.
- Ingreso interno en dos pasos y permisos por rol en cada pantalla.
- Fotos subidas: se revisa tipo real, peso y medidas; se guardan con nombre al azar en una
  carpeta donde PHP no se ejecuta.

Para publicar el sitio: `entorno` en `produccion`, `forzar_https` en `true`, `url_publica` con el
dominio y el correo en modo `mail`.
