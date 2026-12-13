<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Agregaste la llave de acceso <strong><?= e($llave) ?></strong> a tu cuenta<?= $interno ? ' interna' : '' ?> de RenuevaTI. Desde ahora puedes entrar con la huella, el rostro o el PIN de ese dispositivo.</p>
<?php $boton_texto = 'Ver mis llaves'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Si no fuiste tú, elimina esa llave y escríbenos de inmediato a <?= e(config('correo.contacto')) ?>.</p>
