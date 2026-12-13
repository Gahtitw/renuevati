# Guía de uso de RenuevaTI

Esta guía te lleva de la mano para usar todo el sistema y ver cómo funciona. No necesitas saber programar: solo un
navegador (Edge o Chrome) y seguir los pasos en orden. Cada paso dice **dónde** estás, **qué haces** y **qué vas a
ver**.

Si es tu primera vez, lee la parte «Antes de empezar» y después haz el recorrido de la parte 1: en unos 15 minutos
verás el sistema completo. El resto de la guía es para probar cada cosa por separado.

La forma más cómoda de leerla es `GUIA_DE_USO.html`, en la carpeta del proyecto: se abre con doble clic, no necesita
internet y trae capturas con el botón de cada paso marcado en naranja (toca una para verla en grande).

## Antes de empezar

### Qué es RenuevaTI

Una plataforma que recibe computadores y celulares que la gente ya no usa. Antes de cualquier otra cosa, **borra sus
datos** y entrega un **certificado** que cualquiera puede comprobar. Después les da una segunda vida: se donan a una
escuela u organización, se venden reacondicionados o se reciclan. La persona que entrega su equipo puede ganar
**puntos** y canjearlos por recompensas.

### Quién es quién

En el sistema hay varios **roles**. Cada uno entra con su propia cuenta y ve solo sus pantallas.

| Rol | Quién es | Qué hace en el sistema |
|---|---|---|
| Persona | Alguien con un equipo guardado en un cajón | Declara su equipo, lo deja en un punto de acopio, sigue su recorrido, recibe su certificado y sus puntos |
| Empresa | Una empresa que renueva sus equipos | Declara muchos equipos de una vez y pide que los retiren en su oficina |
| Organización | Una escuela, junta de vecinos o fundación | Pide equipos para su comunidad, sin crear cuenta, y confirma cuando le llegan |
| Operario | Trabajador que recibe el camión en la planta | Registra qué equipos llegaron y confirma qué son |
| Técnico | Trabajador del taller | Revisa cada equipo, borra sus datos y decide su destino |
| Supervisor | Jefe del taller | Aprueba las decisiones delicadas y resuelve los equipos sospechosos |
| Administrador | Quien dirige la operación | Programa los retiros, publica pedidos, administra cuentas, puntos y noticias |

Las cuentas de prueba de cada rol (correo y contraseña) están en el archivo `database/cuentas_demo.md`, dentro de la
carpeta del proyecto.

### Palabras que vas a ver

| Palabra | Qué significa |
|---|---|
| Declarar | Contarle al sistema qué equipo vas a entregar, antes de llevarlo |
| Punto de acopio | Un lugar (supermercado, municipalidad) con un tacho donde se dejan los equipos |
| Sticker | Etiqueta con un código (RTI-ST-…) que se pega al equipo para saber de quién es |
| Retiro | Cuando el camión pasa a buscar los equipos de un punto o de una empresa |
| Lote | El grupo de equipos que trae el camión en un retiro (L-00…) |
| Recepción | Cuando el operario anota en la planta que el equipo llegó |
| Diagnóstico | La revisión del técnico: si funciona, si se puede reparar o si solo sirve para reciclar |
| Borrado | Eliminar los datos del equipo con un método del estándar NIST SP 800-88 (Limpiar, Purgar o Destruir) |
| Certificado | El documento que prueba que los datos se borraron (RTI-C-…). Se comprueba en la web |
| Destino | Qué pasa con el equipo: donarlo, venderlo reacondicionado o reciclarlo |
| Pasaporte digital | La historia del equipo que ve quien lo recibe al escanear su QR (RTI-P-…) |
| Acta | El documento firmado de una entrega a una organización (RTI-D-…) |
| Puntos | Lo que gana la persona por su equipo. Cada punto vale $10 en recompensas |
| Canje | Cambiar puntos por una recompensa. Da un código (RTI-K-…) |
| Bandeja de pruebas | Donde llegan todos los correos del sistema, porque en este computador no se envían de verdad |
| Modo desarrollo | Notas amarillas que solo aparecen al probar: te dicen qué hacer para avanzar |

### El viaje de un equipo

Cada equipo pasa por estos **estados**, en orden. Al lado, quién lo hace avanzar.

| Estado | Qué significa | Quién lo hace avanzar |
|---|---|---|
| Declarado | La persona lo registró en la web | La persona, al pegarle un sticker |
| En punto de acopio | Está en el tacho | El administrador, cuando pasa el camión |
| En traslado | Va en el camión | El operario, al recibirlo |
| Recibido | Llegó a la planta | El operario, al confirmar qué es |
| Por diagnosticar | Espera la revisión | El técnico |
| Por borrar | Hay que borrar sus datos | El técnico |
| Por definir destino | Sus datos ya están borrados | El técnico (a veces, con aprobación del supervisor) |
| Con destino | Ya se decidió qué pasa con él | El técnico, cuando sale del local |
| Finalizado | Se donó, se vendió o se recicló | Fin del recorrido |

