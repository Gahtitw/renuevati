<?php
// -- Aquí llega cada pregunta al bot y devuelvo la respuesta.
/**
 * RecyclenBot: recibe una pregunta y devuelve la respuesta en JSON.
 *
 *     POST api/asistente.php
 *     _csrf      token del formulario del bot
 *     mensaje    la pregunta (hasta 300 caracteres)
 *     lat, lng   solo si la persona compartió su ubicación (no se guardan)
 *
 * Lo usa assets/js/asistente.js. Usa la sesión para el token CSRF, para saber
 * quién está conectado (sus equipos) y para recordar el tema de la conversación.
 * La respuesta la arma app/servicios/asistente.php.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

function asistente_json(int $estado, array $datos): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(function (Throwable $e): void {
    error_log('[RenuevaTI] Asistente: ' . get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    asistente_json(500, ['error' => 'Tuve un problema para responder. Inténtalo de nuevo en un momento.']);
});

if (!es_post()) {
    header('Allow: POST');
    asistente_json(405, ['error' => 'Usa POST.']);
}
$csrf = $_POST['_csrf'] ?? '';
if (!is_string($csrf) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $csrf)) {
    asistente_json(400, ['error' => 'La página estuvo abierta mucho rato. Recárgala y vuelve a preguntar.']);
}
if (limite_superado('asistente', 40, 300)) {
    header('Retry-After: 300');
    asistente_json(429, ['error' => 'Hiciste muchas preguntas seguidas. Espera unos minutos y vuelve a intentarlo.']);
}
limite_anotar('asistente');

$mensaje = trim(mb_substr((string) ($_POST['mensaje'] ?? ''), 0, 300));
$ubicacion = null;
$lat = $_POST['lat'] ?? null;
$lng = $_POST['lng'] ?? null;
if (is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180) {
    $ubicacion = [(float) $lat, (float) $lng];
}
if ($mensaje === '' && $ubicacion === null) {
    asistente_json(422, ['error' => 'Escribe tu pregunta.']);
}

asistente_json(200, asistente_responder($mensaje, $ubicacion));
