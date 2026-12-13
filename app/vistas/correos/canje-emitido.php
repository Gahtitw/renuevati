<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Canjeaste <strong><?= e($recompensa) ?></strong> por <?= number_format((int) $puntos, 0, ',', '.') ?> puntos.</p>
<p style="margin:0 0 6px;">Muestra este código en el comercio:</p>
<p style="margin:0 0 18px;font-family:'Courier New',monospace;font-size:26px;font-weight:bold;letter-spacing:3px;color:#1e4d38;"><?= e($codigo) ?></p>
<p style="margin:0 0 14px;"><?= e($detalle) ?></p>
<p style="margin:0;font-size:14px;color:#5b6770;">Tu saldo ahora es de <?= number_format((int) $saldo, 0, ',', '.') ?> puntos. Si no hiciste este canje, cambia tu contraseña y escríbenos.</p>