### Prepara el computador

1. **Enciende el servidor.** Abre el panel de **XAMPP** y presiona **Start** en **Apache** y en **MySQL**. Los dos
   tienen que quedar en verde.
2. **Abre el sitio** en el navegador: <http://localhost/renuevati/>.
3. **Abre la bandeja de pruebas** en otra pestaña: <http://localhost/renuevati/herramientas/correos.php>. Aquí llegan
   los enlaces para confirmar cuentas y los códigos para entrar como trabajador. Recárgala cada vez que esperes un
   correo.
4. **Abre las cuentas de prueba:** el archivo `database/cuentas_demo.md`, con el Bloc de notas.
5. **Para tener varios roles abiertos a la vez:** el navegador recuerda una sola cuenta por ventana. Usa una ventana
   normal de Edge, una **ventana InPrivate** (en Edge, Ctrl + Mayús + N) y otro navegador, como Chrome.

**Guarda una copia antes de probar.** Al probar, los datos cambian: los equipos avanzan, los puntos se gastan. Con
esta copia puedes volver atrás cuando quieras. Para eso se usa **PowerShell**: presiona la tecla Windows, escribe
PowerShell y presiona Enter. Copia esta línea, pégala (clic derecho) y presiona Enter:

```powershell
C:\xampp\mysql\bin\mysqldump.exe -u root --default-character-set=utf8mb4 --routines --result-file=C:\xampp\renuevati-antes-de-probar.sql renuevati
```

Para dejar todo como estaba, cuando termines:

```powershell
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 renuevati < C:\xampp\renuevati-antes-de-probar.sql"
```

### Cómo entrar

- **Persona o empresa:** botón **Ingresar**, arriba a la derecha. Escribe el correo y la contraseña.
- **Trabajador** (operario, técnico, supervisor o administrador): enlace **Ingreso interno**, al pie de la página. Son
  dos pasos, por seguridad:
  1. Escribe el correo de trabajo y la contraseña y presiona **Continuar**.
  2. En la bandeja de pruebas abre el correo «Tu código de ingreso a RenuevaTI», copia los 6 números, escríbelos y
     presiona **Verificar e ingresar**.

![La bandeja de pruebas con el correo del código de ingreso](guia-de-uso/01-bandeja.jpg)

La sesión de un trabajador se cierra sola tras 30 minutos sin usarla: si te pasa, vuelve a entrar.

**Si te pierdes:** como persona, abre el equipo en «Mis entregas». Una nota amarilla de «Modo desarrollo» dice qué rol
sigue y en qué pantalla. Y en cada pantalla de los trabajadores, el enlace **«¿Para qué sirve y cómo se usa?»**, bajo
el título, explica esa pantalla.

## 1. El recorrido completo de un equipo

Vas a seguir un notebook desde que su dueña lo declara hasta que sale vendido, con su certificado, sus puntos y su
pasaporte. Vas a ir cambiando de rol, como pasaría en la vida real. Toma unos 15 minutos.

### Parte A. La persona declara su equipo y lo deja en el tacho

**Dónde:** ingresa como **María** (persona).

1. En «Mi panel», presiona **Nueva entrega**.
2. Elige **Computador**. En «Marca y modelo» escribe, por ejemplo, «Notebook Lenovo IdeaPad 3». En «¿Qué quieres
   hacer?» elige **Ganar puntos**.

   **Vas a ver**, abajo, cuántos puntos da como mínimo: si funciona, si se puede reparar o si solo se recicla.
3. Presiona **Continuar al sticker**.

![Declarar el equipo: Computador, Ganar puntos y Continuar al sticker](guia-de-uso/02-nueva-entrega.jpg)

4. En «Pega y escanea el sticker», en la vida real escanearías el sticker pegado en el equipo. Aquí, la nota amarilla
   muestra stickers libres: **toca uno** y presiona **Confirmar**.

![Elegir un sticker libre y Confirmar](guia-de-uso/03-sticker.jpg)

5. **Vas a ver** «Listo, déjalo en el tacho». Ve a **Mis entregas** y abre el equipo: está **En punto de acopio** y
   se ve su sticker y en qué punto quedó. Anota el código del sticker (RTI-ST-…): lo vas a usar en la parte C.

![La ficha del equipo con su sticker, su punto y la nota de qué sigue](guia-de-uso/04-ficha-persona.jpg)

### Parte B. El administrador hace pasar el camión

En la vida real un camión pasa por el punto. Aquí, el administrador lo registra.

