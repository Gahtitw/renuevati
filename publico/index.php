<?php
require_once __DIR__ . '/../config/bootstrap.php';

$hay_logo      = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png') || file_exists(ROOT . '/assets/img/logo-marca.png');
$logo_completo = file_exists(ROOT . '/assets/img/logo-completo-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-completo-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-completo.png';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>RenuevaTI · Dona o recicla tu tecnología con certificado de borrado</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilos.css">
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/logo-marca.png" type="image/png">
  <meta name="description" content="Entrega tus computadores y celulares dados de baja con certificado de borrado seguro según NIST SP 800-88. Nada se bota — donamos, vendemos o reciclamos. Región Metropolitana de Chile.">
</head>
<body>

<!-- ── NAVEGACIÓN ─────────────────────────────────────────── -->
<nav class="publico-nav" aria-label="Navegación principal">
  <a href="<?= BASE_URL ?>/publico/index.php" class="marca" aria-label="RenuevaTI inicio">
    <?php if ($hay_logo): ?>
      <img src="<?= $logo_completo ?>" alt="RenuevaTI" style="height:36px;width:auto">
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

<!-- ── HERO ───────────────────────────────────────────────── -->
<section class="hero-nueva" aria-labelledby="hero-titulo">
  <div class="hero-interna">

    <div class="hero-texto">
      <h1 id="hero-titulo" class="hero-h1">Dona o recicla tu tecnología con certificado de borrado</h1>
      <p class="hero-bajada">Registra el equipo, entrégalo en un punto de acopio y recibe un certificado verificable según NIST SP 800-88. Nada se bota.</p>

      <div class="hero-acciones">
        <?php if (usuario_logueado()): ?>
          <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde btn-lg">Declarar mis equipos</a>
          <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn btn-publico-borde btn-lg">Ver mis entregas</a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/cuentas/registro.php" class="btn btn-verde btn-lg">Comenzar ahora</a>
          <a href="<?= BASE_URL ?>/publico/verificar.php" class="btn btn-publico-borde btn-lg">Verificar certificado</a>
        <?php endif; ?>
      </div>

      <div class="hero-confianza" role="list">
        <span class="confianza-item" role="listitem">
          <span class="confianza-check" aria-hidden="true">✓</span>
          Certificado según NIST SP 800-88 Rev. 2
        </span>
        <span class="confianza-item" role="listitem">
          <span class="confianza-check" aria-hidden="true">✓</span>
          Seguimiento en cada etapa del proceso
        </span>
        <span class="confianza-item" role="listitem">
          <span class="confianza-check" aria-hidden="true">✓</span>
          Verificación pública del certificado
        </span>
      </div>
    </div>

    <!-- Certificado de ejemplo (mockup visual) -->
    <div class="hero-visual" aria-hidden="true" role="presentation">
      <div class="cert-preview">
        <div class="cert-preview-cabeza">
          <div class="cert-preview-sello">
            <span class="cert-sello-icono">✓</span>
            <span>Datos borrados correctamente</span>
          </div>
        </div>
        <div class="cert-preview-cuerpo">
          <div class="cert-preview-codigo">RTI-C-A3KX8MP2</div>
          <div class="cert-preview-fila">
            <span>Equipo</span><span>Computador HP ProBook</span>
          </div>
          <div class="cert-preview-fila">
            <span>Serie</span><span style="font-family:ui-monospace,Consolas,monospace;letter-spacing:.03em">•••••••7Q2L</span>
          </div>
          <div class="cert-preview-fila">
            <span>Método</span><span>Limpiar · NIST SP 800-88</span>
          </div>
          <div class="cert-preview-fila">
            <span>Técnico</span><span>Carlos Morales R.</span>
          </div>
          <div class="cert-preview-fila">
            <span>Fecha</span><span>09/11/2026</span>
          </div>
        </div>
        <div class="cert-preview-pie">
          <strong>RenuevaTI</strong>
          <span>Verificable en línea</span>
        </div>
      </div>
    </div>

  </div>
</section>

<!-- ── CÓMO FUNCIONA ──────────────────────────────────────── -->
<section class="proceso-seccion" aria-labelledby="proceso-titulo">
  <div class="publico-contenido">
    <h2 id="proceso-titulo" class="seccion-titulo">Cuatro pasos para un destino seguro</h2>
    <p class="seccion-desc">Desde que declaras el equipo hasta que sale del centro, todo queda registrado y es trazable.</p>
  </div>
  <div class="flujo-pasos">
    <div class="flujo-paso">
      <div class="flujo-paso-num">1</div>
      <div class="flujo-paso-icono">📋</div>
      <div class="flujo-paso-titulo">Declara el equipo</div>
      <p class="flujo-paso-desc">Regístrate, ingresa los datos del equipo y recibe un sticker con código QR único.</p>
    </div>
    <div class="flujo-paso">
      <div class="flujo-paso-num">2</div>
      <div class="flujo-paso-icono">📦</div>
      <div class="flujo-paso-titulo">Entrégalo</div>
      <p class="flujo-paso-desc">Pega el sticker y déjalo en el punto de acopio más cercano a ti.</p>
    </div>
    <div class="flujo-paso">
      <div class="flujo-paso-num">3</div>
      <div class="flujo-paso-icono">🔒</div>
      <div class="flujo-paso-titulo">Borramos los datos</div>
      <p class="flujo-paso-desc">Nuestro equipo borra la información y te envía el certificado con código verificable.</p>
    </div>
    <div class="flujo-paso">
      <div class="flujo-paso-num">4</div>
      <div class="flujo-paso-icono">✅</div>
      <div class="flujo-paso-titulo">Destino verificable</div>
      <p class="flujo-paso-desc">El equipo se dona, se vende reacondicionado o se recicla. Puedes rastrearlo en línea.</p>
    </div>
  </div>
</section>

<!-- ── DESTINOS ───────────────────────────────────────────── -->
<section class="destinos-seccion" aria-labelledby="destinos-titulo">
  <div class="publico-contenido">
    <h2 id="destinos-titulo" class="seccion-titulo">Nada se bota</h2>
    <p class="seccion-desc">Cada equipo recibe el destino más apropiado según su estado y la decisión de quien lo entrega.</p>
    <div class="destinos-grid">
      <div class="destino-card">
        <div class="destino-icono">🤝</div>
        <h3 class="destino-nombre">Donar</h3>
        <p class="destino-desc">Equipos funcionales van a establecimientos educativos o personas que los necesitan en la Región Metropolitana.</p>
      </div>
      <div class="destino-card destino-card-acento">
        <div class="destino-icono">💻</div>
        <h3 class="destino-nombre">Vender reacondicionado</h3>
        <p class="destino-desc">Equipos en buen estado se reparan, certifican y venden a precio justo, extendiendo su vida útil.</p>
      </div>
      <div class="destino-card">
        <div class="destino-icono">♻️</div>
        <h3 class="destino-nombre">Reciclar</h3>
        <p class="destino-desc">Los equipos que ya no pueden usarse se desmantelan y sus materiales se reciclan de forma responsable.</p>
      </div>
    </div>
  </div>
</section>

<!-- ── CTA FINAL ──────────────────────────────────────────── -->
<section class="cta-final-seccion" aria-labelledby="cta-titulo">
  <div class="cta-interna">
    <div class="cta-texto">
      <h2 id="cta-titulo">¿Tienes equipos que ya no usas?</h2>
      <p>Personas, pymes y colegios de la Región Metropolitana ya entregan sus equipos con RenuevaTI. Es gratis y toma menos de 5 minutos declarar un equipo.</p>
    </div>
    <div class="cta-accion">
      <?php if (usuario_logueado()): ?>
        <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde btn-lg">Declarar mis equipos</a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/cuentas/registro.php" class="btn btn-verde btn-lg">Crear cuenta gratis</a>
        <a href="<?= BASE_URL ?>/publico/verificar.php" class="btn btn-publico-borde">Verificar un certificado</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- ── PIE DE PÁGINA ──────────────────────────────────────── -->
<footer class="publico-pie" role="contentinfo">
  <div class="publico-pie-interna">
    <span>RenuevaTI &copy; <?= date('Y') ?> · Región Metropolitana, Chile</span>
    <a href="<?= BASE_URL ?>/publico/verificar.php">Verificar certificado</a>
  </div>
</footer>

<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
