<?php
/**
 * Gestión de puntos de acopio — admin
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// --- POST: Crear punto de acopio ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear') {
    validar_csrf();

    $nombre     = trim($_POST['nombre'] ?? '');
    $direccion  = trim($_POST['direccion'] ?? '');
    $comuna     = trim($_POST['comuna'] ?? '');
    $telefono   = trim($_POST['telefono'] ?? '');

    if (!$nombre)    $errores[] = 'El nombre es obligatorio.';
    if (!$direccion) $errores[] = 'La dirección es obligatoria.';
    if (!$comuna)    $errores[] = 'La comuna es obligatoria.';

    if (empty($errores)) {
        $pdo->prepare("
            INSERT INTO punto_acopio (nombre, direccion, comuna, telefono, activo)
            VALUES (?, ?, ?, ?, 1)
        ")->execute([$nombre, $direccion, $comuna, $telefono ?: null]);

        set_flash('exito', 'Punto de acopio "' . $nombre . '" creado.');
        redirigir(BASE_URL . '/admin/puntos-acopio.php');
    }
}

// --- POST: Activar/desactivar ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'toggle') {
    validar_csrf();
    $pid = (int)($_POST['punto_id'] ?? 0);
    if ($pid) {
        $st = $pdo->prepare("SELECT activo FROM punto_acopio WHERE id = ?");
        $st->execute([$pid]);
        $activo = (bool)$st->fetchColumn();
        $pdo->prepare("UPDATE punto_acopio SET activo = ? WHERE id = ?")
            ->execute([(int)!$activo, $pid]);
        set_flash('exito', 'Punto ' . ($activo ? 'desactivado' : 'activado') . '.');
    }
    redirigir(BASE_URL . '/admin/puntos-acopio.php');
}

$puntos = $pdo->query("
    SELECT pa.*, COUNT(s.id) AS total_stickers,
           SUM(CASE WHEN s.estado = 'libre' THEN 1 ELSE 0 END) AS stickers_libres
      FROM punto_acopio pa
      LEFT JOIN lote_sticker ls ON ls.punto_acopio_id = pa.id
      LEFT JOIN sticker s ON s.lote_id = ls.id
     GROUP BY pa.id
     ORDER BY pa.activo DESC, pa.nombre
")->fetchAll();

$titulo = 'Puntos de acopio';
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

<div class="page-header"><h1>Puntos de acopio</h1></div>

<div class="grid-2" style="gap:24px;align-items:start">

  <div class="card">
    <h2 style="margin-bottom:16px">Nuevo punto</h2>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="crear">
      <div class="form-grupo">
        <label for="nombre">Nombre</label>
        <input type="text" id="nombre" name="nombre" class="campo" required
               value="<?= h($_POST['nombre'] ?? '') ?>" placeholder="Ej. AIEP Providencia">
      </div>
      <div class="form-grupo">
        <label for="direccion">Dirección</label>
        <input type="text" id="direccion" name="direccion" class="campo" required
               value="<?= h($_POST['direccion'] ?? '') ?>" placeholder="Av. Providencia 1234">
      </div>
      <div class="form-grupo">
        <label for="comuna">Comuna</label>
        <input type="text" id="comuna" name="comuna" class="campo" required
               value="<?= h($_POST['comuna'] ?? '') ?>" placeholder="Providencia">
      </div>
      <div class="form-grupo">
        <label for="telefono">Teléfono <span class="form-ayuda">(opcional)</span></label>
        <input type="text" id="telefono" name="telefono" class="campo"
               value="<?= h($_POST['telefono'] ?? '') ?>" placeholder="+56 2 2345 6789">
      </div>
      <button type="submit" class="btn btn-verde">Crear punto</button>
    </form>
  </div>

  <div>
    <?php if (empty($puntos)): ?>
      <p class="texto-suave">No hay puntos de acopio registrados.</p>
    <?php else: ?>
      <div class="col" style="gap:12px">
        <?php foreach ($puntos as $p): ?>
          <div class="card" style="border-left:4px solid <?= $p['activo'] ? 'var(--verde)' : 'var(--borde)' ?>">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px">
              <div>
                <div style="font-weight:600"><?= h($p['nombre']) ?></div>
                <div class="texto-sm texto-suave"><?= h($p['direccion']) ?>, <?= h($p['comuna']) ?></div>
                <?php if ($p['telefono']): ?>
                  <div class="texto-sm texto-suave"><?= h($p['telefono']) ?></div>
                <?php endif; ?>
                <div class="texto-sm" style="margin-top:4px">
                  Stickers: <?= (int)$p['stickers_libres'] ?> libres / <?= (int)$p['total_stickers'] ?> total
                </div>
              </div>
              <div style="display:flex;gap:8px;align-items:center">
                <span class="badge <?= $p['activo'] ? 'badge-verde' : '' ?>"><?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span>
                <form method="post" action="">
                  <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
                  <input type="hidden" name="accion" value="toggle">
                  <input type="hidden" name="punto_id" value="<?= $p['id'] ?>">
                  <button type="submit" class="btn btn-borde btn-sm">
                    <?= $p['activo'] ? 'Desactivar' : 'Activar' ?>
                  </button>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
