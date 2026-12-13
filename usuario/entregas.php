<?php
// -- Mis entregas: los equipos de la persona y en qué estado va cada uno.
/**
 * U03 · Mis entregas (CU-13, CU-14, RF-23, RF-24).
 * Lista los equipos del usuario con filtros: todas, en proceso, finalizadas y no recibidas.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);

const ENTREGAS_POR_PAGINA = 12;

$filtros = ['todas' => 'Todas', 'en_proceso' => 'En proceso', 'finalizadas' => 'Finalizadas', 'no_recibidas' => 'No recibidas'];
$filtro = isset($filtros[$_GET['filtro'] ?? '']) ? $_GET['filtro'] : 'todas';

$todos = equipos_de_usuario((int) $cuenta['id'], 'todas', 500);
$cuenta_filtro = ['todas' => count($todos), 'en_proceso' => 0, 'finalizadas' => 0, 'no_recibidas' => 0];
foreach ($todos as $q) {
    if ($q['estado'] === 'no_recibido') {
        $cuenta_filtro['no_recibidas']++;
    } elseif (in_array($q['estado'], ['finalizado', 'entregado_policia'], true)) {
        $cuenta_filtro['finalizadas']++;
    } else {
        $cuenta_filtro['en_proceso']++;
    }
}
$equipos = $filtro === 'todas' ? $todos : equipos_de_usuario((int) $cuenta['id'], $filtro, 500);
$paginas = max(1, (int) ceil(count($equipos) / ENTREGAS_POR_PAGINA));
$pagina = max(1, min($paginas, (int) ($_GET['pagina'] ?? 1)));
$equipos = array_slice($equipos, ($pagina - 1) * ENTREGAS_POR_PAGINA, ENTREGAS_POR_PAGINA);

vista_app_abrir(['titulo' => 'Mis entregas', 'activa' => 'entregas']);
?>

<div class="titulo-pagina">
  <h1>Mis entregas</h1>
  <?php if (cuenta_puede_declarar($cuenta)): ?>
  <a class="boton" href="<?= e(url($cuenta['tipo'] === 'empresa' ? 'usuario/entrega-empresa.php' : 'usuario/nueva-entrega.php?nueva=1')) ?>"><?= icono('plus-lg') ?> Nueva entrega</a>
  <?php endif; ?>
</div>

<nav class="filtros" aria-label="Filtrar entregas">
  <?php foreach ($filtros as $clave => $texto): if (!$cuenta_filtro[$clave] && $clave !== 'todas' && $clave !== $filtro) { continue; } ?>
  <a href="<?= e(url('usuario/entregas.php' . ($clave === 'todas' ? '' : '?filtro=' . $clave))) ?>"<?= $filtro === $clave ? ' aria-current="true"' : '' ?>><?= e($texto) ?> <span><?= (int) $cuenta_filtro[$clave] ?></span></a>
  <?php endforeach; ?>
</nav>

<section class="tarjeta" aria-label="Equipos">
  <?php if (!$equipos): ?>
  <div class="vacio">
    <?php if ($filtro === 'todas'): ?>
    <p>Todavía no declaras ningún equipo.</p>
    <?php if (cuenta_puede_declarar($cuenta)): ?>
    <a class="boton" href="<?= e(url($cuenta['tipo'] === 'empresa' ? 'usuario/entrega-empresa.php' : 'usuario/nueva-entrega.php?nueva=1')) ?>">Declarar mi primer equipo</a>
    <?php endif; ?>
    <?php else: ?>
    <p>No tienes entregas en “<?= e($filtros[$filtro]) ?>”.</p>
    <a class="boton boton--secundario" href="<?= e(url('usuario/entregas.php')) ?>">Ver todas</a>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <table class="tabla tabla--fichas">
    <thead>
      <tr>
        <th scope="col">Equipo</th><th scope="col">Sticker</th>
        <th scope="col">Estado</th><th scope="col">Declarado</th><th scope="col"><span class="solo-lectores">Acciones</span></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($equipos as $q): $nombre = equipo_nombre($q); ?>
      <tr>
        <td class="tabla__principal"><a href="<?= e(url('usuario/equipo.php?id=' . (int) $q['id'])) ?>"><?= e($nombre) ?></a><small><?= e($q['categoria']) ?>, <?= $q['modalidad'] === 'donar' ? 'para donar' : 'para ganar puntos' ?><?= $q['pedido'] && in_array($q['estado'], ['con_destino', 'finalizado'], true) ? ' · ' . e($q['pedido']) : '' ?></small></td>
        <td data-etiqueta="Sticker"><?= $q['sticker'] ? '<span class="codigo">' . e($q['sticker']) . '</span>' : 'Sin sticker' ?></td>
        <td><?= vista_estado($q) ?></td>
        <td data-etiqueta="Declarado"><?= e(fecha_cl($q['creado_en'])) ?></td>
        <td class="tabla__acciones">
          <?php if (equipo_se_puede_eliminar($q)): ?>
          <a href="<?= e(url('usuario/sticker.php?equipo=' . (int) $q['id'])) ?>">Vincular<span class="solo-lectores"> sticker a <?= e($nombre) ?></span></a>
          <a class="enlace-peligro" href="<?= e(url('usuario/eliminar-equipo.php?equipo=' . (int) $q['id'])) ?>">Eliminar<span class="solo-lectores"> <?= e($nombre) ?></span></a>
          <?php else: ?>
          <a href="<?= e(url('usuario/equipo.php?id=' . (int) $q['id'])) ?>">Ver<span class="solo-lectores"> <?= e($nombre) ?></span></a>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?= vista_paginas($pagina, $paginas, url('usuario/entregas.php?' . ($filtro === 'todas' ? '' : 'filtro=' . $filtro . '&') . 'pagina='), 'Páginas de entregas') ?>
  <?php endif; ?>
</section>

<p class="migas"><a href="<?= e(url('usuario/ayuda.php#estados')) ?>">Qué significa cada estado</a></p>

<?php vista_app_cerrar(['activa' => 'entregas']);
