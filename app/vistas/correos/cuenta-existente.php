<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Alguien intentó crear una cuenta en RenuevaTI con este correo, pero ya tienes una.</p>
<p style="margin:0 0 14px;">Si fuiste tú, puedes ingresar con tu contraseña de siempre. Si no la recuerdas, crea una nueva:</p>
<?php $boton_texto = 'Recuperar mi contraseña'; $boton_enlace = url_absoluta('cuenta/recuperar.php'); require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Si no fuiste tú, no tienes que hacer nada: tu cuenta sigue igual y nadie accedió a ella.</p>
