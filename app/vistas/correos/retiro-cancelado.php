<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Cancelamos el retiro de la entrega <strong><?= e($entrega) ?></strong> de <?= e($razon_social) ?>.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;"><strong>Motivo:</strong> <?= e($motivo) ?></p>
<p style="margin:0;">Los equipos siguen declarados en su cuenta. Pueden llevarlos a un punto de acopio o escribirnos a <?= e(config('correo.contacto')) ?> para coordinar otra fecha.</p>
