<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Vinculaste un sticker a tu equipo. Ahora solo falta dejarlo en el tacho.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <strong><?= e($equipo) ?></strong><br>
  Sticker: <span style="font-family:'Courier New',monospace;font-weight:bold;"><?= e($codigo) ?></span><br>
  Punto de acopio: <?= e($punto) ?>, <?= e($comuna) ?>
</p>
<?php $boton_texto = 'Ver el recorrido de mi equipo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Te avisaremos cuando llegue a la planta y cuando se borren sus datos.</p>
