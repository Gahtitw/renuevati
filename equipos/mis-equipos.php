<?php
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

$equipos = $pdo->prepare("
    SELECT e.id, e.estado, e.marca_modelo, e.creado_en,
           cat.nombre AS categoria,
           s.codigo   AS sticker_codigo,
           en.codigo  AS entrega_codigo
      FROM equipo e
      JOIN entrega  en  ON en.id  = e.entrega_id
      JOIN categoria cat ON cat.id = e.categoria_id
      LEFT JOIN sticker s ON s.id  = e.sticker_id
     WHERE en.usuario_id = ?
     ORDER BY e.creado_en DESC
");
$equipos->execute([$_SESSION['user_id']]);
$lista = $equipos->fetchAll();

$titulo = 'Mis equipos';
require_once ROOT . '/includes/header.php';
?>

<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:24px">
  <h1 style="margin:0">Mis equipos</h1>
  <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-verde">+ Declarar equipo</a>
</div>

<?php if (empty($lista)): ?>
  <div class="alerta alerta-info">
    Aún no tienes equipos registrados. <a href="<?= BASE_URL ?>/equipos/declarar.php">Declara tu primer equipo</a>.
  </div>
<?php else: ?>
  <div class="card">
    <div class="tabla-wrap">
      <table>
        <thead>
          <tr>
            <th>Código</th>
            <th>Categoría</th>
            <th>Marca / Modelo</th>
            <th>Estado</th>
            <th>Sticker</th>
            <th>Fecha</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($lista as $eq): ?>
            <tr>
              <td><?= h($eq['entrega_codigo']) ?></td>
              <td><?= h($eq['categoria']) ?></td>
              <td><?= h($eq['marca_modelo'] ?? '–') ?></td>
              <td>
                <span class="badge badge-azul">
                  <?= h(texto_estado_usuario($eq['estado'])) ?>
                </span>
              </td>
              <td><?= $eq['sticker_codigo'] ? h($eq['sticker_codigo']) : '<span style="color:var(--color-texto-suave)">Sin sticker</span>' ?></td>
              <td><?= h(date('d/m/Y', strtotime($eq['creado_en']))) ?></td>
              <td>
                <a href="<?= BASE_URL ?>/equipos/detalle.php?id=<?= $eq['id'] ?>" class="btn btn-borde btn-sm">Ver</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
