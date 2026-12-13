<?php
// -- Esto es lo primero que corre en cada página: carga la configuración, la base de datos y todo lo demás.
/**
 * Arranque común de RenuevaTI.
 *
 * Toda página empieza incluyendo este archivo. Deja listo, en este orden:
 * configuración, zona horaria, manejo de errores, funciones compartidas,
 * cabeceras de seguridad y la sesión.
 */

define('RAIZ', str_replace('\\', '/', realpath(dirname(__DIR__, 2))));

// --- Configuración: valores por defecto + los propios de esta instalación ---
// -- Primero cargo la configuración (y la de esta instalación, que tiene la base de datos y la clave).
$rti_config = require RAIZ . '/app/config/config.php';
if (is_file(RAIZ . '/app/config/config.local.php')) {
    $rti_config = array_replace_recursive($rti_config, require RAIZ . '/app/config/config.local.php');
}
$GLOBALS['rti_config'] = $rti_config;

/** Lee un valor de la configuración con notación de puntos: config('bd.host'). */
function config(string $ruta, mixed $defecto = null): mixed
{
    $valor = $GLOBALS['rti_config'];
    foreach (explode('.', $ruta) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) {
            return $defecto;
        }
        $valor = $valor[$parte];
    }
    return $valor;
}

function en_desarrollo(): bool
{
    return config('app.entorno') === 'desarrollo';
}

function es_cli(): bool
{
    return PHP_SAPI === 'cli';
}

date_default_timezone_set(config('app.zona_horaria', 'America/Santiago'));
mb_internal_encoding('UTF-8');

// --- Errores: siempre al archivo de registro; en pantalla solo en desarrollo ---
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', RAIZ . '/storage/logs/php.log');
ini_set('display_errors', (en_desarrollo() || es_cli()) ? '1' : '0');

// -- Después cargo todas las piezas del sistema: núcleo, servicios y vistas.
require RAIZ . '/app/nucleo/formato.php';
require RAIZ . '/app/nucleo/validacion.php';
require RAIZ . '/app/nucleo/bd.php';
require RAIZ . '/app/nucleo/seguridad.php';
require RAIZ . '/app/nucleo/sesion.php';
require RAIZ . '/app/nucleo/correo.php';
require RAIZ . '/app/nucleo/registro.php';
require RAIZ . '/app/servicios/cuentas.php';
require RAIZ . '/app/servicios/publico.php';
require RAIZ . '/app/servicios/transiciones.php';
require RAIZ . '/app/servicios/equipos.php';
require RAIZ . '/app/servicios/puntos.php';
require RAIZ . '/app/servicios/mi_cuenta.php';
require RAIZ . '/app/servicios/empresas.php';
require RAIZ . '/app/servicios/imagenes.php';
require RAIZ . '/app/servicios/logistica.php';
require RAIZ . '/app/servicios/admin.php';
require RAIZ . '/app/servicios/recepcion.php';
require RAIZ . '/app/servicios/taller.php';
require RAIZ . '/app/servicios/economia.php';
require RAIZ . '/app/servicios/series.php';
require RAIZ . '/app/servicios/estadistica.php';
require RAIZ . '/app/servicios/supervision.php';
require RAIZ . '/app/servicios/pdf.php';
require RAIZ . '/app/servicios/firma.php';
require RAIZ . '/app/servicios/pasaporte.php';
require RAIZ . '/app/servicios/webauthn.php';
require RAIZ . '/app/servicios/alertas.php';
require RAIZ . '/app/servicios/sensores.php';
require RAIZ . '/app/servicios/rutas.php';
require RAIZ . '/app/servicios/gemelo.php';
require RAIZ . '/app/servicios/asistente.php';
require RAIZ . '/app/servicios/voz.php';
require RAIZ . '/app/servicios/comunidad.php';
require RAIZ . '/app/servicios/reparto.php';
require RAIZ . '/app/servicios/actas.php';
require RAIZ . '/app/servicios/en_vivo.php';
require RAIZ . '/app/vistas/plantilla.php';
require RAIZ . '/app/vistas/app.php';
require RAIZ . '/app/vistas/interno.php';
require RAIZ . '/app/vistas/graficos.php';
require RAIZ . '/app/vistas/llaves.php';
require RAIZ . '/app/vistas/firma.php';
require RAIZ . '/app/vistas/comunidad.php';
require RAIZ . '/app/vistas/publico.php';

// --- Direcciones ---

/** Detecta la carpeta del sitio dentro del servidor, por ejemplo "/renuevati". */
function url_base_detectar(): string
{
    $fija = config('app.url_base');
    if (is_string($fija)) {
        return rtrim($fija, '/');
    }
    $archivo = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $script  = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if ($archivo !== '' && stripos($archivo, RAIZ) === 0) {
        $relativa = substr($archivo, strlen(RAIZ)); // ej. /cuenta/ingresar.php
        if ($relativa !== '' && strcasecmp(substr($script, -strlen($relativa)), $relativa) === 0) {
            return substr($script, 0, strlen($script) - strlen($relativa));
        }
    }
    return '';
}

/** Dirección interna del sitio: url('cuenta/ingresar.php') → /renuevati/cuenta/ingresar.php */
function url(string $ruta = ''): string
{
    return URL_BASE . '/' . ltrim($ruta, '/');
}

/** Dirección completa (con dominio) para los enlaces que van en los correos. */
function url_absoluta(string $ruta = ''): string
{
    $publica = config('app.url_publica');
    if (is_string($publica) && $publica !== '') {
        return rtrim($publica, '/') . '/' . ltrim($ruta, '/');
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $host)) {
        $host = 'localhost';
    }
    return (es_https() ? 'https://' : 'http://') . $host . url($ruta);
}

function es_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function redirigir(string $ruta): never
{
    header('Location: ' . url($ruta), true, 303);
    exit;
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Lee un campo de texto enviado por formulario, sin espacios sobrantes. */
function entrada(string $nombre, string $defecto = ''): string
{
    $valor = $_POST[$nombre] ?? $_GET[$nombre] ?? $defecto;
    return is_string($valor) ? trim($valor) : $defecto;
}

if (es_cli()) {
    // En la consola no hay una petición de la que deducir la carpeta del sitio. Si no se
    // fijó en la configuración, se asume el nombre de la carpeta del proyecto (lo normal
    // en XAMPP: htdocs/renuevati → /renuevati). En un servidor se define 'url_publica'.
    define('URL_BASE', is_string(config('app.url_base')) ? rtrim(config('app.url_base'), '/') : '/' . basename(RAIZ));
    return;
}

// --- Solo en peticiones web ---
define('URL_BASE', url_base_detectar());

ob_start();

set_exception_handler(function (Throwable $e): void {
    error_log('[RenuevaTI] ' . get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    $detalle = en_desarrollo() ? $e->getMessage() : '';
    if ($e instanceof PDOException) {
        error_pagina(503, 'El sitio no está disponible en este momento',
            'No pudimos conectarnos con la base de datos. Inténtalo de nuevo en unos minutos.', $detalle);
    }
    error_pagina(500, 'Algo falló de nuestro lado',
        'Ya quedó registrado y lo vamos a revisar. Inténtalo de nuevo en unos minutos.', $detalle);
});

if (config('app.forzar_https') && !es_https()) {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

cabeceras_seguridad();
// La API de los sensores no usa sesión ni cookies: se identifica con su llave.
if (!defined('RTI_SIN_SESION')) {
    sesion_iniciar();
}
