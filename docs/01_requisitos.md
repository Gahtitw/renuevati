**Requisitos, estados y modelo de datos**

RenuevaTI · MVP · Versión definitiva

Juan Diego Zapata Pacheco · Grupo 5 · Taller de Proyecto de Especialidad TPE401 · Noviembre 2026

# De dónde sale este documento

Todo lo que sigue sale de tres documentos definitivos: los **wireframes del MVP** (40 pantallas), el **diagrama de actividades** del sistema y los **casos de uso** CU-01 a CU-42. Cada requisito indica el caso de uso que cubre y la página donde se ve, para poder seguirlo de un documento a otro.

Contenido: requisitos funcionales (sección 1), requisitos no funcionales (sección 2), diagrama de estados del equipo (sección 3) y modelo de datos (sección 4).

# 1. Requisitos funcionales

Son 72. Cada uno dice qué debe hacer el sistema.

## Acceso y cuentas

| **N°** | **El sistema debe…**                                                                                                                                                                                | **Caso de uso** | **Páginas** |
|--------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-01  | Registrar una persona con nombres, apellidos, correo, contraseña y aceptación de la política de privacidad.                                                                                         | CU-05           | P04         |
| RF-02  | Registrar una empresa con razón social, RUT (dígito verificador válido y no repetido), nombre de contacto, correo, contraseña, dirección de retiro y la opción de aparecer en "Empresas que donan". | CU-05           | P04         |
| RF-03  | Enviar un enlace de confirmación de correo que vence en 24 horas. La cuenta no se puede usar hasta confirmarlo.                                                                                     | CU-06           | P04         |
| RF-04  | Dejar la cuenta de empresa Pendiente después de confirmar el correo y avisar al administrador. Mientras esté Pendiente puede entrar, pero no declarar equipos.                                      | CU-36           | U01e        |
| RF-05  | Iniciar sesión con correo y contraseña. Tras 5 intentos fallidos, bloquear la cuenta 15 minutos.                                                                                                    | CU-07           | P03         |
| RF-06  | Recuperar la contraseña con un enlace de un solo uso que vence en 30 minutos. Sirve para usuarios y trabajadores.                                                                                   | CU-08           | P05         |
| RF-07  | Ingreso interno en dos pasos: contraseña y código de 6 dígitos enviado por correo, que vence en 10 minutos, con un máximo de 5 intentos y reenvío cada 30 segundos.                                 | CU-19           | P06a, P06b  |
| RF-08  | Validar en el servidor, en cada petición, que el rol pueda ver la página y hacer la acción.                                                                                                         | Todos           | Todas       |
| RF-09  | Cerrar sesión desde cualquier página con sesión.                                                                                                                                                    | CU-07, CU-19    | Todas       |

## Parte pública

| **N°** | **El sistema debe…**                                                                                                                                    | **Caso de uso** | **Páginas** |
|--------|---------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-10  | Mostrar los puntos de acopio activos en un mapa, con dirección y horario, y permitir buscar por comuna o usar la ubicación.                             | CU-01           | P01         |
| RF-11  | Mostrar en el inicio las cifras de impacto en vivo: kilos, equipos recibidos, equipos donados y certificados.                                           | CU-01           | P01         |
| RF-12  | Verificar un certificado con su código o QR y mostrar código, fecha, equipo, serie parcialmente oculta, método, técnica y técnico, sin datos del dueño. | CU-02           | P02         |
| RF-13  | Listar y mostrar las noticias publicadas.                                                                                                               | CU-03           | P01, P07    |
| RF-14  | Responder preguntas frecuentes con RecyclenBot, con preguntas y respuestas definidas de antemano.                                                       | CU-04           | P01, P07    |
| RF-15  | Mostrar la lista "Empresas que donan" con las empresas aprobadas que aceptaron aparecer.                                                                | CU-01           | P01         |

## Usuario y empresa

| **N°** | **El sistema debe…**                                                                                                                                                                                                                           | **Caso de uso** | **Páginas** |
|--------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-16  | Mostrar el panel con el saldo de puntos (persona), el resumen de equipos, las entregas recientes y los puntos de acopio cercanos.                                                                                                              | CU-14           | U01, U01e   |
| RF-17  | Declarar uno o más equipos con categoría, marca y modelo, serie o IMEI (opcional) y modalidad Donar o Ganar puntos.                                                                                                                            | CU-09           | U02a        |
| RF-18  | Si el equipo es un celular o un Mac, preguntar si ya se quitó la cuenta de iCloud o Google y mostrar cómo hacerlo.                                                                                                                             | CU-09           | U02a        |
| RF-19  | Para empresas: modalidad siempre Donar; agregar equipos a mano o con una planilla CSV de hasta 500 filas, validar cada fila y mostrar los errores antes de guardar; ofrecer la plantilla.                                                      | CU-10           | U02ae       |
| RF-20  | Si una empresa declara 20 equipos o más en una entrega, crear una solicitud de retiro con la dirección y dos fechas preferidas, y avisar al administrador.                                                                                     | CU-11           | U02ae       |
| RF-21  | Vincular un sticker leyendo el código con la cámara o escribiéndolo. Validar que exista, esté libre y no esté anulado. El punto de acopio sale del lote del sticker. Pedir una foto del equipo con el sticker y permitir hacerlo después.      | CU-12           | U02b        |
| RF-22  | Mostrar la confirmación de la vinculación y enviarla por correo.                                                                                                                                                                               | CU-12           | U02c        |
| RF-23  | Listar las entregas del usuario con filtros: todas, en proceso, finalizadas y no recibidas.                                                                                                                                                    | CU-14           | U03         |
| RF-24  | Eliminar un equipo Declarado que todavía no tiene sticker.                                                                                                                                                                                     | CU-13           | U03         |
| RF-25  | Mostrar el recorrido de cada equipo con la fecha de cada estado. Un equipo Retenido se muestra como "En revisión" sin el motivo, y uno entregado a la policía como "Proceso cerrado". Si no guarda datos, explicar por qué no hay certificado. | CU-14           | U04         |
| RF-26  | Descargar el certificado de borrado en PDF.                                                                                                                                                                                                    | CU-15           | U04         |
| RF-27  | Mostrar a la persona su saldo confirmado, el historial de puntos y los equipos que aún no tienen puntos.                                                                                                                                       | CU-16           | U05         |
| RF-28  | Editar los datos de la cuenta (la empresa, su dirección y la opción de aparecer en la lista), cambiar la contraseña y ver qué datos se guardan.                                                                                                | CU-17           | U06         |
| RF-29  | Eliminar la cuenta: borrar los datos personales, dejar los equipos como donaciones anónimas y perder los puntos. No se permite si hay un equipo en revisión.                                                                                   | CU-17           | U06         |
| RF-30  | Para empresas: ver sus solicitudes de retiro con su estado y descargar el sello "Empresa donante RenuevaTI".                                                                                                                                   | CU-18           | U01e        |

