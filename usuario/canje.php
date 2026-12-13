<?php
// -- Comprobante de un canje, con su código.
/**
 * Comprobante de un canje: el código que se muestra en el comercio.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['persona']);
$canje = canje_de_usuario((int) $actor['id'], (int) ($_GET['id'] ?? 0));

if (!$canje) {
    error_pagina(404, 'No encontramos ese canje', 'Revisa la lista en Mis puntos.');
}
$nuevo = isset($_GET['nuevo']);

vista_app_abrir(['titulo' => 'Canje ' . $canje['codigo'], 'activa' => 'puntos', 'flujo' => true]);
?>

<p class="migas no-imprimir"><a href="<?= e(url('usuario/puntos.php')) ?>"><?= icono('arrow-left') ?> Mis puntos</a></p>

<section class="resultado">
  <span class="resultado__icono"><?= icono($canje['estado'] === 'emitido' ? 'gift' : 'check-lg') ?></span>
  <h1><?= $nuevo ? 'Canje listo' : e($canje['recompensa_nombre']) ?></h1>
  <?php if ($nuevo): ?><p>Canjeaste <strong><?= e($canje['recompensa_nombre']) ?></strong> por <?= numero_cl($canje['puntos']) ?> puntos.</p><?php endif; ?>
  <div class="etiqueta-codigo"><span>Código de canje</span><strong><?= e($canje['codigo']) ?></strong></div>
  <?php if ($canje['estado'] === 'emitido'): ?>
  <p>Muestra este código en el comercio para recibir tu recompensa. <?= $canje['descripcion'] ? e($canje['descripcion']) : '' ?></p>
  <?php elseif ($canje['estado'] === 'usado'): ?>
  <p>Este canje ya se usó<?= $canje['usado_en'] ? ' el ' . e(fecha_cl($canje['usado_en'])) : '' ?>.</p>
  <?php else: ?>
  <p>Este canje fue anulado y los puntos volvieron a tu saldo.</p>
  <?php endif; ?>
  <p>Canjeado el <?= e(fecha_hora_cl($canje['creado_en'])) ?>.</p>
  <?php if ($nuevo): ?><?= vista_nota_correo() ?><?php endif; ?>
</section>

<div class="acciones-flujo no-imprimir">
  <a class="boton boton--grande boton--ancho" href="<?= e(url('usuario/puntos.php')) ?>">Volver a mis puntos</a>
</div>

<?php vista_app_cerrar(['activa' => 'puntos', 'bot' => false]);
