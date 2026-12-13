<p style="margin:0 0 14px;"><?= e($quien) ?> pidió tu aprobación para el destino de un equipo.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <strong><?= e($equipo) ?></strong><br>
  Sticker: <span style="font-family:'Courier New',monospace;font-weight:bold;"><?= e($sticker) ?></span><br>
  Destino propuesto: <?= e($destino) ?><br>
  <?php if ($motivo === 'ajuste'): ?>
  Puntos sugeridos: <?= e(numero_cl($sugeridos)) ?> · ajuste <?= $ajuste > 0 ? '+' : '' ?><?= e(numero_cl($ajuste)) ?> = <strong><?= e(numero_cl($finales)) ?></strong><br>
  Motivo del ajuste: <?= e($motivo_ajuste) ?>
  <?php elseif ($motivo === 'perdida'): ?>
  Con ese destino y <?= e(numero_cl($finales)) ?> puntos, RenuevaTI quedaría perdiendo <strong>$<?= e(numero_cl(abs((int) $queda))) ?></strong>
  <?php else: ?>
  Precio estimado: <strong>$<?= e(numero_cl($precio)) ?></strong> (sobre el monto de alto valor)
  <?php endif; ?>
</p>
<p style="margin:0;">Mientras no respondas, el equipo queda Esperando aprobación. Nadie puede aprobar sus propias solicitudes.</p>