## Puntos de acopio y retiros

| **N°** | **El sistema debe…**                                                                                                                                                                                                         | **Caso de uso** | **Páginas** |
|--------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-31  | Crear, editar y desactivar puntos de acopio con nombre, comuna, dirección, coordenadas y horario.                                                                                                                            | CU-38           | A04         |
| RF-32  | Generar un lote de stickers con códigos únicos para un punto y entregarlo en un PDF para imprimir.                                                                                                                           | CU-38           | A04         |
| RF-33  | Anular stickers por código o por lote. Anular un lote solo anula sus stickers libres.                                                                                                                                        | CU-38           | A04         |
| RF-34  | Anotar el nivel de llenado de cada punto.                                                                                                                                                                                    | CU-38           | A04         |
| RF-35  | Tarea diaria a las 06:00: marcar los puntos con nivel de 80 % o más, o con 14 días sin retiro, y avisar al administrador.                                                                                                    | CU-42           | A04         |
| RF-36  | Programar el retiro de un punto con fecha.                                                                                                                                                                                   | CU-39           | A04         |
| RF-37  | Para solicitudes de empresas: programar el retiro, asignar un sticker a cada equipo declarado, generar un PDF de etiquetas con código, marca, modelo y serie, y avisar a la empresa. También permitir cancelar la solicitud. | CU-39           | A04         |
| RF-38  | Confirmar un retiro: crear el lote y pasar a En traslado los equipos En punto de acopio de ese punto, o los equipos Declarados de esa empresa. Actualizar la fecha del último retiro del punto.                              | CU-39           | A04         |

## Recepción en planta

| **N°** | **El sistema debe…**                                                                                                                                                                                                 | **Caso de uso** | **Páginas**             |
|--------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------------------|
| RF-39  | Listar los lotes en traslado y abrir uno, mostrando cuántos equipos se han escaneado y cuáles faltan.                                                                                                                | CU-20           | O01a                    |
| RF-40  | Escanear un sticker (lector USB o teclado), mostrar lo declarado y registrar la serie leída y el peso. El equipo pasa a Recibido. Si la serie leída es distinta de la declarada, guardar las dos.                    | CU-20           | O01a                    |
| RF-41  | Registrar un equipo que llegó sin sticker con categoría, marca y modelo, serie, peso y foto. Si trae un sticker libre, usar ese código; si no, generar un sticker interno imprimible.                                | CU-21           | O01d                    |
| RF-42  | Si la serie de un equipo sin sticker calza con un equipo declarado que aún no llega, asociarlo a esa entrega y anular su sticker anterior. Si no calza, crearlo como donación anónima, sin dueño, puntos ni correos. | CU-21           | O01d                    |
| RF-43  | Cerrar la recepción de un lote: los equipos no escaneados pasan a No recibido y se avisa por correo a sus dueños.                                                                                                    | CU-22           | O01a                    |
| RF-44  | Comparar la serie o el IMEI con los reportes vigentes al recibir, al registrar sin sticker y al diagnosticar. Si coincide, pasar el equipo a Retenido, mostrar la alerta y avisar al supervisor.                     | CU-24           | O01a, O01c, O01d, TE02a |
| RF-45  | Permitir al operario y al técnico retener un equipo a mano, con motivo y ubicación en bodega.                                                                                                                        | CU-25           | O01c, O01b, TE02a       |
| RF-46  | Clasificar el equipo con una categoría sugerida según lo declarado. Si la categoría guarda datos, pasa a Por diagnosticar; si no, a Por definir destino.                                                             | CU-23           | O01b                    |
| RF-47  | Listar los equipos recibidos que aún no se clasifican.                                                                                                                                                               | CU-23           | O02                     |
| RF-48  | Mientras un equipo esté Retenido, no se puede clasificar, diagnosticar, borrar ni recibir destino, y sus puntos quedan en pausa.                                                                                     | CU-25           | Todas                   |

## Diagnóstico, borrado y destino

| **N°** | **El sistema debe…**                                                                                                                                                                     | **Caso de uso** | **Páginas** |
|--------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-49  | Mostrar al técnico la cola compartida, con filtros por siguiente paso.                                                                                                                   | CU-26           | TE01        |
| RF-50  | Registrar el diagnóstico cargando el JSON del script o a mano: modelo, serie, procesador, RAM, disco, sistema, estado, falla, si tiene datos y si tiene cuenta bloqueada.                | CU-26           | TE02a       |
| RF-51  | Registrar el borrado con método NIST SP 800-88 (Limpiar, Purgar o Destruir), técnica, herramienta y resultado. Si falla, solo se permite Destruir.                                       | CU-27           | TE02b       |
| RF-52  | Con resultado completo, generar el certificado con código único, QR y PDF, y avisar al dueño por correo.                                                                                 | CU-27           | TE02b       |
| RF-53  | Para equipos sin datos, saltar el borrado y pedir el estado del equipo al definir el destino.                                                                                            | CU-28           | TE02d       |
| RF-54  | Recomendar un destino y validar las reglas: Donar no se vende, y un equipo con cuenta bloqueada o disco destruido solo va a Reciclar. Si el destino es Vender, pedir un precio estimado. | CU-28           | TE02c       |
| RF-55  | Sugerir los puntos con la tabla (categoría y estado), dar 0 puntos a las donaciones y permitir un ajuste con motivo.                                                                     | CU-28           | TE02c       |
| RF-56  | Si el ajuste pasa el ±20 % o el precio supera el monto de alto valor, crear una solicitud de aprobación y dejar el equipo Esperando aprobación. El técnico puede cancelarla.             | CU-29           | TE02e       |
| RF-57  | Al pasar a Con destino, confirmar los puntos del usuario si la modalidad es Ganar puntos y avisar por correo.                                                                            | CU-28           | TE02c, S01  |
| RF-58  | Marcar la salida del equipo (donado, vendido o reciclado), dejarlo Finalizado y avisar por correo.                                                                                       | CU-30           | TE02c       |

## Supervisión

