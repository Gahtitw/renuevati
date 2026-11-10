<?php
/**
 * Panel del usuario: lista de entregas — U03
 * RF-23, RF-24, RF-25
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

$entregas = $pdo->prepare("
    SELECT en.id AS entrega_id, en.codigo AS entrega,
           COUNT(e.id) AS total,
           SUM(CASE WHEN e.estado = 'finalizado' THEN 1 ELSE 0 END) AS finalizados,
           MAX(e.creado_en) AS ultima_fecha
      FROM entrega en
      JOIN equipo e ON e.entrega_id = en.id
     WHERE en.usuario_id = ?
     GROUP BY en.id
     ORDER BY en.creado_en DESC
");
$entregas->execute([$_SESSION['user_id']]);
$agrupados = $entregas->fetchAll();

// También equipos sin agrupar para la tabla
$equipos = $pdo->prepare("
    SELECT e.id, e.estado, e.marca_modelo, e.creado_en, e.cuenta_bloqueada,
           cat.nombre AS categoria,
           s.codigo   AS sticker_codigo,
           en.codigo  AS entrega_codigo,
           en.id      AS entrega_id,
           cert.codigo AS cert_codigo
      FROM equipo e
      JOIN entrega  en  ON en.id  = e.entrega_id
      JOIN categoria cat ON cat.id = e.categoria_id
      LEFT JOIN sticker s ON s.id  = e.sticker_id
      LEFT JOIN certificado cert ON cert.equipo_id = e.id
     WHERE en.usuario_id = ?
     ORDER BY e.creado_en DESC
");
$equipos->execute([$_SESSION['user_id']]);
$lista = $equipos->fetchAll();

// Mapeo de estado → badge
function badge_estado(string $estado): string {
    return match(true) {
        in_array($estado, ['finalizado', 'con_destino']) => 'badge-verde',
        in_array($estado, ['retenido', 'entregado_policia']) => 'badge-naranja',
        $estado === 'no_recibido' => 'badge-rojo',
        default => 'badge-azul',
    };
}

$titulo = 'Mis equipos';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<div class="page-header">
  <div>
    <h1>Mis equipos</h1>
    <p class="texto-suave texto-sm">Seguimiento de tus entregas y certificados.</p>
  </div>
  <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde">+ Declarar equipo</a>
</div>

<?php if (empty($lista)): ?>
  <div class="card texto-centro" style="padding:48px">
    <div style="font-size:3rem;margin-bottom:16px">📦</div>
    <h2 style="margin-bottom:8px">Aún no tienes equipos</h2>
    <p class="texto-suave" style="max-width:360px;margin:0 auto 20px">
      Declara un equipo para comenzar el proceso de donación o reciclaje seguro.
    </p>
    <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde">Declarar primer equipo</a>
  </div>
<?php else: ?>
  <div class="col" style="gap:12px">
    <?php foreach ($lista as $eq): ?>
      <?php
        $badgeClass = badge_estado($eq['estado']);
        $texto_est  = texto_estado_usuario($eq['estado']);
        $tiene_cert = !empty($eq['cert_codigo']);
        $sin_sticker = empty($eq['sticker_codigo']) && $eq['estado'] === 'declarado';
      ?>
      <div class="card" style="padding:16px 20px">
        <div style="display:flex;align-items:flex-start;gap:16px;flex-wrap:wrap">

          <!-- Ícono de categoría -->
          <div style="width:44px;height:44px;border-radius:var(--radio);background:var(--verde-claro);
                      display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex-shrink:0">
            <?php echo match(strtolower($eq['categoria'])) {
              'computador'      => '💻',
              'celular o tablet'=> '📱',
              'pantalla'        => '🖥️',
              'audio'           => '🎧',
              default           => '🔌',
            }; ?>
          </div>

          <!-- Datos principales -->
          <div style="flex:1;min-width:0">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px">
              <span style="font-weight:600"><?= h($eq['marca_modelo'] ?: $eq['categoria']) ?></span>
              <span class="badge <?= $badgeClass ?>"><?= h($texto_est) ?></span>
              <?php if ($tiene_cert): ?>
                <span class="badge badge-verde">✓ Certificado</span>
              <?php endif; ?>
              <?php if ($sin_sticker): ?>
                <span class="badge badge-naranja">⚠ Sin sticker</span>
              <?php endif; ?>
            </div>
            <div class="texto-sm texto-suave">
              <?= h($eq['categoria']) ?>
              · Entrega <code><?= h($eq['entrega_codigo']) ?></code>
              <?php if ($eq['sticker_codigo']): ?>
                · Sticker <code><?= h($eq['sticker_codigo']) ?></code>
              <?php endif; ?>
              · <?= h(date('d/m/Y', strtotime($eq['creado_en']))) ?>
            </div>
          </div>

          <!-- Acciones -->
          <div style="display:flex;gap:8px;align-items:center;flex-shrink:0">
            <?php if ($sin_sticker): ?>
              <a href="<?= BASE_URL ?>/equipos/vincular-sticker.php?entrega=<?= $eq['entrega_id'] ?>&equipo=<?= $eq['id'] ?>"
                 class="btn btn-verde btn-sm">Vincular sticker</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/equipos/detalle.php?id=<?= $eq['id'] ?>"
               class="btn btn-borde btn-sm">Ver detalle</a>
          </div>

        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
