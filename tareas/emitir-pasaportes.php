<?php
// -- Emite pasaportes de equipos que salieron antes de que existieran.
/**
 * RenuevaTI · Emite el pasaporte digital de los equipos que ya salieron sin él.
 *
 * Uso (una sola vez, desde la carpeta del proyecto, después de la migración 006):
 *     C:\xampp\php\php.exe tareas\emitir-pasaportes.php
 *
 * Desde la migración 006, cada equipo que sale donado o vendido recibe su pasaporte
 * al marcar la salida. Este archivo se lo da a los que salieron antes: firma su
 * historia con los datos que tienen hoy y ancla su huella en el registro encadenado.
 * No se ejecuta solo a propósito: si emitiera todo cada día, también le daría
 * pasaporte a un equipo que alguien hubiera agregado a mano en la base de datos.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Este archivo se ejecuta desde la consola.');
}

$emitidos = pasaportes_emitir_pendientes();
if ($emitidos > 0) {
    actividad('emitio_pasaportes_antiguos', 'pasaporte', null, null, $emitidos . ' pasaportes');
}

echo "Pasaportes emitidos ahora: {$emitidos}.\n"
   . 'En total hay ' . (int) bd_valor('SELECT COUNT(*) FROM pasaporte WHERE firma IS NOT NULL') . " pasaportes firmados.\n";
