<?php
// -- Crear o editar una noticia.
/**
 * Crear o editar una noticia (CU-41, RF-67): título, resumen, texto, foto y
 * empresa relacionada (opcional). Se guarda como borrador o se publica.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$id = (int) ($_GET['id'] ?? 0);
$noticia = $id ? bd_fila('SELECT * FROM noticia WHERE id = ?', [$id]) : null;

if ($id && !$noticia) {
    error_pagina(404, 'No encontramos esa noticia', 'Vuelve a la lista y elige otra.');
}

$v = $noticia ? $noticia + ['publicar' => $noticia['estado'] === 'publicada']
              : ['titulo' => '', 'resumen' => '', 'texto' => '', 'empresa_id' => null, 'foto' => null, 'publicar' => false];
$errores = [];

if (es_post()) {
    csrf_verificar();
    $v['titulo'] = mb_substr(entrada('titulo'), 0, 300);
    $v['resumen'] = mb_substr(entrada('resumen'), 0, 600);
    $v['texto'] = mb_substr((string) ($_POST['texto'] ?? ''), 0, 25000);
    $v['empresa_id'] = (int) ($_POST['empresa_id'] ?? 0) ?: null;
    $v['publicar'] = !empty($_POST['publicar']);
    $errores = noticia_guardar($id ?: null, $v + ['quitar_foto' => !empty($_POST['quitar_foto'])], $_FILES['foto'] ?? null, $actor);
    if (!$errores) {
        aviso('exito', $v['publicar'] ? 'Noticia publicada: ya se ve en el sitio.' : 'Noticia guardada como borrador: todavía no se ve en el sitio.');
        redirigir('admin/noticias.php');
    }
}

$empresas = empresas_para_noticia();

vista_interno_abrir(['titulo' => $id ? 'Editar noticia' : 'Nueva noticia', 'activa' => 'noticias']);
?>

<p class="migas"><a href="<?= e(url('admin/noticias.php')) ?>"><?= icono('arrow-left') ?> Noticias</a></p>

<div class="titulo-pagina">
  <h1><?= $id ? 'Editar noticia' : 'Nueva noticia' ?></h1>
</div>

<?= vista_errores($errores) ?>

<section class="tarjeta">
  <form class="formulario" method="post" enctype="multipart/form-data" action="<?= e(url('admin/noticia.php' . ($id ? '?id=' . $id : ''))) ?>" novalidate>
    <?= csrf_campo() ?>
    <?= vista_campo(['nombre' => 'titulo', 'etiqueta' => 'Título', 'valor' => (string) $v['titulo'], 'error' => $errores['titulo'] ?? null, 'atributos' => ['maxlength' => 150]]) ?>
    <?= vista_campo(['nombre' => 'resumen', 'etiqueta' => 'Resumen', 'valor' => (string) $v['resumen'], 'error' => $errores['resumen'] ?? null,
        'ayuda' => 'Una o dos frases. Se muestra en el inicio y en la lista de noticias (máximo 300 caracteres).', 'atributos' => ['maxlength' => 300]]) ?>
    <div class="campo<?= isset($errores['texto']) ? ' campo--error' : '' ?>">
      <label for="campo-texto">Texto</label>
      <textarea id="campo-texto" name="texto" rows="12" required aria-describedby="campo-texto-ayuda"><?= e((string) $v['texto']) ?></textarea>
      <p class="campo__ayuda" id="campo-texto-ayuda">Texto simple. Deja una línea en blanco para separar los párrafos.</p>
      <?php if (isset($errores['texto'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['texto']) ?></p><?php endif; ?>
    </div>

    <div class="rejilla-campos rejilla-campos--dos">
      <div class="campo<?= isset($errores['foto']) ? ' campo--error' : '' ?>">
        <label for="campo-foto">Foto <span class="campo__opcional">(opcional)</span></label>
        <?php if ($v['foto']): ?><img class="miniatura" src="<?= e(url($v['foto'])) ?>" alt="Foto actual de la noticia"><?php endif; ?>
        <input type="file" id="campo-foto" name="foto" accept="image/jpeg,image/png,image/webp">
        <p class="campo__ayuda">JPG, PNG o WebP de hasta 4 MB. Se ve mejor una foto horizontal.</p>
        <?php if (isset($errores['foto'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['foto']) ?></p><?php endif; ?>
        <?php if ($v['foto']): ?>
        <span class="casilla"><input type="checkbox" id="quitar_foto" name="quitar_foto" value="1"><label for="quitar_foto">Quitar la foto actual</label></span>
        <?php endif; ?>
      </div>
      <div class="campo<?= isset($errores['empresa_id']) ? ' campo--error' : '' ?>">
        <label for="campo-empresa">Empresa relacionada <span class="campo__opcional">(opcional)</span></label>
        <select id="campo-empresa" name="empresa_id">
          <option value="">Ninguna</option>
          <?php foreach ($empresas as $emp): ?>
          <option value="<?= (int) $emp['id'] ?>"<?= (int) $v['empresa_id'] === (int) $emp['id'] ? ' selected' : '' ?>><?= e($emp['razon_social']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errores['empresa_id'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['empresa_id']) ?></p><?php endif; ?>
      </div>
    </div>

    <div class="casilla">
      <input type="checkbox" id="publicar" name="publicar" value="1"<?= $v['publicar'] ? ' checked' : '' ?>>
      <label for="publicar">Publicada: se ve en el sitio. Sin marcar, queda como borrador.</label>
    </div>
    <div class="fila-botones">
      <button class="boton" type="submit">Guardar</button>
      <a class="boton boton--secundario" href="<?= e(url('admin/noticias.php')) ?>">Cancelar</a>
    </div>
  </form>
</section>

<?php vista_interno_cerrar();
