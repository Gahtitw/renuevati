# Cómo instalar RenuevaTI

RenuevaTI es una plataforma web: se usa desde el navegador, pero el sitio y sus datos viven en el mismo computador,
dentro de **XAMPP**, un programa gratuito que trae el servidor web (Apache), PHP y la base de datos (MySQL). Una vez
instalado, **funciona sin internet**.

Toma unos 10 minutos si hay que instalar XAMPP. RenuevaTI se instala en menos de un minuto.

## Qué trae el paquete

Al descomprimir `RenuevaTI-instalador.zip` queda la carpeta `RenuevaTI-instalador` con:

| Archivo | Para qué sirve |
|---|---|
| `INSTALAR.bat` | El instalador para Windows: doble clic y hace todo solo |
| `INSTALAR-MAC.command` | El instalador para Mac (ver «En un Mac») |
| `LEEME-COMO-INSTALAR.html` | Esta guía |
| `GUIA-DE-USO.html` | Cómo se usa cada parte, paso a paso y con capturas |
| `CUENTAS-DE-PRUEBA.txt` | Los correos y contraseñas para entrar con cada rol |
| `contenido` | El sitio, la base de datos con los datos de demostración y el instalador por dentro |

## Qué se necesita

| Qué | Detalle |
|---|---|
| Windows 10 u 11, o un Mac | En Mac, ver «En un Mac». En Linux, «Instalar a mano», al final |
| XAMPP con PHP 8.2 | Gratis. Si ya está instalado, sirve |
| 1 GB libre en el disco | XAMPP ocupa unos 700 MB y RenuevaTI unos 110 MB (70 son la voz del bot) |
| Internet | Solo para descargar XAMPP. RenuevaTI funciona sin internet |
| Edge o Chrome | Para usar el sitio |

## 1. Instala XAMPP (si no está)

1. Descarga **XAMPP para Windows con PHP 8.2** desde <https://www.apachefriends.org/es/download.html>. El archivo se
   llama `xampp-windows-x64-8.2.12-0-VS16-installer.exe` y pesa unos 150 MB.
2. Ábrelo. Si Windows avisa sobre el Control de cuentas de usuario, presiona **Aceptar**: por eso XAMPP se instala en
   `C:\xampp` y no en Archivos de programa.
3. Presiona **Next** en todas las pantallas sin cambiar nada: los componentes que vienen marcados y la carpeta
   `C:\xampp`.
4. Al final presiona **Finish**. Si se abre el panel de XAMPP, se puede cerrar: el instalador de RenuevaTI enciende lo
   que necesita.

Si el Firewall de Windows pregunta si Apache o MySQL pueden comunicarse, presiona **Permitir**.

## 2. Descomprime RenuevaTI

1. Clic derecho en `RenuevaTI-instalador.zip` › **Extraer todo…** › **Extraer**.
2. Se abre la carpeta `RenuevaTI-instalador`, con los archivos de la tabla de arriba.

No abras `INSTALAR.bat` desde dentro del .zip sin extraerlo: así no funciona.

## 3. Ejecuta el instalador

1. Doble clic en **INSTALAR.bat**.
2. Si Windows muestra «Windows protegió su PC», presiona **Más información** › **Ejecutar de todas formas**. Si
   pregunta «¿Desea ejecutar este archivo?», presiona **Ejecutar**. Aparece porque el archivo viene de otro
   computador y no lo firmó una empresa.
3. Se abre una ventana negra que va contando lo que hace. Espera a que diga **«Listo: RenuevaTI quedó instalado»**:
   menos de un minuto (en un computador lento, hasta 3). Solo pregunta algo si ya había un RenuevaTI instalado.
4. Al terminar abre RenuevaTI y la guía de uso en el navegador. Presiona Enter para cerrar la ventana.

Lo que hace, en el orden en que lo muestra:

| Paso | Qué hace |
|---|---|
| 1 | Busca XAMPP y revisa que su PHP tenga todo lo que usa el sitio |
| 2 | Le agrega a MySQL un ajuste de estabilidad (`console` en `my.ini`, con copia del original) y enciende MySQL y Apache si están apagados |
| 3 | Crea la base de datos `renuevati` con los datos de demostración |
| 4 | Copia el sitio a `C:\xampp\htdocs\renuevati` |
| 5 | Pone al día las fechas de los datos de prueba |
| 6 | Revisa la instalación y corre más de 250 pruebas automáticas |

Solo cambia cosas dentro de la carpeta de XAMPP. Si ya había un RenuevaTI, guarda una copia de su base y de su
carpeta antes de reemplazarlo.

## 4. Abre RenuevaTI

- **Dirección:** <http://localhost/renuevati/>
- **Cuentas de prueba:** `CUENTAS-DE-PRUEBA.txt`, en la carpeta del instalador. Hay una por rol: persona, empresa,
  operario, técnico, supervisor y administrador.
- **Correos:** en este computador los correos no salen a internet; quedan en la bandeja de pruebas,
  <http://localhost/renuevati/herramientas/correos.php>. Ahí llegan, por ejemplo, los códigos para entrar como
  trabajador.