**Dónde:** ingresa como **administrador** (Ingreso interno).

6. En el menú de la izquierda, **Acopio y retiros**, pestaña **Puntos**.
7. Busca el punto donde quedó el equipo (lo dice la ficha de María; con los stickers de prueba suele ser
   Municipalidad de Santiago). A su derecha, elige la **fecha de hoy** y presiona **Programar**. El sistema te lleva a
   la pestaña **Retiros**.

   Si en vez de la fecha dice «Retiro el …», ese punto ya tiene un retiro programado: pasa directo al paso 8.

![En la fila del punto: la fecha de hoy y Programar](guia-de-uso/05-acopio-puntos.jpg)

8. En «Programados», busca el retiro de ese punto y presiona su **Confirmar retiro**.

   **Vas a ver** un aviso verde: el retiro quedó confirmado. Se creó un lote (L-00…) y todos los equipos que esperaban
   en ese punto, no solo el de María, quedaron **En traslado**.

![Confirmar el retiro](guia-de-uso/06-retiros.jpg)

### Parte C. El operario recibe el equipo en la planta

**Dónde:** ingresa como **operario**.

9. Entra a **Recepción**. Abajo, «Lotes en traslado» muestra lo que viene en camino: ahí está el lote del paso 8.
10. Arriba, en «Código del sticker», escribe el sticker que anotaste y presiona **Leer**. El sistema abre solo el lote
    de ese equipo. (En la planta se usa un lector de códigos.)
11. Escribe el peso, por ejemplo 2,1, y presiona **Guardar: Recibido**. La serie se puede dejar vacía.

![Anotar el peso y Guardar: Recibido](guia-de-uso/07-recepcion.jpg)

12. En el menú, **Pendientes de clasificar**. Presiona **Clasificar** en el equipo, revisa que la opción marcada sea
    «Computador» y presiona **Sí, es Computador: confirmar**.

    **Vas a ver** que el equipo pasa a **Por diagnosticar**: ahora le toca al técnico.

![Confirmar que es un computador](guia-de-uso/08-clasificar.jpg)

### Parte D. El técnico revisa, borra los datos y decide el destino

**Dónde:** ingresa como **técnico**.

13. **Busca el equipo.** En el buscador de arriba («Buscar equipo: sticker, serie o RUT») escribe el sticker y presiona
    Enter. Se abre la ficha del equipo: presiona **Abrir en el taller**.

    (La **Cola de trabajo** tiene todos los equipos pendientes, primero los que llevan más tiempo esperando; con el
    buscador llegas al tiro al tuyo.)

![Buscar el equipo por su sticker y abrirlo en el taller](guia-de-uso/09-buscar.jpg)

14. **Diagnóstico.** En «Estado del equipo» elige **Funciona**. En «¿Tiene un disco o una memoria con datos?» elige
    **Sí: pasa a borrado**. Deja «¿Tiene la cuenta bloqueada?» en **No**. Presiona **Guardar diagnóstico**.

![El diagnóstico](guia-de-uso/10-diagnostico.jpg)

15. **Borrado.** Elige el método **Purgar**. En «Técnica» escribe «Borrado criptográfico» y en «Herramienta»,
    «ShredOS 2024». En «Resultado» elige **Completo** y presiona **Guardar y generar certificado**.

    **Vas a ver** el certificado emitido (RTI-C-…). A María le llega un correo con él.

    También puede aparecer el aviso **«Borrado demasiado rápido»**: es una alerta inteligente. En la vida real un
    borrado demora mucho más que unos segundos, así que el sistema lo marca para que el supervisor lo revise. En la
    prueba es normal: sigue adelante.

![El borrado de datos](guia-de-uso/11-borrado.jpg)

16. **Destino.** Elige **Vender reacondicionado** y en «A cuánto se vendería» escribe 120000.

    **Vas a ver**, mientras escribes, los puntos que recibe María (el 25 % de lo que vale) y lo que le queda a
    RenuevaTI. Presiona **Confirmar destino**: los puntos se suman a María.

![El destino: el precio, los puntos y la cuenta](guia-de-uso/12-destino.jpg)

17. **Salida.** Presiona **Imprimir etiqueta**: es el código QR del pasaporte, que se pega en el equipo. Después marca
    la casilla «El equipo ya salió del local» y presiona **Marcar salida: Vendido**.

    **Vas a ver** que el equipo queda **Finalizado** y su pasaporte digital queda firmado.

![Imprimir la etiqueta y marcar la salida](guia-de-uso/13-salida.jpg)

### Parte E. La persona ve el resultado

**Dónde:** vuelve a la ventana de **María**.

