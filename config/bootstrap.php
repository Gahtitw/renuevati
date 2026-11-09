<?php
// Punto de entrada de toda la app. Cada página lo incluye primero.

define('ROOT', dirname(__DIR__));

$env = require ROOT . '/config/.env.php';

define('BASE_URL',  rtrim($env['APP_URL'], '/'));
define('APP_DEBUG', (bool) $env['APP_DEBUG']);

date_default_timezone_set('America/Santiago');
setlocale(LC_ALL, 'es_CL.UTF-8', 'es_CL', 'Spanish_Chile');

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

require ROOT . '/config/constantes.php';
require ROOT . '/config/sesion.php';
require ROOT . '/config/db.php';
require ROOT . '/includes/funciones.php';

iniciar_sesion();
