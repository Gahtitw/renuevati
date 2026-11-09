<?php
define('SESION_DURACION', 1800); // 30 minutos de inactividad (RNF-04)

function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    // Expirar sesión por inactividad
    if (isset($_SESSION['ultima_actividad'])) {
        if (time() - $_SESSION['ultima_actividad'] > SESION_DURACION) {
            session_unset();
            session_destroy();
            session_start();
        }
    }
    $_SESSION['ultima_actividad'] = time();
}

function usuario_logueado(): bool
{
    return isset($_SESSION['user_id']);
}

function trabajador_logueado(): bool
{
    return isset($_SESSION['trabajador_id']);
}

// Verifica que haya un trabajador con alguno de los roles permitidos.
// Si no, redirige al login.
function verificar_rol(array $roles): void
{
    if (!trabajador_logueado() || !in_array($_SESSION['trabajador_rol'], $roles, true)) {
        header('Location: ' . BASE_URL . '/cuentas/login.php?error=sin_permiso');
        exit;
    }
}

// Verifica que haya un usuario externo logueado. Si no, redirige.
function verificar_usuario(): void
{
    if (!usuario_logueado()) {
        header('Location: ' . BASE_URL . '/cuentas/login.php');
        exit;
    }
}

// Genera (o devuelve) el token CSRF de la sesión actual
function generar_csrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Valida el CSRF del POST. Termina el script si es inválido.
function validar_csrf(): void
{
    $enviado  = $_POST['csrf_token'] ?? '';
    $esperado = $_SESSION['csrf_token'] ?? '';
    if (!hash_equals($esperado, $enviado)) {
        http_response_code(403);
        die('Token de seguridad inválido. Recarga la página e intenta de nuevo.');
    }
    unset($_SESSION['csrf_token']); // Regenerar en la próxima carga
}
