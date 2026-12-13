<#
  RenuevaTI · Instalador para Windows con XAMPP.

  Se abre con doble clic en INSTALAR.bat, que está una carpeta más arriba. Hace todo solo:
   1. Busca XAMPP y revisa que su PHP sirva (8.1 o más, con las extensiones que usa el sitio).
   2. Deja estable MySQL (agrega «console» a my.ini: evita las caídas de MariaDB 10.4 en Windows 11).
   3. Enciende MySQL y Apache si están apagados.
   4. Crea la base «renuevati» con los datos de demostración y copia el sitio a htdocs\renuevati.
   5. Pone al día las fechas de los datos de prueba, corre las pruebas automáticas y abre el sitio.

  Si ya hay un RenuevaTI instalado, pregunta antes de reemplazarlo y guarda una copia de lo anterior.
  Solo cambia cosas dentro de la carpeta de XAMPP; nunca borra nada sin preguntar.

  Opciones (para usarlo desde PowerShell):
    -Xampp C:\otra\carpeta   dónde está XAMPP, si no lo encuentra solo
    -Base nombre             nombre de la base (por defecto renuevati)
    -Carpeta ruta            dónde copiar el sitio (por defecto <XAMPP>\htdocs\renuevati)
    -Reemplazar              reemplaza sin preguntar una instalación anterior
    -SinPreguntas            no pregunta ni espera Enter, ni abre el navegador (para pruebas)
