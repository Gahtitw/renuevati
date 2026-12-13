<?php
// -- El técnico reparte los equipos donados entre las escuelas y los entrega con un acta firmada.
/**
 * Entregas a la comunidad (técnico): reparte los equipos que se donan entre los pedidos abiertos y entrega a cada
 * organización los que ya están listos. Cada entrega emite un acta firmada y saca los equipos del local.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['tecnico']);

if (es_post()) {
    csrf_verificar();
    if (entrada('accion') === 'repartir') {
        $n = reparto_aplicar($actor);
        aviso($n ? 'exito' : 'info', $n === 0 ? 'No había equipos por repartir.' : ($n === 1 ? 'Asignaste 1 equipo a su pedido.' : 'Asignaste ' . $n . ' equipos a sus pedidos.') . ' Ya se pueden entregar.');
        redirigir('tecnico/entregas.php');
    }
    if (entrada('accion') === 'entregar') {
        if (entrada('confirmo') !== '1') {
            aviso('error', 'Marca la casilla para confirmar que los equipos ya salieron del local.');
            redirigir('tecnico/entregas.php');
        }
        $r = acta_emitir((int) ($_POST['pedido'] ?? 0), (array) ($_POST['equipos'] ?? []), $actor);
        if ($r['error']) {
            aviso('error', $r['error']);
            redirigir('tecnico/entregas.php');
        }
        aviso('exito', 'Entrega hecha: ' . ($r['equipos'] === 1 ? 'salió 1 equipo' : 'salieron ' . $r['equipos'] . ' equipos') . ' con el acta ' . $r['codigo'] . ', firmada y anclada en el registro. Avisamos a la organización y a quienes donaron.'
            . ($r['completo'] ? ' Con esto el pedido queda completo.' : ''));
        redirigir('tecnico/entregas.php?acta=' . $r['codigo']);
    }
}

$propuesta = reparto_proponer();
$asignables = count(array_filter($propuesta, fn ($r) => $r[1] !== null));
$entregas = entregas_listas();
$recientes = actas_recientes(10);
$nueva = acta_codigo_normalizar(entrada('acta'));

vista_interno_abrir(['titulo' => 'Entregas a la comunidad', 'activa' => 'entregas']);
?>

<div class="titulo-pagina">
  <h1>Entregas a la comunidad</h1>
  <p>Los equipos que se donan van a los pedidos abiertos. El sistema propone a quién; tú los entregas con un acta.</p>
</div>

<?= vista_ayuda_interna('tec-entregas') ?>

<?php if ($nueva !== '' && bd_valor('SELECT COUNT(*) FROM acta WHERE codigo = ?', [$nueva])): ?>
<p class="fila-botones">
  <a class="boton" href="<?= e(url('acta.php?codigo=' . $nueva . '&pdf=1')) ?>" target="_blank" rel="noopener"><?= icono('printer') ?> Imprimir el acta <?= e($nueva) ?></a>
  <a class="boton boton--secundario" href="<?= e(acta_url($nueva)) ?>" target="_blank" rel="noopener">Ver el acta</a>
</p>
<?php endif; ?>

<section class="tarjeta" aria-labelledby="repartir-titulo">
  <div class="tarjeta__cabeza">
    <h2 id="repartir-titulo">Por repartir (<?= count($propuesta) ?>)</h2>
    <?php if ($asignables): ?>
    <form method="post" action="<?= e(url('tecnico/entregas.php')) ?>" data-una-vez>
      <?= csrf_campo() ?>
      <button class="boton" type="submit" name="accion" value="repartir"><?= icono('diagram-3') ?> Repartir <?= $asignables === 1 ? '1 equipo' : $asignables . ' equipos' ?></button>
      <input type="hidden" name="accion" value="repartir">
    </form>
    <?php endif; ?>
  </div>
  <?php if (!$propuesta): ?>
  <p class="tabla__vacia">No hay equipos donados esperando un pedido. Aparecen aquí cuando confirmas el destino «Reacondicionar y donar» y en ese momento ningún pedido los necesitaba.</p>
  <?php else: ?>
  <p>Están listos para donarse y no tienen pedido. Se reparten uno por uno, en este orden:</p>
  <ol class="reparto-lista">
    <?php foreach ($propuesta as [$q, $eleccion]): ?>
    <li>
      <div class="reparto-lista__equipo"><strong><?= e(equipo_nombre($q)) ?></strong><small><?= e($q['categoria']) ?><?= $q['sticker'] ? ' · ' . e($q['sticker']) : '' ?></small></div>
      <?php if (!$eleccion): ?>
      <p class="reparto-lista__nadie">Ningún pedido abierto lo necesita hoy.</p>
      <?php else: ?>
      <details>
        <summary><strong><?= e($eleccion['organizacion']) ?></strong> <span><?= e($eleccion['texto']) ?></span></summary>
        <?= vista_reparto_tabla($eleccion['orden'], $eleccion['id']) ?>
      </details>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</section>

<section class="tarjeta" aria-labelledby="listos-titulo">
  <h2 id="listos-titulo">Listos para entregar</h2>
  <?php if (!$entregas): ?>
  <p class="tabla__vacia">Ninguna organización tiene equipos esperando.</p>
  <?php else: ?>
  <div class="entregas-taller">
    <?php foreach ($entregas as $pedido_id => ['pedido' => $p, 'equipos' => $equipos]): ?>
    <form class="entrega-taller" method="post" action="<?= e(url('tecnico/entregas.php')) ?>" data-una-vez>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="entregar">
      <input type="hidden" name="pedido" value="<?= (int) $pedido_id ?>">
      <div class="entrega-taller__cabeza">
        <h3><?= e($p['organizacion']) ?></h3>
        <p><?= icono('geo-alt') ?> <?= e($p['direccion']) ?>, <?= e($p['comuna']) ?><br><?= icono('person') ?> Recibe <?= e($p['contacto']) ?></p>
      </div>
      <ul class="entrega-taller__equipos">
        <?php foreach ($equipos as $q): ?>
        <li><input type="checkbox" id="equipo-<?= (int) $q['id'] ?>" name="equipos[]" value="<?= (int) $q['id'] ?>" checked>
          <label for="equipo-<?= (int) $q['id'] ?>"><?= e(equipo_nombre($q)) ?> <small><?= $q['sticker'] ? e($q['sticker']) : 'sin sticker' ?></small></label>
          <a href="<?= e(url('tecnico/equipo.php?id=' . (int) $q['id'])) ?>">Abrir<span class="solo-lectores"> <?= e(equipo_nombre($q)) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
      <p><a href="<?= e(url('tecnico/pasaporte-pdf.php?pedido=' . (int) $pedido_id)) ?>" target="_blank" rel="noopener"><?= icono('qr-code') ?> Imprimir las etiquetas de sus pasaportes</a></p>
      <div class="casilla"><input type="checkbox" id="confirmo-<?= (int) $pedido_id ?>" name="confirmo" value="1" required><label for="confirmo-<?= (int) $pedido_id ?>">Los equipos marcados ya salieron del local, con su etiqueta pegada.</label></div>
      <button class="boton" type="submit"><?= icono('truck') ?> Entregar y emitir el acta</button>
    </form>
    <?php endforeach; ?>
  </div>
  <p class="nota-chica">Al entregar, cada equipo queda Finalizado y con su pasaporte firmado. No se puede deshacer.</p>
  <?php endif; ?>
</section>

<section class="tarjeta" aria-labelledby="actas-titulo">
  <h2 id="actas-titulo">Últimas actas</h2>
  <?php if (!$recientes): ?>
  <p class="tabla__vacia">Todavía no se emite ningún acta.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Acta</th><th scope="col">Organización</th><th scope="col">Equipos</th><th scope="col">Entregada</th><th scope="col">¿Llegó?</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($recientes as $a): ?>
        <tr>
          <td class="tabla__principal"><a class="codigo" href="<?= e(acta_url($a['codigo'])) ?>"><?= e($a['codigo']) ?></a></td>
          <td data-etiqueta="Organización"><?= e($a['organizacion']) ?></td>
          <td data-etiqueta="Equipos"><?= e(acta_resumen($a['equipos'])) ?></td>
          <td data-etiqueta="Entregada"><?= e(fecha_hora_cl($a['entregada_en'])) ?></td>
          <td><?= $a['recibida_en'] ? '<span class="estado estado--ok">Confirmada</span>' : '<span class="estado estado--alerta">Por confirmar</span>' ?></td>
          <td class="tabla__acciones"><a href="<?= e(url('acta.php?codigo=' . $a['codigo'] . '&pdf=1')) ?>" target="_blank" rel="noopener">PDF<span class="solo-lectores"> del acta <?= e($a['codigo']) ?></span></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