18. Abre el equipo en **Mis entregas**: el recorrido completo, con la fecha de cada paso.
19. Presiona **Ver y descargar**: el certificado en PDF, con su código QR. **Verificación pública** lo comprueba en
    la web.
20. Presiona **Ver su pasaporte digital**: es lo que verá quien compre el equipo. No muestra nada de María.
21. Ve a **Mis puntos**, pestaña **Historial**: los puntos de este equipo y por qué fueron esos.
22. En la bandeja de pruebas están los correos que recibió María en cada paso.

![El resultado: certificado, verificación y pasaporte](guia-de-uso/14-resultado.jpg)

Listo: viste el recorrido completo. Las partes que siguen muestran todo lo demás.

## 2. ¿Y si…? Otros caminos del recorrido

Cada fila cambia un paso del recorrido de la parte 1 para ver qué hace el sistema en ese caso.

| Si quieres ver… | Haz esto | Vas a ver |
|---|---|---|
| Qué pasa al donar | Paso 2: elige **Donar** y, si quieres, a qué organización va | No suma puntos y nunca se vende. En el destino, el técnico ve a qué escuela u organización va y por qué |
| Un equipo que no guarda datos | Paso 2: elige **Pantalla** | Al clasificarlo se salta el diagnóstico y el borrado: va directo a definir su destino |
| Una persona que se equivocó de tipo | Paso 12: elige otra categoría; el botón cambia a **Corregir a…** | La corrección queda registrada y la ven el técnico y la persona; los puntos usan la categoría corregida |
| Un borrado que falla | Paso 15: en «Resultado», **Falló** | El equipo sigue por borrar y solo se permite **Destruir**; después, el único destino es reciclar |
| Un celular bloqueado con iCloud o Google | Paso 14: cuenta bloqueada **Sí** | El único destino posible es reciclar |
| Una venta de alto valor | Paso 16: escribe 350000 | Queda **Esperando aprobación**: el supervisor decide en **Aprobaciones** |
| Un cambio grande de puntos | Paso 16: abre **Ajustar los puntos**, escribe 1000 y un motivo | Como cambia más del 20 %, también lo aprueba un supervisor |
| Donar un equipo que daba puntos | Paso 16: **Reacondicionar y donar** | La cuenta muestra que RenuevaTI pierde y pide aprobación |
| Un equipo sospechoso al llegar | Paso 11: **Recibir y retener**, con motivo y lugar | Queda retenido; María solo ve «En revisión»; lo resuelve el supervisor en **Equipos retenidos** |
| Un equipo sospechoso en el taller | Paso 14: **Retener equipo** | Lo mismo, desde el técnico |
| Un peso imposible | Paso 11: escribe 30 kilos para un celular | Te avisa mientras escribes y aparece en **Alertas** |
| Un equipo que no llegó en el camión | Deja un equipo del lote sin leer, marca la casilla y presiona **Cerrar recepción del lote** | Queda **No recibido** y a su dueño le llega un correo |
| Un equipo que llega sin sticker | Como operario: **Llegó sin sticker** | Si su serie calza con un equipo declarado, lo une a su dueño; si no, queda como donación anónima con un sticker interno |
| Arrepentirse de pedir aprobación | Como técnico, con el equipo esperando: **Cancelar solicitud** | Vuelve a definir su destino |

## 3. Persona: todo lo que puede hacer

1. **Crear una cuenta nueva.** En la portada, **Crear cuenta**. Completa los datos y acepta los términos. En la bandeja
   abre «Confirma tu correo en RenuevaTI» y su enlace: sin eso no se puede entrar.
2. **Recuperar la contraseña.** En «Ingresar», **¿Olvidaste tu contraseña?**: escribe el correo y presiona **Enviar
   enlace**. En la bandeja llega «Crea una nueva contraseña en RenuevaTI».
3. **Reconocer el equipo con una foto.** En Nueva entrega, **Reconocer con una foto** y elige
   `database/ejemplos/foto-notebook.jpg`. La inteligencia artificial sugiere qué es. La primera vez demora unos
   segundos.
4. **Leer el número de serie con una foto.** **Leer con una foto** y elige `database/ejemplos/etiqueta-notebook.png`
   (tiene código de barras) o `etiqueta-monitor.png` (solo texto).
5. **Entregar varios equipos juntos.** **Agregar otro equipo** antes de continuar.
6. **Eliminar un equipo.** Si todavía no tiene sticker, se elimina desde **Mis entregas**.
7. **Canjear puntos.** **Mis puntos**, pestaña **Canjear**: elige una recompensa, **Canjear** y confirma. Aparece un
   código RTI-K-… que también llega por correo. El administrador lo valida en **Canjes**.
