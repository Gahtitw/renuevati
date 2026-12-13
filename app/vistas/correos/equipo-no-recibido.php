<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Recibimos en la planta el lote del camión, pero <?= count($equipos) === 1 ? 'este equipo no venía' : 'estos equipos no venían' ?> en él:</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <?php foreach ($equipos as $i => $q): ?>
  <?= $i > 0 ? '<br>' : '' ?><strong><?= e($q['nombre']) ?></strong><?php if (!empty($q['sticker'])): ?> · sticker <span style="font-family:'Courier New',monospace;"><?= e($q['sticker']) ?></span><?php endif; ?> · entrega <?= e($q['entrega']) ?>
  <?php endforeach; ?>
</p>
<p style="margin:0 0 14px;"><?= count($equipos) === 1 ? 'Quedó' : 'Quedaron' ?> como <strong>No recibido</strong>. Si todavía <?= count($equipos) === 1 ? 'lo tienes' : 'los tienes' ?>, puedes declararlo de nuevo y llevarlo a un punto de acopio.</p>
<?php $boton_texto = 'Ver mis entregas'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Si lo dejaste en el tacho y crees que es un error, escríbenos a <?= e(config('correo.contacto')) ?> con el código del sticker.</p>
