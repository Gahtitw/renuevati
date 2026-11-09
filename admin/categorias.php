<?php
/**
 * Gestión de categorías — admin
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// --- POST: Crear categoría ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear') {
    validar_csrf();

    $nombre      = trim($_POST['nombre'] ?? '');
    $guarda_datos = (int)(bool)($_POST['guarda_datos'] ?? 0);

    if (!$nombre) $errores[] = 'El nombre es obligatorio.';

    if (empty($errores)) {
        $dup = $pdo->prepare("SELECT id FROM categoria WHERE nombre = ?");
        $dup->execute([$nombre]);
        if ($dup->fetchColumn()) {
            $errores[] = 'Ya existe una categoría con ese nombre.';
        }
    }

    if (empty($errores)) {
        $pdo->prepare("INSERT INTO categoria (nombre, guarda_datos, activo) VALUES (?, ?, 1)")
            ->execute([$nombre, $guarda_datos]);
        set_flash('exito', 'Categoría "' . $nombre . '" creada.');
        redirigir(BASE_URL . '/admin/categorias.php');
    }
}

// --- POST: Activar/desactivar ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'toggle') {
    validar_csrf();
    $cid = (int)($_POST['categoria_id'] ?? 0);
    if ($cid) {
        $st = $pdo->prepare("SELECT activo FROM categoria WHERE id = ?");
        $st->execute([$cid]);
        $activo = (bool)$st->fetchColumn();
        $pdo->prepare("UPDATE categoria SET activo = ? WHERE id = ?")
            ->execute([(int)!$activo, $cid]);
        set_flash('exito', 'Categoría ' . ($activo ? 'desactivada' : 'activada') . '.');
    }
    redirigir(BASE_URL . '/admin/categorias.php');
}

$categorias = $pdo->query("
    SELECT c.*, COUNT(e.id) AS total_equipos
      FROM categoria c
      LEFT JOIN equipo e ON e.categoria_id = c.id
     GROUP BY c.id
     ORDER BY c.nombre
")->fetchAll();

$titulo = 'Categorías';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono">✓</span><span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>
<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header"><h1>Categorías</h1></div>

<div class="grid-2" style="gap:24px;align-items:start">

  <div class="card">
    <h2 style="margin-bottom:16px">Nueva categoría</h2>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="crear">
      <div class="form-grupo">
        <label for="nombre">Nombre</label>
        <input type="text" id="nombre" name="nombre" class="campo" required
               value="<?= h($_POST['nombre'] ?? '') ?>" placeholder="Ej. Servidor">
      </div>
      <div class="form-grupo">
        <label>¿Guarda datos personales?</label>
        <div style="display:flex;gap:12px">
          <label class="opt">
            <input type="radio" name="guarda_datos" value="1" required> Sí
          </label>
          <label class="opt">
            <input type="radio" name="guarda_datos" value="0"> No
          </label>
        </div>
        <span class="form-ayuda">Si guarda datos, el equipo pasa por borrado y obtiene certificado.</span>
      </div>
      <button type="submit" class="btn btn-verde">Crear categoría</button>
    </form>
  </div>

  <div>
    <div class="tabla-wrap">
      <table>
        <thead>
          <tr><th>Nombre</th><th>Guarda datos</th><th>Equipos</th><th>Estado</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($categorias as $cat): ?>
            <tr>
              <td><?= h($cat['nombre']) ?></td>
              <td><?= $cat['guarda_datos'] ? 'Sí' : 'No' ?></td>
              <td class="texto-sm"><?= (int)$cat['total_equipos'] ?></td>
              <td>
                <span class="badge <?= $cat['activo'] ? 'badge-verde' : '' ?>">
                  <?= $cat['activo'] ? 'Activa' : 'Inactiva' ?>
                </span>
              </td>
              <td>
                <form method="post" action="">
                  <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
                  <input type="hidden" name="accion" value="toggle">
                  <input type="hidden" name="categoria_id" value="<?= $cat['id'] ?>">
                  <button type="submit" class="btn btn-borde btn-sm">
                    <?= $cat['activo'] ? 'Desactivar' : 'Activar' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