8. **Donar puntos a una escuela.** **Mis puntos**, pestaña **Donar**, o desde la página del pedido en «Comunidad».
9. **Mi cuenta.** Cambiar los datos, el correo (hay que confirmar el nuevo) o la contraseña, y **Descargar mis datos**.
10. **Eliminar la cuenta.** Pruébalo solo con una cuenta creada para eso: pide la contraseña y escribir ELIMINAR. Los
    equipos ya entregados quedan como donación anónima y sus certificados siguen siendo válidos.
11. **Ayuda.** Qué significa cada estado y cómo funcionan los puntos.

## 4. Empresa: entregar muchos equipos

Una empresa declara de una vez todos los equipos que renueva, con una planilla de Excel, y pide que los retiren en su
oficina.

1. **Registrar una empresa.** **Crear cuenta** y elige empresa (o **Registrar mi empresa**, en la página «Empresas»).
   Usa un RUT de empresa válido. Confirma el correo en la bandeja.
2. **Aprobarla.** Como administrador: **Cuentas**, pestaña **Empresas**, **Aprobar** (o **Rechazar** con un motivo).
   Mientras no esté aprobada, no puede declarar equipos.
3. **Abre la carga con planilla.** Ingresa como la empresa **Andes Sur** (su correo y contraseña están en
   `database/cuentas_demo.md`) y presiona **Nueva entrega**. A la derecha está «Cargar planilla CSV».

   Una planilla CSV es una planilla de Excel guardada como «CSV (delimitado por comas)»: un equipo por fila y tres
   columnas, `categoria`, `marca_modelo` y `serie` (la serie puede ir vacía). **Descargar plantilla** te da una vacía
   para llenar. Los ejemplos de `database/ejemplos/` se abren con doble clic en Excel, para ver cómo son.
4. **Prueba primero la planilla con errores.** En «Archivo .csv» presiona **Seleccionar archivo** (o «Elegir
   archivo»), elige `database/ejemplos/planilla-con-errores.csv` y presiona **Cargar planilla**.

   **Vas a ver** «6 filas leídas: 1 válidas, 5 con errores» y una tabla con el problema de cada fila: falta la
   categoría, una categoría que no existe («Nave espacial»), una serie repetida, una marca demasiado corta y una serie
   con símbolos. No agrega ninguna: o entra la planilla completa, o nada.

![La planilla con errores: dice qué fila falla y por qué](guia-de-uso/19-planilla-errores.jpg)

5. **Ahora la planilla buena.** Elige `database/ejemplos/planilla-oficina-22-equipos.csv` (22 equipos de una oficina:
   notebooks, celulares, monitores, una impresora…) y presiona **Cargar planilla**.

   **Vas a ver** «Planilla cargada: 22 equipos agregados» y la lista abajo. Si cargas la misma planilla otra vez,
   marca las series repetidas: no deja declarar dos veces el mismo equipo.

![Los 22 equipos de la planilla, en la lista de la entrega](guia-de-uso/20-planilla-cargada.jpg)

6. **Pide el retiro.** Con 20 equipos o más aparece «Son 20 o más: retiramos en tu dirección». Escribe la dirección y
   una fecha preferida (desde dos días más, sin domingos), marca la casilla de los celulares si aparece y presiona
   **Enviar solicitud de retiro (22 equipos)**. Con menos de 20, el botón dice **Guardar entrega** y cada equipo se
   lleva a un punto de acopio.

   **Vas a ver** «Enviamos tu solicitud de retiro por 22 equipos».

![Pedir el retiro: la dirección, la fecha y Enviar solicitud de retiro](guia-de-uso/21-pedir-retiro.jpg)

7. **Programar el retiro.** Como administrador: **Acopio y retiros**, pestaña **Retiros**, «Solicitudes de empresas
   por programar». Elige la fecha y presiona **Programar**. Cada equipo recibe un sticker y la empresa, un correo.
8. **El día del retiro.** **Etiquetas** descarga los stickers para imprimir. **Cambiar fecha** avisa a la empresa.
   **Confirmar retiro** crea el lote, y desde ahí sigue igual que la parte C del recorrido.
9. **El sello.** Cuando llega su primer equipo a la planta, el panel de la empresa muestra su sello de «Empresa
   donante» para descargar y poner en su sitio web.

## 5. Ayuda a la comunidad: equipos para escuelas

El paso a paso para la presentación está en `GUIA_DEFENSA.md`, sección 3. En resumen:

1. **La organización pide.** Sin cuenta: menú **Comunidad**, **Pedir equipos para mi comunidad**. Confirma el correo
   en la bandeja y guarda el código de seguimiento (RTI-A-…) que llega en otro correo.
