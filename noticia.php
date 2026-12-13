<?php
// -- Muestra una noticia completa.
/**
 * Noticia completa (CU-03, RF-13). Solo muestra noticias publicadas.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$noticia = $id ? noticia_publicada($id) : null;

if (!$noticia) {
    error_pagina(404, 'No encontramos esa noticia', 'Puede que se haya retirado o que la dirección esté mal escrita.');
}

// El texto se guarda como texto simple. Cada línea en blanco separa un párrafo.
$parrafos = preg_split('/\R{2,}/u', trim($noticia['texto'])) ?: [];

vista_cabecera([
    'titulo' => $noticia['titulo'],
    'descripcion' => $noticia['resumen'],
    'activa' => 'noticias',
]);
?>

<div class="contenedor">
  <article class="articulo pagina-titulo">
    <a class="articulo__volver" href="<?= e(url('noticias.php')) ?>"><?= icono('arrow-left') ?> Todas las noticias</a>
    <p class="noticia-meta">
      <time datetime="<?= e(date('Y-m-d', strtotime($noticia['publicada_en']))) ?>"><?= e(fecha_larga($noticia['publicada_en'])) ?></time>
      <?php if ($noticia['empresa']): ?> | Empresa relacionada: <?= e($noticia['empresa']) ?><?php endif; ?>
    </p>
    <h1><?= e($noticia['titulo']) ?></h1>
    <p class="articulo__resumen"><?= e($noticia['resumen']) ?></p>
    <?php if ($noticia['foto']): ?>
    <img class="articulo__foto" src="<?= e(url($noticia['foto'])) ?>" alt="">
    <?php endif; ?>
    <div class="articulo__texto">
      <?php foreach ($parrafos as $parrafo): ?>
      <p><?= nl2br(e(trim($parrafo))) ?></p>
      <?php endforeach; ?>
    </div>
  </article>
</div>

<?php vista_pie();
