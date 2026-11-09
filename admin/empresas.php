<?php
/**
 * Aprobar o rechazar empresas pendientes de registro.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// --- POST: Aprobar o rechazar empresa ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $uid    = (int)($_POST['usuario_id'] ?? 0);
    $accion = $_POST['accion'] ?? '';

    if (!in_array($accion, ['aprobar', 'rechazar'])) {
        $errores[] = 'Acción no válida.';
    }

    if (empty($errores) && $uid) {
        $nuevo_estado = $accion === 'aprobar' ? 'activo' : 'rechazado';
        $pdo->prepare("UPDATE usuario SET estado = ? WHERE id = ? AND tipo = 'empresa'")
            ->execute([$nuevo_estado, $uid]);

        // Enviar correo (dev log)
        $ue = $pdo->prepare("SELECT correo, nombres FROM usuario WHERE id = ?");
        $ue->execute([$uid]);
        $empresa = $ue->fetch();
        if ($empresa) {
            correo_dev($empresa['correo'],
                $accion === 'aprobar' ? 'Tu cuenta de empresa fue aprobada' : 'Tu solicitud no fue aprobada',
                $accion === 'aprobar'
                    ? "Hola {$empresa['nombres']}, tu cuenta de empresa está activa. Ya puedes declarar equipos."
                    : "Hola {$empresa['nombres']}, lamentablemente tu solicitud no fue aprobada. Contáctanos si tienes dudas."
            );
        }

        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            $accion . '_empresa', 'usuario', (string)$uid);
        set_flash('exito', 'Empresa ' . ($accion === 'aprobar' ? 'aprobada' : 'rechazada') . ' correctamente.');
        redirigir(BASE_URL . '/admin/empresas.php');
    }
}

// Pendientes
$pendientes = $pdo->query("
    SELECT u.id, u.nombres AS razon_social, u.correo, u.rut, u.telefono, u.creado_en
      FROM usuario u
     WHERE u.tipo = 'empresa' AND u.estado = 'pendiente'
     ORDER BY u.creado_en ASC
")->fetchAll();

// Recientes
$recientes = $pdo->query("
    SELECT u.id, u.nombres AS razon_social, u.correo, u.estado, u.creado_en
      FROM usuario u
     WHERE u.tipo = 'empresa' AND u.estado IN ('activo','rechazado')
     ORDER BY u.creado_en DESC
     LIMIT 20
")->fetchAll();

$titulo = 'Empresas';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono">✓</span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<div class="page-header">
  <h1>Empresas</h1>
  <?php if (count($pendientes) > 0): ?>
    <span class="badge badge-rojo"><?= count($pendientes) ?> pendiente<?= count($pendientes) > 1 ? 's' : '' ?></span>
  <?php endif; ?>
</div>

<?php if (empty($pendientes)): ?>
  <div class="card texto-centro" style="padding:40px;margin-bottom:24px">
    <p class="texto-suave">No hay empresas esperando aprobación.</p>
  </div>
<?php else: ?>
  <h2 style="margin-bottom:12px">Pendientes de aprobación</h2>
  <div class="col" style="gap:12px;margin-bottom:32px">
    <?php foreach ($pendientes as $e): ?>
      <div class="card" style="border-left:4px solid var(--verde)">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px">
          <div>
            <div style="font-weight:600"><?= h($e['razon_social']) ?></div>
            <div class="texto-sm texto-suave"><?= h($e['correo']) ?> · RUT <?= h($e['rut'] ?? '—') ?></div>
            <div class="texto-sm texto-suave">Registrada el <?= h(date('d/m/Y', strtotime($e['creado_en']))) ?></div>
          </div>
          <div style="display:flex;gap:8px">
            <form method="post" action="">
              <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
              <input type="hidden" name="usuario_id" value="<?= $e['id'] ?>">
              <button type="submit" name="accion" value="aprobar" class="btn btn-verde btn-sm">Aprobar</button>
            </form>
            <form method="post" action="">
              <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
              <input type="hidden" name="usuario_id" value="<?= $e['id'] ?>">
              <button type="submit" name="accion" value="rechazar" class="btn btn-borde btn-sm"
                      onclick="return confirm('¿Rechazar esta empresa?')">Rechazar</button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (!empty($recientes)): ?>
  <h2 style="margin-bottom:12px">Historial</h2>
  <div class="tabla-wrap">
    <table>
      <thead>
        <tr><th>Razón social</th><th>Correo</th><th>Estado</th><th>Fecha</th></tr>
      </thead>
      <tbody>
        <?php foreach ($recientes as $e): ?>
          <tr>
            <td><?= h($e['razon_social']) ?></td>
            <td class="texto-sm"><?= h($e['correo']) ?></td>
            <td>
              <span class="badge <?= $e['estado'] === 'activo' ? 'badge-verde' : '' ?>">
                <?= $e['estado'] === 'activo' ? 'Aprobada' : 'Rechazada' ?>
              </span>
            </td>
            <td class="texto-sm texto-suave"><?= h(date('d/m/Y', strtotime($e['creado_en']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