2. **El administrador publica.** **Ayuda a la comunidad**, **Publicar el pedido** (o **No publicar**, con un motivo).
3. **La gente ayuda.** Como persona, en Comunidad: **Donar mi equipo**, o entra al pedido y **Donar puntos**.
4. **El técnico reparte y entrega.** **Entregas a la comunidad**: **Repartir**; marca la casilla y **Entregar y emitir
   el acta**. **Imprimir el acta** da el PDF con su QR.
5. **Cualquiera comprueba el acta.** **Ver el acta**, abre **Compruébalo por tu cuenta** y cambia una letra del texto:
   se pone en rojo.
6. **La organización confirma que llegó.** Con el código de seguimiento: **Ya hice un pedido**, escribe quién recibió y
   un mensaje, y presiona **Confirmar que llegaron**. El mensaje aparece en Comunidad y le llega a quienes ayudaron.
7. **Más:** el administrador puede **Reenviar enlace**, **Cerrar** un pedido u **Ocultar** un mensaje; la organización
   puede cerrar su pedido con «Ya no necesitamos los equipos».

## 6. Operario

- **Recepción:** la parte C del recorrido. Para recibir un camión completo, abre su lote en «Lotes en traslado» con
  **Abrir**, lee el sticker de cada equipo y, al final, marca la casilla y presiona **Cerrar recepción del lote**.
- **Leer la serie con una foto:** está en Recepción y en **Llegó sin sticker**.
- **Foto con inteligencia artificial:** en «Llegó sin sticker», al subir la foto la IA marca la categoría si está
  segura. Al clasificar, la sección «Fotos» dice qué ve y avisa si no calza con lo declarado.

## 7. Técnico

### Llenar el diagnóstico con el script

**Para qué sirve:** en vez de escribir a mano el modelo, la serie, el procesador, la RAM, el disco y el sistema, el
técnico ejecuta un pequeño programa (un «script») en el equipo que está revisando. El script lee esos datos de Windows
y los guarda en un archivo `.json`; el técnico lo carga en la ficha y los campos se llenan solos. El script solo lee:
no cambia ni borra nada del equipo.

1. **Ejecuta el script.** En la vida real se ejecuta en el equipo que se revisa; para la prueba, ejecútalo en este
   mismo computador. Abre PowerShell (tecla Windows, escribe PowerShell y presiona Enter), pega esta línea y presiona
   Enter:

   ```powershell
   powershell -ExecutionPolicy Bypass -File "C:\xampp\htdocs\renuevati\assets\descargas\renuevati-diagnostico.ps1"
   ```

   **Vas a ver**, en unos segundos, «Diagnostico guardado en:» y la ruta del archivo, que queda en el **Escritorio**.
   Si el equipo no trae número de serie (pasa con los PC armados), el archivo se llama `diagnostico-equipo.json` y el
   script avisa que la serie se anota desde la etiqueta.

   Ejecutar el script **no** llena la ficha por sí solo: deja el archivo, y ese archivo se elige en la ficha (paso 3).

   El mismo script se descarga desde el enlace «script de diagnóstico» de la ficha del equipo, para llevarlo en un
   pendrive a otro computador. Ahí basta con clic derecho sobre el archivo › **Ejecutar con PowerShell**: la ventana
   espera un Enter y abre la carpeta con el archivo marcado.
2. **Abre un equipo por diagnosticar.** Como **técnico**, abre un equipo «Por diagnosticar»: el de la parte 1 (paso
   13) o uno de la **Cola de trabajo** con el filtro **Diagnosticar**.
3. **Elige el archivo.** En «Llenar con el script de diagnóstico», presiona **Seleccionar archivo** (o «Elegir
   archivo») y elige el `.json` del Escritorio. Se carga solo, apenas lo eliges: no hace falta presionar **Cargar**.

![Elegir el archivo del script: se carga solo](guia-de-uso/17-cargar-script.jpg)

4. **Revisa los campos.**

   **Vas a ver** «Datos cargados desde el script» y los campos llenos: modelo, procesador, RAM, disco y sistema. Como
   lo ejecutaste en este computador, son los datos de este computador, no los del equipo de la prueba. Si el archivo
   no trae serie, se mantiene la que ya estaba. ¿Elegiste otro archivo por error? **Quitar y completar a mano**.

![Los campos llenos por el script](guia-de-uso/18-script-cargado.jpg)

5. **Termina el diagnóstico.** Elige el «Estado del equipo» y si tiene datos, y presiona **Guardar diagnóstico**. El
   diagnóstico se guarda junto con el archivo original del script, como respaldo.

Sin ejecutar nada, también puedes cargar `database/ejemplos/diagnostico-ejemplo.json`: es el archivo que dejaría el
script en un notebook HP.

### Otras cosas del técnico

- **Ver la cuenta de un equipo:** en el destino, prueba distintos precios y costos de reparación: cambian los puntos y
  lo que le queda a RenuevaTI.
