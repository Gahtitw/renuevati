<?php
require_once __DIR__ . '/../config/bootstrap.php';

$titulo = 'Inicio';
$hay_logo      = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png') || file_exists(ROOT . '/assets/img/logo-marca.png');
$logo_completo = file_exists(ROOT . '/assets/img/logo-completo-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-completo-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-completo.png';
$logo_marca    = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-marca-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-marca.png';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>RenuevaTI · Recicla y dona tu tecnología</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilos.css">
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/logo-marca.png" type="image/png">
  <meta name="description" content="Entrega tus computadores y celulares dados de baja de forma segura en la Región Metropolitana.">
</head>
<body>

<!-- Barra de navegación pública -->
<nav class="publico-nav" aria-label="Navegación principal">
  <a href="<?= BASE_URL ?>/publico/index.php" class="marca" aria-label="RenuevaTI inicio">
    <?php if ($hay_logo): ?>
      <img src="<?= $logo_completo ?>" alt="RenuevaTI" style="height:38px;width:auto">
    <?php else: ?>
      <span class="marca-letra" aria-hidden="true">R</span>
      <span class="marca-nombre">RenuevaTI</span>
    <?php endif; ?>
  </a>
  <div class="publico-nav-links">
    <a href="<?= BASE_URL ?>/publico/verificar.php">Verificar certificado</a>
    <?php if (usuario_logueado() || trabajador_logueado()): ?>
      <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn-nav-acento">Mi cuenta</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/cuentas/login.php">Ingresar</a>
      <a href="<?= BASE_URL ?>/cuentas/registro.php" class="btn-nav-acento">Crear cuenta</a>
    <?php endif; ?>
  </div>
</nav>

<!-- Hero -->
<section class="hero" aria-label="Presentación">
  <h1>Tu tecnología tiene<br><span>un segundo destino</span></h1>
  <p>Entrega tus computadores y celulares dados de baja de forma segura. Borramos tus datos, emitimos un certificado y le damos un destino útil al equipo.</p>
  <div class="hero-acciones">
    <?php if (usuario_logueado()): ?>
      <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde btn-lg">Declarar mis equipos</a>
      <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn btn-borde btn-lg" style="color:#fff;border-color:rgba(255,255,255,.3)">Ver mis entregas</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/cuentas/registro.php" class="btn btn-verde btn-lg">Comenzar ahora</a>
      <a href="<?= BASE_URL ?>/publico/verificar.php" class="btn btn-borde btn-lg" style="color:#fff;border-color:rgba(255,255,255,.3)">Verificar certificado</a>
    <?php endif; ?>
  </div>
</section>

<!-- Pasos del proceso -->
<section aria-labelledby="pasos-titulo">
  <div class="publico-contenido" style="padding-top:48px;padding-bottom:16px">
    <h2 id="pasos-titulo" class="centrado" style="font-size:1.5rem;margin-bottom:8px">¿Cómo funciona?</h2>
    <p class="centrado texto-suave">Cuatro pasos simples para darle un destino seguro a tu tecnología.</p>
  </div>
  <div class="pasos">
    <div class="paso-card">
      <div class="paso-numero">1</div>
      <div class="paso-titulo">Regístralo</div>
      <p class="paso-desc">Declara el equipo y recibe un código único. Puedes hacerlo desde el celular.</p>
    </div>
    <div class="paso-card">
      <div class="paso-numero">2</div>
      <div class="paso-titulo">Entrégalo</div>
      <p class="paso-desc">Pega el sticker en el equipo y déjalo en el punto de acopio más cercano.</p>
    </div>
    <div class="paso-card">
      <div class="paso-numero">3</div>
      <div class="paso-titulo">Borramos tus datos</div>
      <p class="paso-desc">Nuestro equipo borra la información siguiendo el estándar NIST SP 800-88 y te envía el certificado.</p>
    </div>
    <div class="paso-card">
      <div class="paso-numero">4</div>
      <div class="paso-titulo">Destino útil</div>
      <p class="paso-desc">El equipo se dona, se vende reacondicionado o se recicla. Nada se bota.</p>
    </div>
  </div>
</section>

<!-- CTA final -->
<section style="background:var(--verde-claro);border-top:1px solid var(--verde-borde);border-bottom:1px solid var(--verde-borde);padding:48px 24px;text-align:center;margin:0">
  <h2 style="color:var(--carbon);font-size:1.4rem;margin-bottom:10px">¿Listo para hacer la diferencia?</h2>
  <p class="texto-suave" style="max-width:500px;margin:0 auto 24px">Únete a las personas y empresas de la Región Metropolitana que ya cuidan el medioambiente con RenuevaTI.</p>
  <?php if (usuario_logueado()): ?>
    <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde btn-lg">Declarar mis equipos</a>
  <?php else: ?>
    <a href="<?= BASE_URL ?>/cuentas/registro.php" class="btn btn-verde btn-lg">Crear cuenta gratis</a>
  <?php endif; ?>
</section>

<!-- Footer público -->
<footer style="background:var(--carbon);color:rgba(255,255,255,.5);text-align:center;padding:20px;font-size:.85rem;border:none">
  RenuevaTI &copy; <?= date('Y') ?> · Región Metropolitana, Chile ·
  <a href="<?= BASE_URL ?>/publico/verificar.php" style="color:rgba(255,255,255,.5)">Verificar certificado</a>
</footer>

<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
