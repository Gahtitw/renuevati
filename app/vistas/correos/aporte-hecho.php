<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Donaste <strong><?= e(numero_cl($puntos)) ?> puntos</strong> a <strong><?= e($organizacion) ?></strong>. Son $<?= e(numero_cl($pesos)) ?> para reparar los equipos de su pedido.</p>
<?php $boton_texto = 'Ver cómo va el pedido'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Tu saldo ahora es de <?= e(numero_cl($saldo)) ?> puntos. Si sobra cuando el pedido se complete, ayuda a otro. Si no hiciste esta donación, cambia tu contraseña y escríbenos.</p>