- **Elegir otra organización al donar:** en «Si se dona, a quién va», **Ver el cálculo o elegir otro**. Pide escribir
  por qué.
- **Pasaporte:** **Imprimir etiqueta** antes de marcar la salida; después ábrelo con su código en «Pasaporte digital».
- **Filtrar la cola:** por el paso que toca (Diagnosticar, Borrar, Definir destino…). Muestra 15 por página.

## 8. Supervisor

- **Aprobaciones:** lo que pidió el técnico (un precio alto, un ajuste grande o una pérdida). **Aprobar** suma los
  puntos; **Rechazar** pide un comentario y devuelve el equipo al técnico.
- **Equipos retenidos:** elige el caso y decide: entregarlo a Carabineros o a la PDI (con el número de parte) o
  liberarlo con un motivo. Presiona **Guardar decisión**.
- **Alertas inteligentes:** el sistema avisa lo que se sale de lo normal y explica por qué. En cada alerta,
  **Responder**: **Es normal** o **Confirmar alerta**, con una nota si quieres. Ya hay alertas de ejemplo.
- **Registro de actividad:** ver la parte 9, «Seguridad».

## 9. Administrador

**Panel**
- Las cifras del periodo (elige un mes en «Periodo») y «Ahora mismo», que se actualiza solo.
- **Ver el tiempo real:** deja el Panel abierto en una ventana. En otra ventana, **Acopio y retiros**: abre un punto,
  escribe un nivel en «Probar sin sensor» y presiona **Enviar lectura de prueba**. La lectura aparece en el Panel sin
  recargar.

**Acopio y retiros**
- **Puntos:** qué tan lleno está cada tacho y cuándo se llenará. **Guardar niveles** a mano, **Programar** un retiro y
  **Nuevo punto** (aparece en el mapa del sitio).
- **Sensor de un punto:** al abrir un punto, «Sensor de llenado». La llave del punto Municipalidad de Santiago y el
  comando para mandarle una lectura, como lo haría un sensor real, están en `database/cuentas_demo.md`. No crees una
  llave nueva en ese punto: la anterior deja de servir. Para probar **Crear una llave nueva**, usa otro punto.
- **Retiros:** confirmar, **Cambiar fecha**, cancelar, **Etiquetas** de una empresa y los últimos retiros confirmados.
- **Ruta:** el recorrido más corto del camión en el mapa. **Programar la ruta completa** programa todas sus paradas.
- **Gemelo digital** (botón en la pestaña Ruta): una simulación para probar otra regla de retiros. Mueve «Tu regla»,
  **Buscar la mejor regla** y **Reproducir**. No cambia nada real.
- **Stickers:** **Generar lote** de stickers para un punto (PDF para imprimir) y **Anular** un sticker o un lote.

**Ayuda a la comunidad:** ver la parte 5.

**Cuentas**
- **Empresas:** aprobar o rechazar las nuevas.
- **Trabajadores:** **Crear trabajador** con su nombre, correo y rol. En la bandeja llega «Crea tu contraseña de
  RenuevaTI»; con eso puede entrar. También: **Editar** (cambiar el rol), **Desactivar** y **Reenviar enlace**.

**Puntos y canjes**
- **Economía:** cuánto entró, cuánto recibieron las personas y cuánto le quedó a RenuevaTI. Mueve el control de «¿Y si
  la parte de la persona fuera otra?» para simular. «Supuestos» cambia los costos de verdad.
- **Recompensas:** **Nueva recompensa** con lo que cuesta y una foto: los puntos se calculan solos y aparece en el
  sitio.
- **Canjes:** escribe un código RTI-K-… y presiona **Revisar**. **Marcar como usado** (ya no sirve otra vez) o **Anular
  el canje** (devuelve los puntos).
- **Valores:** los puntos mínimos de cada tipo de equipo y los parámetros (cuántos equipos necesita una empresa para
  pedir retiro, a qué nivel se retira un tacho, plazos).

**Seguridad**
- **Alertas:** igual que el supervisor.
- **Equipos reportados:** **Agregar** la serie de un equipo robado o perdido, con su número de denuncia. Si después
  llega un equipo con esa serie (escríbela en el paso 11 del recorrido), queda retenido solo y se avisa al supervisor.
- **Registro de actividad:** todo lo que pasó, quién lo hizo y cuándo. **Filtrar**, **Exportar CSV** (para Excel) y
  **«¿Y si alguien cambiara un movimiento en la base? Pruébalo»**: **Simular el cambio** muestra cómo el sistema
  detecta un dato alterado.

**Noticias:** **Nueva noticia** con título, resumen, texto y foto. Si no marcas «Publicada», queda como borrador.

**Buscador:** arriba, en cualquier pantalla de trabajador. Busca un equipo por su sticker, su serie o el RUT.

