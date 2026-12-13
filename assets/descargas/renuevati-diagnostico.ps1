# RenuevaTI - Script de diagnostico (Windows)
#
# Lee las caracteristicas del equipo y las guarda en un archivo .json que el
# tecnico carga en la ficha del equipo (paso 1, Diagnostico).
# Solo LEE informacion: no cambia ni borra nada en el equipo.
#
# Uso: clic derecho sobre el archivo > "Ejecutar con PowerShell".
# Si Windows bloquea la ejecucion, abre PowerShell y escribe:
#   powershell -ExecutionPolicy Bypass -File .\renuevati-diagnostico.ps1
#
# Opcional: -Salida "C:\ruta\archivo.json" para elegir donde se guarda.

param([string]$Salida = '')

$sistemaEquipo = Get-CimInstance -ClassName Win32_ComputerSystem
$bios = Get-CimInstance -ClassName Win32_BIOS
$procesador = Get-CimInstance -ClassName Win32_Processor | Select-Object -First 1
$sistemaOperativo = Get-CimInstance -ClassName Win32_OperatingSystem

$discos = @()
foreach ($disco in (Get-CimInstance -ClassName Win32_DiskDrive)) {
    if ($disco.Size -gt 0) {
        $tipo = 'Disco'
        $fisico = Get-PhysicalDisk -ErrorAction SilentlyContinue | Where-Object { $_.FriendlyName -eq $disco.Model } | Select-Object -First 1
        if ($fisico -and $fisico.MediaType -ne 'Unspecified') { $tipo = [string]$fisico.MediaType }
        $discos += [ordered]@{
            modelo       = ([string]$disco.Model).Trim()
            tipo         = $tipo
            capacidad_gb = [math]::Round($disco.Size / 1GB)
        }
    }
}

$serie = ([string]$bios.SerialNumber).Trim()
# Algunos equipos armados traen una serie de relleno ("To be filled by O.E.M.", "Default string").
# RenuevaTI la descarta: en ese caso la serie se anota desde la etiqueta del equipo.
$serieDeRelleno = ($serie -eq '') -or ($serie -match '^(to be filled|default string|system serial|not specified|not applicable|none\b|n/?a\b|0+$)')

# La RAM instalada es la suma de los modulos; si no se puede leer, se usa la que ve Windows.
$memoria = (Get-CimInstance -ClassName Win32_PhysicalMemory | Measure-Object -Property Capacity -Sum).Sum
if (-not $memoria) { $memoria = $sistemaEquipo.TotalPhysicalMemory }

$datos = [ordered]@{
    herramienta = 'renuevati-diagnostico'
    version     = '1.0'
    fecha       = (Get-Date).ToString('yyyy-MM-ddTHH:mm:ss')
    fabricante  = ([string]$sistemaEquipo.Manufacturer).Trim()
    modelo      = ([string]$sistemaEquipo.Model).Trim()
    serie       = $serie
    procesador  = ([string]$procesador.Name).Trim()
    ram_gb      = [math]::Round($memoria / 1GB)
    discos      = $discos
    sistema     = ('{0} {1}' -f $sistemaOperativo.Caption, $sistemaOperativo.Version).Trim()
}

if ($Salida -eq '') {
    $limpia = if ($serieDeRelleno) { '' } else { $serie -replace '[^A-Za-z0-9-]', '' }
    $nombre = if ($limpia) { "diagnostico-$limpia.json" } else { 'diagnostico-equipo.json' }
    $Salida = Join-Path ([Environment]::GetFolderPath('Desktop')) $nombre
}

$datos | ConvertTo-Json -Depth 4 | Out-File -FilePath $Salida -Encoding utf8
Write-Host "Diagnostico guardado en: $Salida"
if ($serieDeRelleno) { Write-Host 'Este equipo no trae numero de serie en la BIOS: anotalo desde la etiqueta.' }
Write-Host 'Ahora, en la ficha del equipo en RenuevaTI, elige ese archivo en "Llenar con el script de diagnostico".'

# Si se abrio con clic derecho > "Ejecutar con PowerShell", la ventana se cerraria sin dejar leer:
# se espera un Enter y se muestra el archivo en su carpeta.
$padre = (Get-CimInstance -ClassName Win32_Process -Filter "ProcessId = $PID" -ErrorAction SilentlyContinue).ParentProcessId
if ($padre -and (Get-Process -Id $padre -ErrorAction SilentlyContinue).ProcessName -eq 'explorer') {
    Start-Process -FilePath 'explorer.exe' -ArgumentList "/select,`"$Salida`""
    Read-Host 'Presiona Enter para cerrar'
}
