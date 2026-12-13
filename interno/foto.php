<?php
// -- Entrega la foto de un equipo a un trabajador.
/**
 * Entrega a un trabajador la foto de un equipo: la que subió la persona o la
 * que se tomó en recepción. Las fotos están en storage/fotos, fuera del alcance
 * de la web, y solo salen con una sesión abierta.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador');
$columna = ($_GET['cual'] ?? '') === 'recepcion' ? 'foto_recepcion' : 'foto_usuario';
$nombre = bd_valor("SELECT {$columna} FROM equipo WHERE id = ?", [(int) ($_GET['equipo'] ?? 0)]);
$ruta = foto_ruta($nombre ?: null);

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
