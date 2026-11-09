<?php
/**
 * Gestión de lotes de stickers — RF-31, RF-32
 * Solo administradores
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];
$ok      = null;

// — Crear nuevo lote —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear_lote') {
    validar_csrf();

    $tipo     = $_POST['tipo'] ?? 'punto';
    $punto_id = (int)($_POST['punto_id'] ?? 0);
    $cantidad = max(1, min(500, (int)($_POST['cantidad'] ?? 20)));

    if (!in_array($tipo, ['punto', 'interno'])) {
        $errores[] = 'Tipo de lote inválido.';
    } elseif ($tipo === 'punto' && !$punto_id) {
        $errores[] = 'Selecciona un punto de acopio.';
    }

    if (empty($errores)) {
        try {
            $pdo->beginTransaction();

            // Crear el lote
            $cod_lote = codigo_unico_lote($pdo);
            $pdo->prepare("
                INSERT INTO lote_sticker (tipo, punto_id, cantidad, creado_por)
                VALUES (?, ?, ?, ?)
            ")->execute([$tipo, $punto_id ?: null, $cantidad, $_SESSION['trabajador_id']]);
            $lote_id = (int)$pdo->lastInsertId();

            // Crear los stickers dentro del lote
            $prefijo = $tipo === 'interno' ? PREFIJO_INTERNO : PREFIJO_STICKER;
            $creados = 0;
            for ($i = 0; $i < $cantidad; $i++) {
                $codigo = codigo_unico_sticker($pdo, $prefijo);
                $pdo->prepare("INSERT INTO sticker (codigo, lote_id) VALUES (?, ?)")
                    ->execute([$codigo, $lote_id]);
                $creados++;
            }

            $pdo->commit();

            registrar_actividad(
                $pdo, 'trabajador', $_SESSION['trabajador_id'],
                'crear_lote_stickers', 'lote_sticker', (string)$lote_id,
                null, "cantidad=$creados"
            );

            $ok = "Lote #{$lote_id} creado con {$creados} stickers.";
            redirigir(BASE_URL . '/logistica/lotes-stickers.php?lote=' . $lote_id . '&ok=1');

        } catch (Exception $ex) {
            $pdo->rollBack();
            $errores[] = 'Error al crear el lote: ' . ($ex->getMessage());
        }
    }
}

// Lote seleccionado para ver / imprimir
$lote_id_ver = (int)($_GET['lote'] ?? 0);
$lote_actual = null;
$stickers_lote = [];

if ($lote_id_ver) {
    $st = $pdo->prepare("
        SELECT l.id, l.tipo, l.cantidad, l.creado_en, l.creado_por,
               p.nombre AS punto_nombre, p.comuna AS punto_comuna,
               t.nombre AS creador
          FROM lote_sticker l
          LEFT JOIN punto_acopio p ON p.id = l.punto_id
          LEFT JOIN trabajador t ON t.id = l.creado_por
         WHERE l.id = ?
    ");
    $st->execute([$lote_id_ver]);
    $lote_actual = $st->fetch();

    if ($lote_actual) {
        $st2 = $pdo->prepare("
            SELECT id, codigo, estado FROM sticker WHERE lote_id = ? ORDER BY id
        ");
        $st2->execute([$lote_id_ver]);
        $stickers_lote = $st2->fetchAll();
    }
}

// Listar lotes recientes
$lotes = $pdo->query("
    SELECT l.id, l.tipo, l.cantidad, l.creado_en,
           p.nombre AS punto_nombre, p.comuna AS punto_comuna,
           t.nombre AS creador,
           SUM(CASE WHEN s.estado = 'libre' THEN 1 ELSE 0 END) AS libres,
           SUM(CASE WHEN s.estado = 'vinculado' THEN 1 ELSE 0 END) AS vinculados
      FROM lote_sticker l
      LEFT JOIN punto_acopio p ON p.id = l.punto_id
      LEFT JOIN trabajador t ON t.id = l.creado_por
      LEFT JOIN sticker s ON s.lote_id = l.id
     GROUP BY l.id
     ORDER BY l.creado_en DESC
     LIMIT 50
")->fetchAll();

// Puntos activos para el formulario
$puntos = $pdo->query("SELECT id, nombre, comuna FROM punto_acopio WHERE activo = 1 ORDER BY nombre")->fetchAll();

$titulo = 'Lotes de stickers';
require_once ROOT . '/includes/header.php';
?>

<?php if ($_GET['ok'] ?? false): ?>
  <div class="alerta alerta-exito">
    <span class="alerta-icono">✓</span>
    <span>Lote creado exitosamente.</span>
  </div>
<?php endif; ?>

<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header">
  <h1>Lotes de stickers</h1>
</div>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Formulario nuevo lote -->
  <div class="card">
    <h2 style="margin-bottom:20px">Crear nuevo lote</h2>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="crear_lote">

      <div class="form-grupo">
        <label for="tipo">Tipo de lote</label>
        <select name="tipo" id="tipo" class="campo-select" onchange="togglePunto(this.value)">
          <option value="punto">Para punto de acopio</option>
          <option value="interno">Interno (recepción sin punto)</option>
        </select>
      </div>

      <div class="form-grupo" id="grupo-punto">
        <label for="punto_id">Punto de acopio</label>
        <?php if (empty($puntos)): ?>
          <div class="alerta alerta-aviso">No hay puntos activos. Crea uno primero.</div>
        <?php else: ?>
          <select name="punto_id" id="punto_id" class="campo-select">
            <option value="">— Seleccionar —</option>
            <?php foreach ($puntos as $p): ?>
              <option value="<?= $p['id'] ?>"><?= h($p['nombre']) ?> (<?= h($p['comuna']) ?>)</option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>

      <div class="form-grupo">
        <label for="cantidad">Cantidad de stickers</label>
        <input type="number" name="cantidad" id="cantidad" class="campo"
               min="1" max="500" value="20">
        <p class="ayuda">Máximo 500 por lote.</p>
      </div>

      <button type="submit" class="btn btn-verde btn-block" <?= empty($puntos) ? 'disabled' : '' ?>>
        Generar lote
      </button>
    </form>
  </div>

  <!-- Detalle del lote seleccionado -->
  <?php if ($lote_actual): ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px">
      <div>
        <h2>Lote #<?= $lote_actual['id'] ?></h2>
        <p class="texto-sm texto-suave" style="margin:4px 0 0">
          <?= $lote_actual['tipo'] === 'punto'
              ? h($lote_actual['punto_nombre']) . ', ' . h($lote_actual['punto_comuna'])
              : 'Interno' ?> ·
          <?= h(date('d/m/Y H:i', strtotime($lote_actual['creado_en']))) ?> ·
          Por <?= h($lote_actual['creador']) ?>
        </p>
      </div>
      <a href="<?= BASE_URL ?>/logistica/generar-pdf-stickers.php?lote=<?= $lote_actual['id'] ?>"
         class="btn btn-verde btn-sm" target="_blank">
        Imprimir PDF
      </a>
    </div>

    <div style="display:flex;gap:12px;margin-bottom:16px;flex-wrap:wrap">
      <?php
      $libres    = count(array_filter($stickers_lote, fn($s) => $s['estado'] === 'libre'));
      $vinc      = count(array_filter($stickers_lote, fn($s) => $s['estado'] === 'vinculado'));
      $anulados  = count(array_filter($stickers_lote, fn($s) => $s['estado'] === 'anulado'));
      ?>
      <div class="card" style="flex:1;padding:12px;min-width:80px;text-align:center">
        <div style="font-size:1.5rem;font-weight:700;color:var(--verde)"><?= $libres ?></div>
        <div class="texto-sm texto-suave">Libres</div>
      </div>
      <div class="card" style="flex:1;padding:12px;min-width:80px;text-align:center">
        <div style="font-size:1.5rem;font-weight:700;color:var(--color-info)"><?= $vinc ?></div>
        <div class="texto-sm texto-suave">Vinculados</div>
      </div>
      <div class="card" style="flex:1;padding:12px;min-width:80px;text-align:center">
        <div style="font-size:1.5rem;font-weight:700;color:var(--texto-pálido)"><?= $anulados ?></div>
        <div class="texto-sm texto-suave">Anulados</div>
      </div>
    </div>

    <div style="max-height:300px;overflow-y:auto;border:1px solid var(--borde);border-radius:var(--radio)">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Código</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stickers_lote as $i => $st_row): ?>
            <tr>
              <td class="texto-suave texto-sm"><?= $i + 1 ?></td>
              <td><code><?= h($st_row['codigo']) ?></code></td>
              <td>
                <span class="badge <?= $st_row['estado'] === 'libre' ? 'badge-verde' : ($st_row['estado'] === 'vinculado' ? 'badge-azul' : 'badge-gris') ?>">
                  <?= h($st_row['estado']) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

</div>

<!-- Lista de lotes -->
<div class="card" style="margin-top:24px">
  <h2 style="margin-bottom:16px">Lotes recientes</h2>
  <?php if (empty($lotes)): ?>
    <p class="texto-suave texto-sm">Aún no hay lotes creados.</p>
  <?php else: ?>
    <div class="tabla-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Tipo</th>
            <th>Punto</th>
            <th>Creado por</th>
            <th>Fecha</th>
            <th>Total</th>
            <th>Libres</th>
            <th>Vinculados</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($lotes as $l): ?>
            <tr>
              <td><?= $l['id'] ?></td>
              <td>
                <span class="badge <?= $l['tipo'] === 'punto' ? 'badge-azul' : 'badge-gris' ?>">
                  <?= h($l['tipo']) ?>
                </span>
              </td>
              <td><?= h($l['punto_nombre'] ? $l['punto_nombre'] . ', ' . $l['punto_comuna'] : '—') ?></td>
              <td><?= h($l['creador']) ?></td>
              <td><?= h(date('d/m/Y', strtotime($l['creado_en']))) ?></td>
              <td><?= $l['cantidad'] ?></td>
              <td><span class="badge badge-verde"><?= (int)$l['libres'] ?></span></td>
              <td><span class="badge badge-azul"><?= (int)$l['vinculados'] ?></span></td>
              <td>
                <div class="acciones-tabla">
                  <a href="?lote=<?= $l['id'] ?>" class="btn btn-borde btn-sm">Ver</a>
                  <a href="<?= BASE_URL ?>/logistica/generar-pdf-stickers.php?lote=<?= $l['id'] ?>"
                     class="btn btn-verde btn-sm" target="_blank">PDF</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script>
function togglePunto(tipo) {
  document.getElementById('grupo-punto').style.display = tipo === 'punto' ? '' : 'none';
}
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
