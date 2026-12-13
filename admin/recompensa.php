<?php
// -- Crear o editar una recompensa.
/**
 * Crear o editar una recompensa del canje. Las recompensas no se eliminan
 * (pueden tener canjes hechos): se ocultan desmarcando "Visible".
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$id = (int) ($_GET['id'] ?? 0);
$recompensa = $id ? bd_fila('SELECT * FROM recompensa WHERE id = ?', [$id]) : null;

if ($id && !$recompensa) {
    error_pagina(404, 'No encontramos esa recompensa', 'Vuelve a la lista y elige otra.');
}

$v = $recompensa ?? ['nombre' => '', 'descripcion' => '', 'categoria' => '', 'costo' => '', 'puntos' => '', 'icono' => 'gift', 'orden' => 0, 'activo' => 1, 'foto' => null];
$errores = [];

if (es_post()) {
    csrf_verificar();
    foreach (['nombre', 'descripcion', 'categoria', 'costo', 'icono', 'orden'] as $campo) {
        $v[$campo] = mb_substr(entrada($campo), 0, 250);
    }
    $v['activo'] = !empty($_POST['activo']) ? 1 : 0;
    $errores = recompensa_guardar($id ?: null, $v + ['quitar_foto' => !empty($_POST['quitar_foto'])], $_FILES['foto'] ?? null);
    if (!$errores) {
        aviso('exito', $id ? 'Guardaste los cambios de “' . $v['nombre'] . '”.' : 'Creaste la recompensa “' . $v['nombre'] . '”.');
        redirigir('admin/configuracion.php?ver=recompensas');
    }
}

vista_interno_abrir(['titulo' => $id ? 'Editar recompensa' : 'Nueva recompensa', 'activa' => 'configuracion']);
?>

<p class="migas"><a href="<?= e(url('admin/configuracion.php?ver=recompensas')) ?>"><?= icono('arrow-left') ?> Recompensas</a></p>

<div class="titulo-pagina">
  <h1><?= $id ? 'Editar recompensa' : 'Nueva recompensa' ?></h1>
</div>

<?= vista_errores($errores) ?>

<section class="tarjeta">
  <form class="formulario" method="post" enctype="multipart/form-data" action="<?= e(url('admin/recompensa.php' . ($id ? '?id=' . $id : ''))) ?>" novalidate>
    <?= csrf_campo() ?>
    <div class="rejilla-campos rejilla-campos--dos">
      <?= vista_campo(['nombre' => 'nombre', 'etiqueta' => 'Nombre', 'valor' => (string) $v['nombre'], 'error' => $errores['nombre'] ?? null,
          'atributos' => ['maxlength' => 80, 'placeholder' => 'Gift card de $5.000']]) ?>
      <?= vista_campo(['nombre' => 'categoria', 'etiqueta' => 'Categoría', 'valor' => (string) $v['categoria'], 'error' => $errores['categoria'] ?? null,
          'atributos' => ['maxlength' => 40, 'placeholder' => 'Librería']]) ?>
      <div class="campo campo--ancho<?= isset($errores['descripcion']) ? ' campo--error' : '' ?>">
        <label for="campo-descripcion">Descripción</label>
        <input type="text" id="campo-descripcion" name="descripcion" maxlength="200" value="<?= e((string) $v['descripcion']) ?>" required>
        <p class="campo__ayuda">Una línea que diga qué recibe la persona y dónde lo usa.</p>
        <?php if (isset($errores['descripcion'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['descripcion']) ?></p><?php endif; ?>
      </div>
      <?= vista_campo(['nombre' => 'costo', 'etiqueta' => 'Lo que le cuesta a RenuevaTI (CLP)', 'tipo' => 'number', 'valor' => (string) $v['costo'], 'error' => $errores['costo'] ?? null,
          'ayuda' => 'Los puntos se calculan solos: este monto dividido por $' . numero_cl(eco_parametros()['valor_punto']) . '.' . ($id ? ' Hoy cuesta ' . numero_cl((int) $recompensa['puntos']) . ' puntos.' : ''),
          'atributos' => ['min' => 100, 'max' => 10000000]]) ?>
      <?= vista_campo(['nombre' => 'orden', 'etiqueta' => 'Orden en la lista', 'tipo' => 'number', 'valor' => (string) $v['orden'], 'opcional' => true,
          'ayuda' => 'Los números más bajos van primero.', 'atributos' => ['min' => 0, 'max' => 999]]) ?>
      <div class="campo">
        <label for="campo-icono">Ícono</label>
        <select id="campo-icono" name="icono">
          <?php foreach (RECOMPENSA_ICONOS as $clave => $texto): ?>
          <option value="<?= e($clave) ?>"<?= $v['icono'] === $clave ? ' selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="campo__ayuda">Se muestra cuando la recompensa no tiene foto.</p>
      </div>
      <div class="campo<?= isset($errores['foto']) ? ' campo--error' : '' ?>">
        <label for="campo-foto">Foto <span class="campo__opcional">(opcional)</span></label>
        <?php if ($v['foto']): ?><img class="miniatura" src="<?= e(url($v['foto'])) ?>" alt="Foto actual de la recompensa"><?php endif; ?>
        <input type="file" id="campo-foto" name="foto" accept="image/jpeg,image/png,image/webp">
        <p class="campo__ayuda">JPG, PNG o WebP de hasta 4 MB y al menos 300 × 200 píxeles.</p>
        <?php if (isset($errores['foto'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['foto']) ?></p><?php endif; ?>
        <?php if ($v['foto']): ?>
        <span class="casilla"><input type="checkbox" id="quitar_foto" name="quitar_foto" value="1"><label for="quitar_foto">Quitar la foto actual</label></span>
        <?php endif; ?>
      </div>
    </div>
    <div class="casilla">
      <input type="checkbox" id="activo" name="activo" value="1"<?= $v['activo'] ? ' checked' : '' ?>>
      <label for="activo">Visible: se muestra en el sitio y se puede canjear</label>
    </div>
    <div class="fila-botones">
      <button class="boton" type="submit"><?= $id ? 'Guardar cambios' : 'Crear recompensa' ?></button>
      <a class="boton boton--secundario" href="<?= e(url('admin/configuracion.php?ver=recompensas')) ?>">Cancelar</a>
    </div>
  </form>
</section>

<?php vista_interno_cerrar();
