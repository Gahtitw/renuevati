<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Un administrador creó tu cuenta de trabajo en RenuevaTI, con el rol de <strong><?= e($rol) ?></strong>.</p>
<p style="margin:0 0 14px;">Para empezar, crea tu contraseña:</p>
<?php $boton_texto = 'Crear mi contraseña'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0 0 14px;">El enlace vence en <?= (int) $horas ?> horas y sirve una sola vez. Si vence, pídele a un administrador que te lo reenvíe.</p>
<p style="margin:0;font-size:14px;color:#5b6770;">Después ingresarás por “Ingreso interno”, con tu contraseña y un código que llegará a este correo cada vez.</p>
