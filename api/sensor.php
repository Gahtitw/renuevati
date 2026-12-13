<?php
// -- Aquí llegan las lecturas de los sensores de los tachos.
/**
 * API de los sensores de llenado de los puntos de acopio.
 *
 *     POST /api/sensor.php
 *     Authorization: Bearer rti_s_…        (la llave del sensor de ese punto)
 *     Content-Type: application/json
 *
 *     {"nivel": 63}
 *
 * Responde en JSON. 200: lectura guardada, con el nivel de retiro y la fecha en
 * que se estima que el punto llegará a él. Errores: 401 (falta la llave o no es
 * válida), 405 (no es POST), 422 (nivel fuera de 0 a 100), 429 (demasiadas
 * lecturas seguidas desde la misma conexión).
 *
 * La llave se crea en la ficha del punto (Puntos de acopio → el punto → Sensor de
 * llenado). Del lado del servidor solo se guarda su SHA-256.
 */
define('RTI_SIN_SESION', true);
require __DIR__ . '/../app/nucleo/arranque.php';

function api_responder(int $estado, array $datos): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

set_exception_handler(function (Throwable $e): void {
    error_log('[RenuevaTI] API sensor: ' . get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    api_responder(500, ['ok' => false, 'error' => 'Error interno. Inténtalo de nuevo en unos minutos.']);
});

/** La llave viene en "Authorization: Bearer …" o, para equipos que no pueden poner esa cabecera, en "X-Sensor-Llave". */
function api_llave(): string
{
    $cabeceras = function_exists('getallheaders') ? array_change_key_case((array) getallheaders(), CASE_LOWER) : [];
    $autorizacion = (string) ($cabeceras['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^Bearer\s+(\S+)$/i', trim($autorizacion), $m)) {
        return $m[1];
    }
    return trim((string) ($cabeceras['x-sensor-llave'] ?? $_SERVER['HTTP_X_SENSOR_LLAVE'] ?? ''));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    api_responder(405, ['ok' => false, 'error' => 'Usa POST con la llave del sensor en la cabecera Authorization y el nivel en JSON: {"nivel": 63}.']);
}

// Cada pedido cuenta para el límite, también los que traen una llave equivocada.
if (limite_superado('api_sensor', 20, 60)) {
    header('Retry-After: 60');
    api_responder(429, ['ok' => false, 'error' => 'Demasiadas lecturas seguidas. Un sensor normalmente envía una cada pocos minutos.']);
}
limite_anotar('api_sensor');

$punto = sensor_punto_de_llave(api_llave());
if (!$punto) {
    header('WWW-Authenticate: Bearer');
    api_responder(401, ['ok' => false, 'error' => 'Falta la llave del sensor o no es válida.']);
}

// El nivel llega en JSON ({"nivel": 63}) o como campo de formulario (nivel=63).
$cuerpo = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
$nivel = is_array($cuerpo) ? ($cuerpo['nivel'] ?? null) : ($_POST['nivel'] ?? null);
if (!is_numeric($nivel) || (float) $nivel < 0 || (float) $nivel > 100) {
    api_responder(422, ['ok' => false, 'error' => 'El nivel debe ser un número entre 0 y 100 (porcentaje de llenado).']);
}

api_responder(200, sensor_recibir($punto, (int) round((float) $nivel)));
