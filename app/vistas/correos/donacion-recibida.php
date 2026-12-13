<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<?php if ($puntos > 0): ?>
<p style="margin:0 0 14px;"><strong><?= e($organizacion) ?></strong> (<?= e($comuna) ?>) confirmó que recibió <?= $equipos === 1 ? '1 equipo' : e(numero_cl($equipos)) . ' equipos' ?>. Los <strong><?= e(numero_cl($puntos)) ?> puntos</strong> que donaste ayudan a pagar las reparaciones de su pedido.</p>
<?php else: ?>
<p style="margin:0 0 14px;"><strong><?= e($organizacion) ?></strong> (<?= e($comuna) ?>) confirmó que recibió <?= $equipos === 1 ? 'el equipo que donaste' : 'los ' . e(numero_cl($equipos)) . ' equipos que donaste' ?>.</p>
<?php endif; ?>
<?php if ($mensaje !== ''): ?>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-left:4px solid #2f7252;border-radius:6px;"><?= e($mensaje) ?></p>
<?php endif; ?>
<?php $boton_texto = 'Ver a quién ayudaste'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">La organización no sabe quién eres: tus datos nunca se comparten.</p>
