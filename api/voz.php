<?php
// -- Convierte la respuesta del bot en voz, sin internet.
/**
 * Voz natural de RecyclenBot (sin internet): convierte el texto de una respuesta en audio.
 *
 *     POST api/voz.php            _csrf, texto (hasta 1.500 caracteres), velocidad (0.8 a 1.4)
 *         → {"audio": "…/api/voz.php?archivo=<huella>"}
 *     GET  api/voz.php?archivo=<huella>
 *         → el .wav; solo para la sesión que lo pidió
 *
 * Lo usa assets/js/asistente.js. La síntesis la hace app/servicios/voz.php con Piper. Si la voz no
 * está en este servidor responde 503 y el navegador usa sus propias voces.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

function voz_json(int $estado, array $datos): never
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

// --- El audio ya generado ----------------------------------------------------------------------
if (!es_post()) {
    $huella = (string) ($_GET['archivo'] ?? '');
    $ruta = voz_archivo($huella);
    if ($ruta === null || !in_array($huella, $_SESSION['voz'] ?? [], true)) {
        http_response_code(404);
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: audio/wav');
    header('Content-Length: ' . filesize($ruta));
    header('Cache-Control: private, max-age=3600');
    readfile($ruta);
    exit;
}

// --- Pedir un audio nuevo -------------------------------------------------------------------------
set_exception_handler(function (Throwable $e): void {
    error_log('[RenuevaTI] Voz: ' . get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    voz_json(500, ['error' => 'No pude leer la respuesta en voz alta.']);
});

$csrf = $_POST['_csrf'] ?? '';
if (!is_string($csrf) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $csrf)) {
    voz_json(400, ['error' => 'La página estuvo abierta mucho rato. Recárgala.']);
}
if (!voz_disponible()) {
    voz_json(503, ['error' => 'La voz natural no está instalada en este servidor.']);
}
if (limite_superado('voz', 60, 300)) {
    header('Retry-After: 300');
    voz_json(429, ['error' => 'Pediste muchas lecturas seguidas. Espera unos minutos.']);
}
limite_anotar('voz');

$texto = trim(mb_substr((string) ($_POST['texto'] ?? ''), 0, VOZ_MAXIMO_CARACTERES));
$velocidad = is_numeric($_POST['velocidad'] ?? null) ? (float) $_POST['velocidad'] : 1.0;
if ($texto === '') {
    voz_json(422, ['error' => 'No hay nada que leer.']);
}
$huella = voz_sintetizar($texto, $velocidad);
if ($huella === null) {
    voz_json(500, ['error' => 'No pude leer la respuesta en voz alta.']);
}
// La sesión recuerda sus últimos audios: solo quien los pidió puede escucharlos.
$_SESSION['voz'] = array_slice(array_values(array_unique(array_merge($_SESSION['voz'] ?? [], [$huella]))), -50);
voz_json(200, ['audio' => url('api/voz.php?archivo=' . $huella)]);
