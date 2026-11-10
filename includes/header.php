<?php
/**
 * Header / shell de la aplicación.
 * Se incluye al inicio de cada página que necesite layout.
 *
 * Variables que la página puede definir antes del include:
 *   $titulo      — título para <title> y topbar (obligatorio)
 *   $sin_layout  — true para páginas de auth (login, registro) que usan .auth-wrapper
 */

$titulo      = $titulo ?? 'RenuevaTI';
$sin_layout  = $sin_layout ?? false;

// Detectar quién está logueado
$es_trabajador = trabajador_logueado();
$es_usuario    = !$es_trabajador && usuario_logueado();

// Ruta del logo (con fallback si no existe el archivo)
// Preferir versiones sin fondo si existen
$logo_marca    = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-marca-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-marca.png';
$logo_completo = file_exists(ROOT . '/assets/img/logo-completo-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-completo-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-completo.png';
$hay_logo      = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png')
               || file_exists(ROOT . '/assets/img/logo-marca.png');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($titulo) ?> · RenuevaTI</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilos.css">
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/logo-marca.png" type="image/png">
  <meta name="description" content="RenuevaTI – Recicla y dona tus equipos tecnológicos con certificado de borrado seguro.">
</head>
<body>

<?php if ($sin_layout): ?>
<?php /* Las páginas de auth manejan su propio layout */ ?>
<?php elseif (!$es_trabajador && !$es_usuario): ?>

<!-- ============================================================
     LAYOUT PÚBLICO (sin sesión)
     ============================================================ -->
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
    <a href="<?= BASE_URL ?>/cuentas/registro.php">Crear cuenta</a>
    <a href="<?= BASE_URL ?>/cuentas/login.php" class="btn-nav-acento">Ingresar</a>
  </div>
</nav>

<main>

<?php elseif ($es_usuario): ?>

<!-- ============================================================
     LAYOUT USUARIO (persona / empresa)
     ============================================================ -->
<?php
$user = $pdo->prepare("SELECT nombres, apellidos, tipo FROM usuario WHERE id = ?");
$user->execute([$_SESSION['user_id']]);
$user_data = $user->fetch();
$nombre_corto = $user_data ? h(explode(' ', $user_data['nombres'])[0]) : 'Usuario';
$tipo_cuenta  = $user_data['tipo'] ?? 'persona';

// URL actual para marcar nav activo
$url_actual = $_SERVER['REQUEST_URI'];
?>

<div id="sidebar-overlay" class="sidebar-overlay" onclick="cerrarSidebar()"></div>

<div class="layout">
  <aside class="sidebar" id="sidebar" aria-label="Menú de navegación">
    <a href="<?= BASE_URL ?>/publico/index.php" class="sidebar-brand" aria-label="RenuevaTI inicio">
      <?php if ($hay_logo): ?>
        <img src="<?= $logo_marca ?>" alt="Logo RenuevaTI">
        <span class="sidebar-brand-texto">RenuevaTI</span>
      <?php else: ?>
        <span class="sidebar-brand-letra" aria-hidden="true">R</span>
        <span class="sidebar-brand-texto">RenuevaTI</span>
      <?php endif; ?>
    </a>

    <div class="sidebar-rol">
      <?= $tipo_cuenta === 'empresa' ? 'Empresa' : 'Cuenta personal' ?>
    </div>

    <nav class="sidebar-nav" aria-label="Menú usuario">
      <?php
      $links_usuario = [
        '/equipos/mis-equipos.php' => 'Mis entregas',
        '/equipos/declarar.php'    => '+ Nueva entrega',
        '/cuentas/logout.php'      => 'Cerrar sesión',
      ];
      foreach ($links_usuario as $ruta => $etiqueta):
        $activo = str_contains($url_actual, $ruta) ? ' activo' : '';
      ?>
        <a href="<?= BASE_URL . $ruta ?>" class="<?= $activo ?>"><?= h($etiqueta) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
      <a href="<?= BASE_URL ?>/publico/verificar.php">Verificar certificado</a>
    </div>
  </aside>

  <div class="contenido">
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px">
        <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Abrir menú" aria-controls="sidebar">
          <span aria-hidden="true"></span>
        </button>
        <span class="topbar-titulo"><?= h($titulo) ?></span>
      </div>
      <div class="topbar-usuario">
        <span>Hola, <strong><?= $nombre_corto ?></strong></span>
        <a href="<?= BASE_URL ?>/cuentas/logout.php">Salir</a>
      </div>
    </header>

    <main class="pagina" id="contenido-principal">

<?php else: ?>

<!-- ============================================================
     LAYOUT TRABAJADOR (operario / técnico / supervisor / admin)
     ============================================================ -->
<?php
$trab = $pdo->prepare("SELECT nombre, rol FROM trabajador WHERE id = ?");
$trab->execute([$_SESSION['trabajador_id']]);
$trab_data = $trab->fetch();
$trab_nombre = $trab_data ? h(explode(' ', $trab_data['nombre'])[0]) : 'Trabajador';
$trab_rol    = $trab_data['rol'] ?? 'operario';

$etiquetas_rol = [
  'operario'      => 'Operario',
  'tecnico'       => 'Técnico',
  'supervisor'    => 'Supervisor',
  'administrador' => 'Administrador',
];

$url_actual = $_SERVER['REQUEST_URI'];

// Menús por rol
$menus_trabajador = [
  'operario' => [
    '/recepcion/recibir.php'   => 'Recepción',
    '/recepcion/pendientes.php'=> 'Pendientes',
  ],
  'tecnico' => [
    '/tecnico/cola.php' => 'Cola de equipos',
  ],
  'supervisor' => [
    '/supervisor/aprobaciones.php' => 'Aprobaciones',
    '/supervisor/retenidos.php'    => 'Retenidos',
  ],
  'administrador' => [
    '/admin/panel.php'          => 'Panel',
    '/admin/trabajadores.php'   => 'Trabajadores',
    '/admin/empresas.php'       => 'Empresas',
    '/admin/puntos-acopio.php'  => 'Puntos de acopio',
    '/admin/categorias.php'     => 'Categorías',
    '/admin/parametros.php'     => 'Parámetros',
    '/admin/reportados.php'     => 'Reportados',
    '/admin/reportes.php'       => 'Reportes',
    '/logistica/lotes-stickers.php' => 'Stickers / Lotes',
  ],
];

$links_menu = $menus_trabajador[$trab_rol] ?? [];
?>

<div id="sidebar-overlay" class="sidebar-overlay" onclick="cerrarSidebar()"></div>

<div class="layout">
  <aside class="sidebar" id="sidebar" aria-label="Menú de navegación">
    <a href="<?= BASE_URL ?>/admin/panel.php" class="sidebar-brand" aria-label="RenuevaTI inicio">
      <?php if ($hay_logo): ?>
        <img src="<?= $logo_marca ?>" alt="Logo RenuevaTI">
        <span class="sidebar-brand-texto">RenuevaTI</span>
      <?php else: ?>
        <span class="sidebar-brand-letra" aria-hidden="true">R</span>
        <span class="sidebar-brand-texto">RenuevaTI</span>
      <?php endif; ?>
    </a>

    <div class="sidebar-rol"><?= h($etiquetas_rol[$trab_rol]) ?></div>

    <nav class="sidebar-nav" aria-label="Menú trabajador">
      <?php foreach ($links_menu as $ruta => $etiqueta):
        $activo = str_contains($url_actual, $ruta) ? ' activo' : '';
      ?>
        <a href="<?= BASE_URL . $ruta ?>" class="<?= $activo ?>"><?= h($etiqueta) ?></a>
      <?php endforeach; ?>

      <div class="nav-grupo">Sistema</div>
      <a href="<?= BASE_URL ?>/cuentas/logout.php">Cerrar sesión</a>
    </nav>

    <div class="sidebar-footer">
      Rol: <?= h($etiquetas_rol[$trab_rol]) ?>
    </div>
  </aside>

  <div class="contenido">
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px">
        <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Abrir menú" aria-controls="sidebar">
          <span aria-hidden="true"></span>
        </button>
        <span class="topbar-titulo"><?= h($titulo) ?></span>
      </div>
      <div class="topbar-usuario">
        <span><strong><?= $trab_nombre ?></strong></span>
        <a href="<?= BASE_URL ?>/cuentas/logout.php">Salir</a>
      </div>
    </header>

    <main class="pagina" id="contenido-principal">

<?php endif; ?>

<?php
// Mostrar mensajes flash
$flash = flash();
if ($flash): ?>
<div class="alerta alerta-<?= h($flash['tipo']) ?>" role="alert">
  <span class="alerta-icono" aria-hidden="true">
    <?= $flash['tipo'] === 'exito' ? '✓' : ($flash['tipo'] === 'error' ? '✕' : 'ℹ') ?>
  </span>
  <span><?= h($flash['mensaje']) ?></span>
</div>
<?php endif; ?>
