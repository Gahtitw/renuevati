<#
  RenuevaTI · Arma el paquete para instalar RenuevaTI en otro computador (el del profesor o un notebook).

  Deja en el Escritorio la carpeta «RenuevaTI-instalador» y el archivo «RenuevaTI-instalador.zip» con:
    INSTALAR.bat               doble clic para instalar (Windows con XAMPP)
    LEEME-COMO-INSTALAR.html   qué se necesita y qué hacer, paso a paso (sale de COMO_INSTALAR.md)
    GUIA-DE-USO.html           cómo se usa, con capturas
    CUENTAS-DE-PRUEBA.txt      las cuentas de cada rol (copia de database\cuentas_demo.md)
    contenido\                 el sitio, la base con los datos de demostración y el instalador
  No cambia nada en este computador.

  Uso, desde la carpeta del proyecto y con MySQL encendido:
      powershell -ExecutionPolicy Bypass -File herramientas\armar-instalador.ps1
#>
param(
    [string]$Destino = '',
    [string]$Xampp = 'C:\xampp',
    [string]$Base = 'renuevati',
    # -- Con -Liviano dejo fuera la voz neuronal del bot (unos 70 MB), para subirlo a una plataforma que pide
    # -- menos de 30 MB. El bot igual habla, con las voces del navegador.
    [switch]$Liviano
)
$ErrorActionPreference = 'Stop'
$proyecto = Split-Path -Parent $PSScriptRoot
if (-not $Destino) { $Destino = Join-Path ([Environment]::GetFolderPath('Desktop')) $(if ($Liviano) { 'RenuevaTI-liviano' } else { 'RenuevaTI-instalador' }) }
$zip = "$Destino.zip"

function Detener([string]$mensaje) { Write-Host ''; Write-Host $mensaje -ForegroundColor Yellow; exit 1 }
function Ejecutar([string]$programa, [string[]]$argumentos) {
    $antes = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { $salida = @(& $programa @argumentos 2>&1 | ForEach-Object { "$_" }) } finally { $ErrorActionPreference = $antes }
    return @{ codigo = $LASTEXITCODE; salida = $salida }
}

if ((Test-Path $Destino) -or (Test-Path $zip)) { Detener "Ya existe $Destino o $zip. Bórralos (o cámbiales el nombre) y vuelve a intentarlo." }
$mysqldump = Join-Path $Xampp 'mysql\bin\mysqldump.exe'
$php = Join-Path $Xampp 'php\php.exe'
if (-not (Test-Path $mysqldump) -or -not (Test-Path $php)) { Detener "No encontré XAMPP en $Xampp. Indica dónde está con -Xampp." }

Write-Host 'Armando las guías en HTML...'
foreach ($guia in @(@('GUIA_DE_USO.md', 'GUIA_DE_USO.html'), @('COMO_INSTALAR.md', 'COMO_INSTALAR.html'))) {
    $r = Ejecutar $php @((Join-Path $proyecto 'tareas\generar-guia.php'), $guia[0], $guia[1])
    if ($r.codigo -ne 0) { Detener ("No pude armar $($guia[1]): " + ($r.salida -join ' ')) }
}

$contenido = Join-Path $Destino 'contenido'
New-Item -ItemType Directory -Path $contenido | Out-Null

Write-Host 'Copiando la base de datos...'
$sql = Join-Path $contenido 'renuevati.sql'
# Sentencias de a lo más 256 KB: entran en el límite de 1 MB que trae el MySQL de XAMPP.
$r = Ejecutar $mysqldump @('-u', 'root', '--default-character-set=utf8mb4', '--routines', '--single-transaction', '--net-buffer-length=262144', "--result-file=$sql", $Base)
if ($r.codigo -ne 0 -or -not (Test-Path $sql) -or (Get-Item $sql).Length -lt 10000) { Detener 'No se pudo copiar la base. ¿Está encendido MySQL en el panel de XAMPP?' }

Write-Host 'Copiando el sitio...'
$copia = Join-Path $contenido 'renuevati'
# Fuera: el historial de git, la configuración de Claude, los registros, correos y respaldos de este computador,
# y descargas del navegador que hayan caído en la carpeta (comprimidos grandes o a medio bajar).
$fuera = @((Join-Path $proyecto '.git'), (Join-Path $proyecto '.claude'), (Join-Path $proyecto 'storage\logs'), (Join-Path $proyecto 'storage\correos'), (Join-Path $proyecto 'storage\respaldos'), (Join-Path $proyecto 'storage\voz'))
$archivos_fuera = @('*.rar', '*.crdownload', '*.part', '*.partial', 'CORRECCIONES_INFORME.*')   # -- mis apuntes para el informe no van
if ($Liviano) { $fuera += (Join-Path $proyecto 'app\voz\piper'); $archivos_fuera += '*.onnx' }
$antes = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
robocopy $proyecto $copia /E /NFL /NDL /NJH /NJS /NP /XD @fuera /XF @archivos_fuera | Out-Null
$codigo = $LASTEXITCODE
$ErrorActionPreference = $antes
if ($codigo -ge 8) { Detener 'No se pudo copiar el sitio.' }
foreach ($c in 'logs', 'correos', 'respaldos', 'voz') { New-Item -ItemType Directory -Force -Path (Join-Path $copia "storage\$c") | Out-Null }
if ($Liviano) { Write-Host 'Versión liviana: sin la voz neuronal; el bot leerá con las voces del navegador.' }
elseif (-not (Test-Path (Join-Path $copia 'app\voz\piper\piper.exe'))) { Write-Host 'Ojo: falta app\voz (la voz natural del bot). El bot leerá con las voces del navegador.' -ForegroundColor Yellow }
if (-not (Test-Path (Join-Path $copia 'app\config\config.local.php')) -or -not (Test-Path (Join-Path $copia 'storage\claves'))) { Detener 'Faltan app\config\config.local.php o storage\claves: sin ellos el sitio no arranca o los certificados no se pueden comprobar.' }

