# Guía para la defensa

El profesor pidió que la presentación explique **cómo se instala**, **cómo se usa** y **demuestre que la propuesta es
viable**; al final vienen preguntas. La sección 2 sigue ese orden.

Pensada para **un solo computador, en local y sin internet**. Para probar cada parte por tu cuenta, rol por rol, usa
`GUIA_DE_USO.html` (doble clic; con capturas). Todo lo de las secciones 2, 3 y 4 se probó en
Edge con internet cortado.

## 1. Antes del día

1. **Armar el instalador.** En este PC, con MySQL encendido:
   `powershell -ExecutionPolicy Bypass -File herramientas\armar-instalador.ps1`.
   Deja en el Escritorio `RenuevaTI-instalador.zip` (unos 85 MB, con la voz del bot) con `INSTALAR.bat`, la guía de instalación
   (`LEEME-COMO-INSTALAR.html`, sale de `COMO_INSTALAR.md`), la guía de uso, las cuentas de prueba, el sitio y la base
   con los datos de demostración. Si cambias algo del proyecto, vuelve a armarlo.
2. **Enviárselo al profesor.** Súbelo a Google Drive u OneDrive y mándale el enlace, o llévalo en un pendrive. No lo
   adjuntes en Gmail ni Outlook: bloquean los .zip que traen archivos .js, .bat o .ps1. Para instalarlo necesita
   Windows con XAMPP 8.2; después, descomprimir y doble clic en `INSTALAR.bat`. Todo está en
   `LEEME-COMO-INSTALAR.html`. El paquete trae la clave que firma los certificados: no lo publiques en internet.
3. **Ensayar como lo haría el profesor**, en el notebook y en modo avión: descomprime el .zip y abre `INSTALAR.bat`.
   El sitio esconde solo lo que necesita internet. Al ensayar se gastan los datos (los equipos por repartir quedan
   repartidos). **Para dejar todo como al principio**, vuelve a abrir `INSTALAR.bat` y responde **S**: guarda una
   copia de lo anterior y reinstala en segundos. Hazlo después del último ensayo.
4. **Los datos de prueba ya están ordenados**: los equipos «Ejemplo» tienen nombre real, no hay lotes en
   traslado desde septiembre y el retiro de AIEP está al día. Hay cinco pedidos de la comunidad de ejemplo, con
   cuatro entregas. Tres cosas que todavía se ven:
   - «Notebook de juan», en Alertas y en el lote L-0066. Son dos equipos: el certificado de uno está firmado
     con ese nombre (cambiarlo lo dejaría inválido) y el otro es un caso ya entregado a la policía.
   - Movimientos «Ordenó los datos de prueba» y «Cargó datos de ejemplo» en el registro: dejan constancia de lo
     que se cambió.
   - Las notas «Modo desarrollo», en la ficha del equipo de la persona, en «Vincular sticker» y donde se avisa
     un correo. Quedan a propósito: dicen qué rol sigue, dan stickers libres y abren la bandeja de correos,
     porque en la sala no hay camión, stickers impresos ni correo. Con `entorno` en `produccion` no salen.
5. **La mañana de la defensa**, si lo instalaste otro día, con MySQL encendido. Abre PowerShell y escribe:
   `cd C:\xampp\htdocs\renuevati` y después `C:\xampp\php\php.exe tareas\preparar-defensa.php`.
   Deja para ese día los retiros atrasados y el pedido por revisar, y actualiza las lecturas de los sensores. Se
   puede repetir. (El instalador ya lo hace al instalar.)
6. **Tener listas tres sesiones** (las cuentas están en `database/cuentas_demo.md`). El navegador guarda una
   sesión por ventana, así que usa:
   - Edge normal: **administrador**.
   - Edge InPrivate: **persona** (María). La organización no necesita cuenta: su parte se hace aquí mismo.
   - Chrome, o Edge → tu foto de perfil → «Navegar como invitado»: **técnico**.

   La sesión de los trabajadores vence a los 30 minutos sin uso: ingresa justo antes.
