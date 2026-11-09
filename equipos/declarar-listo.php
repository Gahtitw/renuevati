<?php
/**
 * Confirmación final de la entrega — pantalla U02c
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

$entrega_id = (int)($_GET['entrega'] ?? 0);
if (!$entrega_id) {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

$st = $pdo->prepare("
    SELECT e.id, e.codigo,
           COUNT(eq.id) AS total,
           SUM(CASE WHEN eq.sticker_id IS NOT NULL THEN 1 ELSE 0 END) AS con_sticker,
           p.nombre AS punto_nombre, p.direccion AS punto_dir, p.comuna AS punto_comuna
      FROM entrega e
      JOIN equipo eq ON eq.entrega_id = e.id
      LEFT JOIN punto_acopio p ON p.id = eq.punto_id
     WHERE e.id = ? AND e.usuario_id = ?
     GROUP BY e.id, p.nombre, p.direccion, p.comuna
");
$st->execute([$entrega_id, $_SESSION['user_id']]);
$entrega = $st->fetch();

if (!$entrega) {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Cargar equipos de la entrega
$eq_st = $pdo->prepare("
    SELECT eq.id, eq.marca_modelo, cat.nombre AS categoria,
           s.codigo AS sticker, eq.estado
      FROM equipo eq
      JOIN categoria cat ON cat.id = eq.categoria_id
      LEFT JOIN sticker s ON s.id = eq.sticker_id
     WHERE eq.entrega_id = ?
     ORDER BY eq.id
");
$eq_st->execute([$entrega_id]);
$equipos = $eq_st->fetchAll();

$titulo = 'Entrega registrada';
require_once ROOT . '/includes/header.php';
?>

<!-- Pasos: 3 Listo -->
<div class="paso-form-wrapper" style="padding-top:52px">
  <div class="pasos-form" aria-label="Pasos del proceso" style="max-width:420px">
    <div class="paso-form-item completado">
      <div class="paso-form-circulo">✓</div>
      <span class="paso-form-etiqueta">Equipo</span>
    </div>
    <div class="paso-form-linea completado"></div>
    <div class="paso-form-item completado">
      <div class="paso-form-circulo">✓</div>
      <span class="paso-form-etiqueta">Sticker</span>
    </div>
    <div class="paso-form-linea completado"></div>
    <div class="paso-form-item activo">
      <div class="paso-form-circulo">3</div>
      <span class="paso-form-etiqueta">Listo</span>
    </div>
  </div>
</div>

<div style="max-width:600px;margin:32px auto 0;text-align:center">
  <div class="estado-icono-grande" style="background:var(--verde-claro);color:var(--verde)">✓</div>
  <h1 style="margin-bottom:8px">¡Entrega registrada!</h1>
  <p class="texto-suave" style="margin-bottom:4px">Código de entrega: <code><?= h($entrega['codigo']) ?></code></p>
  <p class="texto-suave texto-sm">
    Te avisaremos por correo cuando llegue al centro de procesamiento y cuando se borren tus datos.
  </p>

  <?php if ($entrega['punto_nombre']): ?>
    <div class="card" style="margin:20px 0;text-align:left">
      <div class="card-titulo">Punto de acopio</div>
      <div style="font-weight:600;margin-bottom:2px"><?= h($entrega['punto_nombre']) ?></div>
      <div class="texto-sm texto-suave">
        <?= h($entrega['punto_dir']) ?>, <?= h($entrega['punto_comuna']) ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="card" style="margin:20px 0;text-align:left">
    <div class="card-titulo">Equipos en esta entrega</div>
    <ul style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:8px">
      <?php foreach ($equipos as $eq): ?>
        <li style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--borde)">
          <span style="font-size:1.1rem">
            <?= $eq['sticker'] ? '✅' : '📋' ?>
          </span>
          <div style="flex:1">
            <div style="font-size:var(--tam-sm);font-weight:600">
              <?= h($eq['marca_modelo'] ?: $eq['categoria']) ?>
            </div>
            <div style="font-size:.8rem;color:var(--texto-suave)">
              <?php if ($eq['sticker']): ?>
                Sticker: <code><?= h($eq['sticker']) ?></code>
              <?php else: ?>
                Sin sticker — se vinculará en el punto de acopio
              <?php endif; ?>
            </div>
          </div>
          <span class="badge badge-<?= $eq['sticker'] ? 'verde' : 'naranja' ?>">
            <?= $eq['sticker'] ? 'Vinculado' : 'Pendiente' ?>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;margin-top:24px">
    <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn btn-verde btn-lg">Ver mis entregas</a>
    <a href="<?= BASE_URL ?>/equipos/declarar.php" class="btn btn-borde">Declarar otro equipo</a>
  </div>
</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