| **N°** | **El sistema debe…**                                                                                                                         | **Caso de uso** | **Páginas** |
|--------|----------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-59  | Listar los equipos retenidos y los casos resueltos, con el detalle de cada caso.                                                             | CU-32           | S02         |
| RF-60  | Resolver un caso: registrar la entrega a Carabineros o la PDI con N° de parte (estado final), o liberarlo con un motivo (vuelve a Recibido). | CU-32           | S02         |
| RF-61  | Listar las solicitudes de aprobación y aprobar o rechazar con comentario. Nadie aprueba sus propias solicitudes.                             | CU-31           | S01         |

## Administración y control

| **N°** | **El sistema debe…**                                                                                                                                                                                                                                                             | **Caso de uso** | **Páginas** |
|--------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------|-------------|
| RF-62  | Mostrar el panel de impacto: kilos, equipos recibidos, certificados, equipos donados, equipos por mes, por destino y por estado.                                                                                                                                                 | CU-34           | A01         |
| RF-63  | Crear trabajadores con su rol (reciben un enlace para fijar la contraseña, válido 24 horas), editarlos y desactivarlos. No se eliminan.                                                                                                                                          | CU-35           | A02         |
| RF-64  | Listar las empresas pendientes con el plazo de 72 horas, aprobarlas o rechazarlas con un motivo que se envía por correo, y listar las aprobadas.                                                                                                                                 | CU-36           | A07         |
| RF-65  | Editar la tabla de puntos por categoría y estado (cables por kilo) y los parámetros: umbral de empresa, nivel de retiro, días sin retiro, ajuste máximo, monto de alto valor y plazo de respuesta a empresas. Guardar quién y cuándo los cambió.                                 | CU-37           | A03         |
| RF-66  | Agregar, buscar y cerrar reportes de equipos con serie o IMEI, equipo, origen y N° de denuncia. Al agregar uno, compararlo con los equipos en proceso.                                                                                                                           | CU-40           | A05         |
| RF-67  | Crear, editar y publicar noticias con título, resumen, texto, foto y empresa relacionada (opcional), o guardarlas como borrador.                                                                                                                                                 | CU-41           | A08         |
| RF-68  | Consultar el registro de actividad con filtros (quién, acción, fechas) y exportarlo en CSV, sin poder editarlo ni borrarlo.                                                                                                                                                      | CU-33           | S03, A06    |
| RF-69  | Buscar un equipo por sticker, serie o RUT desde las páginas internas.                                                                                                                                                                                                            | CU-20, CU-26    | Internas    |
| RF-70  | Validar en el servidor cada cambio de estado contra la tabla de transiciones.                                                                                                                                                                                                    | Todos           | Todas       |
| RF-71  | Registrar cada acción con quién la hizo, su rol, qué hizo, sobre qué, el valor antes y después, la IP, la fecha y la hora.                                                                                                                                                       | CU-33           | Todas       |
| RF-72  | Enviar correos automáticos al: confirmar la cuenta, recuperar la contraseña, ingresar como trabajador (código), responder a una empresa, vincular un sticker, programar un retiro de empresa, marcar No recibido, emitir un certificado, quedar Con destino y quedar Finalizado. | Varios          | —           |

# 2. Requisitos no funcionales

Son 24. Dicen cómo debe funcionar el sistema y cómo se comprueba cada uno.

| **N°** | **Categoría**  | **Requisito**                                                                                                                                                                                                    | **Cómo se verifica**                        |
|--------|----------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|---------------------------------------------|
| RNF-01 | Seguridad      | Las contraseñas se guardan con un hash lento (bcrypt o Argon2), nunca en texto plano.                                                                                                                            | Revisar la tabla: solo hay hashes           |
| RNF-02 | Seguridad      | Todo el sitio funciona solo por HTTPS. También lo exige el navegador para usar la cámara.                                                                                                                        | Abrir por http redirige a https             |
| RNF-03 | Seguridad      | Los formularios se protegen contra CSRF, y las entradas se validan y escapan contra inyección SQL y XSS. Las consultas usan parámetros.                                                                          | Pruebas con entradas maliciosas             |
| RNF-04 | Seguridad      | Las sesiones vencen tras 30 minutos sin uso en las páginas internas y 2 horas en las de usuario.                                                                                                                 | Esperar el tiempo y recargar                |
| RNF-05 | Seguridad      | Los tokens y códigos se guardan como hash y son de un solo uso.                                                                                                                                                  | Revisar las tablas token y codigo_ingreso   |
| RNF-06 | Privacidad     | Cumplir la Ley 19.628 y prepararse para la Ley 21.719 (vigente desde el 1 de diciembre de 2026): pedir solo los datos necesarios, mostrar la política de privacidad y permitir ver y eliminar los datos propios. | U06 y política visible en el pie            |
| RNF-07 | Privacidad     | En la verificación pública la serie aparece parcialmente oculta y no se muestran datos del dueño.                                                                                                                | P02                                         |
| RNF-08 | Privacidad     | Al usuario nunca se le dice que su equipo está reportado: solo ve "En revisión".                                                                                                                                 | U04 con un equipo Retenido                  |
| RNF-09 | Privacidad     | Las fotos de los equipos se borran 6 meses después de que el equipo queda Finalizado.                                                                                                                            | Tarea programada y revisión de archivos     |
| RNF-10 | Trazabilidad   | El registro de actividad solo admite agregar filas; ninguna pantalla ni rol puede editarlo o borrarlo.                                                                                                           | No existe acción de editar o borrar         |
| RNF-11 | Trazabilidad   | Los códigos de sticker (RTI-ST-, RTI-IN-), de certificado (RTI-C-), de entrega (E-) y de lote (L-) son únicos y no usan caracteres que se confundan (0, O, 1, I).                                                | Restricción UNIQUE y generador de códigos   |
| RNF-12 | Trazabilidad   | Los métodos de borrado y el certificado usan la terminología de NIST SP 800-88 Rev. 2 (Limpiar, Purgar, Destruir).                                                                                               | TE02b y PDF del certificado                 |
| RNF-13 | Trazabilidad   | Se hace un respaldo diario de la base de datos y se guarda 30 días.                                                                                                                                              | Restaurar un respaldo de prueba             |
| RNF-14 | Usabilidad     | Las páginas de usuario son responsivas desde 360 px de ancho. U02a, U02b y U02c están pensadas primero para celular.                                                                                             | Probar en un celular real                   |
| RNF-15 | Accesibilidad  | Cumplir WCAG 2.1 nivel AA: contraste 4,5:1, navegación con teclado, etiquetas en los campos y textos alternativos. Botón para agrandar la letra.                                                                 | Revisión con Lighthouse o WAVE              |
| RNF-16 | Usabilidad     | Idioma español de Chile, zona horaria America/Santiago, fechas dd-mm-aaaa, montos en CLP y RUT con formato 12.345.678-9.                                                                                         | Revisión de pantallas                       |
| RNF-17 | Rendimiento    | Las páginas responden en menos de 2 segundos en el 95 % de las peticiones con 50 usuarios a la vez.                                                                                                              | Prueba de carga                             |
| RNF-18 | Rendimiento    | El certificado en PDF se genera en menos de 5 segundos y una planilla de 500 filas se valida en menos de 10.                                                                                                     | Medir con datos de prueba                   |
| RNF-19 | Compatibilidad | Funciona en las dos últimas versiones de Chrome, Edge, Firefox y Safari, también en celular.                                                                                                                     | Probar en cada navegador                    |
| RNF-20 | Compatibilidad | El lector de código de barras USB funciona sin instalar nada, porque actúa como teclado.                                                                                                                         | Escanear en O01a                            |
| RNF-21 | Compatibilidad | La base de datos funciona en MySQL 8 o MariaDB 10.4 o superior (XAMPP), con codificación utf8mb4.                                                                                                                | Cargar RenuevaTI_schema.sql                 |
| RNF-22 | Mantenibilidad | Los valores de negocio (20 equipos, 80 %, 14 días, ±20 %, monto de alto valor, 72 horas y la tabla de puntos) se guardan como configuración, no fijos en el código.                                              | Cambiar un valor en A03 sin tocar el código |
| RNF-23 | Mantenibilidad | El código separa presentación, lógica de negocio y acceso a datos. Las transiciones de estado están en un solo lugar.                                                                                            | Revisión del código                         |
| RNF-24 | Mantenibilidad | Las reglas principales (transiciones, validación de stickers, cálculo de puntos, aprobaciones, RUT) tienen pruebas automáticas.                                                                                  | Ejecutar las pruebas                        |

