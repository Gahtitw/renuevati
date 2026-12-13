<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;"><?= e($quien) ?> <strong><?= $aprobada ? 'aprobó' : 'rechazó' ?></strong> tu solicitud.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <strong><?= e($equipo) ?></strong><br>
  Sticker: <span style="font-family:'Courier New',monospace;font-weight:bold;"><?= e($sticker) ?></span><br>
  Solicitud: <?= e($resumen) ?><?php if ($comentario !== ''): ?><br>
  Comentario: <?= e($comentario) ?><?php endif; ?>
</p>
<p style="margin:0 0 14px;"><?= $aprobada
    ? 'El equipo quedó Con destino. Cuando salga del local, marca su salida.'
    : 'El equipo volvió a Por definir destino: corrige la propuesta y confírmala de nuevo.' ?></p>
<?php $boton_texto = 'Abrir la ficha del equipo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
