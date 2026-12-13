<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Alguien pidió cambiar el correo de tu cuenta de RenuevaTI a <strong><?= e($nuevo) ?></strong>.</p>
<p style="margin:0 0 14px;">Si fuiste tú, abre el enlace que enviamos a esa dirección nueva. El cambio no se hace hasta entonces.</p>
<p style="margin:0;">Si no fuiste tú, cambia tu contraseña ahora y escríbenos a <?= e(config('correo.contacto')) ?>.</p>
