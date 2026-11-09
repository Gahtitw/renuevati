<?php
/**
 * Cola de trabajo del técnico — TE01
 * Lista todos los equipos que el técnico puede procesar, con filtro por etapa.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_TECNICO]);

$filtro = $_GET['filtro'] ?? 'todos';

// Mapeo de filtros a estados
$estados_por_filtro = [
    'diagnosticar'  => ['por_diagnosticar'],
    'borrar'        => ['por_borrar'],
    'destino'       => ['por_definir_destino'],
    'aprobacion'    => ['esperando_aprobacion'],
    'salida'        => ['con_destino'],
    'todos'         => ['por_diagnosticar', 'por_borrar', 'por_definir_destino',
                        'esperando_aprobacion', 'con_destino'],
];

$estados = $estados_por_filtro[$filtro] ?? $estados_por_filtro['todos'];
$placeholders = implode(',', array_fill(0, count($estados), '?'));

$equipos = $pdo->prepare("
    SELECT e.id, e.estado, e.marca_modelo, e.cuenta_bloqueada,
           cat.nombre AS categoria,
           s.codigo AS sticker,
           ent.codigo AS entrega,
           h.creado_en AS en_estado_desde,
           t_tec.nombre AS tecnico_asignado
      FROM equipo e
      JOIN categoria cat ON cat.id = e.categoria_id
      JOIN entrega ent ON ent.id = e.entrega_id
      JOIN sticker s ON s.id = e.sticker_id
      LEFT JOIN historial_estado h
             ON h.equipo_id = e.id
            AND h.estado_nuevo = e.estado
            AND h.id = (SELECT MAX(id) FROM historial_estado h2
                         WHERE h2.equipo_id = e.id AND h2.estado_nuevo = e.estado)
      LEFT JOIN trabajador t_tec ON t_tec.id = e.tecnico_id
     WHERE e.estado IN ($placeholders)
     ORDER BY h.creado_en ASC
");
$equipos->execute($estados);
$lista = $equipos->fetchAll();

// Contadores por etapa para los tabs
$contadores = $pdo->query("
    SELECT estado, COUNT(*) AS n
      FROM equipo
     WHERE estado IN ('por_diagnosticar','por_borrar','por_definir_destino',
                      'esperando_aprobacion','con_destino')
     GROUP BY estado
")->fetchAll(PDO::FETCH_KEY_PAIR);

$total = array_sum($contadores);

// Texto del siguiente paso según estado
$pasos = [
    'por_diagnosticar'    => 'Diagnosticar',
    'por_borrar'          => 'Borrar',
    'por_definir_destino' => 'Definir destino',
    'esperando_aprobacion'=> 'Esperando aprobación',
    'con_destino'         => 'Marcar salida',
];

$titulo = 'Cola de trabajo';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<div class="page-header">
  <h1>Cola de trabajo</h1>
  <p class="texto-suave texto-sm">Cola compartida por todos los técnicos.</p>
</div>

<!-- Filtros / tabs -->
<div class="pill-grupo" role="tablist" style="flex-wrap:wrap;margin-bottom:16px">
  <?php
  $tabs = [
    ['filtro' => 'todos',         'label' => 'Todos',              'n' => $total],
    ['filtro' => 'diagnosticar',  'label' => 'Diagnosticar',       'n' => $contadores['por_diagnosticar'] ?? 0],
    ['filtro' => 'borrar',        'label' => 'Borrar',             'n' => $contadores['por_borrar'] ?? 0],
    ['filtro' => 'destino',       'label' => 'Definir destino',    'n' => $contadores['por_definir_destino'] ?? 0],
    ['filtro' => 'aprobacion',    'label' => 'Esperando aprobación','n' => $contadores['esperando_aprobacion'] ?? 0],
    ['filtro' => 'salida',        'label' => 'Marcar salida',      'n' => $contadores['con_destino'] ?? 0],
  ];
  foreach ($tabs as $tab):
    $activo = $filtro === $tab['filtro'];
  ?>
    <a href="?filtro=<?= $tab['filtro'] ?>"
       class="pill <?= $activo ? 'pill-activo' : '' ?>"
       style="text-decoration:none">
      <?= h($tab['label']) ?>
      <?php if ($tab['n'] > 0): ?>
        <span class="badge <?= $activo ? '' : 'badge-verde' ?>" style="margin-left:4px"><?= $tab['n'] ?></span>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>

<?php if (empty($lista)): ?>
  <div class="card texto-centro" style="padding:48px">
    <p style="font-size:2rem;margin-bottom:12px">✓</p>
    <p class="texto-suave">No hay equipos en esta etapa en este momento.</p>
  </div>
<?php else: ?>
  <div class="tabla-wrap">
    <table>
      <thead>
        <tr>
          <th>Sticker</th>
          <th>Equipo</th>
          <th>Categoría</th>
          <th>Siguiente paso</th>
          <th>En cola desde</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($lista as $eq): ?>
          <tr>
            <td><code class="texto-sm"><?= h($eq['sticker']) ?></code></td>
            <td>
              <?= h($eq['marca_modelo'] ?: '—') ?>
              <?php if ($eq['cuenta_bloqueada']): ?>
                <span class="badge badge-rojo" style="margin-left:4px">Cuenta bloqueada</span>
              <?php endif; ?>
            </td>
            <td class="texto-sm"><?= h($eq['categoria']) ?></td>
            <td>
              <span class="badge <?= $eq['estado'] === 'esperando_aprobacion' ? 'badge-naranja' : 'badge-verde' ?>">
                <?= h($pasos[$eq['estado']] ?? $eq['estado']) ?>
              </span>
            </td>
            <td class="texto-sm texto-suave">
              <?= $eq['en_estado_desde']
                ? h(date('d/m H:i', strtotime($eq['en_estado_desde'])))
                : '—' ?>
            </td>
            <td>
              <a href="<?= BASE_URL ?>/tecnico/ficha.php?equipo=<?= $eq['id'] ?>"
                 class="btn btn-verde btn-sm">
                <?= $eq['estado'] === 'esperando_aprobacion' ? 'Ver' : 'Abrir' ?>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