7. **Archivos para mostrar**, en `database/ejemplos`: `foto-notebook.jpg`, `etiqueta-notebook.png`,
   `etiqueta-monitor.png`, `planilla-oficina-22-equipos.csv` y `planilla-con-errores.csv`. Para el diagnóstico con
   script, deja ejecutado antes `assets/descargas/renuevati-diagnostico.ps1` (GUIA_DE_USO, parte 7).
8. **Cuidar MySQL.** Antes de apagar el notebook, en PowerShell:
   `C:\xampp\mysql\bin\mysqladmin.exe -u root shutdown`. El botón Stop de XAMPP lo cierra a la fuerza y, al partir,
   tiene que repararse (lo comprobé en el registro de MySQL). Si se detiene a mitad de camino, presiona **Start** y
   recarga la página.

El menú del administrador agrupa las pantallas por tema: en «Cuentas», «Puntos y canjes» y «Seguridad» hay pestañas
arriba, y «Acopio y retiros» tiene las suyas. La ayuda de cada pantalla está en «¿Para qué sirve y cómo se usa?», cerrada: dice para qué sirve, qué hace y cómo se usa.

## 2. Orden sugerido: instalar, usar y demostrar que es viable (unos 18 minutos)

| Min | Qué | Dónde | Qué decir |
|---|---|---|---|
| 1 | La idea y el recorrido | Inicio | Recibimos, borramos con certificado y damos una segunda vida. |
| 3 | **Cómo se instala** | La carpeta del instalador: `LEEME-COMO-INSTALAR.html` y `INSTALAR.bat` (si ya estaba instalado, respondes **S**) | Necesita XAMPP con PHP 8.2. En Windows, doble clic en `INSTALAR.bat`; en Mac, `INSTALAR-MAC.command` desde la Terminal (`bash ` y arrastrar el archivo). La ventana cuenta cada paso (encuentra XAMPP, enciende MySQL y Apache, carga la base, copia el sitio, pone al día las fechas y corre 264 pruebas) en menos de un minuto. Cierra con `herramientas/comprobar.php`: todo en verde. En Linux se instala a mano, con phpMyAdmin. |
| 5 | **Ayuda a la comunidad** | Sección 3, paso a paso | Una escuela pide, la gente dona, el sistema reparte con una regla que se puede calcular a mano y cada entrega queda firmada. |
| 1 | **Registro encadenado** | Admin → Seguridad → Registro de actividad → Pruébalo | Simula que alguien cambia un movimiento: se detecta, aunque recalcule su sello. |
| 2 | **Puntos justos** | Recompensas → calculadora; Admin → Puntos y canjes | La persona recibe el 25 % de lo que vale su equipo y un punto vale siempre $10. Mueve el control: se ve hasta dónde aguanta la empresa. |
| 1 | **Cuenta del equipo** | Técnico → Cola → un equipo por definir destino que dé puntos | Escribe un precio: salen los puntos y lo que le queda a RenuevaTI. Elige Donar: dice a qué organización iría y por qué, avisa que se pierde plata y pide aprobación. |
| 1 | **Panel en tiempo real** | Admin → Panel (ventana 1) y Admin → Acopio y retiros → abre un punto → Enviar lectura de prueba (ventana 2) | La lectura aparece sola en la otra ventana. |
| 1 | **Gemelo digital o ruta óptima** | Admin → Acopio y retiros → Ruta | El sistema prueba 240 reglas y propone la mejor; la ruta es la más corta posible. |
| 1 | **RecyclenBot** | «¿Tienes dudas?» | Escribe con errores: «cuantos punto me dan por un note» o «kiero donar mi note a una escuela». Abre «¿Cómo lo entendí?». Presiona el parlante: lee con una voz neuronal natural que corre en el propio servidor, sin internet. Si preguntan «¿cuánto entiende?»: en preguntas que nunca vio, el 82 %; y si le preguntas algo que no es de RenuevaTI («cuéntame un chiste»), dice que no sabe. |
| 2 | **Por qué es viable** | Admin → Puntos y canjes; los números están en la sección 7 | Técnica: corre en un XAMPP estándar, sin internet, y lo respaldan 253 pruebas automáticas. Económica: de cada $100, $26 van a las personas y $38 quedan para RenuevaTI; alcanza con vender 19 de cada 100 equipos para pagar también los que se reciclan, y hoy se venden 69. Operativa: cada rol tiene su pantalla y su ayuda, y todo queda en el registro. Segura: borrado NIST SP 800-88 con certificado firmado que cualquiera comprueba. |

