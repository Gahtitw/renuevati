<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Recibimos el pedido de <strong><?= e($organizacion) ?></strong>: <?= e($pide) ?>.</p>
<p style="margin:0 0 14px;">Para que podamos revisarlo, confirma que este correo es tuyo:</p>
<?php $boton_texto = 'Confirmar el pedido'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">El enlace vence en <?= (int) $horas ?> horas. Si no hiciste este pedido, ignora este correo: sin confirmar no se revisa ni se publica.</p>
