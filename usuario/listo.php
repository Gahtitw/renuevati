<?php
// -- Último paso de la entrega: «Listo, déjalo en el tacho».
/**
 * U02c · Nueva entrega, paso 3: listo (CU-12, RF-22).
 * Confirma la vinculación y recuerda dejar el equipo en el tacho.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$equipo = equipo_de_usuario((int) $actor['id'], (int) ($_GET['equipo'] ?? 0));

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Puede que lo hayas eliminado o que la dirección esté mal escrita.');
}
if (!$equipo['sticker']) {
    redirigir('usuario/sticker.php?equipo=' . (int) $equipo['id']);
}

// Otros equipos de la misma entrega que todavía no tienen sticker.
$pendientes = array_values(array_filter(
    equipos_de_usuario((int) $actor['id'], 'todas', 500),
    fn ($q) => (int) $q['entrega_id'] === (int) $equipo['entrega_id'] && $q['estado'] === 'declarado' && !$q['sticker']
));

vista_app_abrir(['titulo' => 'Listo', 'activa' => 'nueva', 'flujo' => true]);
?>

<?= vista_pasos_entrega(3) ?>

<section class="resultado">
  <span class="resultado__icono"><?= icono('check-lg') ?></span>
  <h1>Listo, déjalo en el tacho</h1>
  <div class="etiqueta-codigo"><span>Sticker vinculado</span><strong><?= e($equipo['sticker']) ?></strong></div>
  <p>Quedó unido a tu <strong><?= e(equipo_nombre($equipo)) ?></strong>.</p>
  <?php if ($equipo['punto']): ?>
  <p>Punto de acopio: <strong><?= e($equipo['punto']) ?></strong>, <?= e($equipo['punto_comuna']) ?>.</p>
  <?php endif; ?>
  <p>Te enviamos un correo de confirmación. Te avisaremos cuando el equipo llegue a la planta<?= $equipo['guarda_datos'] ? ' y cuando se borren tus datos' : '' ?>.</p>
  <?= vista_nota_correo() ?>
</section>

<div class="acciones-flujo">
  <?php if ($pendientes): ?>
  <a class="boton boton--grande boton--ancho" href="<?= e(url('usuario/sticker.php?equipo=' . (int) end($pendientes)['id'])) ?>">Vincular el siguiente: <?= e(recortar(equipo_nombre(end($pendientes)), 30)) ?></a>
  <a class="boton boton--secundario boton--ancho" href="<?= e(url('usuario/entregas.php')) ?>">Ver mis entregas</a>
  <?php else: ?>
  <a class="boton boton--grande boton--ancho" href="<?= e(url('usuario/entregas.php')) ?>">Ver mis entregas</a>
  <a class="boton boton--secundario boton--ancho" href="<?= e(url('usuario/nueva-entrega.php?nueva=1')) ?>">Declarar otro equipo</a>
  <?php endif; ?>
</div>

<?php vista_app_cerrar(['activa' => 'nueva', 'bot' => false]);
