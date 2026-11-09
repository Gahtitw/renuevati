<?php
require_once __DIR__ . '/../config/bootstrap.php';

$link   = $_SESSION['reg_link_dev'] ?? null;
$correo = $_SESSION['reg_correo']   ?? null;
unset($_SESSION['reg_link_dev'], $_SESSION['reg_correo']);

if (!$link) {
    redirigir(BASE_URL . '/cuentas/registro.php');
}

$titulo = '¡Cuenta creada!';
require_once ROOT . '/includes/header.php';
?>

<div class="auth-box" style="max-width:500px; text-align:center">
  <div style="font-size:3rem; margin-bottom:12px">✅</div>
  <h1>¡Cuenta creada!</h1>
  <p>Enviamos un enlace de confirmación a <strong><?= h($correo) ?></strong>. Haz clic en él para activar tu cuenta.</p>

  <?php if (APP_DEBUG): ?>
    <div class="alerta alerta-aviso" style="text-align:left; margin-top:16px">
      <strong>⚠ Modo desarrollo:</strong> No se envían correos reales.
      El enlace de confirmación es:<br><br>
      <a href="<?= h($link) ?>" style="word-break:break-all"><?= h($link) ?></a>
    </div>
  <?php endif; ?>

  <p class="auth-link" style="margin-top:24px">
    <a href="<?= BASE_URL ?>/cuentas/login.php">Ir a Ingresar</a>
  </p>
</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
