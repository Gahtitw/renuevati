<?php
// -- Lista de noticias para el administrador.
/**
 * A08 · Noticias (CU-41, RF-67): lista de noticias publicadas y borradores.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador', ['administrador']);
$noticias = noticias_admin();

vista_interno_abrir(['titulo' => 'Noticias', 'activa' => 'noticias']);
?>

<div class="titulo-pagina">
  <h1>Noticias</h1>
  <a class="boton" href="<?= e(url('admin/noticia.php')) ?>"><?= icono('plus-lg') ?> Nueva noticia</a>
</div>

<?= vista_ayuda_interna('adm-noticias') ?>

<section class="tarjeta" aria-label="Lista de noticias">
  <?php if (!$noticias): ?>
  <p class="tabla__vacia">Todavía no hay noticias. Las publicadas aparecen en el inicio y en la página Noticias del sitio.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Título</th><th scope="col">Empresa</th><th scope="col">Fecha</th><th scope="col">Estado</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($noticias as $n): ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('admin/noticia.php?id=' . (int) $n['id'])) ?>"><?= e($n['titulo']) ?></a><small><?= $n['foto'] ? 'Con foto' : 'Sin foto' ?></small></td>
          <td data-etiqueta="Empresa"><?= e($n['empresa'] ?? 'Ninguna') ?></td>
          <td data-etiqueta="Fecha"><?= $n['publicada_en'] ? e(fecha_cl($n['publicada_en'])) : 'Sin publicar' ?></td>
          <td><?= $n['estado'] === 'publicada' ? '<span class="estado estado--ok">Publicada</span>' : '<span class="estado">Borrador</span>' ?></td>
          <td class="tabla__acciones">
            <a href="<?= e(url('admin/noticia.php?id=' . (int) $n['id'])) ?>">Editar<span class="solo-lectores"> <?= e($n['titulo']) ?></span></a>
            <?php if ($n['estado'] === 'publicada'): ?><a href="<?= e(url('noticia.php?id=' . (int) $n['id'])) ?>" target="_blank" rel="noopener">Ver en el sitio</a><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
