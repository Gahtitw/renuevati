<?php
// -- Las sesiones: quién está conectado y qué puede ver.
/**
 * Sesiones: quién está conectado y qué puede ver.
 *
 * En la sesión se guarda un "actor":
 *   ['tipo' => 'usuario' | 'trabajador', 'id' => 7, 'rol' => 'persona', 'nombre' => 'Ana']
 * Roles de usuario: persona, empresa. Roles de trabajador: operario, tecnico,
 * supervisor, administrador.
 */

function sesion_iniciar(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '7200');
    session_name('rti_sesion');
    session_set_cookie_params([
        'lifetime' => 0,                 // se borra al cerrar el navegador
        'path'     => URL_BASE . '/',
        'secure'   => es_https(),        // solo por HTTPS cuando el sitio lo usa
        'httponly' => true,              // JavaScript no puede leerla
        'samesite' => 'Lax',             // no viaja en formularios enviados desde otros sitios
    ]);
    session_start();

    // Vencimiento por inactividad (RNF-04): 30 min trabajadores, 2 horas usuarios.
    if (isset($_SESSION['actor'])) {
        $minutos = $_SESSION['actor']['tipo'] === 'trabajador'
            ? (int) config('seguridad.sesion_interna_min')
            : (int) config('seguridad.sesion_usuario_min');
        if (time() - (int) ($_SESSION['ultimo_uso'] ?? 0) > $minutos * 60) {
            unset($_SESSION['actor'], $_SESSION['ultimo_uso'], $_SESSION['clave_ref']);
            session_regenerate_id(true);
            aviso('info', 'Tu sesión se cerró por inactividad. Ingresa de nuevo para continuar.');
        } elseif (!defined('RTI_SESION_SIN_RENOVAR')) {
            // Las conexiones automáticas (el panel en vivo) no cuentan como uso: no alargan la sesión.
            $_SESSION['ultimo_uso'] = time();
        }
    }
}

/** Quién está conectado, o null si es un visitante. */
function actor(): ?array
{
    return $_SESSION['actor'] ?? null;
}

/** Referencia corta del hash de la contraseña: si la clave cambia, las sesiones viejas dejan de servir. */
function clave_referencia(?string $hash): string
{
    return substr(hash('sha256', (string) $hash), 0, 16);
}

/** Abre la sesión después de un ingreso correcto. */
function sesion_abrir(string $tipo, int $id, string $rol, string $nombre, string $hash_contrasena): void
{
    // Nuevo identificador de sesión: evita que alguien reutilice uno anterior al ingreso.
    session_regenerate_id(true);
    $_SESSION['actor'] = ['tipo' => $tipo, 'id' => $id, 'rol' => $rol, 'nombre' => $nombre];
    $_SESSION['ultimo_uso'] = time();
    $_SESSION['clave_ref'] = clave_referencia($hash_contrasena);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['interno_pendiente']);
}

function sesion_cerrar(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => $p['httponly'], 'samesite' => $p['samesite'],
        ]);
    }
    session_destroy();
    session_start();
    session_regenerate_id(true);
}

/**
 * Exige una sesión del tipo indicado y, si se pide, uno de los roles (RF-08).
 * En cada petición vuelve a mirar la cuenta en la base: si fue desactivada,
 * eliminada o cambió su contraseña, la sesión deja de servir.
 */
function exigir_sesion(string $tipo, array $roles = []): array
{
    sin_cache();
    $actor = actor();
    $ingreso = $tipo === 'trabajador' ? 'interno/ingresar.php' : 'cuenta/ingresar.php';

    if (!$actor || $actor['tipo'] !== $tipo) {
        aviso('info', 'Ingresa para ver esa página.');
        redirigir($ingreso);
    }

    if (!sesion_cuenta_vigente($actor)) {
        sesion_cerrar();
        aviso('info', 'Tu sesión ya no es válida. Ingresa de nuevo.');
        redirigir($ingreso);
    }

    if ($roles && !in_array($actor['rol'], $roles, true)) {
        error_pagina(403, 'No tienes permiso para ver esta página',
            'Tu cuenta no tiene acceso a esta sección. Si crees que es un error, habla con un administrador.');
    }
    return $actor;
}

/**
 * ¿La cuenta de la sesión sigue vigente? (no fue desactivada ni eliminada, no
 * cambió de rol ni de contraseña). La usan exigir_sesion() y las conexiones que
 * no pueden redirigir, como el canal del panel en vivo.
 */
function sesion_cuenta_vigente(array $actor): bool
{
    if ($actor['tipo'] === 'usuario') {
        $cuenta = bd_fila('SELECT estado, hash_contrasena, eliminado_en FROM usuario WHERE id = ?', [$actor['id']]);
        $vigente = $cuenta && $cuenta['eliminado_en'] === null && $cuenta['estado'] !== 'sin_confirmar';
    } else {
        $cuenta = bd_fila('SELECT activo, rol, hash_contrasena FROM trabajador WHERE id = ?', [$actor['id']]);
        $vigente = $cuenta && (int) $cuenta['activo'] === 1 && $cuenta['rol'] === $actor['rol'];
    }
    return $vigente && hash_equals((string) ($_SESSION['clave_ref'] ?? ''), clave_referencia($cuenta['hash_contrasena'] ?? ''));
}

/**
 * Como exigir_sesion(), pero sin redirigir ni mostrar páginas: devuelve el
 * trabajador si la sesión es válida y tiene uno de los roles, o null.
 */
function sesion_trabajador_vigente(array $roles): ?array
{
    $actor = actor();
    if (!$actor || ($actor['tipo'] ?? '') !== 'trabajador' || !in_array($actor['rol'] ?? '', $roles, true)) {
        return null;
    }
    return sesion_cuenta_vigente($actor) ? $actor : null;
}

/** Página a la que va cada actor después de ingresar. */
function ruta_inicio_actor(array $actor): string
{
    return $actor['tipo'] === 'trabajador' ? 'interno/inicio.php' : 'usuario/panel.php';
}

/** Si ya hay una sesión abierta, no tiene sentido mostrar el ingreso o el registro. */
function redirigir_si_hay_sesion(): void
{
    if ($actor = actor()) {
        redirigir(ruta_inicio_actor($actor));
    }
}

// --- Avisos de una sola vez (se muestran en la página siguiente) ---

/** @param string $tipo exito | info | alerta | error */
function aviso(string $tipo, string $texto): void
{
    $_SESSION['avisos'][] = ['tipo' => $tipo, 'texto' => $texto];
}

function avisos_tomar(): array
{
    $avisos = $_SESSION['avisos'] ?? [];
    unset($_SESSION['avisos']);
    return $avisos;
}
