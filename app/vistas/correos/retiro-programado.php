<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<?php if (!empty($fecha_anterior)): ?>
<p style="margin:0 0 14px;">El retiro de los equipos de <strong><?= e($razon_social) ?></strong> cambió de fecha: ya no es el <?= e($fecha_anterior) ?>.</p>
<?php else: ?>
<p style="margin:0 0 14px;">El retiro de los equipos de <strong><?= e($razon_social) ?></strong> ya tiene fecha.</p>
<?php endif; ?>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  Día: <strong><?= e($fecha) ?></strong><br>
  Dirección: <?= e($direccion) ?><br>
  Entrega: <?= e($entrega) ?>, <?= (int) $equipos ?> equipos
</p>
<p style="margin:0 0 14px;">Ten los equipos reunidos en un solo lugar. Llevaremos una etiqueta para cada uno y la pegaremos al retirarlos.</p>
<p style="margin:0;font-size:14px;color:#5b6770;">Si ese día no pueden recibirnos, respondan cuanto antes a <?= e(config('correo.contacto')) ?>.</p>
