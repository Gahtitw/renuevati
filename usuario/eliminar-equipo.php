<?php
// -- Eliminar un equipo que todavía no tiene sticker.
/**
 * Eliminar un equipo declarado que todavía no tiene sticker (CU-13, RF-24).
 * Primero se muestra una confirmación; el borrado ocurre solo al enviar el formulario.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$equipo = equipo_de_usuario((int) $actor['id'], (int) ($_GET['equipo'] ?? 0));
$volver = ($_GET['volver'] ?? '') === 'nueva' ? 'usuario/nueva-entrega.php' : 'usuario/entregas.php';

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Puede que ya lo hayas eliminado.');
}
if (!equipo_se_puede_eliminar($equipo)) {
    aviso('alerta', 'Ese equipo ya tiene sticker, así que no se puede eliminar.');
    redirigir('usuario/equipo.php?id=' . (int) $equipo['id']);
}

if (es_post()) {
    csrf_verificar();
    if (equipo_eliminar((int) $actor['id'], (int) $equipo['id'])) {
        aviso('exito', 'Eliminaste “' . equipo_nombre($equipo) . '”.');
    } else {
        aviso('alerta', 'No se pudo eliminar el equipo.');
    }
    redirigir($volver);
}

vista_app_abrir(['titulo' => 'Eliminar equipo', 'activa' => 'entregas', 'flujo' => true]);
?>

<div class="titulo-pagina">
  <h1>¿Eliminar este equipo?</h1>
</div>

<section class="tarjeta">
  <dl class="ficha">
    <div><dt>Equipo</dt><dd><?= e(equipo_nombre($equipo)) ?></dd></div>
    <div><dt>Categoría</dt><dd><?= e($equipo['categoria']) ?></dd></div>
    <div><dt>Modalidad</dt><dd><?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></dd></div>
    <div><dt>Declarado el</dt><dd><?= e(fecha_cl($equipo['creado_en'])) ?></dd></div>
  </dl>
  <p>Se borra de tu cuenta y no se puede deshacer. Si después quieres entregarlo, tendrás que declararlo de nuevo.</p>
  <form method="post" action="<?= e(url('usuario/eliminar-equipo.php?equipo=' . (int) $equipo['id'] . ($volver === 'usuario/nueva-entrega.php' ? '&volver=nueva' : ''))) ?>" class="fila-botones">
    <?= csrf_campo() ?>
    <button class="boton boton--peligro" type="submit">Sí, eliminar</button>
    <a class="boton boton--secundario" href="<?= e(url($volver)) ?>">No, volver</a>
  </form>
</section>

<?php vista_app_cerrar(['activa' => 'entregas', 'bot' => false]);
