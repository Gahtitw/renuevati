<?php
// -- Lista de equipos recibidos que faltan por clasificar.
/**
 * O02 · Pendientes de clasificar (CU-23, RF-47).
 * Equipos Recibidos que todavía no tienen su categoría confirmada.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['operario']);
$pendientes = pendientes_clasificar();
$total = count($pendientes);

vista_interno_abrir(['titulo' => 'Pendientes de clasificar', 'activa' => 'pendientes']);
?>

<div class="titulo-pagina">
  <h1>Pendientes de clasificar</h1>
  <p><?= $total === 0 ? 'No hay equipos esperando.' : ($total === 1 ? 'Un equipo recibido sin clasificar.' : $total . ' equipos recibidos sin clasificar, primero los que llevan más tiempo.') ?></p>
</div>

<?= vista_ayuda_interna('op-pendientes') ?>

<section class="tarjeta" aria-label="Equipos recibidos sin clasificar">
  <?php if (!$pendientes): ?>
  <div class="vacio">
    <p>Todo lo recibido ya está clasificado.</p>
    <a class="boton boton--secundario" href="<?= e(url('operario/recepcion.php')) ?>">Ir a Recepción</a>
  </div>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--fichas">
      <thead><tr><th scope="col">Equipo</th><th scope="col">Sticker</th><th scope="col">Categoría declarada</th><th scope="col">Recibido por</th><th scope="col">Recibido</th><th scope="col"><span class="solo-lectores">Clasificar</span></th></tr></thead>
      <tbody>
        <?php foreach ($pendientes as $q): ?>
        <tr>
          <td class="tabla__principal"><?= e(equipo_nombre($q)) ?><?= $q['canal'] === 'anonima' ? '<small>Llegó sin sticker · donación anónima</small>' : '' ?></td>
          <td data-etiqueta="Sticker"><span class="codigo"><?= e($q['sticker'] ?? 'Sin sticker') ?></span></td>
          <td data-etiqueta="Categoría declarada"><?= e($q['categoria']) ?></td>
          <td data-etiqueta="Recibido por"><?= $q['recibido_por'] ? e(nombre_corto($q['recibido_por'])) : '—' ?></td>
          <td data-etiqueta="Recibido"><?= $q['recibido_en'] ? e(fecha_hora_cl($q['recibido_en'])) : '—' ?></td>
          <td class="tabla__acciones"><a class="boton boton--chico" href="<?= e(url('operario/clasificar.php?id=' . (int) $q['id'])) ?>">Clasificar<span class="solo-lectores"> <?= e(equipo_nombre($q)) ?></span></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
