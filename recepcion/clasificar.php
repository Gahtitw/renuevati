<?php
/**
 * Clasificar equipo recibido — RF-45, RF-46, RF-47, RF-48
 * El operario asigna la categoría definitiva. Según guarda_datos:
 *  - Sí → Por diagnosticar
 *  - No → Por definir destino
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_OPERARIO]);

$equipo_id = (int)($_GET['equipo'] ?? $_POST['equipo_id'] ?? 0);
$lote_id   = (int)($_GET['lote'] ?? $_POST['lote_id'] ?? 0);
$errores   = [];

if (!$equipo_id) {
    redirigir(BASE_URL . '/recepcion/pendientes.php');
}

// Cargar equipo
$st = $pdo->prepare("
    SELECT e.id, e.estado, e.marca_modelo, e.serie_declarada, e.serie_leida,
           e.quito_cuenta, e.peso_kg, e.categoria_id,
           cat.nombre AS categoria_nombre, cat.guarda_datos,
           s.codigo AS sticker_codigo,
           ent.codigo AS entrega_codigo,
           u.nombres AS usuario_nombre, u.apellidos AS usuario_apellido
      FROM equipo e
      JOIN categoria cat ON cat.id = e.categoria_id
      JOIN entrega ent ON ent.id = e.entrega_id
      JOIN sticker s ON s.id = e.sticker_id
      LEFT JOIN usuario u ON u.id = ent.usuario_id
     WHERE e.id = ?
");
$st->execute([$equipo_id]);
$equipo = $st->fetch();

if (!$equipo) {
    set_flash('error', 'Equipo no encontrado.');
    redirigir(BASE_URL . '/recepcion/pendientes.php');
}

if ($equipo['estado'] === 'retenido') {
    set_flash('aviso', 'Este equipo está retenido. No se puede clasificar hasta que el supervisor lo libere.');
    redirigir(BASE_URL . '/recepcion/pendientes.php');
}

if ($equipo['estado'] !== 'recibido') {
    set_flash('aviso', 'Este equipo ya fue clasificado (estado: ' . texto_estado_usuario($equipo['estado']) . ').');
    redirigir(BASE_URL . '/recepcion/pendientes.php');
}

// — Acción: guardar clasificación —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'clasificar') {
    validar_csrf();

    $categoria_id = (int)($_POST['categoria_id'] ?? 0);

    if (!$categoria_id) {
        $errores[] = 'Selecciona una categoría.';
    }

    if (empty($errores)) {
        $st_cat = $pdo->prepare("SELECT id, guarda_datos FROM categoria WHERE id = ?");
        $st_cat->execute([$categoria_id]);
        $cat = $st_cat->fetch();

        if (!$cat) {
            $errores[] = 'Categoría no válida.';
        } else {
            try {
                // Actualizar la categoría del equipo
                $pdo->prepare("UPDATE equipo SET categoria_id = ? WHERE id = ?")
                    ->execute([$categoria_id, $equipo_id]);

                // Transición según guarda_datos
                $accion = $cat['guarda_datos'] ? 'clasificar_datos' : 'clasificar_sin_datos';
                cambiar_estado($pdo, $equipo_id, $accion,
                    'trabajador', $_SESSION['trabajador_id']);

                set_flash('exito', 'Equipo clasificado correctamente.');
                redirigir(BASE_URL . '/recepcion/pendientes.php' . ($lote_id ? '?lote=' . $lote_id : ''));

            } catch (Throwable $e) {
                $errores[] = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// — Acción: retener manualmente —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'retener') {
    validar_csrf();
    $motivo    = trim($_POST['motivo'] ?? '');
    $ubicacion = trim($_POST['ubicacion'] ?? '');

    try {
        cambiar_estado($pdo, $equipo_id, 'retener',
            'trabajador', $_SESSION['trabajador_id']);

        if ($ubicacion) {
            $pdo->prepare("UPDATE equipo SET ubicacion_bodega = ? WHERE id = ?")
                ->execute([$ubicacion, $equipo_id]);
        }
        $pdo->prepare("
            INSERT INTO caso_retencion (equipo_id, motivo, retenido_por)
            VALUES (?, ?, ?)
        ")->execute([$equipo_id, $motivo ?: 'Retención manual en clasificación', $_SESSION['trabajador_id']]);

        set_flash('aviso', 'Equipo retenido. El supervisor recibirá una alerta.');
        redirigir(BASE_URL . '/recepcion/pendientes.php');

    } catch (Throwable $e) {
        $errores[] = 'Error: ' . $e->getMessage();
    }
}

$categorias = $pdo->query("SELECT id, nombre, guarda_datos FROM categoria ORDER BY nombre")->fetchAll();

$titulo = 'Clasificar equipo';
require_once ROOT . '/includes/header.php';
?>

<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<div class="page-header">
  <div>
    <a href="<?= BASE_URL ?>/recepcion/pendientes.php<?= $lote_id ? '?lote='.$lote_id : '' ?>"
       class="breadcrumb-link">← Pendientes de clasificar</a>
    <h1>Clasificar equipo</h1>
  </div>
</div>

<div class="grid-2" style="gap:24px;align-items:start">

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:16px">
      <div>
        <h2><?= h($equipo['marca_modelo'] ?: $equipo['categoria_nombre']) ?></h2>
        <p class="texto-sm texto-suave" style="margin-top:4px">
          Sticker <?= h($equipo['sticker_codigo']) ?> ·
          Entrega <?= h($equipo['entrega_codigo']) ?> ·
          <?= $equipo['usuario_nombre']
              ? h($equipo['usuario_nombre'] . ' ' . $equipo['usuario_apellido'])
              : 'Donación anónima' ?>
        </p>
        <?php if ($equipo['serie_leida'] || $equipo['serie_declarada']): ?>
          <p class="texto-sm" style="margin-top:4px">
            Serie: <code><?= h($equipo['serie_leida'] ?: $equipo['serie_declarada']) ?></code>
            <?php if ($equipo['serie_leida'] && $equipo['serie_declarada']
                      && $equipo['serie_leida'] !== $equipo['serie_declarada']): ?>
              <span class="badge badge-naranja" style="margin-left:6px">Serie distinta a la declarada</span>
            <?php endif; ?>
          </p>
        <?php endif; ?>
      </div>
      <span class="badge badge-verde">Recibido</span>
    </div>

    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="clasificar">
      <input type="hidden" name="equipo_id" value="<?= $equipo_id ?>">
      <input type="hidden" name="lote_id" value="<?= $lote_id ?>">

      <div class="form-grupo">
        <label>Categoría <span class="form-ayuda">(sugerida según lo declarado: <?= h($equipo['categoria_nombre']) ?>)</span></label>
        <div class="pill-grupo" role="group">
          <?php foreach ($categorias as $cat): ?>
            <input type="radio" name="categoria_id" id="cat_cls_<?= $cat['id'] ?>"
                   value="<?= $cat['id'] ?>"
                   class="pill-radio"
                   <?= $cat['id'] === $equipo['categoria_id'] ? 'checked' : '' ?>>
            <label for="cat_cls_<?= $cat['id'] ?>" class="pill"><?= h($cat['nombre']) ?></label>
          <?php endforeach; ?>
        </div>
      </div>

      <?php
      // Mostrar el destino esperado según la categoría actual
      $cat_actual = current(array_filter($categorias, fn($c) => $c['id'] === $equipo['categoria_id']));
      ?>
      <div class="alerta alerta-info texto-sm">
        <span class="alerta-icono">ℹ</span>
        <span>
          <?= $cat_actual && $cat_actual['guarda_datos']
            ? 'Esta categoría <strong>guarda datos</strong>: irá a <strong>Por diagnosticar</strong>.'
            : 'Esta categoría <strong>no guarda datos</strong>: irá directo a <strong>Por definir destino</strong>.' ?>
          Cambia la categoría para ver el destino correcto.
        </span>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:8px">
        <button type="submit" class="btn btn-verde">Guardar clasificación</button>
      </div>
    </form>

    <!-- Retener manualmente -->
    <details style="margin-top:16px;border-top:1px solid var(--borde);padding-top:16px">
      <summary style="cursor:pointer;font-size:var(--tam-sm);color:var(--rojo)">Retener equipo</summary>
      <form method="post" action="" style="margin-top:12px">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="retener">
        <input type="hidden" name="equipo_id" value="<?= $equipo_id ?>">
        <input type="hidden" name="lote_id" value="<?= $lote_id ?>">
        <div class="grid-2">
          <div class="form-grupo">
            <label for="motivo_ret">Motivo</label>
            <input type="text" id="motivo_ret" name="motivo" class="campo" placeholder="Describe el motivo">
          </div>
          <div class="form-grupo">
            <label for="ubic_ret">Ubicación en bodega</label>
            <input type="text" id="ubic_ret" name="ubicacion" class="campo" placeholder="Ej. Estante R-02">
          </div>
        </div>
        <button type="submit" class="btn btn-rojo btn-sm"
                onclick="return confirm('¿Retener este equipo?')">Retener</button>
      </form>
    </details>
  </div>

  <div class="card" style="background:var(--fondo)">
    <h3 style="margin-bottom:12px">Datos registrados en recepción</h3>
    <dl class="dl-lista">
      <dt>Categoría declarada</dt><dd><?= h($equipo['categoria_nombre']) ?></dd>
      <dt>Marca y modelo</dt><dd><?= h($equipo['marca_modelo'] ?: '—') ?></dd>
      <dt>Serie declarada</dt><dd><code><?= h($equipo['serie_declarada'] ?: '—') ?></code></dd>
      <dt>Serie leída</dt><dd><code><?= h($equipo['serie_leida'] ?: '—') ?></code></dd>
      <dt>Peso</dt><dd><?= $equipo['peso_kg'] ? h(number_format((float)$equipo['peso_kg'], 2, ',', '.')) . ' kg' : '—' ?></dd>
      <?php if ($equipo['quito_cuenta'] !== 'no_aplica'): ?>
        <dt>¿Quitó la cuenta?</dt>
        <dd><?= $equipo['quito_cuenta'] === 'si' ? 'Sí' : 'No' ?></dd>
      <?php endif; ?>
    </dl>
    <p class="texto-sm texto-suave" style="margin-top:12px">
      Cada acción queda registrada con tu usuario y la hora exacta.
    </p>
  </div>

</div>

<script>
// Actualizar el mensaje informativo al cambiar la categoría
(function() {
  const cats = <?= json_encode(array_column($categorias, 'guarda_datos', 'id')) ?>;
  const info = document.querySelector('.alerta-info span');
  document.querySelectorAll('[name="categoria_id"]').forEach(r => {
    r.addEventListener('change', () => {
      const gd = cats[r.value];
      info.innerHTML = gd
        ? 'Esta categoría <strong>guarda datos</strong>: irá a <strong>Por diagnosticar</strong>.'
        : 'Esta categoría <strong>no guarda datos</strong>: irá directo a <strong>Por definir destino</strong>.';
    });
  });
})();
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
