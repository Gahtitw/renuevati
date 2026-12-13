<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Salieron equipos para <strong><?= e($organizacion) ?></strong>: <?= e($resumen) ?>.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">Acta <strong><?= e($codigo) ?></strong><br><?= implode('<br>', array_map('e', $equipos)) ?></p>
<p style="margin:0 0 14px;">Cuando lleguen, confírmalo y, si quieres, deja un mensaje para quienes los donaron.</p>
<?php $boton_texto = 'Confirmar que llegaron'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;"><?= $completo ? 'Con esta entrega el pedido queda completo.' : ($faltan > 0 ? 'Todavía ' . ($faltan === 1 ? 'falta 1 equipo' : 'faltan ' . e(numero_cl($faltan)) . ' equipos') . ' de tu pedido: te avisaremos cuando salgan.' : 'Lo que falta de tu pedido ya está en preparación.') ?> Cada equipo lleva una etiqueta QR con su historia.</p>
