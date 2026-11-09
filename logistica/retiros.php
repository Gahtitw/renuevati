<?php
/**
 * Gestión de retiros — RF-36, RF-38, RF-39, RF-40
 * Programar y confirmar retiros de puntos de acopio.
 * Solo administradores.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// — Programar nuevo retiro —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'programar') {
    validar_csrf();

    $punto_id       = (int)($_POST['punto_id'] ?? 0);
    $fecha_prog     = trim($_POST['fecha_programada'] ?? '');

    if (!$punto_id) {
        $errores[] = 'Selecciona un punto de acopio.';
    }
    if (!$fecha_prog || !strtotime($fecha_prog)) {
        $errores[] = 'La fecha es obligatoria.';
    }

    if (empty($errores)) {
        $cod = codigo_unico_lote($pdo);
        $pdo->prepare("
            INSERT INTO retiro (codigo, tipo, punto_id, fecha_programada, programado_por)
            VALUES (?, 'punto', ?, ?, ?)
        ")->execute([$cod, $punto_id, $fecha_prog, $_SESSION['trabajador_id']]);

        $retiro_id = (int)$pdo->lastInsertId();
        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'programar_retiro', 'retiro', (string)$retiro_id);
        set_flash('exito', "Retiro {$cod} programado.");
        redirigir(BASE_URL . '/logistica/retiros.php');
    }
}

// — Confirmar retiro (equipos pasan a En traslado) —
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'confirmar') {
    validar_csrf();

    $retiro_id = (int)($_POST['retiro_id'] ?? 0);

    $st = $pdo->prepare("
        SELECT r.*, p.nombre AS punto_nombre
          FROM retiro r
          JOIN punto_acopio p ON p.id = r.punto_id
         WHERE r.id = ? AND r.tipo = 'punto' AND r.confirmado_en IS NULL
    ");
    $st->execute([$retiro_id]);
    $retiro = $st->fetch();

    if (!$retiro) {
        $errores[] = 'Retiro no encontrado o ya confirmado.';
    } else {
        // Buscar equipos en ese punto que pueden retirarse
        $equipos_st = $pdo->prepare("
            SELECT id FROM equipo
             WHERE punto_id = ? AND estado IN ('en_punto_acopio', 'declarado')
        ");
        $equipos_st->execute([$retiro['punto_id']]);
        $equipos_ids = $equipos_st->fetchAll(PDO::FETCH_COLUMN);

        $confirmados = 0;
        foreach ($equipos_ids as $eid) {
            try {
                cambiar_estado($pdo, (int)$eid, 'confirmar_retiro',
                    'trabajador', $_SESSION['trabajador_id']);
                // Asociar al retiro
                $pdo->prepare("UPDATE equipo SET retiro_id = ? WHERE id = ?")
                    ->execute([$retiro_id, $eid]);
                $confirmados++;
            } catch (Throwable $e) {
                // Algunos pueden estar en estado no permitido; los saltamos
            }
        }

        // Marcar retiro como confirmado
        $pdo->prepare("UPDATE retiro SET confirmado_por = ?, confirmado_en = NOW() WHERE id = ?")
            ->execute([$_SESSION['trabajador_id'], $retiro_id]);

        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'confirmar_retiro', 'retiro', (string)$retiro_id,
            null, "equipos_en_traslado={$confirmados}");
        set_flash('exito', "Retiro confirmado. {$confirmados} equipo(s) en traslado.");
        redirigir(BASE_URL . '/logistica/retiros.php');
    }
}

// Datos para la vista
$puntos = $pdo->query("
    SELECT id, nombre, comuna, nivel_pct, ultimo_retiro_en, requiere_retiro
      FROM punto_acopio WHERE activo = 1 ORDER BY nombre
")->fetchAll();

$retiros_prog = $pdo->query("
    SELECT r.id, r.codigo, r.tipo, r.fecha_programada, r.confirmado_en,
           p.nombre AS punto_nombre, p.comuna AS punto_comuna,
           t.nombre AS programado_por,
           (SELECT COUNT(*) FROM equipo e WHERE e.retiro_id = r.id) AS total_equipos
      FROM retiro r
      LEFT JOIN punto_acopio p ON p.id = r.punto_id
      LEFT JOIN trabajador t ON t.id = r.programado_por
     ORDER BY r.fecha_programada DESC
     LIMIT 30
")->fetchAll();

$retiros_abiertos = $pdo->query("
    SELECT r.id, r.codigo, p.nombre AS punto_nombre,
           COUNT(e.id) AS total
      FROM retiro r
      LEFT JOIN punto_acopio p ON p.id = r.punto_id
      LEFT JOIN equipo e ON e.retiro_id = r.id AND e.estado = 'en_traslado'
     WHERE r.confirmado_en IS NOT NULL AND r.recepcion_cerrada_en IS NULL
     GROUP BY r.id
")->fetchAll();

$titulo = 'Retiros';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '✕' ?></span>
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
  <h1>Retiros</h1>
</div>

<!-- Puntos de acopio -->
<div class="card" style="margin-bottom:24px">
  <h2 style="margin-bottom:16px">Puntos de acopio</h2>
  <?php if (empty($puntos)): ?>
    <p class="texto-suave">No hay puntos activos.</p>
  <?php else: ?>
    <div class="tabla-wrap">
      <table>
        <thead>
          <tr>
            <th>Punto</th><th>Comuna</th><th>Nivel</th><th>Último retiro</th><th>Estado</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($puntos as $p): ?>
            <tr>
              <td><?= h($p['nombre']) ?></td>
              <td><?= h($p['comuna']) ?></td>
              <td><?= $p['nivel_pct'] ?>%</td>
              <td><?= $p['ultimo_retiro_en']
                  ? h(date('d/m/Y', strtotime($p['ultimo_retiro_en']))) : '—' ?></td>
              <td>
                <?php if ($p['requiere_retiro']): ?>
                  <span class="badge badge-rojo">Requiere retiro</span>
                <?php else: ?>
                  <span class="badge badge-verde">Al día</span>
                <?php endif; ?>
              </td>
              <td>
                <button class="btn btn-verde btn-sm"
                        onclick="abrirFormRetiro(<?= $p['id'] ?>, '<?= h(addslashes($p['nombre'])) ?>')">
                  Programar retiro
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Formulario programar (oculto por defecto) -->
<div id="form-programar" class="card" style="display:none;margin-bottom:24px;border:2px solid var(--verde)">
  <h2 style="margin-bottom:16px">Programar retiro para <span id="form-punto-nombre"></span></h2>
  <form method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
    <input type="hidden" name="accion" value="programar">
    <input type="hidden" name="punto_id" id="form-punto-id" value="">

    <div class="form-grupo" style="max-width:280px">
      <label for="fecha_programada">Fecha del retiro</label>
      <input type="date" name="fecha_programada" id="fecha_programada" class="campo"
             min="<?= date('Y-m-d') ?>" required>
    </div>

    <div style="display:flex;gap:12px;margin-top:4px">
      <button type="submit" class="btn btn-verde">Programar</button>
      <button type="button" class="btn btn-borde" onclick="document.getElementById('form-programar').style.display='none'">
        Cancelar
      </button>
    </div>
  </form>
</div>

<!-- Lista de retiros -->
<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Programados (pendientes de confirmar) -->
  <div class="card">
    <h2 style="margin-bottom:16px">Por confirmar</h2>
    <?php $pend = array_filter($retiros_prog, fn($r) => !$r['confirmado_en']); ?>
    <?php if (empty($pend)): ?>
      <p class="texto-suave texto-sm">No hay retiros programados.</p>
    <?php else: ?>
      <div class="col" style="gap:12px">
        <?php foreach ($pend as $r): ?>
          <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px;background:var(--fondo);border-radius:var(--radio)">
            <div style="flex:1">
              <div style="font-weight:600"><?= h($r['punto_nombre']) ?>, <?= h($r['punto_comuna']) ?></div>
              <div class="texto-sm texto-suave">
                <?= h($r['codigo']) ?> · <?= h(date('d/m/Y', strtotime($r['fecha_programada']))) ?>
                · Por <?= h($r['programado_por']) ?>
              </div>
            </div>
            <form method="post" action="" style="display:inline">
              <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
              <input type="hidden" name="accion" value="confirmar">
              <input type="hidden" name="retiro_id" value="<?= $r['id'] ?>">
              <button type="submit" class="btn btn-verde btn-sm"
                      onclick="return confirm('¿Confirmar el retiro? Los equipos en el punto pasarán a En traslado.')">
                Confirmar retiro
              </button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Abiertos (en camino, esperando recepción) -->
  <div class="card">
    <h2 style="margin-bottom:16px">En traslado (recepción abierta)</h2>
    <?php if (empty($retiros_abiertos)): ?>
      <p class="texto-suave texto-sm">No hay retiros en tránsito.</p>
    <?php else: ?>
      <div class="col" style="gap:12px">
        <?php foreach ($retiros_abiertos as $r): ?>
          <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px;background:var(--fondo);border-radius:var(--radio)">
            <div style="flex:1">
              <div style="font-weight:600"><?= h($r['punto_nombre']) ?></div>
              <div class="texto-sm texto-suave"><?= h($r['codigo']) ?> · <?= $r['total'] ?> equipo(s) en traslado</div>
            </div>
            <a href="<?= BASE_URL ?>/recepcion/recibir.php?lote=<?= $r['id'] ?>"
               class="btn btn-borde btn-sm">Abrir recepción</a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<!-- Historial completo -->
<div class="card" style="margin-top:24px">
  <h2 style="margin-bottom:16px">Historial de retiros</h2>
  <div class="tabla-wrap">
    <table>
      <thead>
        <tr>
          <th>Código</th><th>Punto</th><th>Fecha</th><th>Confirmado</th><th>Recepción</th><th>Equipos</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($retiros_prog as $r): ?>
          <tr>
            <td><code><?= h($r['codigo']) ?></code></td>
            <td><?= h($r['punto_nombre'] . ', ' . $r['punto_comuna']) ?></td>
            <td><?= h(date('d/m/Y', strtotime($r['fecha_programada']))) ?></td>
            <td><?= $r['confirmado_en']
                ? h(date('d/m/Y H:i', strtotime($r['confirmado_en'])))
                : '<span class="badge badge-naranja">Pendiente</span>' ?></td>
            <td>
              <?php
                $rce_st = $pdo->prepare("SELECT recepcion_cerrada_en FROM retiro WHERE id=?");
                $rce_st->execute([$r['id']]);
                $rce = $rce_st->fetchColumn();
              ?>
              <?= $rce
                  ? h(date('d/m/Y H:i', strtotime($rce)))
                  : ($r['confirmado_en'] ? '<span class="badge badge-azul">Abierta</span>' : '—') ?>
            </td>
            <td><?= (int)$r['total_equipos'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function abrirFormRetiro(id, nombre) {
  document.getElementById('form-punto-id').value = id;
  document.getElementById('form-punto-nombre').textContent = nombre;
  document.getElementById('form-programar').style.display = '';
  document.getElementById('fecha_programada').focus();
}
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
