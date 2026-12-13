<?php
// -- Lo que usa el ingreso con huella (apagado por ahora).
/**
 * Llaves de acceso (passkeys): intercambio con el navegador (assets/js/llaves.js).
 *
 * POST con _csrf, accion y, según la acción, respuesta (JSON del dispositivo) y nombre.
 *  - ingreso-opciones / ingreso: sin sesión. Entrar con una llave.
 *  - registro-opciones / registro: con sesión. Agregar una llave a la cuenta propia.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

function llave_json(int $estado, array $datos): never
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

if (!es_post()) {
    llave_json(405, ['error' => 'Se espera un POST.']);
}
csrf_verificar();
if (!llaves_activas()) {
    llave_json(404, ['error' => 'El ingreso con llave de acceso no está activo.']);
}
if (!webauthn_disponible()) {
    llave_json(400, ['error' => 'Las llaves de acceso solo funcionan con https o en localhost.']);
}
// Cada conexión puede intentar 40 veces en 5 minutos.
if (limite_superado('llave', 40, 300)) {
    llave_json(429, ['error' => 'Demasiados intentos. Espera unos minutos.']);
}
limite_anotar('llave');

$accion = entrada('accion');
$respuesta = json_decode((string) ($_POST['respuesta'] ?? ''), true);
$respuesta = is_array($respuesta) ? $respuesta : [];
$actor = actor();

switch ($accion) {
    case 'ingreso-opciones':
        llave_json(200, ['publicKey' => llave_opciones_ingreso()]);

    case 'ingreso':
        $r = llave_ingresar($respuesta);
        llave_json($r['ok'] ? 200 : 401, $r['ok'] ? ['ir' => url($r['ir'])] : ['error' => $r['error']]);

    case 'registro-opciones':
    case 'registro':
        $vigente = $actor && ($actor['tipo'] === 'trabajador' ? sesion_trabajador_vigente([$actor['rol']]) : sesion_cuenta_vigente($actor));
        if (!$vigente) {
            llave_json(401, ['error' => 'Tu sesión terminó. Ingresa de nuevo.']);
        }
        if ($accion === 'registro-opciones') {
            llave_json(200, ['publicKey' => llave_opciones_registro($actor)]);
        }
        $error = llave_registrar($actor, $respuesta, entrada('nombre'));
        llave_json($error ? 400 : 200, $error ? ['error' => $error] : ['ok' => true]);

    default:
        llave_json(400, ['error' => 'Acción desconocida.']);
}
