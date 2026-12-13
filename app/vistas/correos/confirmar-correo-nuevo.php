<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Pediste usar esta dirección como el correo de tu cuenta de RenuevaTI. Para hacer el cambio, confirma que es tuya.</p>
<?php $boton_texto = 'Confirmar mi nuevo correo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0 0 14px;">El enlace vence en <?= (int) $horas ?> horas y sirve una sola vez. Hasta que lo abras, sigues entrando con tu correo anterior.</p>
<p style="margin:0;font-size:14px;color:#5b6770;">Si no pediste este cambio, ignora este correo.</p>
