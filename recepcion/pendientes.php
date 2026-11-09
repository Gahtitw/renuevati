<?php
/**
 * Pendientes de clasificar — RF-45 (O02)
 * Lista de equipos en estado 'recibido' que esperan clasificación.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_OPERARIO]);

$lote_id = (int)($_GET['lote'] ?? 0);

$flash = flash();

// Equipos recibidos pendientes de clasificar
$st = $pdo->query("
    SELECT e.id, e.marca_modelo, e.estado, e.creado_en, e.actualizado_en,
           cat.nombre AS categoria,
           s.codigo AS sticker,
           ent.codigo AS entrega,
           u.nombres AS usuario_nombre,
           t_rec.nombre AS recibido_por,
           h.creado_en AS recibido_en
      FROM equipo e
      JOIN categoria cat ON cat.id = e.categoria_id
      JOIN entrega ent ON ent.id = e.entrega_id
      JOIN sticker s ON s.id = e.sticker_id
      LEFT JOIN usuario u ON u.id = ent.usuario_id
      LEFT JOIN historial_estado h ON h.equipo_id = e.id AND h.estado_nuevo = 'recibido'
      LEFT JOIN trabajador t_rec ON t_rec.id = h.trabajador_id
     WHERE e.estado = 'recibido'
     ORDER BY e.actualizado_en ASC
     LIMIT 200
");
$pendientes = $st->fetchAll();

// Contar retenidos para el badge
$n_retenidos = (int)$pdo->query("SELECT COUNT(*) FROM equipo WHERE estado = 'retenido'")->fetchColumn();

$titulo = 'Pendientes de clasificar';
require_once ROOT . '/includes/header.php';
?>

<?php if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
  <div>
    <h1>Pendientes de clasificar</h1>
    <p class="texto-suave texto-sm"><?= count($pendientes) ?> equipo(s) recibidos sin clasificar</p>
  </div>
  <a href="<?= BASE_URL ?>/recepcion/recibir.php<?= $lote_id ? '?lote='.$lote_id : '' ?>"
     class="btn btn-borde">← Volver a recepción</a>
</div>

<?php if ($n_retenidos > 0): ?>
  <div class="alerta alerta-aviso" style="margin-bottom:16px">
    <span class="alerta-icono">⚠</span>
    <span>Hay <strong><?= $n_retenidos ?></strong> equipo(s) retenidos esperando decisión del supervisor.</span>
  </div>
<?php endif; ?>

<?php if (empty($pendientes)): ?>
  <div class="card texto-centro" style="padding:48px">
    <p style="font-size:2rem;margin-bottom:12px">✓</p>
    <p class="texto-suave">No hay equipos pendientes de clasificar.</p>
    <a href="<?= BASE_URL ?>/recepcion/recibir.php" class="btn btn-verde" style="margin-top:16px">
      Ir a recepción
    </a>
  </div>
<?php else: ?>
  <div class="tabla-wrap">
    <table>
      <thead>
        <tr>
          <th>Sticker</th>
          <th>Equipo</th>
          <th>Categoría</th>
          <th>Entrega</th>
          <th>Recibido por</th>
          <th>Recibido</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pendientes as $eq): ?>
          <tr>
            <td><code class="texto-sm"><?= h($eq['sticker']) ?></code></td>
            <td><?= h($eq['marca_modelo'] ?: '—') ?></td>
            <td><?= h($eq['categoria']) ?></td>
            <td class="texto-sm texto-suave"><?= h($eq['entrega']) ?></td>
            <td class="texto-sm"><?= h($eq['recibido_por'] ?? '—') ?></td>
            <td class="texto-sm texto-suave">
              <?= $eq['recibido_en']
                  ? h(date('d/m H:i', strtotime($eq['recibido_en'])))
                  : '—' ?>
            </td>
            <td>
              <a href="<?= BASE_URL ?>/recepcion/clasificar.php?equipo=<?= $eq['id'] ?>&lote=<?= $lote_id ?>"
                 class="btn btn-verde btn-sm">Clasificar</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