- **Cómo se usa:** `GUIA-DE-USO.html`. Su parte 1 recorre todo el sistema en unos 15 minutos.
- **Revisión de la instalación:** <http://localhost/renuevati/herramientas/comprobar.php> muestra en verde todo lo que
  el sitio necesita.

Para apagar MySQL sin riesgo antes de apagar el computador, en PowerShell:
`C:\xampp\mysql\bin\mysqladmin.exe -u root shutdown`.

## En un Mac

1. Instala **XAMPP para macOS con PHP 8.2** desde <https://www.apachefriends.org/es/download.html> (el instalador
   normal, no el que dice «VM»). Ábrelo y arrastra o instala como cualquier programa: queda en `/Applications/XAMPP`.
   Si macOS dice que no puede abrirlo, clic derecho › **Abrir** › **Abrir**.
2. Descomprime `RenuevaTI-instalador.zip` con doble clic.
3. Abre la **Terminal** (Cmd + Espacio, escribe Terminal y presiona Enter). Escribe `bash ` (con un espacio al final),
   arrastra el archivo `INSTALAR-MAC.command` a la ventana de la Terminal y presiona **Enter**.
4. Si MySQL o Apache están apagados, los enciende: el Mac pide **tu contraseña** (la de tu usuario; no se ve al
   escribirla). Espera a que diga **«Listo: RenuevaTI quedó instalado»**: menos de un minuto.
5. Abre <http://localhost/renuevati/>.

Hace lo mismo que en Windows, salvo dos cosas: no toca la configuración de MySQL (en Mac no hace falta) y el bot lee
con las voces del Mac, porque su voz natural (Piper) es solo para Windows. Si la Terminal muestra «Permission denied»
al copiar el sitio, repite el paso 3 escribiendo `sudo bash ` en vez de `bash `.

Si el instalador no encuentra MySQL o Apache encendidos, abre `/Applications/XAMPP/manager-osx`, pestaña **Manage
Servers**, presiona **Start All** y vuelve a ejecutarlo.

## Si algo no anda

| Qué dice o qué pasa | Qué hacer |
|---|---|
| «No encontré XAMPP» | Instálalo (paso 1). Si está en otra carpeta, el instalador pregunta dónde |
| «el puerto 80 … lo tiene ocupado otro programa» | Otro programa usa el puerto de Apache (por ejemplo IIS, «Publicación en World Wide Web» o un Skype antiguo). El instalador dice cuál: ciérralo o detén ese servicio y vuelve a abrir `INSTALAR.bat` |
| «el puerto 3306 de MySQL lo está usando otro programa» | Hay otro MySQL instalado. Detenlo en Servicios de Windows y vuelve a intentarlo |
| «MySQL tiene contraseña para el usuario root» | Escríbela cuando la pida: el instalador la deja en la configuración del sitio |
| La ventana se cierra sola, sin decir nada | En la carpeta del instalador, clic derecho en un espacio vacío › **Abrir en Terminal** y escribe `powershell -ExecutionPolicy Bypass -File .\contenido\instalar.ps1`: así se ve el motivo |
| El antivirus bloquea `INSTALAR.bat` | Es un archivo de texto (se puede abrir con el Bloc de notas) que inicia `contenido\instalar.ps1`. Permite que se ejecute, o instala a mano |
| La página dice que no puede conectar con la base de datos | MySQL se apagó: abre `C:\xampp\xampp-control.exe` y presiona **Start** en MySQL |
| Quiero dejar todo como recién instalado | Vuelve a abrir `INSTALAR.bat` y responde **S** |

## Instalar a mano (Linux, o si el instalador no funciona)

1. Copia la carpeta `contenido/renuevati` dentro de `htdocs`, en la carpeta de XAMPP (en Windows `C:\xampp\htdocs\`;
   en Mac `/Applications/XAMPP/htdocs/`).
2. Enciende Apache y MySQL en el panel de XAMPP.
3. Abre phpMyAdmin, <http://localhost/phpmyadmin/>. Presiona **Nueva**, escribe `renuevati`, elige el cotejamiento
   `utf8mb4_general_ci` y presiona **Crear**. Después, en la pestaña **Importar**, elige `contenido/renuevati.sql` y
   presiona **Importar**.
4. Solo en Mac o Linux: da permiso de escritura a la carpeta `storage`. En la Terminal:
   `chmod -R a+w /Applications/XAMPP/htdocs/renuevati/storage`.
5. Abre <http://localhost/renuevati/herramientas/comprobar.php>: todo debe salir en verde. Después,
   <http://localhost/renuevati/>.
6. Si quieres las fechas de los datos de prueba al día, desde la carpeta del sitio ejecuta
   `php tareas/preparar-defensa.php` (en Windows: `C:\xampp\php\php.exe tareas\preparar-defensa.php`).

## Desinstalar

1. En phpMyAdmin, elige la base `renuevati` › **Operaciones** › **Borrar la base de datos**.
2. Borra la carpeta `C:\xampp\htdocs\renuevati`.
3. Si ya no usas XAMPP, desinstálalo desde Configuración › Aplicaciones.
