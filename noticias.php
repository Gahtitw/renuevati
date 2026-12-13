<?php
// -- Lista de las noticias publicadas.
/**
 * P07 · Noticias (CU-03, RF-13).
 * Lista las noticias publicadas, de la más nueva a la más antigua.
 */
require __DIR__ . '/app/nucleo/arranque.php';

const NOTICIAS_POR_PAGINA = 6;

$total = noticias_total();
$paginas = max(1, (int) ceil($total / NOTICIAS_POR_PAGINA));
$pagina = max(1, min($paginas, (int) ($_GET['pagina'] ?? 1)));
$noticias = noticias_publicadas(NOTICIAS_POR_PAGINA, ($pagina - 1) * NOTICIAS_POR_PAGINA);

vista_cabecera([
    'titulo' => 'Noticias',
    'descripcion' => 'Donaciones, nuevos puntos de acopio y novedades de RenuevaTI.',
    'activa' => 'noticias',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Noticias</h1>
    <p class="bajada">Donaciones que llegaron a destino, nuevos puntos de acopio y cómo trabajamos.</p>
  </header>

  <?php if (!$noticias): ?>
  <p class="estado-vacio">Todavía no publicamos noticias. Pronto contaremos aquí las donaciones y los nuevos puntos de acopio.</p>
  <?php else: ?>
  <div class="noticias-rejilla noticias-rejilla--pagina">
    <?php foreach ($noticias as $n): ?>
    <?= vista_noticia_tarjeta($n, true, 'h2') ?>
    <?php endforeach; ?>
  </div>
  <?= vista_paginas($pagina, $paginas, url('noticias.php?pagina='), 'Páginas de noticias') ?>
  <?php endif; ?>
</div>

<?php vista_pie();
