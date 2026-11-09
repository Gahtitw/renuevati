<?php
/**
 * Aprobaciones del supervisor — S01 (RF-56, RF-61)
 * Lista solicitudes pendientes de aprobación de precio alto o ajuste.
 * El supervisor no puede aprobar sus propias solicitudes.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_SUPERVISOR]);

$errores = [];

// --- POST: Aprobar o rechazar ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $solicitud_id = (int)($_POST['solicitud_id'] ?? 0);
    $decision     = $_POST['decision'] ?? '';
    $comentario   = trim($_POST['comentario'] ?? '');

    if (!in_array($decision, ['aprobar', 'rechazar'])) {
        $errores[] = 'Decisión no válida.';
    }

    if (empty($errores)) {
        // Cargar la solicitud
        $st = $pdo->prepare("SELECT * FROM solicitud_aprobacion WHERE id = ? AND estado = 'pendiente'");
        $st->execute([$solicitud_id]);
        $solicitud = $st->fetch();

        if (!$solicitud) {
            $errores[] = 'Solicitud no encontrada o ya fue procesada.';
        } elseif ((int)$solicitud['pedida_por'] === (int)$_SESSION['trabajador_id']) {
            // RF-61: nadie aprueba sus propias solicitudes
            $errores[] = 'No puedes aprobar ni rechazar tus propias solicitudes.';
        } else {
            $equipo_id = (int)$solicitud['equipo_id'];
            $accion_estado = $decision === 'aprobar' ? 'aprobar' : 'rechazar';

            try {
                $pdo->beginTransaction();

                cambiar_estado($pdo, $equipo_id, $accion_estado, 'trabajador', $_SESSION['trabajador_id']);

                $nuevo_estado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
                $pdo->prepare("
                    UPDATE solicitud_aprobacion
                       SET estado = ?, comentario = ?, decidida_por = ?, decidida_en = NOW()
                     WHERE id = ?
                ")->execute([$nuevo_estado, $comentario ?: null, $_SESSION['trabajador_id'], $solicitud_id]);

                // Si se aprobó una venta, actualizar destino.confirmado_por
                if ($decision === 'aprobar') {
                    $pdo->prepare("
                        UPDATE destino SET confirmado_por = ?, confirmado_en = NOW()
                         WHERE equipo_id = ?
                    ")->execute([$_SESSION['trabajador_id'], $equipo_id]);
                }

                $pdo->commit();

                $msg = $decision === 'aprobar'
                    ? 'Solicitud aprobada. El técnico puede proceder.'
                    : 'Solicitud rechazada. El técnico puede ajustar el destino.';
                set_flash('exito', $msg);

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errores[] = 'Error: ' . $e->getMessage();
            }
            if (empty($errores)) {
                redirigir(BASE_URL . '/supervisor/aprobaciones.php');
            }
        }
    }
}

// Cargar solicitudes pendientes
$pendientes = $pdo->query("
    SELECT sa.id, sa.motivo, sa.pedida_en,
           e.id AS equipo_id, e.marca_modelo, e.estado AS equipo_estado,
           cat.nombre AS categoria,
           s.codigo AS sticker,
           d.tipo AS destino_tipo, d.precio_estimado, d.puntos_sugeridos,
           d.ajuste, d.puntos_finales,
           t_pide.nombre AS pedido_por_nombre,
           t_pide.id AS pedido_por_id
      FROM solicitud_aprobacion sa
      JOIN equipo e ON e.id = sa.equipo_id
      JOIN categoria cat ON cat.id = e.categoria_id
      JOIN sticker s ON s.id = e.sticker_id
      LEFT JOIN destino d ON d.equipo_id = e.id
      LEFT JOIN trabajador t_pide ON t_pide.id = sa.pedida_por
     WHERE sa.estado = 'pendiente'
     ORDER BY sa.pedida_en ASC
")->fetchAll();

// Resueltas recientes
$resueltas = $pdo->query("
    SELECT sa.id, sa.motivo, sa.estado, sa.decidida_en, sa.comentario,
           e.marca_modelo,
           t_decide.nombre AS decidida_por_nombre
      FROM solicitud_aprobacion sa
      JOIN equipo e ON e.id = sa.equipo_id
      LEFT JOIN trabajador t_decide ON t_decide.id = sa.decidida_por
     WHERE sa.estado IN ('aprobada','rechazada','cancelada')
     ORDER BY sa.decidida_en DESC
     LIMIT 10
")->fetchAll();

$mi_id = (int)$_SESSION['trabajador_id'];

$titulo = 'Aprobaciones';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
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
  <h1>Aprobaciones</h1>
  <?php if (count($pendientes) > 0): ?>
    <span class="badge badge-rojo"><?= count($pendientes) ?> pendiente<?= count($pendientes) > 1 ? 's' : '' ?></span>
  <?php endif; ?>
</div>

<?php if (empty($pendientes)): ?>
  <div class="card texto-centro" style="padding:48px">
    <p style="font-size:2rem;margin-bottom:12px">✓</p>
    <p class="texto-suave">No hay solicitudes pendientes.</p>
  </div>
<?php else: ?>
  <div class="col" style="gap:16px">
    <?php foreach ($pendientes as $sol): ?>
      <?php $es_propia = (int)$sol['pedido_por_id'] === $mi_id; ?>
      <div class="card">
        <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start">

          <!-- Datos del equipo -->
          <div style="flex:2;min-width:200px">
            <div style="font-weight:600;margin-bottom:4px"><?= h($sol['marca_modelo'] ?: $sol['categoria']) ?></div>
            <div class="texto-sm texto-suave" style="margin-bottom:8px">
              <code><?= h($sol['sticker']) ?></code> · <?= h($sol['categoria']) ?>
            </div>

            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
              <?php if ($sol['motivo'] === 'alto_valor'): ?>
                <span class="badge badge-naranja">Precio alto valor</span>
                <span>$<?= h(number_format((int)$sol['precio_estimado'], 0, ',', '.')) ?></span>
              <?php elseif ($sol['motivo'] === 'ajuste'): ?>
                <span class="badge badge-naranja">Ajuste de puntos</span>
                <?php $pct = $sol['puntos_sugeridos'] > 0
                    ? round(abs($sol['ajuste'] / $sol['puntos_sugeridos'] * 100))
                    : 0; ?>
                <span><?= $sol['ajuste'] >= 0 ? '+' : '' ?><?= h((string)$sol['ajuste']) ?> pts (<?= $pct ?>%)</span>
              <?php endif; ?>
            </div>

            <div class="texto-sm texto-suave">
              Pedido por: <strong><?= h($sol['pedido_por_nombre'] ?? '—') ?></strong> ·
              <?= h(date('d/m/Y H:i', strtotime($sol['pedida_en']))) ?>
            </div>

            <?php if ($sol['puntos_finales']): ?>
              <div class="texto-sm" style="margin-top:4px">
                Puntos finales: <strong><?= number_format((int)$sol['puntos_finales'], 0, ',', '.') ?></strong>
              </div>
            <?php endif; ?>
          </div>

          <!-- Acción -->
          <div style="flex:3;min-width:260px">
            <?php if ($es_propia): ?>
              <div class="alerta alerta-aviso" style="margin:0">
                <span class="alerta-icono">⚠</span>
                <span>No puedes aprobar tus propias solicitudes (RF-61).</span>
              </div>
            <?php else: ?>
              <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
                <input type="hidden" name="solicitud_id" value="<?= $sol['id'] ?>">

                <div class="form-grupo" style="margin-bottom:12px">
                  <label for="comentario-<?= $sol['id'] ?>">
                    Comentario <span class="form-ayuda">(opcional)</span>
                  </label>
                  <input type="text" id="comentario-<?= $sol['id'] ?>" name="comentario"
                         class="campo" placeholder="Notas o razón de la decisión">
                </div>

                <div style="display:flex;gap:8px;flex-wrap:wrap">
                  <button type="submit" name="decision" value="aprobar" class="btn btn-verde">
                    Aprobar
                  </button>
                  <button type="submit" name="decision" value="rechazar" class="btn btn-borde"
                          onclick="return confirm('¿Rechazar esta solicitud?')">
                    Rechazar
                  </button>
                  <a href="<?= BASE_URL ?>/tecnico/ficha.php?equipo=<?= $sol['equipo_id'] ?>"
                     class="btn btn-borde btn-sm" target="_blank">Ver ficha</a>
                </div>
              </form>
            <?php endif; ?>
          </div>

        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (!empty($resueltas)): ?>
  <div style="margin-top:32px">
    <h2 style="margin-bottom:12px">Resueltas recientemente</h2>
    <div class="tabla-wrap">
      <table>
        <thead>
          <tr>
            <th>Equipo</th>
            <th>Motivo</th>
            <th>Estado</th>
            <th>Resuelta por</th>
            <th>Fecha</th>
            <th>Comentario</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($resueltas as $rv): ?>
            <tr>
              <td><?= h($rv['marca_modelo'] ?: '—') ?></td>
              <td class="texto-sm"><?= h(str_replace('_', ' ', $rv['motivo'])) ?></td>
              <td>
                <span class="badge <?= $rv['estado'] === 'aprobada' ? 'badge-verde' : 'badge-rojo' ?>">
                  <?= h(ucfirst($rv['estado'])) ?>
                </span>
              </td>
              <td class="texto-sm"><?= h($rv['decidida_por_nombre'] ?? '—') ?></td>
              <td class="texto-sm texto-suave"><?= h(date('d/m/Y', strtotime($rv['decidida_en']))) ?></td>
              <td class="texto-sm texto-suave"><?= h($rv['comentario'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
