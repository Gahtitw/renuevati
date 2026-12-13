<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Tu equipo ya tiene destino.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <strong><?= e($equipo) ?></strong><br>
  Destino: <?= e($destino) ?><?php if (!empty($organizacion)): ?><br>
  Para: <strong><?= e($organizacion) ?></strong><?php endif; ?><?php if ($puntos !== null): ?><br>
  Puntos sumados a tu cuenta: <strong><?= e(numero_cl($puntos)) ?></strong> (valen $<?= e(numero_cl($pesos)) ?> en recompensas)<?php if ($porque !== ''): ?><br>
  <span style="font-size:14px;color:#5b6770;">Cómo se calcularon: <?= e($porque) ?>.</span><?php endif; ?><?php endif; ?>
</p>
<?php $boton_texto = 'Ver el recorrido de mi equipo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Te avisaremos cuando el equipo salga de RenuevaTI.</p>
