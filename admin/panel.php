<?php
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

// Conteos rápidos
$total_equipos   = $pdo->query("SELECT COUNT(*) FROM equipo")->fetchColumn();
$total_usuarios  = $pdo->query("SELECT COUNT(*) FROM usuario WHERE estado = 'activa'")->fetchColumn();
$empresas_pend   = $pdo->query("SELECT COUNT(*) FROM usuario WHERE tipo='empresa' AND estado='pendiente'")->fetchColumn();
$equipos_ret     = $pdo->query("SELECT COUNT(*) FROM equipo WHERE estado = 'retenido'")->fetchColumn();

$titulo = 'Panel de administración';
require_once ROOT . '/includes/header.php';
?>

<h1>Panel de administración</h1>

<div class="grid-tarjetas" style="margin-bottom:24px">
  <div class="card">
    <div class="card-titulo">Total de equipos</div>
    <div style="font-size:2rem; font-weight:700"><?= h((string)$total_equipos) ?></div>
  </div>
  <div class="card">
    <div class="card-titulo">Usuarios activos</div>
    <div style="font-size:2rem; font-weight:700"><?= h((string)$total_usuarios) ?></div>
  </div>
  <div class="card">
    <div class="card-titulo">Empresas pendientes</div>
    <div style="font-size:2rem; font-weight:700; color:var(--color-advertencia)"><?= h((string)$empresas_pend) ?></div>
  </div>
  <div class="card">
    <div class="card-titulo">Equipos retenidos</div>
    <div style="font-size:2rem; font-weight:700; color:var(--color-peligro)"><?= h((string)$equipos_ret) ?></div>
  </div>
</div>

<div class="grid-tarjetas">
  <?php $links = [
    'trabajadores.php' => ['🧑‍💼', 'Trabajadores'],
    'empresas.php'     => ['🏢', 'Empresas'],
    'puntos-acopio.php'=> ['📍', 'Puntos de acopio'],
    'parametros.php'   => ['⚙️', 'Parámetros'],
    'categorias.php'   => ['📦', 'Categorías'],
    'reportados.php'   => ['🚨', 'Equipos reportados'],
    'reportes.php'     => ['📊', 'Reportes'],
  ];
  foreach ($links as $file => [$icono, $nombre]): ?>
    <a href="<?= BASE_URL ?>/admin/<?= $file ?>" class="card" style="text-decoration:none; display:block; color:inherit">
      <div style="font-size:2rem; margin-bottom:8px"><?= $icono ?></div>
      <div style="font-weight:600"><?= h($nombre) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
