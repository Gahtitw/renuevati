<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<?php if ($aprobado): ?>
<p style="margin:0 0 14px;">El pedido de <strong><?= e($organizacion) ?></strong> ya está publicado: <?= e($pide) ?>.<?= $cambio ? ' Ajustamos las cantidades para que alcance para más organizaciones.' : '' ?></p>
<p style="margin:0 0 14px;">Desde ahora la gente y las empresas pueden donar para ustedes. Compártelo: <a href="<?= e($publico) ?>" style="color:#2f7252;">así se ve el pedido</a>.</p>
<?php $boton_texto = 'Seguir mi pedido'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Te avisaremos cuando salgan equipos. Cuando lleguen, confírmalo en esa página.</p>
<?php else: ?>
<p style="margin:0 0 14px;">Revisamos el pedido de <strong><?= e($organizacion) ?></strong> y por ahora no podemos publicarlo.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;"><strong>Por qué:</strong> <?= e($razon) ?></p>
<p style="margin:0;">Puedes corregirlo y enviarlo de nuevo. Si crees que es un error, escríbenos a <?= e(config('correo.contacto')) ?>.</p>
<?php endif; ?>
