<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;"><?= $propio ? 'Cerraste' : 'Cerramos' ?> el pedido de <strong><?= e($organizacion) ?></strong>.</p>
<?php if (!$propio): ?>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;"><strong>Por qué:</strong> <?= e($razon) ?></p>
<?php endif; ?>
<p style="margin:0;">Lo que ya recibieron sigue siendo de ustedes. Si más adelante necesitan equipos, pueden hacer otro pedido. Si tienes dudas, escríbenos a <?= e(config('correo.contacto')) ?>.</p>
