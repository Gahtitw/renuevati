<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Recibimos la solicitud de retiro de <strong><?= e($razon_social) ?></strong>.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  Entrega: <strong><?= e($entrega) ?></strong><br>
  Equipos: <?= (int) $equipos ?><br>
  Dirección: <?= e($direccion) ?><br>
  Fechas preferidas: <?= e($fechas) ?>
</p>
<p style="margin:0 0 14px;">Te escribiremos para confirmar el día del retiro. Ese día llevaremos una etiqueta para cada equipo; no necesitas imprimir nada.</p>
<p style="margin:0;font-size:14px;color:#5b6770;">Puedes ver el estado de la solicitud, o cancelarla mientras no esté programada, en tu panel de RenuevaTI.</p>
