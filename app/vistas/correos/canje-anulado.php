<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Anulamos tu canje de <strong><?= e($recompensa) ?></strong> (<?= e($codigo) ?>) y te devolvimos <strong><?= e(numero_cl($puntos)) ?> puntos</strong>.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">Motivo: <?= e($motivo) ?></p>
<p style="margin:0;font-size:14px;color:#5b6770;">Tu saldo ahora es de <?= e(numero_cl($saldo)) ?> puntos. Puedes canjearlos por otra recompensa cuando quieras.</p>
