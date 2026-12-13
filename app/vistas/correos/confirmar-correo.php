<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Recibimos tu registro en RenuevaTI. Para activar la cuenta, confirma que este correo es tuyo.</p>
<?php $boton_texto = 'Confirmar mi correo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0 0 14px;">El enlace vence en <?= (int) $horas ?> horas y sirve una sola vez.</p>
<?php if ($empresa): ?>
<p style="margin:0 0 14px;">Después de confirmar, revisaremos los datos de tu empresa. Mientras tanto podrás entrar a tu cuenta, pero todavía no declarar equipos.</p>
<?php endif; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Si no creaste esta cuenta, ignora este correo: sin la confirmación no se activa.</p>
