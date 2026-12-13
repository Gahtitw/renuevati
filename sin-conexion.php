<?php
// -- Página que muestra la app instalada cuando no hay internet.
/**
 * Página que muestra la app instalable cuando no hay conexión a internet.
 * El service worker (sw.js) la guarda al instalarse. No usa la base de datos ni
 * la sesión, y no lleva datos de nadie: por seguridad, los datos personales
 * nunca se guardan en el dispositivo.
 */
define('RTI_SIN_SESION', true);
require __DIR__ . '/app/nucleo/arranque.php';
?>
<!doctype html>
<html lang="es-CL">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#2f7252">
<title>Sin conexión | RenuevaTI</title>
<link rel="icon" type="image/png" href="<?= e(url('assets/img/icono-192.png')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/vendor/red-hat/red-hat.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/renuevati.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/publico.css')) ?>">
</head>
<body class="sin-conexion">
<main class="sin-conexion__caja">
  <img src="<?= e(url('assets/img/logo-completo-sin-fondo.png')) ?>" alt="RenuevaTI" width="200" height="70">
  <h1>Estás sin conexión</h1>
  <p>Revisa tu conexión a internet y vuelve a intentarlo.</p>
  <p class="sin-conexion__nota">Por seguridad, tus datos y los de tus equipos no se guardan en este dispositivo: se ven solo con conexión.</p>
  <a class="boton" href="">Reintentar</a>
</main>
</body>
</html>
