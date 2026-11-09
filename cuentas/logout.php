<?php
require_once __DIR__ . '/../config/bootstrap.php';

if (trabajador_logueado()) {
    registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'], 'cierre_sesion', 'trabajador', (string) $_SESSION['trabajador_id']);
} elseif (usuario_logueado()) {
    registrar_actividad($pdo, 'usuario', $_SESSION['user_id'], 'cierre_sesion', 'usuario', (string) $_SESSION['user_id']);
}

session_unset();
session_destroy();

redirigir(BASE_URL . '/cuentas/login.php');
