<?php $frases = [
    'donado'    => 'fue entregado en donación',
    'vendido'   => 'se vendió reacondicionado y sigue en uso',
    'reciclado' => 'se envió a reciclaje para recuperar sus materiales',
]; ?>
<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<?php if (!empty($organizacion)): ?>
<p style="margin:0 0 14px;">Tu equipo salió de la planta y va a <strong><?= e($organizacion) ?></strong>, que lo pidió para su comunidad. Te avisaremos cuando confirme que llegó.</p>
<?php else: ?>
<p style="margin:0 0 14px;">Tu equipo terminó su recorrido en RenuevaTI: <strong><?= e($frases[$salida] ?? 'salió de la planta') ?></strong>.</p>
<?php endif; ?>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;"><strong><?= e($equipo) ?></strong></p>
<?php if (!empty($pasaporte)): ?>
<p style="margin:0 0 14px;">Salió con un <strong>pasaporte digital</strong>: una etiqueta con QR. Quien lo recibió puede ver su historia verificada (cuándo y cómo se borraron los datos, y su destino), sin ningún dato tuyo. <a href="<?= e($pasaporte) ?>" style="color:#2f7252;">Ver su pasaporte</a>.</p>
<?php endif; ?>
<?php $boton_texto = 'Ver el recorrido completo'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Gracias por darle una segunda vida. Si subiste una foto del equipo, la borraremos en seis meses.</p>
