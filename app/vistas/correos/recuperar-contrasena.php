<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Pediste crear una nueva contraseña para tu cuenta de RenuevaTI.</p>
<?php $boton_texto = 'Crear nueva contraseña'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0 0 14px;">El enlace vence en <?= (int) $minutos ?> minutos y sirve una sola vez.</p>
<p style="margin:0;font-size:14px;color:#5b6770;">Si no lo pediste, ignora este correo: tu contraseña actual sigue funcionando.</p>
