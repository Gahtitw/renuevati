<?php
// -- Entrega la foto de un equipo, solo a su dueño.
/**
 * Entrega la foto de un equipo. Las fotos están en storage/fotos, fuera del
 * alcance de la web: solo salen por aquí y solo para el dueño del equipo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$equipo = equipo_de_usuario((int) $actor['id'], (int) ($_GET['equipo'] ?? 0));
$ruta = $equipo ? foto_ruta($equipo['foto_usuario']) : null;

if (!$ruta) {
    error_pagina(404, 'No encontramos esa foto', 'Puede que se haya borrado.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($ruta));
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: private, max-age=600');
readfile($ruta);