## 10. Sin cuenta: lo que ve cualquier visitante

- **Portada:** las cifras en vivo, cómo funciona y las escuelas que necesitan equipos.
- **Puntos de acopio:** el mapa, buscar por comuna y «Usar mi ubicación» (esto último necesita internet).
- **Recompensas:** una calculadora: elige el equipo, cómo está y cuánto vale, y mira cuántos puntos da y para qué
  alcanza.
- **Verificar certificado:** escribe un código RTI-C-… (está en el PDF del certificado). Abre **Cómo comprobarla** y
  cambia una letra del texto: se pone en rojo porque la firma ya no calza. Si tienes el equipo, puedes comprobar su
  serie sin que el sitio la muestre.

![Al cambiar una letra, la firma ya no calza](guia-de-uso/15-verificar.jpg)

- **Pasaporte digital y acta:** lo mismo, con códigos RTI-P-… y RTI-D-….
- **Laboratorio forense:** en la portada, «Míralo en vivo: formatear no es borrar». Muestra por qué formatear no basta.
  **Agregar una foto tuya**, **Formato rápido**, **Recuperar archivos** (¡aparece la foto!), **Limpiar (NIST)** o
  **Purgar (NIST)** y **Comprobar el borrado**. **Ver la demostración narrada** lo hace solo y lo explica paso a paso, con subtítulos y en voz alta (dura minuto y medio).
- **RecyclenBot:** el asistente con inteligencia artificial, «¿Tienes dudas?» abajo a la derecha. El parlante de cada respuesta la lee con una voz natural que funciona sin internet; con el botón de ondas, arriba, se elige otra voz o la velocidad. Escríbele como
  quieras, incluso con errores: «cuantos punto me dan por un note», «¿y si no funciona?», «dónde dejo mi celu en
  maipú», «kiero donar mi note a una escuela», o un código RTI-C-…. Abre **«¿Cómo lo entendí?»** para ver cómo leyó
  la pregunta.

![RecyclenBot respondiendo una pregunta escrita con errores](guia-de-uso/16-bot.jpg)

- **Contacto:** el mensaje llega a la bandeja de pruebas.
- **Letra más grande:** el botón «Aa» de arriba.
- **Instalarlo como app:** en Edge o Chrome aparece «Instalar la app» al pie de la página. Si después apagas Apache,
  la app muestra «Estás sin conexión».

## 11. Tareas por consola

Algunas tareas no tienen botón: se ejecutan en PowerShell. Primero entra a la carpeta del proyecto:

```powershell
cd C:\xampp\htdocs\renuevati
```

Y después la que necesites:

| Escribe esto | Para qué sirve |
|---|---|
| `C:\xampp\php\php.exe tareas\preparar-defensa.php` | Pone al día las fechas de los datos de prueba (úsalo la mañana de una presentación) |
| `C:\xampp\php\php.exe tareas\diaria.php` | La revisión que el sistema hace cada día: tachos por retirar, registro, alertas y limpieza |
| `C:\xampp\php\php.exe pruebas\ejecutar.php` | Las pruebas automáticas: revisan que todo funcione (no cambian datos) |
| `C:\xampp\php\php.exe tareas\evaluar-asistente.php` | Cuánto acierta RecyclenBot |
| `C:\xampp\php\php.exe tareas\evaluar-alertas.php` | Cuánto detectan las alertas |
| `C:\xampp\php\php.exe tareas\respaldo.php` | Un respaldo de la base en `storage/respaldos/` |
| `C:\xampp\php\php.exe tareas\generar-guia.php` | Vuelve a armar `GUIA_DE_USO.html` si cambias esta guía o sus capturas |

Para revisar que la instalación esté bien, abre <http://localhost/renuevati/herramientas/comprobar.php>.

## 12. Si algo no anda

| Qué pasa | Qué hacer |
|---|---|
| La página dice que no puede conectar con la base de datos | MySQL está apagado: presiona **Start** en MySQL, en XAMPP, y recarga |
| La página no carga | Apache está apagado: presiona **Start** en Apache |
| «Tu sesión venció» | Vuelve a entrar. Si eres trabajador, con un código nuevo de la bandeja |
| No llega un correo | Recarga la bandeja de pruebas: los más nuevos están arriba |
| No sé qué sigue | Como persona, abre el equipo y lee la nota amarilla de «Modo desarrollo» |
| Quiero empezar de nuevo | Restaura la copia de «Antes de empezar». Si lo instalaste con el instalador, también sirve volver a abrir su `INSTALAR.bat` y responder **S** |
| Voy a apagar el computador | Apaga MySQL bien, en PowerShell: `C:\xampp\mysql\bin\mysqladmin.exe -u root shutdown` |
