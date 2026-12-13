<?php
// -- Detalle de un equipo: su recorrido, el certificado, los puntos y el pasaporte.
/**
 * U04 · Detalle del equipo (CU-14, CU-15, RF-25, RF-26).
 * Muestra el recorrido con la fecha de cada etapa, la foto, los datos del
 * equipo y su certificado de borrado. Un equipo retenido se ve como
 * "En revisión", sin el motivo (RNF-08).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$id = (int) ($_GET['id'] ?? 0);
$equipo = equipo_de_usuario((int) $actor['id'], $id);

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Puede que lo hayas eliminado o que la dirección esté mal escrita.');
}

$final = in_array($equipo['estado'], ESTADOS_FINALES, true);

// Subir o cambiar la foto del equipo.
if (es_post()) {
    csrf_verificar();
    if (limite_superado('foto', 20, 3600)) {
        error_demasiados_intentos();
    }
    limite_anotar('foto');
    $error_foto = isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE
        ? equipo_guardar_foto((int) $actor['id'], $id, $_FILES['foto'])
        : 'Elige una foto antes de enviar.';
    aviso($error_foto ? 'error' : 'exito', $error_foto ?: 'Foto guardada.');
    redirigir('usuario/equipo.php?id=' . $id);
}

$recorrido = equipo_recorrido($equipo);
$nombre = equipo_nombre($equipo);
$serie = $equipo['serie_leida'] ?: $equipo['serie_declarada'];
$destinos = ['reacondicionar_donar' => 'Reacondicionar y donar', 'vender' => 'Vender reacondicionado', 'reciclar' => 'Reciclar'];
$acta = acta_de_equipo($id);   // si ya salió hacia una organización
$puntos = $actor['rol'] === 'persona' && $equipo['modalidad'] === 'ganar_puntos'
    ? bd_fila("SELECT m.puntos + m.bono AS puntos, m.bono, d.estado_equipo, d.precio_estimado, d.costo_reparacion, d.puntos_sugeridos, d.ajuste
                  FROM movimiento_puntos m LEFT JOIN destino d ON d.equipo_id = m.equipo_id WHERE m.equipo_id = ? AND m.estado = 'confirmado'", [$id])
    : null;

vista_app_abrir(['titulo' => $nombre, 'activa' => 'entregas']);
?>

<p class="migas"><a href="<?= e(url('usuario/entregas.php')) ?>"><?= icono('arrow-left') ?> Mis entregas</a></p>

<div class="titulo-pagina">
  <h1><?= e($nombre) ?></h1>
  <?= vista_estado($equipo) ?>
  <p><?= e($equipo['categoria']) ?>, entrega <?= e($equipo['entrega']) ?>. <?= $equipo['sticker'] ? 'Sticker <span class="codigo">' . e($equipo['sticker']) . '</span>.' : 'Todavía sin sticker.' ?></p>
</div>

<?= vista_nota_prueba($equipo) ?>

<?php if ($declarada = equipo_categoria_declarada($id)): ?>
<?= vista_aviso('info', '<strong>Verificamos tu equipo al recibirlo:</strong> es <strong>' . e($equipo['categoria']) . '</strong> (lo declaraste como ' . e($declarada) . ').'
    . ($equipo['modalidad'] === 'ganar_puntos' ? ' Los puntos se calculan según lo que es realmente.' : '')) ?>
<?php endif; ?>

<?php if (equipo_se_puede_eliminar($equipo)): ?>
<?= vista_aviso('alerta', '<strong>Falta el sticker.</strong> En el punto de acopio, toma un sticker de la cinta, pégalo en el equipo y <a href="' . e(url('usuario/sticker.php?equipo=' . $id)) . '">vincúlalo aquí</a>. Si ya no vas a entregarlo, puedes <a href="' . e(url('usuario/eliminar-equipo.php?equipo=' . $id)) . '">eliminarlo</a>.') ?>
<?php elseif ($equipo['estado'] === 'declarado' && $equipo['retiro_solicitud']): ?>
<?= vista_aviso('info', '<strong>Este equipo espera el retiro en tu empresa.</strong> ' . ($equipo['retiro_estado'] === 'programada' ? 'El retiro ya está programado: revisa la fecha en tu panel.' : 'Te avisaremos por correo cuando el retiro esté programado.')) ?>
<?php elseif ($equipo['estado'] === 'retenido'): ?>
<?= vista_aviso('info', '<strong>Este equipo está en revisión.</strong> Te avisaremos por correo cuando haya novedades.') ?>
<?php elseif ($equipo['estado'] === 'entregado_policia'): ?>
<?= vista_aviso('info', '<strong>Proceso cerrado.</strong> Este equipo ya no sigue el recorrido habitual. Si tienes dudas, <a href="' . e(url('contacto.php')) . '">escríbenos</a>.') ?>
<?php elseif ($equipo['estado'] === 'no_recibido'): ?>
<?= vista_aviso('alerta', '<strong>No recibimos este equipo.</strong> No venía en el retiro del punto de acopio. Si lo dejaste en el tacho, <a href="' . e(url('contacto.php')) . '">escríbenos</a> con el código del sticker.') ?>
<?php endif; ?>

<div class="dos-columnas">
  <section class="tarjeta" aria-labelledby="recorrido-titulo">
    <h2 id="recorrido-titulo">Recorrido</h2>
    <ol class="linea">
      <?php foreach ($recorrido as $paso): ?>
      <li class="<?= e($paso['momento']) ?>"<?= $paso['momento'] === 'actual' ? ' aria-current="step"' : '' ?>>
        <span class="linea__marca" aria-hidden="true"></span>
        <?php if ($paso['momento'] === 'actual'): ?><strong><?= e($paso['texto']) ?></strong><?php else: ?><span><?= e($paso['texto']) ?></span><?php endif; ?>
        <?php if ($paso['fecha']): ?>
        <time datetime="<?= e(date('c', strtotime($paso['fecha']))) ?>"><?= e(fecha_hora_cl($paso['fecha'])) ?></time>
        <?php else: ?><span class="solo-lectores">Aún no ocurre</span><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <div class="tarjeta">
    <?php if ($equipo['foto_usuario'] && foto_ruta($equipo['foto_usuario'])): ?>
    <img class="foto-equipo" src="<?= e(url('usuario/foto.php?equipo=' . $id)) ?>" alt="Foto de <?= e($nombre) ?> con su sticker">
    <?php else: ?>
    <div class="foto-equipo foto-equipo--vacia">Sin foto del equipo</div>
    <?php endif; ?>

    <?php if (!$final): ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('usuario/equipo.php?id=' . $id)) ?>" class="formulario">
      <?= csrf_campo() ?>
      <div class="campo">
        <label for="campo-foto"><?= $equipo['foto_usuario'] ? 'Cambiar la foto' : 'Subir una foto del equipo con el sticker' ?></label>
        <input type="file" id="campo-foto" name="foto" accept="image/jpeg,image/png,image/webp" required>
      </div>
      <button class="boton boton--secundario boton--chico" type="submit"><?= icono('upload') ?> Guardar foto</button>
    </form>
    <?php endif; ?>

    <dl class="ficha">
      <div><dt>Serie o IMEI</dt><dd><?= $serie ? '<span class="codigo">' . e($serie) . '</span>' : 'No registrada' ?></dd></div>
      <div><dt>Entregado en</dt><dd><?= $equipo['punto'] ? e($equipo['punto']) . ', ' . e($equipo['punto_comuna']) : ($equipo['canal'] === 'retiro_empresa' ? 'Retiro en la empresa' : 'Aún no se entrega') ?></dd></div>
      <div><dt>Modalidad</dt><dd><?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></dd></div>
      <?php if ($equipo['destino'] && in_array($equipo['estado'], ['con_destino', 'finalizado'], true)): ?>
      <div><dt>Destino</dt><dd><?= e($destinos[$equipo['destino']] ?? $equipo['destino']) ?></dd></div>
      <?php endif; ?>
      <?php if ($equipo['pedido'] && in_array($equipo['estado'], ['con_destino', 'finalizado'], true)): ?>
      <div><dt><?= $acta ? 'Entregado a' : 'Va a' ?></dt><dd><a href="<?= e(url('comunidad.php?pedido=' . (int) $equipo['pedido_id'])) ?>"><?= e($equipo['pedido']) ?></a>, <?= e($equipo['pedido_comuna']) ?></dd></div>
      <?php elseif ($equipo['elegido'] && !$final): ?>
      <div><dt>Quieres ayudar a</dt><dd><?= e($equipo['elegido']) ?><?php if ($equipo['elegido_estado'] !== 'publicado'): ?><small class="ficha__nota">Ese pedido ya terminó: tu equipo irá a quien más lo necesite.</small><?php endif; ?></dd></div>
      <?php endif; ?>
      <?php if ($actor['rol'] === 'persona' && $equipo['modalidad'] === 'ganar_puntos'): ?>
      <div><dt>Puntos</dt><dd><?php if ($puntos): $porque = puntos_explicacion($puntos); ?>+<?= numero_cl($puntos['puntos']) ?> puntos ($<?= numero_cl(puntos_a_pesos((int) $puntos['puntos'])) ?>)<?= $porque !== '' ? '<small class="ficha__nota">' . e(ucfirst($porque)) . '.</small>' : '' ?><?php else: ?>Se suman cuando el técnico define su destino: el <?= (int) eco_parametros()['parte'] ?> % de lo que vale, con un mínimo<?php endif; ?></dd></div>
      <?php endif; ?>
    </dl>

    <?php if ($equipo['certificado']): ?>
    <div class="certificado-caja">
      <h3><?= icono('patch-check-fill') ?> Datos borrados con certificado</h3>
      <p><span class="codigo"><?= e($equipo['certificado']) ?></span>, emitido el <?= e(fecha_cl($equipo['certificado_en'])) ?>.</p>
      <div class="fila-botones">
        <a class="boton boton--chico" href="<?= e(url('usuario/certificado.php?equipo=' . $id)) ?>"><?= icono('file-earmark-arrow-down') ?> Ver y descargar</a>
        <a class="boton boton--secundario boton--chico" href="<?= e(url('verificar.php?codigo=' . $equipo['certificado'])) ?>">Verificación pública</a>
      </div>
    </div>
    <?php elseif (!$equipo['guarda_datos']): ?>
    <div class="certificado-caja certificado-caja--pendiente">
      <h3><?= icono('info-circle') ?> Por qué no hay certificado</h3>
      <p>Este equipo no guarda información, así que no necesita borrado de datos. Se reutiliza o se recuperan sus materiales.</p>
    </div>
    <?php elseif (!$final && $equipo['estado'] !== 'retenido'): ?>
    <div class="certificado-caja certificado-caja--pendiente">
      <h3><?= icono('hourglass-split') ?> Certificado pendiente</h3>
      <p>Estará disponible aquí cuando se borren los datos del equipo. También te avisaremos por correo.</p>
    </div>
    <?php endif; ?>

    <?php if ($acta): ?>
    <div class="certificado-caja">
      <h3><?= icono('box2-heart') ?> <?= $acta['recibida_en'] ? 'Ya está en ' : 'Va en camino a ' ?><?= e($acta['organizacion']) ?></h3>
      <p><?= $acta['recibida_en'] ? 'La organización confirmó que llegó el ' . e(fecha_cl($acta['recibida_en'])) . '.' : 'Salió de la planta el ' . e(fecha_cl($acta['entregada_en'])) . '. Te avisaremos cuando la organización confirme que llegó.' ?></p>
      <?php if ($acta['mensaje']): ?><blockquote class="gracias"><?= icono('chat-quote') ?><p><?= e($acta['mensaje']) ?></p><footer><?= e($acta['organizacion']) ?></footer></blockquote><?php endif; ?>
      <div class="fila-botones">
        <a class="boton boton--secundario boton--chico" href="<?= e(url('comunidad.php?pedido=' . (int) $acta['pedido_id'])) ?>"><?= icono('heart') ?> Ver a quién ayudaste</a>
        <a class="boton boton--secundario boton--chico" href="<?= e(acta_url($acta['codigo'])) ?>"><?= icono('file-earmark-text') ?> Ver el acta</a>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($equipo['estado'] === 'finalizado' && ($pasaporte = pasaporte_de_equipo($id)) && $pasaporte['emitido_en']): ?>
    <div class="certificado-caja">
      <h3><?= icono('qr-code') ?> Su segunda vida tiene pasaporte</h3>
      <p>Tu equipo salió con una etiqueta QR. Quien lo recibió puede ver su historia verificada (cuándo y cómo se borraron los datos, y su destino), sin ningún dato tuyo.</p>
      <div class="fila-botones">
        <a class="boton boton--secundario boton--chico" href="<?= e(pasaporte_url($pasaporte['codigo'])) ?>"><?= icono('box-arrow-up-right') ?> Ver su pasaporte digital</a>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php vista_app_cerrar(['activa' => 'entregas']);
