<?php
/**
 * Recepción de equipos por lote — RF-39, RF-40, RF-41, RF-42, RF-43, RF-44, RF-45, RF-46, RF-47, RF-48
 * El operario escanea el sticker de cada equipo que llega en el camión.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_OPERARIO]);

$errores = [];

// — Acción: recibir equipo escaneado —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'recibir') {
    validar_csrf();

    $equipo_id  = (int)($_POST['equipo_id'] ?? 0);
    $serie_leida = trim($_POST['serie_leida'] ?? '');
    $peso_kg    = trim($_POST['peso_kg'] ?? '');
    $lote_id    = (int)($_POST['lote_id'] ?? 0);

    $st = $pdo->prepare("SELECT id, estado FROM equipo WHERE id = ?");
    $st->execute([$equipo_id]);
    $equipo = $st->fetch();

    if (!$equipo || !in_array($equipo['estado'], ['en_traslado', 'declarado', 'en_punto_acopio'])) {
        $errores[] = 'Equipo no válido para recepción.';
    } else {
        // Comprobar si coincide con reporte vigente (RF-44)
        $reporte = null;
        if ($serie_leida) {
            $st_rep = $pdo->prepare("
                SELECT id, n_denuncia, fecha FROM reporte
                 WHERE serie_imei = ? AND estado = 'vigente'
                 LIMIT 1
            ");
            $st_rep->execute([$serie_leida]);
            $reporte = $st_rep->fetch();
        }

        $pdo->beginTransaction();
        try {
            // Actualizar serie_leida y peso
            $upd = $pdo->prepare("UPDATE equipo SET serie_leida = ?, peso_kg = ? WHERE id = ?");
            $peso_val = $peso_kg !== '' ? (float)str_replace(',', '.', $peso_kg) : null;
            $upd->execute([$serie_leida ?: null, $peso_val, $equipo_id]);

            if ($reporte) {
                // Auto-retener por coincidencia con reporte
                $accion = match($equipo['estado']) {
                    'recibido' => 'retener',
                    default    => 'escanear_sticker',
                };
                // Primero recibir si no estaba recibido
                if ($equipo['estado'] !== 'recibido') {
                    $pdo->commit();
                    cambiar_estado($pdo, $equipo_id, 'escanear_sticker',
                        'trabajador', $_SESSION['trabajador_id']);
                    $pdo->beginTransaction();
                }
                $pdo->commit();
                cambiar_estado($pdo, $equipo_id, 'retener',
                    'trabajador', $_SESSION['trabajador_id']);
                $pdo->beginTransaction();

                // Crear caso de retención
                $pdo->prepare("
                    INSERT INTO caso_retencion
                           (equipo_id, reporte_id, motivo, retenido_por)
                    VALUES (?, ?, 'Coincide con reporte de equipo robado', NULL)
                ")->execute([$equipo_id, $reporte['id']]);

                $pdo->commit();
                set_flash('aviso', "Equipo retenido automáticamente: coincide con reporte N° {$reporte['n_denuncia']}. Se notificó al supervisor.");
            } else {
                $pdo->commit();
                // Transición normal a recibido
                $accion_recibir = match($equipo['estado']) {
                    'en_traslado'       => 'escanear_sticker',
                    'declarado',
                    'en_punto_acopio'   => 'recibir_sin_sticker',
                    default             => 'escanear_sticker',
                };
                cambiar_estado($pdo, $equipo_id, $accion_recibir,
                    'trabajador', $_SESSION['trabajador_id']);
                set_flash('exito', 'Equipo recibido. Ahora puedes clasificarlo.');
                redirigir(BASE_URL . '/recepcion/clasificar.php?equipo=' . $equipo_id . '&lote=' . $lote_id);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = 'Error al guardar: ' . $e->getMessage();
        }
        if (empty($errores)) {
            redirigir(BASE_URL . '/recepcion/recibir.php?lote=' . $lote_id);
        }
    }
}

// — Acción: retener equipo manualmente —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'retener') {
    validar_csrf();

    $equipo_id    = (int)($_POST['equipo_id'] ?? 0);
    $motivo       = trim($_POST['motivo'] ?? '');
    $ubicacion    = trim($_POST['ubicacion'] ?? '');
    $lote_id      = (int)($_POST['lote_id'] ?? 0);

    $st = $pdo->prepare("SELECT id, estado FROM equipo WHERE id = ?");
    $st->execute([$equipo_id]);
    $equipo = $st->fetch();

    if (!$equipo) {
        $errores[] = 'Equipo no encontrado.';
    } else {
        try {
            // Si todavía no está recibido, primero recibirlo
            if (in_array($equipo['estado'], ['en_traslado', 'declarado', 'en_punto_acopio'])) {
                cambiar_estado($pdo, $equipo_id, 'escanear_sticker',
                    'trabajador', $_SESSION['trabajador_id']);
            }
            cambiar_estado($pdo, $equipo_id, 'retener',
                'trabajador', $_SESSION['trabajador_id']);

            // Guardar ubicación y crear caso de retención
            if ($ubicacion) {
                $pdo->prepare("UPDATE equipo SET ubicacion_bodega = ? WHERE id = ?")
                    ->execute([$ubicacion, $equipo_id]);
            }
            $pdo->prepare("
                INSERT INTO caso_retencion (equipo_id, motivo, retenido_por)
                VALUES (?, ?, ?)
            ")->execute([$equipo_id, $motivo ?: 'Retención manual', $_SESSION['trabajador_id']]);

            set_flash('aviso', 'Equipo retenido. El supervisor recibirá una alerta.');
        } catch (Throwable $e) {
            $errores[] = 'Error: ' . $e->getMessage();
        }
        if (empty($errores)) {
            redirigir(BASE_URL . '/recepcion/recibir.php?lote=' . $lote_id);
        }
    }
}

// — Acción: cerrar recepción —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cerrar_recepcion') {
    validar_csrf();

    $lote_id = (int)($_POST['lote_id'] ?? 0);

    $st = $pdo->prepare("SELECT id FROM retiro WHERE id = ? AND recepcion_cerrada_en IS NULL");
    $st->execute([$lote_id]);
    $retiro = $st->fetch();

    if ($retiro) {
        // Mover todos los 'en_traslado' de este lote a 'no_recibido'
        $st_eq = $pdo->prepare("SELECT id FROM equipo WHERE retiro_id = ? AND estado = 'en_traslado'");
        $st_eq->execute([$lote_id]);
        $no_rec = $st_eq->fetchAll(PDO::FETCH_COLUMN);

        foreach ($no_rec as $eid) {
            try {
                cambiar_estado($pdo, (int)$eid, 'cerrar_recepcion',
                    'trabajador', $_SESSION['trabajador_id']);
            } catch (Throwable) {}
        }

        $pdo->prepare("
            UPDATE retiro SET recepcion_cerrada_por = ?, recepcion_cerrada_en = NOW()
             WHERE id = ?
        ")->execute([$_SESSION['trabajador_id'], $lote_id]);

        $n = count($no_rec);
        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'cerrar_recepcion', 'retiro', (string)$lote_id, null, "no_recibidos={$n}");
        set_flash('exito', "Recepción cerrada. {$n} equipo(s) marcados como No recibido.");
    }
    redirigir(BASE_URL . '/recepcion/recibir.php');
}

// — Buscar equipo por sticker —
$equipo_encontrado = null;
$reporte_coincide  = null;
$sticker_buscado   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'buscar') {
    validar_csrf();
    $sticker_buscado = strtoupper(trim($_POST['sticker_codigo'] ?? ''));

    if ($sticker_buscado) {
        $st = $pdo->prepare("
            SELECT e.id, e.estado, e.serie_declarada, e.marca_modelo, e.peso_kg,
                   e.quito_cuenta, s.codigo AS sticker_codigo,
                   cat.nombre AS categoria, ent.codigo AS entrega_codigo,
                   u.nombres AS usuario_nombre, u.apellidos AS usuario_apellido,
                   e.retiro_id
              FROM equipo e
              JOIN sticker s ON s.id = e.sticker_id
              JOIN categoria cat ON cat.id = e.categoria_id
              JOIN entrega ent ON ent.id = e.entrega_id
              LEFT JOIN usuario u ON u.id = ent.usuario_id
             WHERE s.codigo = ?
        ");
        $st->execute([$sticker_buscado]);
        $equipo_encontrado = $st->fetch();

        if ($equipo_encontrado && $equipo_encontrado['serie_declarada']) {
            $st_r = $pdo->prepare("
                SELECT id, n_denuncia, fecha FROM reporte
                 WHERE serie_imei = ? AND estado = 'vigente' LIMIT 1
            ");
            $st_r->execute([$equipo_encontrado['serie_declarada']]);
            $reporte_coincide = $st_r->fetch();
        }
    }
}

// — Cargar lote activo —
$lote_id = (int)($_GET['lote'] ?? $_POST['lote_id'] ?? 0);
$lote    = null;
$pendientes_lote = [];

if ($lote_id) {
    $st = $pdo->prepare("
        SELECT r.id, r.codigo, r.confirmado_en, r.recepcion_cerrada_en,
               p.nombre AS punto_nombre
          FROM retiro r
          LEFT JOIN punto_acopio p ON p.id = r.punto_id
         WHERE r.id = ?
    ");
    $st->execute([$lote_id]);
    $lote = $st->fetch();

    if ($lote) {
        $st2 = $pdo->prepare("
            SELECT e.id, e.estado, e.marca_modelo, e.serie_declarada, s.codigo AS sticker
              FROM equipo e
              LEFT JOIN sticker s ON s.id = e.sticker_id
             WHERE e.retiro_id = ? AND e.estado = 'en_traslado'
             ORDER BY e.id
        ");
        $st2->execute([$lote_id]);
        $pendientes_lote = $st2->fetchAll();
    }
}

// Lotes abiertos para elegir
$lotes_abiertos = $pdo->query("
    SELECT r.id, r.codigo, p.nombre AS punto_nombre,
           SUM(e.estado = 'en_traslado') AS sin_escanear,
           COUNT(e.id) AS total
      FROM retiro r
      LEFT JOIN punto_acopio p ON p.id = r.punto_id
      LEFT JOIN equipo e ON e.retiro_id = r.id
     WHERE r.confirmado_en IS NOT NULL AND r.recepcion_cerrada_en IS NULL
     GROUP BY r.id
     ORDER BY r.confirmado_en DESC
")->fetchAll();

$titulo = 'Recepción';
require_once ROOT . '/includes/header.php';

$flash = flash(); if ($flash):
?>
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
  <h1>Recepción</h1>
</div>

<!-- Selector de lote -->
<div class="card" style="margin-bottom:24px">
  <h2 style="margin-bottom:12px">Lotes en tránsito</h2>
  <?php if (empty($lotes_abiertos)): ?>
    <p class="texto-suave texto-sm">No hay lotes confirmados esperando recepción.</p>
  <?php else: ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px">
      <?php foreach ($lotes_abiertos as $l): ?>
        <a href="?lote=<?= $l['id'] ?>"
           class="btn <?= $lote_id === (int)$l['id'] ? 'btn-verde' : 'btn-borde' ?> btn-sm">
          <?= h($l['codigo']) ?> · <?= h($l['punto_nombre']) ?>
          <?php if ($l['sin_escanear'] > 0): ?>
            <span class="badge badge-rojo" style="margin-left:6px"><?= (int)$l['sin_escanear'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($lote && !$lote['recepcion_cerrada_en']): ?>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Panel izquierdo: escanear -->
  <div class="col" style="gap:16px">

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
        <h2>Lote <?= h($lote['codigo']) ?> · <?= h($lote['punto_nombre']) ?></h2>
        <span class="badge badge-azul"><?= count($pendientes_lote) ?> por escanear</span>
      </div>

      <form method="post" action="?lote=<?= $lote_id ?>">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="buscar">
        <input type="hidden" name="lote_id" value="<?= $lote_id ?>">
        <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
          <div class="form-grupo" style="flex:1 1 240px;margin:0">
            <label for="sticker_codigo">Código del sticker</label>
            <input type="text" id="sticker_codigo" name="sticker_codigo"
                   class="campo" autofocus autocomplete="off"
                   placeholder="Escanea o escribe el código"
                   value="<?= h($sticker_buscado) ?>">
          </div>
          <button type="submit" class="btn btn-verde">Buscar</button>
          <a href="<?= BASE_URL ?>/recepcion/sin-sticker.php?lote=<?= $lote_id ?>"
             class="btn btn-borde">Sin sticker</a>
        </div>
      </form>
    </div>

    <!-- Resultado de búsqueda -->
    <?php if ($equipo_encontrado): ?>

      <?php if ($reporte_coincide): ?>
        <div class="alerta alerta-error">
          <span class="alerta-icono">⚠</span>
          <div>
            <strong>Alerta: coincide con reporte de equipo robado</strong><br>
            <span class="texto-sm">Serie <?= h($equipo_encontrado['serie_declarada']) ?> · Reporte N° <?= h($reporte_coincide['n_denuncia']) ?> (<?= h(date('d/m/Y', strtotime($reporte_coincide['fecha']))) ?>)</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if (!in_array($equipo_encontrado['estado'], ['en_traslado', 'declarado', 'en_punto_acopio'])): ?>
        <div class="alerta alerta-aviso">
          <span class="alerta-icono">⚠</span>
          <span>Este equipo ya fue procesado (estado: <?= h(texto_estado_usuario($equipo_encontrado['estado'])) ?>).</span>
        </div>
      <?php else: ?>

        <div class="card" style="border:2px solid var(--verde)">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px">
            <div>
              <h3><?= h($equipo_encontrado['marca_modelo'] ?: $equipo_encontrado['categoria']) ?></h3>
              <p class="texto-sm texto-suave">
                <?= h($equipo_encontrado['sticker_codigo']) ?> ·
                Entrega <?= h($equipo_encontrado['entrega_codigo']) ?> ·
                <?= $equipo_encontrado['usuario_nombre']
                    ? h($equipo_encontrado['usuario_nombre'] . ' ' . $equipo_encontrado['usuario_apellido'])
                    : 'Anónimo' ?>
              </p>
              <?php if ($equipo_encontrado['serie_declarada']): ?>
                <p class="texto-sm" style="margin-top:4px">Serie declarada: <code><?= h($equipo_encontrado['serie_declarada']) ?></code></p>
              <?php endif; ?>
            </div>
            <span class="badge badge-azul"><?= h(texto_estado_usuario($equipo_encontrado['estado'])) ?></span>
          </div>

          <!-- Formulario confirmar recibido -->
          <form method="post" action="?lote=<?= $lote_id ?>">
            <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
            <input type="hidden" name="accion" value="recibir">
            <input type="hidden" name="equipo_id" value="<?= $equipo_encontrado['id'] ?>">
            <input type="hidden" name="lote_id" value="<?= $lote_id ?>">

            <div class="grid-2">
              <div class="form-grupo">
                <label for="serie_leida">Serie o IMEI leída</label>
                <input type="text" id="serie_leida" name="serie_leida" class="campo"
                       value="<?= h($equipo_encontrado['serie_declarada'] ?? '') ?>"
                       placeholder="Escribe la serie del equipo">
              </div>
              <div class="form-grupo">
                <label for="peso_kg">Peso (kg)</label>
                <input type="text" id="peso_kg" name="peso_kg" class="campo"
                       value="<?= h((string)($equipo_encontrado['peso_kg'] ?? '')) ?>"
                       placeholder="Ej. 2,1">
              </div>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap">
              <button type="submit" class="btn btn-verde">
                <?= $reporte_coincide ? 'Guardar y retener automáticamente' : 'Guardar: Recibido' ?>
              </button>
            </div>
            <p class="texto-sm texto-suave" style="margin-top:4px">
              Si la serie leída es distinta de la declarada, se guardan ambas y el técnico lo verá en la ficha.
            </p>
          </form>

          <!-- Formulario retener manualmente (colapsable) -->
          <details style="margin-top:8px">
            <summary style="cursor:pointer;font-size:var(--tam-sm);color:var(--texto-suave)">
              Retener manualmente
            </summary>
            <form method="post" action="?lote=<?= $lote_id ?>" style="margin-top:12px">
              <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
              <input type="hidden" name="accion" value="retener">
              <input type="hidden" name="equipo_id" value="<?= $equipo_encontrado['id'] ?>">
              <input type="hidden" name="lote_id" value="<?= $lote_id ?>">
              <div class="grid-2">
                <div class="form-grupo">
                  <label for="motivo">Motivo</label>
                  <input type="text" id="motivo" name="motivo" class="campo"
                         placeholder="Describe el motivo">
                </div>
                <div class="form-grupo">
                  <label for="ubicacion">Ubicación en bodega</label>
                  <input type="text" id="ubicacion" name="ubicacion" class="campo"
                         placeholder="Ej. Estante R-02">
                </div>
              </div>
              <button type="submit" class="btn btn-rojo btn-sm"
                      onclick="return confirm('¿Retener este equipo? Quedará bloqueado para clasificación.')">
                Retener equipo
              </button>
            </form>
          </details>
        </div>

      <?php endif; ?>

    <?php elseif ($sticker_buscado): ?>
      <div class="alerta alerta-aviso">
        <span class="alerta-icono">?</span>
        <span>No se encontró ningún equipo con el sticker <code><?= h($sticker_buscado) ?></code>.
              <a href="<?= BASE_URL ?>/recepcion/sin-sticker.php?lote=<?= $lote_id ?>">¿Llegó sin sticker?</a>
        </span>
      </div>
    <?php endif; ?>

  </div>

  <!-- Panel derecho: pendientes del lote + cerrar recepción -->
  <div class="card">
    <h3 style="margin-bottom:12px">Por escanear (<?= count($pendientes_lote) ?>)</h3>
    <?php if (empty($pendientes_lote)): ?>
      <div class="alerta alerta-exito">
        <span class="alerta-icono">✓</span>
        <span>Todos los equipos del lote han sido procesados.</span>
      </div>
    <?php else: ?>
      <div class="tabla-wrap" style="max-height:300px;overflow-y:auto">
        <table>
          <thead><tr><th>Sticker</th><th>Equipo</th></tr></thead>
          <tbody>
            <?php foreach ($pendientes_lote as $ep): ?>
              <tr>
                <td><code class="texto-sm"><?= h($ep['sticker'] ?? '—') ?></code></td>
                <td class="texto-sm"><?= h($ep['marca_modelo'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div style="margin-top:16px;border-top:1px solid var(--borde);padding-top:16px">
      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="cerrar_recepcion">
        <input type="hidden" name="lote_id" value="<?= $lote_id ?>">
        <button type="submit" class="btn btn-rojo btn-sm"
                onclick="return confirm('¿Cerrar la recepción? Los <?= count($pendientes_lote) ?> equipos no escaneados quedarán como No recibido.')">
          Cerrar recepción
        </button>
        <p class="texto-sm texto-suave" style="margin-top:6px">
          Los equipos no escaneados quedarán como No recibido y se avisará a sus dueños.
        </p>
      </form>
    </div>
  </div>

</div>

<?php elseif ($lote && $lote['recepcion_cerrada_en']): ?>
  <div class="alerta alerta-aviso">
    <span class="alerta-icono">ℹ</span>
    <span>Este lote ya tiene la recepción cerrada (<?= h(date('d/m/Y H:i', strtotime($lote['recepcion_cerrada_en']))) ?>).</span>
  </div>
<?php elseif (!$lote && empty($lotes_abiertos)): ?>
  <div class="card texto-centro" style="padding:40px">
    <p class="texto-suave">No hay lotes activos. El administrador debe programar y confirmar un retiro primero.</p>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
