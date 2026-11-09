<?php
/**
 * Equipos retenidos — RF-59, RF-60 (S02)
 * El supervisor decide: liberar (vuelve a Recibido) o entregar a Carabineros/PDI.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_SUPERVISOR]);

$errores = [];

// — Acción: guardar decisión —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'decidir') {
    validar_csrf();

    $caso_id    = (int)($_POST['caso_id'] ?? 0);
    $decision   = $_POST['decision'] ?? '';
    $motivo     = trim($_POST['notas'] ?? '');
    $n_parte    = trim($_POST['n_parte'] ?? '');
    $institucion = $_POST['institucion'] ?? '';

    if (!in_array($decision, ['liberar', 'entregar_policia'])) {
        $errores[] = 'Selecciona una decisión válida.';
    }
    if ($decision === 'entregar_policia' && !$n_parte) {
        $errores[] = 'El N° de parte es obligatorio para entregar a la policía.';
    }
    if ($decision === 'entregar_policia' && !in_array($institucion, ['carabineros', 'pdi'])) {
        $errores[] = 'Selecciona la institución.';
    }

    if (empty($errores)) {
        // Cargar el caso
        $st = $pdo->prepare("SELECT * FROM caso_retencion WHERE id = ?");
        $st->execute([$caso_id]);
        $caso = $st->fetch();

        if (!$caso) {
            $errores[] = 'Caso no encontrado.';
        } else {
            $equipo_id = (int)$caso['equipo_id'];

            try {
                $accion_estado = $decision === 'liberar' ? 'liberar' : 'entregar_policia';
                cambiar_estado($pdo, $equipo_id, $accion_estado,
                    'trabajador', $_SESSION['trabajador_id']);

                // Actualizar el caso de retención
                $pdo->prepare("
                    UPDATE caso_retencion
                       SET decision     = ?,
                           institucion  = ?,
                           n_parte      = ?,
                           notas        = ?,
                           decidido_por = ?,
                           decidido_en  = NOW()
                     WHERE id = ?
                ")->execute([
                    $decision,
                    $decision === 'entregar_policia' ? $institucion : null,
                    $n_parte ?: null,
                    $motivo ?: null,
                    $_SESSION['trabajador_id'],
                    $caso_id,
                ]);

                $msg = $decision === 'liberar'
                    ? 'Equipo liberado. Vuelve al flujo normal de clasificación.'
                    : 'Equipo entregado a la autoridad. Estado final: Proceso cerrado.';
                set_flash('exito', $msg);

            } catch (Throwable $e) {
                $errores[] = 'Error: ' . $e->getMessage();
            }
            if (empty($errores)) {
                redirigir(BASE_URL . '/supervisor/retenidos.php');
            }
        }
    }
}

// Cargar caso seleccionado
$caso_id_ver = (int)($_GET['caso'] ?? 0);
$caso_actual = null;
$equipo_actual = null;

if ($caso_id_ver) {
    $st = $pdo->prepare("
        SELECT cr.*, r.n_denuncia AS reporte_denuncia, r.fecha AS reporte_fecha,
               t_ret.nombre AS retenido_por_nombre
          FROM caso_retencion cr
          LEFT JOIN reporte r ON r.id = cr.reporte_id
          LEFT JOIN trabajador t_ret ON t_ret.id = cr.retenido_por
         WHERE cr.id = ?
    ");
    $st->execute([$caso_id_ver]);
    $caso_actual = $st->fetch();

    if ($caso_actual) {
        $st2 = $pdo->prepare("
            SELECT e.id, e.estado, e.marca_modelo, e.serie_declarada, e.serie_leida,
                   e.ubicacion_bodega, e.modalidad,
                   cat.nombre AS categoria,
                   s.codigo AS sticker,
                   ent.codigo AS entrega,
                   u.nombres AS usuario_nombre, u.apellidos AS usuario_apellido
              FROM equipo e
              JOIN categoria cat ON cat.id = e.categoria_id
              JOIN entrega ent ON ent.id = e.entrega_id
              JOIN sticker s ON s.id = e.sticker_id
              LEFT JOIN usuario u ON u.id = ent.usuario_id
             WHERE e.id = ?
        ");
        $st2->execute([$caso_actual['equipo_id']]);
        $equipo_actual = $st2->fetch();
    }
}

// Listar todos los retenidos activos
$retenidos = $pdo->query("
    SELECT cr.id, cr.motivo, cr.retenido_en, cr.reporte_id,
           e.id AS equipo_id, e.marca_modelo, e.estado, e.ubicacion_bodega,
           s.codigo AS sticker,
           t_ret.nombre AS retenido_por
      FROM caso_retencion cr
      JOIN equipo e ON e.id = cr.equipo_id
      JOIN sticker s ON s.id = e.sticker_id
      LEFT JOIN trabajador t_ret ON t_ret.id = cr.retenido_por
     WHERE e.estado = 'retenido' AND cr.decidido_en IS NULL
     ORDER BY cr.retenido_en ASC
")->fetchAll();

// Resueltos recientes
$resueltos = $pdo->query("
    SELECT cr.id, cr.decision, cr.decidido_en,
           e.marca_modelo,
           cr.notas
      FROM caso_retencion cr
      JOIN equipo e ON e.id = cr.equipo_id
     WHERE cr.decidido_en IS NOT NULL
     ORDER BY cr.decidido_en DESC
     LIMIT 10
")->fetchAll();

$titulo = 'Equipos retenidos';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono">✓</span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header">
  <h1>Equipos retenidos</h1>
</div>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Panel izquierdo: lista de retenidos -->
  <div class="col" style="gap:12px">
    <?php if (empty($retenidos)): ?>
      <div class="card texto-centro" style="padding:40px">
        <p class="texto-suave">No hay equipos retenidos en este momento.</p>
      </div>
    <?php else: ?>
      <?php foreach ($retenidos as $r): ?>
        <a href="?caso=<?= $r['id'] ?>" style="text-decoration:none">
          <div class="card <?= $caso_id_ver === $r['id'] ? '' : '' ?>"
               style="border:<?= $caso_id_ver === $r['id'] ? '2px solid var(--verde)' : '1px solid var(--borde)' ?>;cursor:pointer">
            <div style="display:flex;justify-content:space-between;align-items:flex-start">
              <div>
                <div style="font-weight:600"><?= h($r['marca_modelo'] ?: '—') ?></div>
                <div class="texto-sm texto-suave" style="margin-top:2px">
                  <?= h($r['sticker']) ?>
                  <?php if ($r['reporte_id']): ?>
                    <span class="badge badge-rojo" style="margin-left:4px">Reportado</span>
                  <?php endif; ?>
                </div>
                <div class="texto-sm texto-suave" style="margin-top:2px">
                  Retenido <?= h(date('d/m/Y H:i', strtotime($r['retenido_en']))) ?>
                  <?= $r['retenido_por'] ? '· ' . h($r['retenido_por']) : '· Sistema' ?>
                </div>
                <?php if ($r['ubicacion_bodega']): ?>
                  <div class="texto-sm" style="margin-top:2px">📦 <?= h($r['ubicacion_bodega']) ?></div>
                <?php endif; ?>
              </div>
              <span class="badge badge-rojo">Retenido</span>
            </div>
          </div>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!empty($resueltos)): ?>
      <div style="margin-top:8px">
        <h3 class="texto-sm texto-suave" style="margin-bottom:8px">Resueltos recientemente</h3>
        <?php foreach ($resueltos as $rv): ?>
          <div class="texto-sm texto-suave" style="padding:6px 0;border-bottom:1px solid var(--borde)">
            <?= h($rv['marca_modelo'] ?: '—') ?> ·
            <?= $rv['decision'] === 'liberar' ? '✓ Liberado' : '⚠ Entregado a policía' ?> ·
            <?= h(date('d/m/Y', strtotime($rv['decidido_en']))) ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Panel derecho: formulario de decisión -->
  <?php if ($caso_actual && $equipo_actual && $equipo_actual['estado'] === 'retenido'): ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:16px">
      <h2><?= h($equipo_actual['marca_modelo'] ?: $equipo_actual['categoria']) ?></h2>
      <span class="badge badge-rojo">En revisión</span>
    </div>

    <dl class="dl-lista" style="margin-bottom:16px">
      <dt>Entrega</dt><dd><?= h($equipo_actual['entrega']) ?></dd>
      <dt>Sticker</dt><dd><code><?= h($equipo_actual['sticker']) ?></code></dd>
      <dt>Serie</dt><dd><code><?= h($equipo_actual['serie_declarada'] ?: $equipo_actual['serie_leida'] ?: '—') ?></code></dd>
      <?php if ($caso_actual['reporte_denuncia']): ?>
        <dt>Reporte</dt>
        <dd>N° <?= h($caso_actual['reporte_denuncia']) ?> · <?= h(date('d/m/Y', strtotime($caso_actual['reporte_fecha']))) ?></dd>
      <?php endif; ?>
      <dt>Motivo retención</dt><dd><?= h($caso_actual['motivo'] ?? '—') ?></dd>
      <dt>Retenido por</dt>
      <dd><?= h($caso_actual['retenido_por_nombre'] ?? 'Sistema') ?> · <?= h(date('d/m/Y H:i', strtotime($caso_actual['retenido_en']))) ?></dd>
      <?php if ($equipo_actual['ubicacion_bodega']): ?>
        <dt>Ubicación</dt><dd><?= h($equipo_actual['ubicacion_bodega']) ?></dd>
      <?php endif; ?>
    </dl>

    <div class="card" style="background:var(--verde-claro);border:1px solid var(--verde);font-size:var(--tam-sm);padding:12px;margin-bottom:16px">
      <strong>Lo que ve la persona:</strong><br>
      "Tu equipo quedó en revisión. Te escribiremos cuando terminemos."<br>
      <span class="texto-suave">Nunca se le dice que está reportado.</span>
    </div>

    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="decidir">
      <input type="hidden" name="caso_id" value="<?= $caso_actual['id'] ?>">

      <div class="form-grupo">
        <label>Decisión</label>
        <div class="col" style="gap:8px">
          <label class="opt">
            <input type="radio" name="decision" value="entregar_policia" id="dec_policia" required>
            <span>
              <strong>Entregar a Carabineros o PDI</strong><br>
              <span class="texto-sm texto-suave">Estado final: Proceso cerrado.</span>
            </span>
          </label>
          <label class="opt">
            <input type="radio" name="decision" value="liberar" id="dec_liberar">
            <span>
              <strong>Liberar</strong><br>
              <span class="texto-sm texto-suave">El reporte no corresponde. Vuelve a Recibido para clasificarse.</span>
            </span>
          </label>
        </div>
      </div>

      <div id="campos-policia" style="display:none">
        <div class="grid-2">
          <div class="form-grupo">
            <label for="institucion">Institución</label>
            <select name="institucion" id="institucion" class="campo-select">
              <option value="">— Seleccionar —</option>
              <option value="carabineros">Carabineros</option>
              <option value="pdi">PDI</option>
            </select>
          </div>
          <div class="form-grupo">
            <label for="n_parte">N° de parte o acta</label>
            <input type="text" id="n_parte" name="n_parte" class="campo" placeholder="N° de parte">
          </div>
        </div>
      </div>

      <div class="form-grupo">
        <label for="notas">Notas o motivo</label>
        <textarea id="notas" name="notas" class="campo"
                  placeholder="Describe la decisión o las circunstancias"></textarea>
      </div>

      <button type="submit" class="btn btn-verde">Guardar decisión</button>
    </form>
  </div>

  <?php elseif ($caso_id_ver && (!$equipo_actual || $equipo_actual['estado'] !== 'retenido')): ?>
    <div class="alerta alerta-aviso">
      <span class="alerta-icono">ℹ</span>
      <span>Este caso ya fue resuelto.</span>
    </div>
  <?php else: ?>
    <div class="card" style="background:var(--fondo);text-align:center;padding:40px">
      <p class="texto-suave texto-sm">Selecciona un equipo de la lista para ver el detalle y tomar una decisión.</p>
    </div>
  <?php endif; ?>

</div>

<script>
document.querySelectorAll('[name="decision"]').forEach(r => {
  r.addEventListener('change', () => {
    document.getElementById('campos-policia').style.display =
      r.value === 'entregar_policia' ? '' : 'none';
  });
});
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