**Si queda tiempo: el laboratorio forense (3 minutos).** Lo más simple es presionar **Ver la demostración narrada**: hace
los seis pasos sola y explica cada uno con subtítulos y la voz del bot, sin internet (minuto y medio). Sirve para una sola cosa: demostrar por qué hay que borrar
con un estándar y no basta con formatear. Es la evidencia detrás del certificado. Ya no está en el menú; se abre en
Inicio → «Primero se borran tus datos» → «Míralo en vivo: formatear no es borrar» → Pantalla completa. Agrega una
foto de alguien y formatea: cambian 3 de 2.048 bloques. Recupera: aparece su foto. Limpia con NIST y vuelve a
recuperar: nada. Comprueba: 99 % de confianza.

## 3. Ayuda a la comunidad, paso a paso (5 minutos)

| # | Quién | Qué hacer | Qué se ve |
|---|---|---|---|
| 1 | Pública | Menú **Comunidad** | Quién necesita equipos, cuánto le falta a cada uno, el mapa y lo que ya llegó, con el mensaje de quien lo recibió. |
| 2 | Organización | **Pedir equipos para mi comunidad**. Que el profesor invente la escuela. Sirve cualquier RUT válido de organización: `65.230.118-5` o `65.198.044-5`. Pide **3 computadores** para **200 personas**. Correo: `escuela@ejemplo.cl` | Sin crear cuenta. Si escribe su RUT personal, un correo o un teléfono en el texto, no lo acepta. |
| 3 | Organización | **bandeja de pruebas** → el primer correo → **Confirmar el pedido**. Deja abierta esa pestaña: es su seguimiento | Queda «en revisión». Todavía nadie lo ve. |
| 4 | Administrador | **Ayuda a la comunidad** → **Publicar el pedido** | Puede corregir el texto y las cantidades, o no publicarlo y decir por qué. |
| 5 | Persona | Comunidad → **Ver el pedido** de la escuela → **Donar puntos** → 100 | La cuenta en vivo: 100 puntos son $1.000 para reparar sus equipos. (Con **Donar mi equipo** la entrega queda para esa escuela.) |
| 6 | Técnico | **Entregas a la comunidad** → abre un equipo de «Por repartir» | A quién va cada equipo y la división que lo decide. El notebook va a la escuela del profesor: no tiene ninguno y la usan 200. |
| 7 | Técnico | **Repartir** → en la escuela del profesor, marca la casilla → **Entregar y emitir el acta** → **Imprimir el acta** | El PDF con su QR, para que firmen los dos. |
| 8 | Cualquiera | **Ver el acta** → **Compruébalo por tu cuenta** → cambia una letra | Se pone en rojo al instante: la firma no calza. |
| 9 | Organización | Vuelve a su seguimiento, recarga, escribe un mensaje y **Confirmar que llegaron** | El mensaje aparece en Comunidad. |
| 10 | Persona | **Mi panel** → «A quién ayudaste» | La escuela, lo que donó y el mensaje. También le llegó por correo. |

### La regla del reparto, para calcularla a mano

1. Si quien dona eligió una organización y todavía lo necesita, va ahí.
2. Si no, va primero a quien **todavía no tiene ninguno** de ese tipo.
3. Si no, a quien más personas lo comparten: **personas ÷ (equipos que ya tiene + 1)**, sin pasarse de lo que pidió.
   En un empate, el pedido más antiguo.