# 3. Diagrama de estados del equipo

Un equipo pasa por 13 estados. Cada flecha indica la acción, la condición entre corchetes y la página donde ocurre. El servidor rechaza cualquier cambio que no esté en la tabla de transiciones, aunque alguien mande la petición a mano.

<img src="01_requisitos_imagenes/media/34805b82ab1b8e25314b455dea0b01c962a682d9.png" style="width:6.45833in;height:6.65625in" />

*Figura 1. Estados de un equipo. El archivo RenuevaTI_estados.puml se puede editar.*

## Los 13 estados

La última columna es lo que ve el usuario en U03 y U04.

| **Estado**             | **Qué significa**                                         | **Lo que ve el usuario** |
|------------------------|-----------------------------------------------------------|--------------------------|
| Declarado              | El usuario registró el equipo y aún no lo entrega         | Declarado                |
| En punto de acopio     | El sticker está vinculado y el equipo quedó en el tacho   | En punto de acopio       |
| En traslado            | Se confirmó el retiro y va en el lote del camión          | En traslado              |
| No recibido            | No se escaneó al cerrar la recepción del lote. Final      | No recibido              |
| Recibido               | Llegó a la planta, con o sin sticker                      | Recibido                 |
| Retenido               | Coincide con un reporte o se retuvo a mano. No se procesa | En revisión              |
| Entregado a la policía | Se entregó a Carabineros o la PDI con N° de parte. Final  | Proceso cerrado          |
| Por diagnosticar       | Está en la cola del técnico (su categoría guarda datos)   | Por diagnosticar         |
| Por borrar             | Tiene datos y falta el borrado con certificado            | Por borrar               |
| Por definir destino    | Ya tiene certificado o no guarda datos                    | Por definir destino      |
| Esperando aprobación   | El ajuste o el precio necesita al supervisor              | Por definir destino      |
| Con destino            | Destino confirmado y puntos sumados                       | Con destino              |
| Finalizado             | El equipo salió de RenuevaTI. Final                       | Finalizado               |

## Cambios permitidos

| **Desde**                                   | **Acción \[condición\]**                        | **Hacia**              | **Página**       |
|---------------------------------------------|-------------------------------------------------|------------------------|------------------|
| Inicio                                      | Declarar equipo                                 | Declarado              | U02a             |
| Inicio                                      | Registrar sin sticker \[sin coincidencia\]      | Recibido               | O01d             |
| Declarado                                   | Vincular sticker                                | En punto de acopio     | U02b             |
| Declarado                                   | Confirmar retiro de empresa                     | En traslado            | A04              |
| Declarado                                   | Eliminar \[sin sticker\]                        | (se borra)             | U03              |
| En punto de acopio                          | Confirmar retiro del punto                      | En traslado            | A04              |
| En traslado                                 | Escanear sticker                                | Recibido               | O01a             |
| Declarado, En punto de acopio o En traslado | Llega sin sticker \[serie calza\]               | Recibido               | O01d             |
| En traslado                                 | Cerrar recepción \[no escaneado\]               | No recibido            | O01a             |
| Recibido                                    | Coincide con reporte o retener                  | Retenido               | O01a, O01b, O01c |
| Retenido                                    | Liberar                                         | Recibido               | S02              |
| Retenido                                    | Entregar a Carabineros o PDI                    | Entregado a la policía | S02              |
| Recibido                                    | Clasificar \[categoría guarda datos\]           | Por diagnosticar       | O01b             |
| Recibido                                    | Clasificar \[categoría sin datos\]              | Por definir destino    | O01b             |
| Por diagnosticar                            | Coincide con reporte o retener                  | Retenido               | TE02a            |
| Por diagnosticar                            | Guardar diagnóstico \[tiene disco con datos\]   | Por borrar             | TE02a            |
| Por diagnosticar                            | Guardar diagnóstico \[sin disco\]               | Por definir destino    | TE02a            |
| Por borrar                                  | Borrado completo / generar certificado          | Por definir destino    | TE02b            |
| Por borrar                                  | Borrado falló / solo permitir Destruir          | Por borrar             | TE02b            |
| Por definir destino                         | Confirmar \[ajuste \> ±20 % o alto valor\]      | Esperando aprobación   | TE02c            |
| Por definir destino                         | Confirmar \[dentro de la regla\] / sumar puntos | Con destino            | TE02c            |
| Esperando aprobación                        | Aprobar / sumar puntos                          | Con destino            | S01              |
| Esperando aprobación                        | Rechazar o cancelar                             | Por definir destino    | S01, TE02e       |
| Con destino                                 | Marcar salida                                   | Finalizado             | TE02c            |

La cuenta bloqueada no es un estado: es un atributo del equipo (cuenta_bloqueada) que obliga a usar restablecimiento de fábrica y deja como único destino Reciclar.

# 4. Modelo de datos

