<?php
// -- La empresa cancela una solicitud de retiro que todavía no se programa.
/**
 * Cancelar una solicitud de retiro que todavía no se programa (RF-20).
 * Primero se muestra una confirmación; se cancela solo al enviar el formulario.
 * Los equipos quedan declarados: se pueden llevar a un punto de acopio o eliminar.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['empresa']);
$cuenta = cuenta_por_id($actor['id']);
$id = (int) ($_GET['solicitud'] ?? 0);

$solicitud = null;
foreach (solicitudes_retiro_de_empresa((int) $cuenta['id']) as $s) {
    if ((int) $s['id'] === $id) {
        $solicitud = $s;
    }
}
if (!$solicitud) {
    error_pagina(404, 'No encontramos esa solicitud', 'Revisa la lista en tu panel.');
}
if ($solicitud['estado'] !== 'pendiente') {
    aviso('alerta', 'Esa solicitud ya no se puede cancelar desde aquí. Si el retiro ya está programado, escríbenos.');
    redirigir('usuario/panel.php');
}

if (es_post()) {
    csrf_verificar();
    if (solicitud_retiro_cancelar($cuenta, $id)) {
        aviso('exito', 'Cancelaste la solicitud de retiro de la entrega ' . $solicitud['entrega'] . '. Sus equipos siguen declarados en Mis entregas.');
    } else {
        aviso('alerta', 'No se pudo cancelar la solicitud.');
    }
    redirigir('usuario/panel.php');
}

vista_app_abrir(['titulo' => 'Cancelar retiro', 'activa' => 'panel', 'flujo' => true]);
?>

<div class="titulo-pagina">
  <h1>¿Cancelar esta solicitud de retiro?</h1>
</div>

<section class="tarjeta">
  <dl class="ficha">
    <div><dt>Entrega</dt><dd class="codigo"><?= e($solicitud['entrega']) ?></dd></div>
    <div><dt>Equipos</dt><dd><?= (int) $solicitud['equipos'] ?></dd></div>
    <div><dt>Dirección</dt><dd><?= e($solicitud['direccion']) ?></dd></div>
    <div><dt>Fechas preferidas</dt><dd><?= e(fecha_cl($solicitud['fecha_preferida_1'])) ?><?= $solicitud['fecha_preferida_2'] ? ' o ' . e(fecha_cl($solicitud['fecha_preferida_2'])) : '' ?></dd></div>
  </dl>
  <p>No iremos a retirar estos equipos. Quedan declarados en tu cuenta: puedes llevarlos a un punto de acopio y vincular un sticker a cada uno, o eliminarlos.</p>
  <form method="post" action="<?= e(url('usuario/cancelar-retiro.php?solicitud=' . $id)) ?>" class="fila-botones">
    <?= csrf_campo() ?>
    <button class="boton boton--peligro" type="submit">Sí, cancelar la solicitud</button>
    <a class="boton boton--secundario" href="<?= e(url('usuario/panel.php')) ?>">No, volver</a>
  </form>
</section>

<?php vista_app_cerrar(['activa' => 'panel', 'bot' => false]);
