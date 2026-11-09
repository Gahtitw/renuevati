<?php
/**
 * Panel de reportes / KPIs — A01 (RF-66)
 * Resumen de operaciones: equipos por estado, certificados, destinos.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

// KPIs rápidos
$total_equipos   = (int)$pdo->query("SELECT COUNT(*) FROM equipo")->fetchColumn();
$total_certs     = (int)$pdo->query("SELECT COUNT(*) FROM certificado")->fetchColumn();
$total_finalizados = (int)$pdo->query("SELECT COUNT(*) FROM equipo WHERE estado = 'finalizado'")->fetchColumn();
$retenidos_activos = (int)$pdo->query("
    SELECT COUNT(*) FROM equipo WHERE estado = 'retenido'
")->fetchColumn();

// Equipos por estado
$por_estado = $pdo->query("
    SELECT estado, COUNT(*) AS n FROM equipo GROUP BY estado ORDER BY n DESC
")->fetchAll(PDO::FETCH_KEY_PAIR);

// Destinos
$destinos = $pdo->query("
    SELECT d.tipo, COUNT(*) AS n
      FROM destino d
      JOIN equipo e ON e.id = d.equipo_id
     WHERE e.estado IN ('con_destino','finalizado')
     GROUP BY d.tipo
")->fetchAll();

// Salidas
$salidas = $pdo->query("
    SELECT d.salida, COUNT(*) AS n
      FROM destino d
     WHERE d.salida IS NOT NULL
     GROUP BY d.salida
")->fetchAll();

// Últimos 6 meses: equipos recibidos por mes
$recibidos_mes = $pdo->query("
    SELECT DATE_FORMAT(h.creado_en, '%Y-%m') AS mes, COUNT(*) AS n
      FROM historial_estado h
     WHERE h.estado_nuevo = 'recibido'
       AND h.creado_en >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
     GROUP BY mes
     ORDER BY mes
")->fetchAll();

// Pendientes en cada etapa técnica
$etapas = [
    'por_diagnosticar'    => 'Por diagnosticar',
    'por_borrar'          => 'Por borrar',
    'por_definir_destino' => 'Por definir destino',
    'esperando_aprobacion'=> 'Esperando aprobación',
    'con_destino'         => 'Con destino',
    'retenido'            => 'Retenidos',
];

$titulo = 'Reportes';
require_once ROOT . '/includes/header.php';
?>

<div class="page-header"><h1>Reportes y estadísticas</h1></div>

<!-- KPIs -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:28px">
  <?php
  $kpis = [
      ['Total equipos',    $total_equipos,     'badge-verde'],
      ['Certificados',     $total_certs,       'badge-verde'],
      ['Finalizados',      $total_finalizados, 'badge-verde'],
      ['Retenidos ahora',  $retenidos_activos, $retenidos_activos > 0 ? 'badge-rojo' : ''],
  ];
  foreach ($kpis as [$label, $valor, $badge]): ?>
    <div class="card texto-centro">
      <div style="font-size:2rem;font-weight:700;color:var(--verde)"><?= $valor ?></div>
      <div class="texto-sm texto-suave" style="margin-top:4px"><?= $label ?></div>
    </div>
  <?php endforeach; ?>
</div>

<div class="grid-2" style="gap:24px">

  <!-- Equipos por estado -->
  <div class="card">
    <h2 style="margin-bottom:16px">Equipos por estado</h2>
    <?php if (empty($por_estado)): ?>
      <p class="texto-suave texto-sm">Sin datos.</p>
    <?php else: ?>
      <?php $max_n = max(array_values($por_estado)); ?>
      <?php foreach ($etapas as $estado => $label): ?>
        <?php $n = $por_estado[$estado] ?? 0; if (!$n) continue; ?>
        <div style="margin-bottom:10px">
          <div style="display:flex;justify-content:space-between;margin-bottom:4px">
            <span class="texto-sm"><?= $label ?></span>
            <span class="texto-sm texto-suave"><?= $n ?></span>
          </div>
          <div style="background:var(--borde);border-radius:4px;height:8px;overflow:hidden">
            <div style="background:var(--verde);height:100%;width:<?= $max_n > 0 ? round($n / $max_n * 100) : 0 ?>%;border-radius:4px"></div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php
      $otros = array_diff_key($por_estado, $etapas);
      foreach ($otros as $estado => $n): ?>
        <div style="display:flex;justify-content:space-between" class="texto-sm texto-suave">
          <span><?= h(str_replace('_', ' ', ucfirst($estado))) ?></span>
          <span><?= $n ?></span>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Destinos y salidas -->
  <div class="col" style="gap:16px">
    <div class="card">
      <h2 style="margin-bottom:12px">Destinos confirmados</h2>
      <?php if (empty($destinos)): ?>
        <p class="texto-suave texto-sm">Sin datos.</p>
      <?php else: ?>
        <div class="col" style="gap:8px">
          <?php foreach ($destinos as $d): ?>
            <div style="display:flex;justify-content:space-between" class="texto-sm">
              <span><?= h(str_replace('_', ' ', ucfirst($d['tipo']))) ?></span>
              <strong><?= $d['n'] ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <h2 style="margin-bottom:12px">Salidas realizadas</h2>
      <?php if (empty($salidas)): ?>
        <p class="texto-suave texto-sm">Sin datos.</p>
      <?php else: ?>
        <div class="col" style="gap:8px">
          <?php foreach ($salidas as $s): ?>
            <div style="display:flex;justify-content:space-between" class="texto-sm">
              <span><?= h(ucfirst($s['salida'])) ?></span>
              <strong><?= $s['n'] ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Equipos recibidos por mes -->
<?php if (!empty($recibidos_mes)): ?>
  <div class="card" style="margin-top:24px">
    <h2 style="margin-bottom:16px">Equipos recibidos por mes (últimos 6 meses)</h2>
    <?php $max_mes = max(array_column($recibidos_mes, 'n') ?: [1]); ?>
    <div style="display:flex;gap:12px;align-items:flex-end;height:120px;padding-bottom:8px">
      <?php foreach ($recibidos_mes as $m): ?>
        <?php $h_pct = $max_mes > 0 ? round($m['n'] / $max_mes * 100) : 0; ?>
        <div style="flex:1;text-align:center">
          <div style="display:flex;align-items:flex-end;justify-content:center;height:80px">
            <div style="background:var(--verde);width:70%;border-radius:4px 4px 0 0;height:<?= $h_pct ?>%">
            </div>
          </div>
          <div class="texto-sm texto-suave" style="margin-top:4px"><?= h($m['mes']) ?></div>
          <div class="texto-sm"><?= $m['n'] ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
