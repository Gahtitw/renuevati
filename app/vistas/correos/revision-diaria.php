<p style="margin:0 0 14px;">Revisión diaria de los puntos de acopio: <?= count($puntos) === 1 ? 'un punto requiere retiro' : count($puntos) . ' puntos requieren retiro' ?>.</p>
<ul style="margin:0 0 14px;padding-left:20px;">
  <?php foreach ($puntos as $p): ?>
  <li style="margin-bottom:6px;"><strong><?= e($p['nombre']) ?></strong> (<?= e($p['comuna']) ?>): <?= e($p['motivo']) ?>, <?= (int) $p['esperando'] ?> equipos esperando.</li>
  <?php endforeach; ?>
</ul>
<p style="margin:0;">Programa los retiros en el panel de administración, sección Puntos de acopio, stickers y retiros.</p>