#>
param(
    [string]$Xampp = '',
    [string]$Base = 'renuevati',
    [string]$Carpeta = '',
    [switch]$Reemplazar,
    [switch]$SinPreguntas
)
$ErrorActionPreference = 'Stop'
try { [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding $false } catch {}
$interactivo = -not $SinPreguntas -and $Host.Name -eq 'ConsoleHost' -and -not [Console]::IsInputRedirected
$inicio = Get-Date

function Titulo([string]$t) { Write-Host ''; Write-Host $t -ForegroundColor Cyan }
function Bien([string]$t) { Write-Host "   [ok] $t" -ForegroundColor Green }
function Nota([string]$t) { Write-Host "        $t" }
function Ojo([string]$t) { Write-Host "   [!]  $t" -ForegroundColor Yellow }
function Pausa { if ($interactivo) { Write-Host ''; Write-Host 'Presiona Enter para cerrar esta ventana.'; [void][Console]::ReadLine() } }
function Detener([string]$mensaje, [string[]]$detalle = @()) {
    Write-Host ''
    Write-Host "No se pudo terminar la instalación: $mensaje" -ForegroundColor Red
    foreach ($d in $detalle) { Write-Host "   $d" -ForegroundColor Yellow }
    Write-Host ''
    Write-Host 'Lo que hay que hacer en cada caso está en LEEME-COMO-INSTALAR.html, parte «Si algo no anda».'
    Pausa
    exit 1
}
function Preguntar([string]$pregunta) {
    if (-not $interactivo) { return $false }
    while ($true) {
        $r = (Read-Host "$pregunta (S/N)").Trim().ToUpper()
        if ($r -in 'S', 'SI', 'SÍ') { return $true }
        if ($r -in 'N', 'NO') { return $false }
    }
}
# Lee y escribe archivos de configuración byte por byte (sin agregar marcas ni cambiar tildes).
$bytes = [System.Text.Encoding]::GetEncoding(28591)
function LeerArchivo([string]$ruta) { return [IO.File]::ReadAllText($ruta, $bytes) }
function EscribirArchivo([string]$ruta, [string]$texto) { [IO.File]::WriteAllText($ruta, $texto, $bytes) }
# Ejecuta un programa de consola sin que sus avisos detengan el instalador; devuelve el código y lo que escribió.
function Ejecutar([string]$programa, [string[]]$argumentos) {
    $antes = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { $salida = @(& $programa @argumentos 2>&1 | ForEach-Object { "$_" }) } finally { $ErrorActionPreference = $antes }
    return @{ codigo = $LASTEXITCODE; salida = $salida; texto = ($salida -join "`n") }
}

$contenido = $PSScriptRoot
$origen = Join-Path $contenido 'renuevati'
$sql = Join-Path $contenido 'renuevati.sql'

Write-Host '==================================================' -ForegroundColor Cyan
Write-Host '  Instalador de RenuevaTI' -ForegroundColor Cyan
Write-Host '==================================================' -ForegroundColor Cyan
Write-Host 'Tarda menos de un minuto (en un computador lento, hasta 3). No cierres esta ventana hasta que diga «Listo».'

if (-not (Test-Path (Join-Path $origen 'index.php')) -or -not (Test-Path $sql)) {
    Detener 'faltan archivos del paquete.' @('Descomprime el .zip completo (clic derecho > «Extraer todo») y abre INSTALAR.bat desde la carpeta extraída, no desde dentro del .zip.')
}
if ($Base -notmatch '^[a-z0-9_]{3,40}$') { Detener 'el nombre de la base solo lleva letras minúsculas, números y guion bajo.' }

# --- 1. XAMPP y PHP --------------------------------------------------------------------------
Titulo '1. Buscando XAMPP'
$candidatas = @()
if ($Xampp) { $candidatas += $Xampp }
foreach ($clave in 'HKLM:\SOFTWARE\xampp', 'HKLM:\SOFTWARE\WOW6432Node\xampp') {
    try { $d = (Get-ItemProperty $clave -ErrorAction Stop).Install_Dir; if ($d) { $candidatas += $d } } catch {}
}
$candidatas += 'C:\xampp', 'D:\xampp', 'E:\xampp', (Join-Path $env:ProgramFiles 'xampp')
$Xampp = $candidatas | Where-Object { $_ -and (Test-Path (Join-Path $_ 'php\php.exe')) -and (Test-Path (Join-Path $_ 'mysql\bin\mysql.exe')) } | Select-Object -First 1
while (-not $Xampp) {
    if (-not $interactivo) { Detener 'no encontré XAMPP.' @('Instálalo con PHP 8.2 desde https://www.apachefriends.org/es/download.html y vuelve a abrir INSTALAR.bat.') }
    Ojo 'No encontré XAMPP en C:\xampp ni en las carpetas de siempre.'
    $r = (Read-Host '        Si está en otra carpeta, escribe la ruta (por ejemplo D:\programas\xampp), o presiona Enter para salir').Trim('" ')
    if ($r -eq '') { Detener 'no encontré XAMPP.' @('Instálalo con PHP 8.2 desde https://www.apachefriends.org/es/download.html y vuelve a abrir INSTALAR.bat.') }
    if ((Test-Path (Join-Path $r 'php\php.exe')) -and (Test-Path (Join-Path $r 'mysql\bin\mysql.exe'))) { $Xampp = $r } else { Ojo "En $r no están php\php.exe ni mysql\bin\mysql.exe." }
}
$Xampp = (Resolve-Path $Xampp).Path.TrimEnd('\')
$php = Join-Path $Xampp 'php\php.exe'
$mysql = Join-Path $Xampp 'mysql\bin\mysql.exe'
$mysqldump = Join-Path $Xampp 'mysql\bin\mysqldump.exe'
Bien "XAMPP en $Xampp"

$r = Ejecutar $php @('-r', 'echo PHP_VERSION;')
if ($r.codigo -ne 0) { Detener 'el PHP de XAMPP no funciona.' $r.salida }
$versionPhp = ($r.salida | Select-Object -Last 1).Trim()
if ([version]($versionPhp -replace '[^0-9.].*$', '') -lt [version]'8.1') { Detener "este XAMPP trae PHP $versionPhp y RenuevaTI necesita 8.1 o más." @('Instala XAMPP 8.2 desde https://www.apachefriends.org/es/download.html.') }
# (Sin comillas dobles dentro del código: PowerShell 5.1 no las pasa bien a otros programas.)
$r = Ejecutar $php @('-r', 'echo implode('','', array_filter([''pdo_mysql'', ''mbstring'', ''fileinfo'', ''openssl'', ''zlib'', ''json'', ''session'', ''ctype''], fn($e) => !extension_loaded($e))), ''|'', defined(''PASSWORD_ARGON2ID'') ? ''si'' : ''no'';')
if ($r.codigo -ne 0) { Detener 'el PHP de XAMPP no funciona.' $r.salida }
$partes = @('') + (($r.salida | Select-Object -Last 1) -split '\|')
$faltan = @($partes[1] -split ',' | Where-Object { $_ })
if ($faltan.Count -gt 0) {
    # Las que vienen en XAMPP pero pueden estar apagadas se encienden en php.ini (con copia del original).
    $ini = Join-Path $Xampp 'php\php.ini'
    $texto = LeerArchivo $ini
    $encendidas = @()
    foreach ($e in $faltan) {
        $patron = "(?m)^;\s*(extension\s*=\s*(php_)?$e(\.dll)?\s*)$"
        if ($texto -match $patron) { $texto = $texto -replace $patron, '$1'; $encendidas += $e }
    }
    if ($encendidas.Count -ne $faltan.Count) { Detener ('a este PHP le faltan extensiones: ' + ($faltan -join ', ') + '.') @('Instala XAMPP 8.2 desde https://www.apachefriends.org/es/download.html: las trae todas.') }
    Copy-Item $ini ($ini + '.antes-de-renuevati-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
    EscribirArchivo $ini $texto
    Bien ('Encendí en php.ini: ' + ($encendidas -join ', ') + ' (quedó una copia del original).')
    $reiniciarApache = $true
}
if ($partes[2] -ne 'si') { Detener 'este PHP no trae Argon2id, que es como se guardan las contraseñas.' @('Instala XAMPP 8.2 desde https://www.apachefriends.org/es/download.html.') }
Bien "PHP $versionPhp con todo lo necesario"

# --- 2. MySQL estable -----------------------------------------------------------------------
Titulo '2. Revisando MySQL'
$myIni = Join-Path $Xampp 'mysql\bin\my.ini'
$puertoMysql = 3306
if (Test-Path $myIni) {
    $lineas = [System.Collections.Generic.List[string]]([IO.File]::ReadAllLines($myIni, $bytes))
    $seccion = ''; $iMysqld = -1; $iLog = -1; $tieneConsole = $false
    for ($i = 0; $i -lt $lineas.Count; $i++) {
        $l = $lineas[$i].Trim()
        if ($l -match '^\[(.+)\]$') { $seccion = $Matches[1].ToLower(); if ($seccion -eq 'mysqld') { $iMysqld = $i }; continue }
        if ($seccion -ne 'mysqld') { continue }
        if ($l -match '^port\s*=\s*(\d+)') { $puertoMysql = [int]$Matches[1] }
        if ($l -match '^log_error\s*=') { $iLog = $i }
        if ($l -eq 'console') { $tieneConsole = $true }
    }
    if (-not $tieneConsole -and $iMysqld -ge 0) {
        Copy-Item $myIni ($myIni + '.antes-de-renuevati-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
        $lineas.Insert($(if ($iLog -ge 0) { $iLog + 1 } else { $iMysqld + 1 }), 'console')
        [IO.File]::WriteAllLines($myIni, $lineas, $bytes)
        Bien 'Agregué «console» a my.ini: evita que MariaDB se caiga al azar en Windows 11 (quedó una copia del original).'
        Nota 'Si MySQL ya estaba encendido, el ajuste corre desde la próxima vez que lo enciendas.'
    } else {
        Bien 'MySQL ya tiene el ajuste de estabilidad'
    }
}

$contrasena = ''
function Mysql([string[]]$argumentos) {
    $env:MYSQL_PWD = $contrasena
    try { return Ejecutar $mysql (@('-h', '127.0.0.1', '-P', "$puertoMysql", '-u', 'root', '--default-character-set=utf8mb4') + $argumentos) } finally { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }
}
function MysqlResponde { $r = Mysql @('-N', '-e', 'SELECT 1'); return $r }
function DuenoDelPuerto([int]$puerto) {
    try {
        $c = Get-NetTCPConnection -LocalPort $puerto -State Listen -ErrorAction Stop | Select-Object -First 1
        $p = Get-Process -Id $c.OwningProcess -ErrorAction Stop
        if ($p.Id -eq 4) { return 'Windows (servicio «Publicación en World Wide Web» de IIS u otro servicio del sistema)' }
        return "$($p.ProcessName) (proceso $($p.Id))"
    } catch { return '' }
}

$r = MysqlResponde
if ($r.codigo -ne 0 -and $r.texto -match 'ERROR 20(02|03)') {
    $dueno = DuenoDelPuerto $puertoMysql
    if ($dueno -and $dueno -notmatch '^mysqld') { Detener "el puerto $puertoMysql de MySQL lo está usando otro programa: $dueno." @('Ciérralo (o detén ese servicio) y vuelve a abrir INSTALAR.bat.') }
    Nota 'MySQL está apagado: lo enciendo...'
    Start-Process -FilePath (Join-Path $Xampp 'mysql\bin\mysqld.exe') -ArgumentList "--defaults-file=`"$myIni`"", '--standalone' -WorkingDirectory $Xampp -WindowStyle Hidden
    for ($i = 0; $i -lt 30; $i++) { Start-Sleep -Seconds 1; $r = MysqlResponde; if ($r.codigo -eq 0 -or $r.texto -match 'ERROR 1045') { break } }
}
if ($r.codigo -ne 0 -and $r.texto -match 'ERROR 20(02|03)' -and $interactivo) {
    Ojo 'No pude encender MySQL solo. Abro el panel de XAMPP: presiona «Start» en la fila de MySQL.'
    Start-Process -FilePath (Join-Path $Xampp 'xampp-control.exe') -WorkingDirectory $Xampp -ErrorAction SilentlyContinue
    for ($i = 0; $i -lt 150; $i++) { Start-Sleep -Seconds 2; $r = MysqlResponde; if ($r.codigo -eq 0 -or $r.texto -match 'ERROR 1045') { break } }
}
if ($r.codigo -ne 0 -and $r.texto -match 'ERROR 1045') {
    if (-not $interactivo) { Detener 'MySQL pide contraseña para el usuario root.' }
    Ojo 'MySQL tiene contraseña para el usuario root.'
    for ($intento = 0; $intento -lt 3 -and $r.codigo -ne 0; $intento++) {
        $segura = Read-Host '        Escríbela (no se ve al escribir) y presiona Enter' -AsSecureString
        $contrasena = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura))
        $r = MysqlResponde
    }
}
if ($r.codigo -ne 0) { Detener 'MySQL no responde.' ($r.salida | Select-Object -First 3) }
Bien "MySQL encendido (puerto $puertoMysql)"

# --- 3. Apache --------------------------------------------------------------------------------
$httpdConf = Join-Path $Xampp 'apache\conf\httpd.conf'
$puertoWeb = 80
if (Test-Path $httpdConf) { $m = Select-String -Path $httpdConf -Pattern '^\s*Listen\s+(?:[\d.]+:)?(\d+)' | Select-Object -First 1; if ($m) { $puertoWeb = [int]$m.Matches[0].Groups[1].Value } }
$raizWeb = if ($puertoWeb -eq 80) { 'http://localhost' } else { "http://localhost:$puertoWeb" }
function ApacheResponde { try { Invoke-WebRequest -Uri "$raizWeb/" -UseBasicParsing -TimeoutSec 4 | Out-Null; return $true } catch { return [bool]$_.Exception.Response } }
$apacheNuestro = @(Get-Process httpd -ErrorAction SilentlyContinue | Where-Object { $_.Path -like "$Xampp\*" })
if ($reiniciarApache -and $apacheNuestro.Count -gt 0) {
    Nota 'Reinicio Apache para que tome los cambios de php.ini...'
    $apacheNuestro | Stop-Process -Force; Start-Sleep -Seconds 2; $apacheNuestro = @()
}
if (-not (ApacheResponde)) {
    $dueno = DuenoDelPuerto $puertoWeb
    if ($dueno -and $dueno -notmatch '^httpd') { Detener "el puerto $puertoWeb, que usa Apache, lo tiene ocupado otro programa: $dueno." @('Ciérralo (o detén ese servicio) y vuelve a abrir INSTALAR.bat.') }
    Nota 'Apache está apagado: lo enciendo...'
    Start-Process -FilePath (Join-Path $Xampp 'apache\bin\httpd.exe') -WorkingDirectory $Xampp -WindowStyle Hidden
    for ($i = 0; $i -lt 20 -and -not (ApacheResponde); $i++) { Start-Sleep -Seconds 1 }
}
if (-not (ApacheResponde) -and $interactivo) {
    Ojo 'No pude encender Apache solo. Abro el panel de XAMPP: presiona «Start» en la fila de Apache.'
    Start-Process -FilePath (Join-Path $Xampp 'xampp-control.exe') -WorkingDirectory $Xampp -ErrorAction SilentlyContinue
    for ($i = 0; $i -lt 150 -and -not (ApacheResponde); $i++) { Start-Sleep -Seconds 2 }
}
if (-not (ApacheResponde)) { Detener 'Apache no responde.' }
Bien "Apache encendido ($raizWeb)"

# --- 4. ¿Ya había un RenuevaTI? ----------------------------------------------------------------
if ($Carpeta -eq '') { $Carpeta = Join-Path $Xampp 'htdocs\renuevati' }
$htdocs = Join-Path $Xampp 'htdocs'
$tablas = [int]((Mysql @('-N', '-e', "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$Base'")).salida | Select-Object -Last 1)
$hayCarpeta = Test-Path $Carpeta
if ($tablas -gt 0 -or $hayCarpeta) {
    Titulo '   Ya hay un RenuevaTI instalado en este computador'
    if ($hayCarpeta) { Nota "Carpeta: $Carpeta" }
    if ($tablas -gt 0) { Nota "Base de datos «$Base» con $tablas tablas" }
    if (-not $Reemplazar) {
        $Reemplazar = Preguntar '        ¿Lo reemplazo por esta versión? Antes guardo una copia de lo anterior'
        if (-not $Reemplazar) { Detener 'quedó como estaba: no cambié nada.' }
    }
}

# --- 5. Base de datos ---------------------------------------------------------------------------
Titulo '3. Cargando la base de datos'
$sello = Get-Date -Format 'yyyyMMdd-HHmmss'
if ($tablas -gt 0) {
    $copia = Join-Path $Xampp "$Base-antes-de-instalar-$sello.sql"
    $env:MYSQL_PWD = $contrasena
    try { $r = Ejecutar $mysqldump @('-h', '127.0.0.1', '-P', "$puertoMysql", '-u', 'root', '--default-character-set=utf8mb4', '--routines', "--result-file=$copia", $Base) } finally { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }
    if ($r.codigo -ne 0) { Detener 'no pude guardar una copia de la base anterior, así que no la toqué.' $r.salida }
    Bien "Copia de la base anterior: $copia"
    $r = Mysql @('-e', "DROP DATABASE ``$Base``")
    if ($r.codigo -ne 0) { Detener 'no pude borrar la base anterior.' $r.salida }
}
$r = Mysql @('-e', "CREATE DATABASE IF NOT EXISTS ``$Base`` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")
if ($r.codigo -ne 0) { Detener 'no pude crear la base.' $r.salida }
# El archivo se lee desde la carpeta temporal de XAMPP: así la ruta no lleva espacios ni tildes.
$tmp = Join-Path $Xampp 'tmp'
New-Item -ItemType Directory -Force -Path $tmp | Out-Null
$temporal = Join-Path $tmp "renuevati-instalar-$sello.sql"
Copy-Item $sql $temporal
try { $r = Mysql @('--max-allowed-packet=64M', $Base, '-e', ('SOURCE ' + $temporal.Replace('\', '/'))) } finally { Remove-Item $temporal -ErrorAction SilentlyContinue }
if ($r.codigo -ne 0) { Detener 'no pude cargar la base.' ($r.salida | Select-Object -First 5) }
$cargadas = [int]((Mysql @('-N', '-e', "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$Base'")).salida | Select-Object -Last 1)
$equipos = [int]((Mysql @('-N', '-e', "SELECT COUNT(*) FROM ``$Base``.equipo")).salida | Select-Object -Last 1)
Bien "Base «$Base»: $cargadas tablas y $equipos equipos de demostración"

# --- 6. El sitio ----------------------------------------------------------------------------------
Titulo '4. Copiando el sitio'
if (Test-Path $Carpeta) {
    $vieja = "$Carpeta-anterior-$sello"
    Rename-Item -Path $Carpeta -NewName (Split-Path $vieja -Leaf)
    Bien "La carpeta anterior quedó como $vieja"
}
$antes = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
robocopy $origen $Carpeta /E /NFL /NDL /NJH /NJS /NP | Out-Null
$codigoCopia = $LASTEXITCODE
$ErrorActionPreference = $antes
if ($codigoCopia -ge 8) { Detener 'no pude copiar el sitio.' @("robocopy terminó con el código $codigoCopia.") }
foreach ($c in 'logs', 'correos', 'respaldos', 'voz') { New-Item -ItemType Directory -Force -Path (Join-Path $Carpeta "storage\$c") | Out-Null }
# Lo que viene de un .zip bajado de internet queda marcado por Windows; se desmarca la voz del bot para que Piper pueda ejecutarse.
$vozBot = Join-Path $Carpeta 'app\voz'
if (Test-Path $vozBot) { Get-ChildItem $vozBot -Recurse -File | Unblock-File -ErrorAction SilentlyContinue }
$local = Join-Path $Carpeta 'app\config\config.local.php'
$conf = LeerArchivo $local
$conf = $conf -replace "('nombre'\s*=>\s*)'[^']*'", "`$1'$Base'"
$conf = $conf -replace "('puerto'\s*=>\s*)\d+", "`${1}$puertoMysql"
$conf = $conf -replace "('contrasena'\s*=>\s*)'[^']*'", ("`$1'" + $contrasena.Replace('\', '\\').Replace("'", "\'") + "'")
EscribirArchivo $local $conf
Bien "Sitio en $Carpeta"

# --- 7. Al día y comprobado ---------------------------------------------------------------------
Titulo '5. Poniendo al día las fechas de los datos de prueba'
$r = Ejecutar $php @((Join-Path $Carpeta 'tareas\preparar-defensa.php'))
if ($r.codigo -ne 0) { Ojo 'No pude poner al día las fechas (el sitio igual funciona):'; $r.salida | Select-Object -Last 3 | ForEach-Object { Nota $_ } } else { Bien 'Retiros, pedidos y lecturas de los sensores quedaron con fechas de hoy' }

Titulo '6. Revisando que todo funcione (pruebas automáticas)'
$r = Ejecutar $php @((Join-Path $Carpeta 'herramientas\comprobar.php'))
$fallasInstalacion = @($r.salida | Where-Object { $_ -match '^\[FALLA' })
if ($fallasInstalacion.Count -gt 0) { Ojo 'La revisión de la instalación encontró problemas:'; $fallasInstalacion | ForEach-Object { Nota $_ } } else { Bien 'Instalación: PHP, extensiones, configuración, base, carpetas y PDF en orden' }
$r = Ejecutar $php @((Join-Path $Carpeta 'pruebas\ejecutar.php'))
$resumen = $r.salida | Where-Object { $_ -match 'Pasaron|FALLARON' } | Select-Object -Last 1
if ($r.codigo -eq 0 -and $resumen -match '^Pasaron') { Bien $resumen } else { Ojo "Pruebas: $resumen"; $r.salida | Where-Object { $_ -match '^\s+- ' } | Select-Object -First 8 | ForEach-Object { Nota $_ } }

$ruta = $Carpeta.Substring(0, [Math]::Min($Carpeta.Length, $htdocs.Length))
$direccion = if ($ruta -ieq $htdocs) { $raizWeb + ($Carpeta.Substring($htdocs.Length) -replace '\\', '/') + '/' } else { '' }
if ($direccion) {
    try { $w = Invoke-WebRequest -Uri $direccion -UseBasicParsing -TimeoutSec 15; $okWeb = $w.StatusCode -eq 200 -and $w.Content -match 'RenuevaTI' } catch { $okWeb = $false }
    if ($okWeb) { Bien "El sitio responde en $direccion" } else { Ojo "El sitio no respondió bien en $direccion" }
}

$segundos = [int]((Get-Date) - $inicio).TotalSeconds
$tiempo = if ($segundos -lt 90) { "$segundos segundos" } else { "" + [math]::Round($segundos / 60) + " minutos" }
Write-Host ''
Write-Host '==================================================' -ForegroundColor Green
Write-Host "  Listo: RenuevaTI quedó instalado (en $tiempo)." -ForegroundColor Green
Write-Host '==================================================' -ForegroundColor Green
if ($direccion) { Write-Host "  Dirección:          $direccion" }
Write-Host "  Cuentas de prueba:  $(Join-Path $Carpeta 'database\cuentas_demo.md')"
if ($direccion) { Write-Host "  Correos de prueba:  ${direccion}herramientas/correos.php" }
Write-Host '  Cómo usarlo:        GUIA-DE-USO.html, junto a INSTALAR.bat'
Write-Host ''
Write-Host '  Para apagar MySQL sin dañarlo, antes de apagar el computador:'
Write-Host "     $(Join-Path $Xampp 'mysql\bin\mysqladmin.exe') -u root shutdown"
if ($interactivo -and $direccion) {
    Start-Process $direccion
    $guia = Join-Path (Split-Path $contenido -Parent) 'GUIA-DE-USO.html'
    if (Test-Path $guia) { Start-Process $guia }
}
Pausa
