<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Este es el seguimiento del pedido de <strong><?= e($organizacion) ?></strong>: <?= e($pide) ?>.</p>
<p style="margin:0 0 6px;">Tu código:</p>
<p style="margin:0 0 18px;font-family:'Courier New',monospace;font-size:24px;font-weight:bold;letter-spacing:2px;color:#1e4d38;"><?= e($codigo) ?></p>
<p style="margin:0 0 14px;">Con él ves cómo va el pedido y confirmas cada entrega. Guárdalo: quien lo tenga puede hacerlo por ti.</p>
<?php $boton_texto = 'Seguir mi pedido'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Revisamos cada pedido antes de publicarlo. Te responderemos en un plazo de <?= (int) parametro('plazo_empresas_h', '72') ?> horas.</p>
