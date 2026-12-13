<?php
// -- Cola de trabajo del técnico: los equipos que esperan, primero los más antiguos.
/**
 * TE01 · Cola de trabajo (CU-26, RF-49).
 * Cola compartida por todos los técnicos, con filtros por siguiente paso.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['tecnico']);

const COLA_POR_PAGINA = 15;

$pasos = [
    'por_diagnosticar' => 'Diagnosticar', 'por_borrar' => 'Borrar', 'por_definir_destino' => 'Definir destino',
    'esperando_aprobacion' => 'Esperando aprobación', 'con_destino' => 'Marcar salida',
];
$filtro = isset($pasos[$_GET['paso'] ?? '']) ? $_GET['paso'] : '';
$totales = cola_totales();
$equipos = cola_tecnico($filtro);
$paginas = max(1, (int) ceil(count($equipos) / COLA_POR_PAGINA));
$pagina = max(1, min($paginas, (int) ($_GET['pagina'] ?? 1)));
$equipos = array_slice($equipos, ($pagina - 1) * COLA_POR_PAGINA, COLA_POR_PAGINA);

vista_interno_abrir(['titulo' => 'Cola de trabajo', 'activa' => 'cola']);
?>

<div class="titulo-pagina">
  <h1>Cola de trabajo</h1>
  <p>Primero los que esperan hace más tiempo.</p>
</div>

<?= vista_ayuda_interna('tec-cola') ?>

<nav class="filtros" aria-label="Filtrar por siguiente paso">
  <a href="<?= e(url('tecnico/cola.php')) ?>"<?= $filtro === '' ? ' aria-current="true"' : '' ?>>Todos <span><?= array_sum($totales) ?></span></a>
  <?php foreach ($pasos as $estado => $texto): if (!$totales[$estado] && $filtro !== $estado) { continue; } ?>
  <a href="<?= e(url('tecnico/cola.php?paso=' . $estado)) ?>"<?= $filtro === $estado ? ' aria-current="true"' : '' ?>><?= e($texto) ?> <span><?= (int) $totales[$estado] ?></span></a>
  <?php endforeach; ?>
</nav>

<section class="tarjeta" aria-label="Equipos en la cola">
  <?php if (!$equipos): ?>
  <div class="vacio">
    <p><?= $filtro === '' ? 'No hay equipos en la cola. Aparecerán aquí cuando el operario los clasifique.' : 'No hay equipos en este paso.' ?></p>
    <?php if ($filtro !== ''): ?><a class="boton boton--secundario" href="<?= e(url('tecnico/cola.php')) ?>">Ver toda la cola</a><?php endif; ?>
  </div>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--fichas">
      <thead><tr><th scope="col">Equipo</th><th scope="col">Sticker</th><th scope="col">Siguiente paso</th><th scope="col">En cola desde</th><th scope="col"><span class="solo-lectores">Abrir</span></th></tr></thead>
      <tbody>
        <?php foreach ($equipos as $q): $espera = $q['estado'] === 'esperando_aprobacion'; ?>
        <tr>
          <td class="tabla__principal"><?= e(equipo_nombre($q)) ?><small><?= e($q['categoria']) ?></small></td>
          <td data-etiqueta="Sticker"><span class="codigo"><?= e($q['sticker'] ?? 'Sin sticker') ?></span></td>
          <td data-etiqueta="Siguiente paso"><span class="estado estado--<?= $espera ? 'alerta' : ($q['estado'] === 'con_destino' ? 'ok' : 'proceso') ?>"><?= e(cola_siguiente_paso($q)) ?></span></td>
          <td data-etiqueta="En cola desde"><?= e(fecha_hora_cl($q['desde'])) ?></td>
          <td class="tabla__acciones"><a class="boton <?= $espera ? 'boton--secundario ' : '' ?>boton--chico" href="<?= e(url('tecnico/equipo.php?id=' . (int) $q['id'])) ?>"><?= $espera ? 'Ver' : 'Abrir' ?><span class="solo-lectores"> <?= e(equipo_nombre($q)) ?></span></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= vista_paginas($pagina, $paginas, url('tecnico/cola.php?' . ($filtro ? 'paso=' . $filtro . '&' : '') . 'pagina='), 'Páginas de la cola') ?>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
