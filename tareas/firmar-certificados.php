<?php
// -- Firma los certificados antiguos que no tenían firma.
/**
 * RenuevaTI · Firma los certificados emitidos antes de que existiera la firma digital.
 *
 * Uso (una sola vez, desde la carpeta del proyecto):
 *     C:\xampp\php\php.exe tareas\firmar-certificados.php
 *
 * Desde la migración 005 cada certificado nuevo se firma al emitirse. Este archivo
 * firma los antiguos con los datos que tienen hoy y vuelve a generar su PDF.
 * No se ejecuta solo a propósito: si firmara todo cada día, también firmaría un
 * certificado que alguien hubiera agregado a mano en la base de datos.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Este archivo se ejecuta desde la consola.');
}

$nueva = !firma_lista();
$firmados = certificados_firmar_pendientes();
if ($firmados > 0) {
    actividad('firmo_certificados_antiguos', 'certificado', null, null, $firmados . ' certificados');
}

echo ($nueva ? "Se creo la clave de firma en storage/claves (no se sube a git; respaldala aparte).\n" : '')
   . "Certificados firmados ahora: {$firmados}.\n"
   . 'Huella de la clave publica: ' . firma_huella() . "\n";