Copy-Item (Join-Path $PSScriptRoot 'instalador\instalar.ps1') (Join-Path $contenido 'instalar.ps1')
Copy-Item (Join-Path $PSScriptRoot 'instalador\INSTALAR.bat') (Join-Path $Destino 'INSTALAR.bat')
# El de Mac va con saltos de línea de Unix (con los de Windows, bash no lo lee).
$mac = [IO.File]::ReadAllText((Join-Path $PSScriptRoot 'instalador\INSTALAR-MAC.command')) -replace "`r`n", "`n"
[IO.File]::WriteAllText((Join-Path $Destino 'INSTALAR-MAC.command'), $mac, (New-Object Text.UTF8Encoding $false))
Copy-Item (Join-Path $proyecto 'documentacion\COMO_INSTALAR.html') (Join-Path $Destino 'LEEME-COMO-INSTALAR.html')
Copy-Item (Join-Path $proyecto 'documentacion\GUIA_DE_USO.html') (Join-Path $Destino 'GUIA-DE-USO.html')
# Las cuentas van también a la vista, en .txt para que se abran con el Bloc de notas (un .md no siempre se abre).
$cuentas = [IO.File]::ReadAllText((Join-Path $proyecto 'database\cuentas_demo.md'), [Text.Encoding]::UTF8)
[IO.File]::WriteAllText((Join-Path $Destino 'CUENTAS-DE-PRUEBA.txt'), ($cuentas -replace "`r?`n", "`r`n"), (New-Object Text.UTF8Encoding $true))

$grandes = @(Get-ChildItem $copia -Recurse -File | Where-Object { $_.Length -gt 50MB -and $_.FullName -notlike '*\app\voz\voces\*' })   # el modelo de voz pesa 63 MB a propósito
foreach ($g in $grandes) { Write-Host ('Ojo: se copió un archivo muy grande. ¿Es del proyecto? ' + $g.FullName) -ForegroundColor Yellow }

Write-Host 'Comprimiendo...'
# Entrada por entrada y con «/» en las rutas: el .zip que arma Windows PowerShell usa «\», que en Mac y Linux
# quedaría como parte del nombre del archivo.
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$flujo = [IO.File]::Open($zip, [IO.FileMode]::CreateNew)
$archivo = New-Object System.IO.Compression.ZipArchive($flujo, [System.IO.Compression.ZipArchiveMode]::Create, $false, [Text.Encoding]::UTF8)
try {
    $raiz = Split-Path $Destino -Leaf
    foreach ($f in Get-ChildItem $Destino -Recurse -File) {
        $ruta = $raiz + '/' + $f.FullName.Substring($Destino.Length + 1).Replace('\', '/')
        $entrada = [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archivo, $f.FullName, $ruta, [System.IO.Compression.CompressionLevel]::Optimal)
        # Permiso de ejecución (rwxr-xr-x) para el instalador de Mac, por si el Mac lo respeta al descomprimir.
        if ($f.Extension -eq '.command') { $entrada.ExternalAttributes = 0x81ED -shl 16 }
    }
    # Las carpetas vacías (como storage\logs) también van, para quien lo instale a mano.
    foreach ($c in Get-ChildItem $Destino -Recurse -Directory | Where-Object { -not (Get-ChildItem $_.FullName -Force) }) {
        [void]$archivo.CreateEntry($raiz + '/' + $c.FullName.Substring($Destino.Length + 1).Replace('\', '/') + '/')
    }
} finally { $archivo.Dispose(); $flujo.Dispose() }

$mb = [math]::Round((Get-Item $zip).Length / 1MB, 1)
Write-Host ''
Write-Host "Listo: $zip ($mb MB)." -ForegroundColor Green
Write-Host "La misma carpeta, sin comprimir: $Destino"
Write-Host ''
Write-Host 'Para enviarlo: súbelo a Google Drive o OneDrive y comparte el enlace, o llévalo en un pendrive.'
Write-Host 'No lo adjuntes en Gmail ni Outlook: bloquean los .zip que traen archivos .js, .bat o .ps1.'
Write-Host 'Trae la clave con que se firman los certificados y las cuentas de prueba: no lo publiques en internet.'
