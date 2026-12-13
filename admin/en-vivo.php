<?php
// -- Le manda al panel los cambios en tiempo real, sin recargar la página.
/**
 * Canal en vivo del panel del administrador (Server-Sent Events, text/event-stream).
 *
 * Envía cada movimiento nuevo del registro de actividad y cada lectura de un
 * sensor apenas ocurren, y las cifras del día cuando cambian. Lo abre
 * assets/js/en-vivo.js con EventSource.
 *
 * - Cada evento lleva un id ("registro-lectura"): si la conexión se corta, el
 *   navegador se reconecta solo y pide lo que viene después de ese id.
 * - La conexión se cierra sola al minuto para no dejar ocupado el servidor; el
 *   navegador vuelve a conectarse a los pocos segundos.
 * - No alarga la sesión: si el administrador deja el panel abierto y no lo usa,
 *   la sesión vence igual a los 30 minutos y el canal se detiene.
 */
define('RTI_SESION_SIN_RENOVAR', true);
require __DIR__ . '/../app/nucleo/arranque.php';

/** Sin sesión válida de administrador se responde vacío (204): el navegador deja de reconectarse. */
function en_vivo_sin_acceso(): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(204);
    exit;
}

// Las mismas comprobaciones que exigir_sesion(), pero sin redirigir: un canal de eventos no muestra páginas.
if (!sesion_trabajador_vigente(['administrador'])) {
    en_vivo_sin_acceso();
}

// Se libera el archivo de la sesión: mientras el canal está abierto, el resto del sitio sigue respondiendo.
session_write_close();

// Desde dónde enviar: el último id que recibió el navegador, o el que trae la página al abrirse.
$pedido = (string) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? ($_GET['desde'] ?? ''));
$marca = preg_match('/^(\d{1,12})-(\d{1,12})$/', $pedido, $m) ? [(int) $m[1], (int) $m[2]] : en_vivo_marca_actual();

// Sin búferes ni compresión: cada evento debe salir apenas se escribe.
while (ob_get_level() > 0) {
    ob_end_clean();
}
@ini_set('zlib.output_compression', '0');
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-store');
header('X-Accel-Buffering: no');
ignore_user_abort(false);
set_time_limit(90);

echo "retry: 3000\n\n";
flush();

$fin = time() + 55;
$cifras_enviadas = null;
$ultimo_latido = time();
while (time() < $fin) {
    [$eventos, $marca] = en_vivo_nuevos($marca);
    foreach ($eventos as $evento) {
        unset($evento['momento']);
        echo 'id: ' . $marca[0] . '-' . $marca[1] . "\nevent: actividad\ndata: " . json_encode($evento, JSON_UNESCAPED_UNICODE) . "\n\n";
    }
    $cifras = en_vivo_cifras();
    if ($cifras !== $cifras_enviadas) {
        echo "event: cifras\ndata: " . json_encode($cifras, JSON_UNESCAPED_UNICODE) . "\n\n";
        $cifras_enviadas = $cifras;
    }
    // Un comentario cada 15 segundos mantiene viva la conexión y detecta si el navegador se fue.
    if (time() - $ultimo_latido >= 15) {
        echo ": latido\n\n";
        $ultimo_latido = time();
    }
    flush();
    if (connection_aborted()) {
        break;
    }
    usleep(1500000);
}
