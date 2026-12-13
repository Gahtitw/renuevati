<p style="margin:0 0 14px;">Un equipo quedó <strong>Retenido</strong> en la planta y espera la decisión de un supervisor.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <strong><?= e($equipo) ?></strong><br>
  Sticker: <span style="font-family:'Courier New',monospace;font-weight:bold;"><?= e($sticker) ?></span><br>
  Entrega: <?= e($entrega) ?><br>
  Motivo: <?= e($motivo) ?><br>
  Lo retuvo: <?= e($quien) ?><?php if (!empty($ubicacion)): ?><br>
  Ubicación en bodega: <?= e($ubicacion) ?><?php endif; ?>
</p>
<p style="margin:0;">Mientras esté retenido no se clasifica, no se abre ni se borra. Al dueño solo le aparece “En revisión”.</p>