La base de datos tiene **26 tablas**. Está pensada para MySQL o MariaDB (XAMPP). El script RenuevaTI_schema.sql crea la base completa con sus claves, relaciones y datos iniciales (categorías y parámetros); se probó en MariaDB.

La tabla central es **equipo**: cada equipo tiene un estado, un sticker, una entrega y, según avance, un diagnóstico, uno o más borrados, un certificado, un destino y sus puntos. Cada cambio de estado se guarda en historial_estado, que es el recorrido que ve el usuario, y cada acción en registro_actividad.

El diagrama está dividido en tres vistas para que se pueda leer. Las tablas grises pertenecen a otra vista.

<img src="01_requisitos_imagenes/media/40d6fbeb102e3f4049669654af8c0962307252e2.png" style="width:6.45833in;height:5.07292in" />

*Figura 2. Modelo de datos, vista 1: cuentas y acceso.*

<img src="01_requisitos_imagenes/media/1d5b9cd341fd4bb04af8643695fe37706b7d813f.png" style="width:3.76042in;height:7.875in" />

*Figura 3. Modelo de datos, vista 2: equipos, stickers y retiros.*

<img src="01_requisitos_imagenes/media/b516719530fc87c5f9b9cedd6ea13874b30c31e0.png" style="width:6.45833in;height:2.54167in" />

*Figura 4. Modelo de datos, vista 3: proceso técnico y control.*

## Cómo se leen las relaciones

