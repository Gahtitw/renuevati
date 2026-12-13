<?php
// -- El operario confirma qué equipo llegó, o corrige la categoría.
/**
 * O01b · Clasificación (CU-23, RF-46).
 * El operario verifica que el equipo sea lo que declaró el dueño y, si no lo es,
 * corrige la categoría (queda registrado). Si guarda datos pasa a Por diagnosticar;
 * si no, directo a Por definir destino.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['operario']);
$id = (int) (es_post() ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0));
$equipo = equipo_recepcion($id);

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Vuelve a Pendientes de clasificar y elígelo de la lista.');
}
if ($equipo['estado'] === 'retenido') {
    redirigir('operario/retener.php?id=' . $id);
}
if ($equipo['estado'] !== 'recibido') {
    aviso('info', equipo_nombre($equipo) . ' ya no está en Recibido: no hay nada que clasificar.');
    redirigir('operario/pendientes.php');
}

$categorias = categorias();
$iconos = ['Computador' => 'laptop', 'Celular o tablet' => 'phone', 'Pantalla' => 'display', 'Audio' => 'headphones',
           'Periférico' => 'keyboard', 'Cables' => 'plug', 'Otro' => 'box-seam'];
$elegida = (int) $equipo['categoria_id'];
$error = null;

if (es_post()) {
    csrf_verificar();
    $elegida = (int) ($_POST['categoria_id'] ?? 0);
    $resultado = equipo_clasificar($id, $elegida, $actor);
    $error = $resultado['error'];
    if (!$error) {
        aviso('exito', ($resultado['corregida'] ? 'Categoría corregida: se declaró como ' . $resultado['anterior'] . ' y es ' . $resultado['categoria'] . '. ' : 'Categoría confirmada. ')
            . equipo_nombre($equipo) . ' quedó ' . ($resultado['estado'] === 'por_diagnosticar' ? 'Por diagnosticar: pasa al técnico.' : 'Por definir destino: no guarda datos.'));
        redirigir('operario/pendientes.php');
    }
}

$con_datos = array_column(array_filter($categorias, fn ($c) => $c['guarda_datos']), 'nombre');
// Lo que se declaró: lo escribió el dueño, o el operario si el equipo llegó sin sticker (donación anónima).
$declarada_id = (int) $equipo['categoria_id'];
$quien_declaro = empty($equipo['usuario_id']) ? 'Al registrarlo en recepción se anotó como' : ($equipo['dueno_tipo'] === 'empresa' ? 'La empresa lo declaró como' : 'El dueño lo declaró como');
$series_distintas = $equipo['serie_leida'] && $equipo['serie_declarada'] && $equipo['serie_leida'] !== $equipo['serie_declarada'];

vista_interno_abrir(['titulo' => 'Clasificar ' . equipo_nombre($equipo), 'activa' => 'pendientes']);
?>

<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url('operario/pendientes.php')) ?>">Pendientes de clasificar</a> / Clasificación</p>
    <h1><?= e(equipo_nombre($equipo)) ?></h1>
  </div>
  <?= vista_estado_interno($equipo['estado']) ?>
  <p>Sticker <span class="codigo"><?= e($equipo['sticker'] ?? 'sin sticker') ?></span><?= $equipo['peso_kg'] !== null ? ' · ' . e(numero_cl($equipo['peso_kg'], 2)) . ' kg' : '' ?> · Entrega <?= e($equipo['entrega']) ?> · <?= e(dueno_corto($equipo)) ?></p>
</div>

<?= vista_ayuda_interna('op-clasificar') ?>

<?= vista_alertas_equipo($id) ?>

<div class="dos-columnas">
  <section class="tarjeta" aria-labelledby="clasificar-titulo">
    <h2 id="clasificar-titulo">Verifica qué equipo es</h2>

    <div class="declarado">
      <span class="declarado__icono"><?= icono($iconos[$equipo['categoria']] ?? 'box-seam') ?></span>
      <div>
        <p class="declarado__quien"><?= e($quien_declaro) ?></p>
        <p class="declarado__categoria"><?= e($equipo['categoria']) ?><?= trim((string) $equipo['marca_modelo']) !== '' ? ' <span>· ' . e($equipo['marca_modelo']) . '</span>' : '' ?></p>
      </div>
    </div>

    <p>Mira el equipo que tienes en la mano. Si calza con lo declarado, confírmalo. Si es otra cosa (por ejemplo, se declaró un computador y llegó un audífono), elige la categoría correcta: la corrección queda registrada y la ven el técnico y el dueño.</p>

    <form class="formulario" method="post" action="<?= e(url('operario/clasificar.php')) ?>" data-verificar-categoria data-declarada="<?= $declarada_id ?>" data-declarada-nombre="<?= e($equipo['categoria']) ?>">
      <?= csrf_campo() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <fieldset class="grupo<?= $error ? ' grupo--error' : '' ?>">
        <legend>¿Qué es en realidad?</legend>
        <div class="chips">
          <?php foreach ($categorias as $c): ?>
          <label>
            <input type="radio" name="categoria_id" value="<?= (int) $c['id'] ?>" data-nombre="<?= e($c['nombre']) ?>"<?= $elegida === (int) $c['id'] ? ' checked' : '' ?> required>
            <span><?= icono($iconos[$c['nombre']] ?? 'box-seam') ?> <?= e($c['nombre']) ?><?= (int) $c['id'] === $declarada_id ? ' <small>declarado</small>' : '' ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <?php if ($error): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($error) ?></p><?php endif; ?>
      </fieldset>

      <?= str_replace('class="aviso aviso--alerta"', 'class="aviso aviso--alerta" data-correccion' . ($elegida === $declarada_id ? ' hidden' : ''), vista_aviso('alerta', '<span data-correccion-texto>Vas a corregir la categoría.</span> Quedará registrado con tu usuario y el dueño verá la categoría corregida en su equipo.')) ?>

      <?= vista_aviso('info', '<strong>' . e(implode(' y ', $con_datos)) . '</strong> guardan datos: van a <strong>Por diagnosticar</strong>. Las demás categorías van directo a <strong>Por definir destino</strong>.') ?>

      <div class="fila-botones">
        <button class="boton" type="submit" data-boton-verificar>Confirmar categoría</button>
        <a class="boton boton--secundario" href="<?= e(url('operario/retener.php?id=' . $id)) ?>">Retener equipo</a>
      </div>
      <p class="nota-chica">Cada acción queda registrada con tu usuario.</p>
    </form>
  </section>

  <div class="columna">
    <section class="tarjeta" aria-labelledby="datos-titulo">
      <h2 id="datos-titulo">Lo que se sabe del equipo</h2>
      <dl class="ficha">
        <div><dt>Modalidad</dt><dd><?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></dd></div>
        <div><dt>Serie declarada</dt><dd><?= $equipo['serie_declarada'] ? '<span class="codigo">' . e($equipo['serie_declarada']) . '</span>' : 'No la declaró' ?></dd></div>
        <div><dt>Serie leída</dt><dd><?= $equipo['serie_leida'] ? '<span class="codigo">' . e($equipo['serie_leida']) . '</span>' : 'No se anotó' ?></dd></div>
        <?php if ($equipo['lote']): ?><div><dt>Lote</dt><dd><span class="codigo"><?= e($equipo['lote']) ?></span></dd></div><?php endif; ?>
      </dl>
      <?php if ($series_distintas): ?>
      <?= vista_aviso('alerta', 'La serie leída es distinta de la declarada. Quedaron guardadas las dos y el técnico lo verá en la ficha.') ?>
      <?php endif; ?>
    </section>

    <?php // Con fotos, la IA revisa la primera y la compara con lo declarado (assets/js/vision.js). ?>
    <section class="tarjeta" aria-labelledby="fotos-titulo"<?= $equipo['foto_usuario'] || $equipo['foto_recepcion'] ? ' data-vision data-vision-radios="categoria_id" data-vision-declarada="' . e($equipo['categoria']) . '"' : '' ?>>
      <h2 id="fotos-titulo">Fotos</h2>
      <?php if (!$equipo['foto_usuario'] && !$equipo['foto_recepcion']): ?>
      <p class="foto-equipo foto-equipo--vacia">Este equipo no tiene fotos.</p>
      <?php endif; ?>
      <?php if ($equipo['foto_usuario']): ?>
      <figure class="foto-ficha">
        <img class="foto-equipo" src="<?= e(url('interno/foto.php?equipo=' . $id . '&cual=usuario')) ?>" alt="Foto que subió la persona al vincular el sticker" loading="lazy" data-vision-imagen>
        <figcaption>Foto que subió la persona</figcaption>
      </figure>
      <?php endif; ?>
      <?php if ($equipo['foto_recepcion']): ?>
      <figure class="foto-ficha">
        <img class="foto-equipo" src="<?= e(url('interno/foto.php?equipo=' . $id . '&cual=recepcion')) ?>" alt="Foto tomada en recepción" loading="lazy" data-vision-imagen>
        <figcaption>Foto tomada en recepción</figcaption>
      </figure>
      <?php endif; ?>
      <?php if ($equipo['foto_usuario'] || $equipo['foto_recepcion']): ?>
      <div data-vision-resultado role="status"></div>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php vista_interno_cerrar(['scripts' => ['vision.js']]);
