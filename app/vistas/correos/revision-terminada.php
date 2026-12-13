<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Terminamos la revisión de tu equipo.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;"><strong><?= e($equipo) ?></strong></p>
<?php if ($sigue): ?>
<p style="margin:0 0 14px;">Todo está en orden: el equipo sigue su recorrido normal y te avisaremos de cada paso.</p>
<?php else: ?>
<p style="margin:0 0 14px;">El proceso de este equipo quedó cerrado y no continuará su recorrido en RenuevaTI.</p>
<?php endif; ?>
<?php $boton_texto = 'Ver mi equipo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Si tienes dudas, escríbenos a <?= e(config('correo.contacto')) ?> indicando el nombre del equipo.</p>