| **Símbolo** | **Significado**                |
|-------------|--------------------------------|
| \|\|        | Exactamente uno                |
| \|o         | Cero o uno                     |
| o{          | Cero o muchos                  |
| PK / FK     | Clave primaria / clave foránea |
| \*          | Campo obligatorio              |

## Diccionario de datos

Todas las tablas con sus columnas. Las que terminan en \_en son fechas y horas; las que terminan en \_por apuntan a trabajador.

**usuario**

Persona o empresa con cuenta en la web

| **Columna**          | **Tipo**     | **Clave** | **Descripción**                                                                                                                |
|----------------------|--------------|-----------|--------------------------------------------------------------------------------------------------------------------------------|
| id                   | INT          | PK        | Identificador.                                                                                                                 |
| tipo                 | ENUM         |           | Tipo de cuenta. Valores: persona, empresa.                                                                                     |
| nombres              | VARCHAR(80)  |           | Nombres (persona) o nombre de contacto (empresa). Opcional.                                                                    |
| apellidos            | VARCHAR(80)  |           | Apellidos (persona). Opcional.                                                                                                 |
| correo               | VARCHAR(120) | Única     | Correo de ingreso, único.                                                                                                      |
| hash_contrasena      | VARCHAR(255) |           | Hash bcrypt o Argon2, nunca la contraseña.                                                                                     |
| estado               | ENUM         |           | sin_confirmar hasta el enlace; pendiente = empresa esperando aprobación. Valores: sin_confirmar, pendiente, activa, rechazada. |
| correo_confirmado_en | DATETIME     |           | Cuándo confirmó el correo. Opcional.                                                                                           |
| intentos_fallidos    | TINYINT      |           | Intentos de ingreso seguidos.                                                                                                  |
| bloqueado_hasta      | DATETIME     |           | Bloqueo de 15 min tras 5 intentos. Opcional.                                                                                   |
| acepto_politica_en   | DATETIME     |           | Aceptación de términos y política de privacidad.                                                                               |
| creado_en            | DATETIME     |           |                                                                                                                                |
| eliminado_en         | DATETIME     |           | Si eliminó su cuenta: datos personales borrados. Opcional.                                                                     |

**empresa**

Datos extra de una cuenta de empresa

| **Columna**      | **Tipo**     | **Clave**     | **Descripción**                                |
|------------------|--------------|---------------|------------------------------------------------|
| usuario_id       | INT          | PK            | Cuenta de la empresa.                          |
| razon_social     | VARCHAR(150) |               |                                                |
| rut              | VARCHAR(12)  | Única         | RUT con dígito verificador válido, único.      |
| direccion_retiro | VARCHAR(200) |               | Dirección para retiros de 20 o más equipos.    |
| aparece_en_lista | BOOLEAN      |               | Acepta aparecer en Empresas que donan.         |
| logo             | VARCHAR(255) |               | Ruta del logo para la lista pública. Opcional. |
| decidida_por     | INT          | FK trabajador | Administrador que aprobó o rechazó. Opcional.  |
| decidida_en      | DATETIME     |               | Opcional.                                      |
| motivo_rechazo   | VARCHAR(255) |               | Opcional.                                      |

**trabajador**

Cuenta interna: operario, técnico, supervisor o administrador

| **Columna**       | **Tipo**     | **Clave** | **Descripción**                                        |
|-------------------|--------------|-----------|--------------------------------------------------------|
| id                | INT          | PK        | Identificador.                                         |
| nombre            | VARCHAR(120) |           |                                                        |
| correo            | VARCHAR(120) | Única     | Correo de trabajo, único.                              |
| hash_contrasena   | VARCHAR(255) |           | Nulo hasta que fija su contraseña. Opcional.           |
| rol               | ENUM         |           | Valores: operario, tecnico, supervisor, administrador. |
| activo            | BOOLEAN      |           | Se desactiva, no se elimina.                           |
| intentos_fallidos | TINYINT      |           |                                                        |
| bloqueado_hasta   | DATETIME     |           | Opcional.                                              |
| creado_en         | DATETIME     |           |                                                        |

**token**

Enlaces de un solo uso enviados por correo

| **Columna**   | **Tipo** | **Clave**     | **Descripción**                                                    |
|---------------|----------|---------------|--------------------------------------------------------------------|
| id            | INT      | PK            | Identificador.                                                     |
| tipo          | ENUM     |               | Valores: confirmar_correo, recuperar_contrasena, fijar_contrasena. |
| usuario_id    | INT      | FK usuario    | Opcional.                                                          |
| trabajador_id | INT      | FK trabajador | Opcional.                                                          |
| token_hash    | CHAR(64) | Única         | SHA-256 del token; el token real solo va en el correo.             |
| vence_en      | DATETIME |               | 24 h (confirmar, fijar) o 30 min (recuperar).                      |
| usado_en      | DATETIME |               | Opcional.                                                          |

**codigo_ingreso**

Código de 6 dígitos del ingreso interno en dos pasos

| **Columna**   | **Tipo** | **Clave**     | **Descripción** |
|---------------|----------|---------------|-----------------|
| id            | INT      | PK            | Identificador.  |
| trabajador_id | INT      | FK trabajador |                 |
| codigo_hash   | CHAR(64) |               |                 |
| vence_en      | DATETIME |               | 10 minutos.     |
| intentos      | TINYINT  |               | Máximo 5.       |
| usado_en      | DATETIME |               | Opcional.       |

**punto_acopio**

Lugar con tacho donde se dejan equipos

| **Columna**      | **Tipo**     | **Clave** | **Descripción**                     |
|------------------|--------------|-----------|-------------------------------------|
| id               | INT          | PK        | Identificador.                      |
| nombre           | VARCHAR(100) |           |                                     |
| comuna           | VARCHAR(60)  |           |                                     |
| direccion        | VARCHAR(200) |           |                                     |
| latitud          | DECIMAL(9,6) |           |                                     |
| longitud         | DECIMAL(9,6) |           |                                     |
| horario          | VARCHAR(120) |           |                                     |
| nivel_pct        | TINYINT      |           | Nivel anotado por el administrador. |
| ultimo_retiro_en | DATETIME     |           | Opcional.                           |
| requiere_retiro  | BOOLEAN      |           | Lo marca la tarea diaria.           |
| activo           | BOOLEAN      |           |                                     |

**lote_sticker**

Grupo de stickers generados juntos

| **Columna**  | **Tipo** | **Clave**           | **Descripción**                                                                                 |
|--------------|----------|---------------------|-------------------------------------------------------------------------------------------------|
| id           | INT      | PK                  | Identificador.                                                                                  |
| tipo         | ENUM     |                     | Para un punto, para un retiro de empresa o interno de planta. Valores: punto, empresa, interno. |
| punto_id     | INT      | FK punto_acopio     | Opcional.                                                                                       |
| solicitud_id | INT      | FK solicitud_retiro | Opcional.                                                                                       |
| cantidad     | SMALLINT |                     |                                                                                                 |
| creado_por   | INT      | FK trabajador       | Opcional.                                                                                       |
| creado_en    | DATETIME |                     |                                                                                                 |

**sticker**

Código de barras único que identifica a un equipo

| **Columna** | **Tipo**    | **Clave**       | **Descripción**                                      |
|-------------|-------------|-----------------|------------------------------------------------------|
| id          | INT         | PK              | Identificador.                                       |
| codigo      | VARCHAR(16) | Única           | RTI-ST-XXXXXXXX o RTI-IN-XXXXXXXX, sin 0, O, 1 ni I. |
| lote_id     | INT         | FK lote_sticker | Opcional.                                            |
| estado      | ENUM        |                 | Valores: libre, vinculado, anulado.                  |
| creado_en   | DATETIME    |                 |                                                      |

**entrega**

Uno o más equipos declarados juntos (o un equipo anónimo)

| **Columna** | **Tipo**    | **Clave**  | **Descripción**                          |
|-------------|-------------|------------|------------------------------------------|
| id          | INT         | PK         | Identificador.                           |
| codigo      | VARCHAR(12) | Única      | E-00000.                                 |
| usuario_id  | INT         | FK usuario | Nulo si es donación anónima. Opcional.   |
| canal       | ENUM        |            | Valores: tacho, retiro_empresa, anonima. |
| creada_en   | DATETIME    |            |                                          |

**categoria**

Categoría de equipo y si guarda datos

| **Columna**  | **Tipo**    | **Clave** | **Descripción**                                                          |
|--------------|-------------|-----------|--------------------------------------------------------------------------|
| id           | INT         | PK        | Identificador.                                                           |
| nombre       | VARCHAR(40) | Única     | Computador, Celular o tablet, Pantalla, Audio, Periférico, Cables, Otro. |
| guarda_datos | BOOLEAN     |           | Define si pasa por diagnóstico y borrado.                                |

**equipo**

Equipo físico: la entidad central del sistema

| **Columna**      | **Tipo**     | **Clave**       | **Descripción**                                                                                                                                                                                                                                                          |
|------------------|--------------|-----------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| id               | INT          | PK              | Identificador.                                                                                                                                                                                                                                                           |
| entrega_id       | INT          | FK entrega      |                                                                                                                                                                                                                                                                          |
| sticker_id       | INT          | FK sticker      | Único: un sticker, un equipo. Opcional.                                                                                                                                                                                                                                  |
| categoria_id     | INT          | FK categoria    |                                                                                                                                                                                                                                                                          |
| marca_modelo     | VARCHAR(120) |                 | Opcional.                                                                                                                                                                                                                                                                |
| serie_declarada  | VARCHAR(40)  |                 | Serie o IMEI que escribió el usuario. Opcional.                                                                                                                                                                                                                          |
| serie_leida      | VARCHAR(40)  |                 | Serie o IMEI que leyó el operario o el técnico. Opcional.                                                                                                                                                                                                                |
| modalidad        | ENUM         |                 | Empresa y anónimo: siempre donar. Valores: donar, ganar_puntos.                                                                                                                                                                                                          |
| quito_cuenta     | ENUM         |                 | Respuesta del usuario para celulares y Mac. Valores: si, no, no_aplica.                                                                                                                                                                                                  |
| cuenta_bloqueada | BOOLEAN      |                 | La confirma el técnico; limita destino a Reciclar.                                                                                                                                                                                                                       |
| peso_kg          | DECIMAL(6,2) |                 | Opcional.                                                                                                                                                                                                                                                                |
| foto_usuario     | VARCHAR(255) |                 | Se borra 6 meses después de Finalizado. Opcional.                                                                                                                                                                                                                        |
| foto_recepcion   | VARCHAR(255) |                 | Opcional.                                                                                                                                                                                                                                                                |
| punto_id         | INT          | FK punto_acopio | Punto del sticker. Opcional.                                                                                                                                                                                                                                             |
| retiro_id        | INT          | FK retiro       | Lote del camión. Opcional.                                                                                                                                                                                                                                               |
| ubicacion_bodega | VARCHAR(40)  |                 | Estante, si está Retenido. Opcional.                                                                                                                                                                                                                                     |
| estado           | ENUM         |                 | Uno de los 13 estados; solo cambia por la tabla de transiciones. Valores: declarado, en_punto_acopio, en_traslado, no_recibido, recibido, retenido, entregado_policia, por_diagnosticar, por_borrar, por_definir_destino, esperando_aprobacion, con_destino, finalizado. |
| creado_en        | DATETIME     |                 |                                                                                                                                                                                                                                                                          |
| actualizado_en   | DATETIME     |                 |                                                                                                                                                                                                                                                                          |

**historial_estado**

Cada cambio de estado de un equipo (el recorrido que ve el usuario)

| **Columna**     | **Tipo** | **Clave**     | **Descripción**                                                                                                                                                                                                   |
|-----------------|----------|---------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| id              | INT      | PK            | Identificador.                                                                                                                                                                                                    |
| equipo_id       | INT      | FK equipo     |                                                                                                                                                                                                                   |
| estado_anterior | ENUM     |               | Valores: declarado, en_punto_acopio, en_traslado, no_recibido, recibido, retenido, entregado_policia, por_diagnosticar, por_borrar, por_definir_destino, esperando_aprobacion, con_destino, finalizado. Opcional. |
| estado_nuevo    | ENUM     |               | Valores: declarado, en_punto_acopio, en_traslado, no_recibido, recibido, retenido, entregado_policia, por_diagnosticar, por_borrar, por_definir_destino, esperando_aprobacion, con_destino, finalizado.           |
| usuario_id      | INT      | FK usuario    | Si lo hizo el usuario. Opcional.                                                                                                                                                                                  |
| trabajador_id   | INT      | FK trabajador | Si lo hizo un trabajador. Opcional.                                                                                                                                                                               |
| creado_en       | DATETIME |               |                                                                                                                                                                                                                   |

**solicitud_retiro**

Pedido de una empresa para retirar 20 o más equipos

| **Columna**       | **Tipo**     | **Clave**  | **Descripción**                                      |
|-------------------|--------------|------------|------------------------------------------------------|
| id                | INT          | PK         | Identificador.                                       |
| entrega_id        | INT          | FK entrega |                                                      |
| empresa_id        | INT          | FK empresa |                                                      |
| direccion         | VARCHAR(200) |            |                                                      |
| fecha_preferida_1 | DATE         |            |                                                      |
| fecha_preferida_2 | DATE         |            | Opcional.                                            |
| estado            | ENUM         |            | Valores: pendiente, programada, retirada, cancelada. |
| creada_en         | DATETIME     |            |                                                      |

**retiro**

Retiro programado y su lote de camión

| **Columna**           | **Tipo**    | **Clave**           | **Descripción**                                   |
|-----------------------|-------------|---------------------|---------------------------------------------------|
| id                    | INT         | PK                  | Identificador.                                    |
| codigo                | VARCHAR(10) | Única               | L-0000.                                           |
| tipo                  | ENUM        |                     | Valores: punto, empresa.                          |
| punto_id              | INT         | FK punto_acopio     | Opcional.                                         |
| solicitud_id          | INT         | FK solicitud_retiro | Opcional.                                         |
| fecha_programada      | DATE        |                     |                                                   |
| programado_por        | INT         | FK trabajador       |                                                   |
| confirmado_por        | INT         | FK trabajador       | Opcional.                                         |
| confirmado_en         | DATETIME    |                     | Al confirmar: equipos a En traslado. Opcional.    |
| recepcion_cerrada_por | INT         | FK trabajador       | Opcional.                                         |
| recepcion_cerrada_en  | DATETIME    |                     | Al cerrar: no escaneados a No recibido. Opcional. |

**reporte**

Equipo reportado como robado (lista que mantiene el administrador)

| **Columna**     | **Tipo**     | **Clave**     | **Descripción**                  |
|-----------------|--------------|---------------|----------------------------------|
| id              | INT          | PK            | Identificador.                   |
| serie_imei      | VARCHAR(40)  |               |                                  |
| equipo_descrito | VARCHAR(120) |               | Opcional.                        |
| origen          | VARCHAR(80)  |               | Por ejemplo: denuncia del dueño. |
| n_denuncia      | VARCHAR(30)  |               |                                  |
| fecha           | DATE         |               |                                  |
| estado          | ENUM         |               | Valores: vigente, cerrado.       |
| creado_por      | INT          | FK trabajador |                                  |

**caso_retencion**

Equipo retenido y la decisión del supervisor

| **Columna**  | **Tipo**     | **Clave**     | **Descripción**                                 |
|--------------|--------------|---------------|-------------------------------------------------|
| id           | INT          | PK            | Identificador.                                  |
| equipo_id    | INT          | FK equipo     |                                                 |
| reporte_id   | INT          | FK reporte    | Nulo si la retención fue manual. Opcional.      |
| motivo       | VARCHAR(255) |               | Opcional.                                       |
| retenido_por | INT          | FK trabajador | Nulo si lo retuvo el sistema. Opcional.         |
| retenido_en  | DATETIME     |               |                                                 |
| decision     | ENUM         |               | Valores: entregado_policia, liberado. Opcional. |
| institucion  | ENUM         |               | Valores: carabineros, pdi. Opcional.            |
| n_parte      | VARCHAR(30)  |               | Opcional.                                       |
| notas        | TEXT         |               | Opcional.                                       |
| decidido_por | INT          | FK trabajador | Opcional.                                       |
| decidido_en  | DATETIME     |               | Opcional.                                       |

**diagnostico**

Diagnóstico del técnico (script o manual)

| **Columna**   | **Tipo**     | **Clave**     | **Descripción**                                      |
|---------------|--------------|---------------|------------------------------------------------------|
| id            | INT          | PK            | Identificador.                                       |
| equipo_id     | INT          | FK equipo     |                                                      |
| tecnico_id    | INT          | FK trabajador |                                                      |
| origen        | ENUM         |               | Valores: script, manual.                             |
| datos_script  | JSON         |               | JSON que entrega el script. Opcional.                |
| modelo        | VARCHAR(120) |               | Opcional.                                            |
| cpu           | VARCHAR(80)  |               | Opcional.                                            |
| ram           | VARCHAR(20)  |               | Opcional.                                            |
| disco         | VARCHAR(40)  |               | Opcional.                                            |
| sistema       | VARCHAR(40)  |               | Opcional.                                            |
| estado_equipo | ENUM         |               | Valores: funciona, se_puede_reparar, solo_reciclaje. |
| falla         | VARCHAR(255) |               | Opcional.                                            |
| tiene_datos   | BOOLEAN      |               | Si es falso, se salta el borrado.                    |
| creado_en     | DATETIME     |               |                                                      |

**borrado**

Cada intento de borrado (NIST SP 800-88)

| **Columna** | **Tipo**    | **Clave**     | **Descripción**                                                         |
|-------------|-------------|---------------|-------------------------------------------------------------------------|
| id          | INT         | PK            | Identificador.                                                          |
| equipo_id   | INT         | FK equipo     |                                                                         |
| tecnico_id  | INT         | FK trabajador |                                                                         |
| metodo      | ENUM        |               | Valores: limpiar, purgar, destruir.                                     |
| tecnica     | VARCHAR(80) |               | Ej.: sobrescritura, borrado criptográfico, restablecimiento de fábrica. |
| herramienta | VARCHAR(80) |               |                                                                         |
| resultado   | ENUM        |               | Valores: completo, fallo.                                               |
| creado_en   | DATETIME    |               |                                                                         |

**certificado**

Certificado de borrado verificable

| **Columna** | **Tipo**     | **Clave**  | **Descripción**                 |
|-------------|--------------|------------|---------------------------------|
| id          | INT          | PK         | Identificador.                  |
| codigo      | VARCHAR(16)  | Única      | RTI-C-XXXXXXXX.                 |
| equipo_id   | INT          | FK equipo  |                                 |
| borrado_id  | INT          | FK borrado | Borrado con resultado completo. |
| pdf_ruta    | VARCHAR(255) |            |                                 |
| emitido_en  | DATETIME     |            |                                 |

**destino**

Destino, puntos y salida del equipo

| **Columna**      | **Tipo**     | **Clave**     | **Descripción**                                                                         |
|------------------|--------------|---------------|-----------------------------------------------------------------------------------------|
| id               | INT          | PK            | Identificador.                                                                          |
| equipo_id        | INT          | FK equipo     |                                                                                         |
| tipo             | ENUM         |               | Valores: reacondicionar_donar, vender, reciclar.                                        |
| estado_equipo    | ENUM         |               | Para buscar en la tabla de puntos. Valores: funciona, se_puede_reparar, solo_reciclaje. |
| precio_estimado  | INT          |               | CLP, solo si es vender. Opcional.                                                       |
| puntos_sugeridos | INT          |               |                                                                                         |
| ajuste           | INT          |               |                                                                                         |
| motivo_ajuste    | VARCHAR(255) |               | Opcional.                                                                               |
| puntos_finales   | INT          |               |                                                                                         |
| confirmado_por   | INT          | FK trabajador | Opcional.                                                                               |
| confirmado_en    | DATETIME     |               | Opcional.                                                                               |
| salida           | ENUM         |               | Valores: donado, vendido, reciclado. Opcional.                                          |
| salida_en        | DATETIME     |               | Opcional.                                                                               |

**solicitud_aprobacion**

Pedido al supervisor por ajuste \> ±20 % o alto valor

| **Columna**  | **Tipo**     | **Clave**     | **Descripción**                                     |
|--------------|--------------|---------------|-----------------------------------------------------|
| id           | INT          | PK            | Identificador.                                      |
| equipo_id    | INT          | FK equipo     |                                                     |
| motivo       | ENUM         |               | Valores: ajuste, alto_valor.                        |
| pedida_por   | INT          | FK trabajador |                                                     |
| pedida_en    | DATETIME     |               |                                                     |
| estado       | ENUM         |               | Valores: pendiente, aprobada, rechazada, cancelada. |
| comentario   | VARCHAR(255) |               | Opcional.                                           |
| decidida_por | INT          | FK trabajador | No puede ser quien la pidió. Opcional.              |
| decidida_en  | DATETIME     |               | Opcional.                                           |

**movimiento_puntos**

Puntos de una persona por un equipo

| **Columna** | **Tipo** | **Clave**  | **Descripción**                               |
|-------------|----------|------------|-----------------------------------------------|
| id          | INT      | PK         | Identificador.                                |
| usuario_id  | INT      | FK usuario |                                               |
| equipo_id   | INT      | FK equipo  |                                               |
| puntos      | INT      |            |                                               |
| estado      | ENUM     |            | Valores: por_confirmar, confirmado, en_pausa. |
| creado_en   | DATETIME |            |                                               |

**tabla_puntos**

Puntos por categoría y estado del equipo

| **Columna**     | **Tipo** | **Clave**     | **Descripción**                                      |
|-----------------|----------|---------------|------------------------------------------------------|
| id              | INT      | PK            | Identificador.                                       |
| categoria_id    | INT      | FK categoria  |                                                      |
| estado_equipo   | ENUM     |               | Valores: funciona, se_puede_reparar, solo_reciclaje. |
| puntos          | INT      |               |                                                      |
| por_kg          | BOOLEAN  |               | Cables: puntos por kilo.                             |
| actualizado_por | INT      | FK trabajador | Opcional.                                            |
| actualizado_en  | DATETIME |               |                                                      |

**parametro**

Valores configurables (umbral 20, 80 %, 14 días, ±20 %, monto alto valor, 72 h)

| **Columna**     | **Tipo**     | **Clave**     | **Descripción**                                     |
|-----------------|--------------|---------------|-----------------------------------------------------|
| clave           | VARCHAR(40)  | PK            | Ej.: umbral_empresa, nivel_retiro, dias_sin_retiro. |
| valor           | VARCHAR(40)  |               |                                                     |
| descripcion     | VARCHAR(150) |               |                                                     |
| actualizado_por | INT          | FK trabajador | Opcional.                                           |
| actualizado_en  | DATETIME     |               |                                                     |

**noticia**

Noticia publicada en la web

| **Columna**  | **Tipo**     | **Clave**     | **Descripción**                |
|--------------|--------------|---------------|--------------------------------|
| id           | INT          | PK            | Identificador.                 |
| titulo       | VARCHAR(150) |               |                                |
| resumen      | VARCHAR(300) |               |                                |
| texto        | TEXT         |               |                                |
| foto         | VARCHAR(255) |               | Opcional.                      |
| empresa_id   | INT          | FK empresa    | Empresa relacionada. Opcional. |
| estado       | ENUM         |               | Valores: borrador, publicada.  |
| publicada_en | DATETIME     |               | Opcional.                      |
| creado_por   | INT          | FK trabajador |                                |

**registro_actividad**

Registro de todo lo que pasa; solo se agregan filas

| **Columna** | **Tipo**     | **Clave** | **Descripción**                         |
|-------------|--------------|-----------|-----------------------------------------|
| id          | BIGINT       | PK        | Identificador.                          |
| actor_tipo  | ENUM         |           | Valores: usuario, trabajador, sistema.  |
| actor_id    | INT          |           | Opcional.                               |
| accion      | VARCHAR(60)  |           | Ej.: genero_certificado, libero_equipo. |
| entidad     | VARCHAR(40)  |           | Ej.: equipo, tabla_puntos.              |
| entidad_id  | VARCHAR(40)  |           | Opcional.                               |
| antes       | VARCHAR(255) |           | Opcional.                               |
| despues     | VARCHAR(255) |           | Opcional.                               |
| ip          | VARCHAR(45)  |           | Opcional.                               |
| creado_en   | DATETIME     |           |                                         |
