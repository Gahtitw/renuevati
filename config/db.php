<?php
// $env viene de bootstrap.php (require_once config/.env.php)
try {
    $dsn = "mysql:host={$env['DB_HOST']};dbname={$env['DB_NAME']};charset=utf8mb4";
    $pdo = new PDO($dsn, $env['DB_USER'], $env['DB_PASS'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('RenuevaTI · Error BD: ' . $e->getMessage());
    if (defined('APP_DEBUG') && APP_DEBUG) {
        die('<pre style="color:red">Error de conexión a la base de datos:<br>'
            . htmlspecialchars($e->getMessage()) . '</pre>');
    }
    die('No se pudo conectar a la base de datos. Verifica que XAMPP esté corriendo y que la BD exista.');
}
