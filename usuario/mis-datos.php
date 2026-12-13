<?php
// -- Descarga de todos los datos de la persona.
/**
 * Descarga de los datos propios en un archivo (RNF-06: derechos de acceso y portabilidad).
 * El formato JSON es de uso común y se puede abrir con cualquier editor de texto.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
if (limite_superado('exportar', 10, 3600)) {
    error_demasiados_intentos();
}
limite_anotar('exportar');

$datos = cuenta_exportar((int) $actor['id']);
actividad('descargo_sus_datos', 'usuario', $actor['id']);

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="mis-datos-renuevati-' . date('Y-m-d') . '.json"');
echo json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
