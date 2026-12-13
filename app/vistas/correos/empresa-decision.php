<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<?php if ($aprobada): ?>
<p style="margin:0 0 14px;">Revisamos el registro de <strong><?= e($razon_social) ?></strong> y quedó aprobado. Desde ahora pueden declarar equipos.</p>
<?php $boton_texto = 'Ingresar a RenuevaTI'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;">Con <?= (int) parametro('umbral_empresa', '20') ?> equipos o más en una entrega, los retiramos en su dirección. Con menos, pueden llevarlos a cualquier punto de acopio.</p>
<?php else: ?>
<p style="margin:0 0 14px;">Revisamos el registro de <strong><?= e($razon_social) ?></strong> y no pudimos aprobarlo.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;"><strong>Motivo:</strong> <?= e($motivo) ?></p>
<p style="margin:0;">Si crees que es un error o quieres corregir los datos, escríbenos a <?= e(config('correo.contacto')) ?>.</p>
<?php endif; ?>
