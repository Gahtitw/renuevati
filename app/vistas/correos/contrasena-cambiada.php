<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">La contraseña de tu cuenta de RenuevaTI se cambió el <?= e($fecha) ?>.</p>
<p style="margin:0;">Si fuiste tú, no tienes que hacer nada más. Si no fuiste tú, escríbenos de inmediato a <?= e(config('correo.contacto')) ?>.</p>