Con los datos de ejemplo, el Galaxy Tab A va a la Junta de Vecinos: ya se le asignó uno, así que 60 ÷ 2 = 30; el
Club de Personas Mayores también tiene uno, 25 ÷ 2 = 12,5. Es el mismo método de divisores (D'Hondt) con que se
reparten los escaños en Chile, aplicado a equipos. El técnico puede elegir otra organización, pero tiene que
escribir por qué y queda en el registro.

### Lo que pueden preguntar

| Pregunta | Respuesta |
|---|---|
| ¿Cómo evitan que alguien pida para vender? | Se pide con RUT de organización, no de persona; se confirma el correo; el administrador revisa antes de publicar; un pedido en curso por RUT y hasta 30 equipos. Cada equipo sale con su pasaporte y un acta firmada, y la organización declara que no se venderán. |
| ¿Y los datos personales? | Nunca se publica quién donó, ni el RUT, la dirección o el correo de la organización. El texto no acepta correos, teléfonos ni RUT. Los pedidos que nadie confirma se borran solos. |
| ¿RenuevaTI pierde plata? | Quien dona su equipo no recibe puntos: RenuevaTI pone el retiro y el borrado, y los puntos donados pagan la reparación (lo que sobra ayuda a otro pedido). Si el dueño quería puntos, donarlo deja pérdida y lo aprueba un supervisor. |
| ¿Y si alguien cambia los datos en la base? | Cambia el nombre de la organización en phpMyAdmin (tabla `acta`) y abre el acta: aparece en rojo. Devuélvelo a su valor y vuelve a estar bien. |
| ¿Y si la organización nunca confirma? | El acta queda «Por confirmar», a la vista de todos. El administrador puede reenviarle su enlace. |

Códigos de seguimiento de los pedidos de ejemplo (Comunidad → «Ya hice un pedido»): `RTI-A-ESCUELA2` (avanza),
`RTI-A-LECTURA2` (completo), `RTI-A-VECNDAD2` y `RTI-A-ABUELAS2` (abiertos) y `RTI-A-JARDNES2` (por revisar).

## 4. Qué se puede mostrar y cómo se comprueba

| Innovación | Cómo se comprueba frente al profesor |
|---|---|
| Ayuda a la comunidad | Con una organización que invente él, en la sección 3. |
| Reparto justo | Dividir a mano lo que muestra la tabla. |
| Acta de entrega firmada | Cambiar una letra y ver el rojo, o con OpenSSL. También cambiando un dato en phpMyAdmin. |
| Firma digital de certificados | Verificar certificado → Cómo comprobarla. O con OpenSSL, con los tres archivos que se descargan. |
| Pasaporte digital | `pasaporte.php`, con la misma prueba de la firma. Dice a qué organización llegó el equipo. |
| Registro encadenado | «Pruébalo» en el Registro de actividad. |
| Laboratorio forense | Con una foto suya. Se puede guardar el disco como `.img` y abrirlo con otro programa. |
| Economía de los puntos y canjes | Recompensas → calculadora, Admin → Puntos y canjes (el simulador y Canjes: un código sirve una sola vez) y la ficha del técnico. |
| Alertas inteligentes | Supervisor → Alertas (o Admin → Seguridad). O escribir un peso absurdo en Recepción: avisa al escribirlo. |
| Gemelo digital | Admin → Acopio y retiros → Ruta → Gemelo digital. |
| Ruta óptima y predicción | Admin → Acopio y retiros → Ruta; la predicción está en Puntos. Sin internet el mapa es simplificado. |
| Retiro de una empresa, completo | Admin → Acopio y retiros → Retiros → AIEP: «Cambiar fecha» avisa por correo a la empresa; «Confirmar retiro» crea el lote y sus 20 equipos aparecen en Operario → Recepción. |
| IA que reconoce el equipo | Nueva entrega → Reconocer con una foto → `foto-notebook.jpg`. |
| Leer la serie con una foto | Nueva entrega → Leer con una foto → `etiqueta-notebook.png` (código de barras) y `etiqueta-monitor.png` (solo texto). |
| RecyclenBot (escrito y leyendo en voz alta) | La voz natural es Piper, en `app/voz`: funciona sin internet. En «Herramientas › Comprobar» aparece «Voz natural del bot». |
| Panel en tiempo real | Dos ventanas, con la lectura de prueba. También aparecen ahí los pedidos y las entregas. |
| App instalable | Edge → Instalar. Apaga Apache: aparece «Estás sin conexión». |

## 5. Se puede, pero hay que prepararlo

| Qué | Qué falta |
|---|---|
| Leer un sticker con la cámara | Imprimir una hoja de stickers y tener cámara. No se ha probado con una cámara real; el código escrito a mano funciona igual. |
| Laboratorio con un pendrive | Ejecutar el programa como administrador. Se probó que solo lee y que copia bien, pero no con un pendrive real: hazlo antes en casa. |

## 6. Lo que NO se puede probar en un solo notebook sin internet

| Qué | Por qué | Qué hacer |
|---|---|---|
| Dictarle la pregunta al bot | El navegador pasa la voz a texto en servidores de internet. | Se esconde solo. Escribe la pregunta. |
| «Usar mi ubicación» y «Ordenar por cercanía» | Un notebook se ubica por las redes Wi-Fi, con internet. | Se esconde solo. Busca por comuna. |
| «Cómo llegar» | Abre Google Maps. | Se esconde solo. |
| Escanear el QR con un celular | El celular tiene que estar en la misma red. | Abre el certificado, el pasaporte o el acta con su código. |
| Sensor físico en un tacho | No hay un sensor armado. | «Enviar lectura de prueba»: sigue el mismo camino. Dilo así: está programado y probado con lecturas simuladas. |
| Comprobar que una organización existe | No hay una consulta en línea al Registro Civil. | Lo revisa el administrador antes de publicar. Dilo así. |
| Correos de verdad | En desarrollo no se envían. | Se ven en la bandeja de pruebas (`herramientas/correos.php`). |
| Voces naturales de Edge (Catalina, Dalia…) | Son de internet. | No hacen falta: la voz natural del bot (Piper) corre sin internet. |
| Tarea diaria automática | Se programa en el servidor. | Se ejecuta a mano: `C:\xampp\php\php.exe tareas\diaria.php`. |
| HTTPS | En local se usa http. | Funciona en `localhost`, que el navegador trata como seguro. |

## 7. Puntos: los números, por si preguntan

Antes, con los 13 equipos que dieron puntos: de cada $100 que entraban, la persona recibía **$11** y
RenuevaTI se quedaba con **$53**. Un mismo punto rendía entre **$4,5** (gift card) y más de **$17** (árbol), y el
20 % de descuento no tenía tope.

Ahora:
- 1 punto = **$10** en cualquier recompensa y también al donarlo. Los puntos de cada recompensa salen de lo que cuesta.
- La persona recibe el **25 %** de lo que vale su equipo tal como llegó (precio menos reparación), con un
  mínimo. Da lo mismo si se vende o se dona. Con su primer equipo, 100 puntos de bienvenida.
- Un celular que se vende en $110.000: antes 900 puntos, ahora **2.750** ($27.500). A RenuevaTI le quedan
  $46.437 después de IVA, costos y puntos.
- Con la cuenta bloqueada se pagan los puntos de reciclaje. Donar algo que da puntos, venderlo bajo el costo
  o reciclar algo que sirve lo aprueba un supervisor. El fondo de la comunidad paga la reparación, no los puntos.
- Con la regla nueva, esos mismos 13 equipos darían **$26** a las personas y **$38** a RenuevaTI de cada $100.
- Punto de equilibrio: la página dice que hay que vender **19 de cada 100** para pagar también los que se
  reciclan. Hoy se venden 69.

Los costos (retiro $2.500, borrado $5.000, venta 10 %, IVA 19 %, materiales por kilo) son **supuestos**: se
cambian en Admin → Puntos y canjes → Supuestos.
