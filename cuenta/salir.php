<?php
// -- Cierra la sesión.
/**
 * Cerrar sesión (RF-09). Sirve para usuarios y trabajadores.
 * Solo acepta POST con el valor CSRF: así ningún enlace ajeno puede cerrarle
 * la sesión a alguien.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (es_post() && actor()) {
    csrf_verificar();
    actividad('cerro_sesion', actor()['tipo'], actor()['id']);
    sesion_cerrar();
    aviso('exito', 'Cerraste tu sesión.');
}
redirigir('index.php');
