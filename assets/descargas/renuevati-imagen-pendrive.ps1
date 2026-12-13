<#
  RenuevaTI · Copia un pendrive a un archivo para revisarlo en el Laboratorio forense.

  SOLO LEE: abre la unidad con permiso de lectura y nada más. No puede escribir ni borrar.
  Solo acepta unidades USB: no sirve con el disco del computador.

  Uso (PowerShell como administrador, en la carpeta de este archivo):
      powershell -ExecutionPolicy Bypass -File .\renuevati-imagen-pendrive.ps1 -Unidad E

  Opciones:
      -MB 512        cuántos megas copiar desde el comienzo (por defecto 256, hasta 2048)
      -Salida ruta   dónde dejar la copia (por defecto pendrive.img, en esta carpeta)
#>
param(
    [Parameter(Mandatory = $true)][ValidatePattern('^[A-Za-z]$')][string]$Unidad,
    [ValidateRange(8, 2048)][int]$MB = 256,
    [string]$Salida = (Join-Path (Get-Location).Path 'pendrive.img')
)
$ErrorActionPreference = 'Stop'

function Detener([string]$mensaje) {
    Write-Host ''
    Write-Host $mensaje -ForegroundColor Yellow
    exit 1
}

$identidad = [Security.Principal.WindowsIdentity]::GetCurrent()
if (-not ([Security.Principal.WindowsPrincipal]$identidad).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Detener 'Abre PowerShell como administrador: Windows no deja leer una unidad completa sin ese permiso.'
}

$Unidad = $Unidad.ToUpper()
$particion = Get-Partition -DriveLetter $Unidad -ErrorAction SilentlyContinue
if (-not $particion) { Detener "No existe la unidad ${Unidad}: o no tiene formato." }
$disco = $particion | Get-Disk
if ($disco.BusType -ne 'USB') { Detener "La unidad ${Unidad}: no es USB ($($disco.BusType)). Por seguridad, este programa solo lee pendrives." }

Add-Type -TypeDefinition @'
using System;
using System.ComponentModel;
using System.IO;
using System.Runtime.InteropServices;
using Microsoft.Win32.SafeHandles;
public static class RtiLector {
    [DllImport("kernel32.dll", SetLastError = true, CharSet = CharSet.Unicode)]
    static extern SafeFileHandle CreateFile(string nombre, uint acceso, uint compartir, IntPtr seguridad, uint modo, uint atributos, IntPtr plantilla);
    // 0x80000000 = solo lectura. El 3 que sigue deja que otros programas sigan usando la unidad; el último 3 exige que ya exista.
    public static FileStream Abrir(string ruta) {
        SafeFileHandle h = CreateFile(ruta, 0x80000000, 3, IntPtr.Zero, 3, 0, IntPtr.Zero);
        if (h.IsInvalid) { throw new Win32Exception(Marshal.GetLastWin32Error()); }
        return new FileStream(h, FileAccess.Read, 1048576);
    }
}
'@

Write-Host "Leyendo $MB MB de $($disco.FriendlyName) (${Unidad}:), sin escribir nada..."
$origen = [RtiLector]::Abrir("\\.\${Unidad}:")
$destino = [IO.File]::Create($Salida)
try {
    $bloque = New-Object byte[] 1048576
    for ($i = 0; $i -lt $MB; $i++) {
        $leidos = $origen.Read($bloque, 0, $bloque.Length)
        if ($leidos -le 0) { break }
        $destino.Write($bloque, 0, $leidos)
        Write-Progress -Activity 'Copiando el pendrive' -Status "$($i + 1) de $MB MB" -PercentComplete (100 * ($i + 1) / $MB)
    }
} finally {
    $destino.Close()
    $origen.Close()
}
Write-Host ''
Write-Host "Listo: $Salida ($([math]::Round((Get-Item $Salida).Length / 1MB)) MB)." -ForegroundColor Green
Write-Host 'Abre ese archivo en el Laboratorio forense, en «Abrir una imagen de disco».'
