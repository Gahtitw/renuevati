<?php
// -- Registrar un equipo que llegó sin sticker.
/**
 * O01d · Equipo sin sticker (CU-21; RF-41, RF-42).
 * Registra un equipo que llegó sin sticker. Si su serie calza con un equipo
 * declarado que aún no llega, se asocia a esa entrega; si no, queda como
 * donación anónima. Con ?listo=ID muestra el sticker que hay que pegarle.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['operario']);
$lote_id = (int) ($_GET['lote'] ?? $_POST['lote'] ?? 0);
$volver = 'operario/recepcion.php' . ($lote_id && lote_abierto($lote_id) ? '?lote=' . $lote_id : '');

$categorias = categorias();
$iconos = ['Computador' => 'laptop', 'Celular o tablet' => 'phone', 'Pantalla' => 'display', 'Audio' => 'headphones',
           'Periférico' => 'keyboard', 'Cables' => 'plug', 'Otro' => 'box-seam'];
$v = ['categoria_id' => 0, 'marca_modelo' => '', 'serie' => '', 'peso' => '', 'sticker_libre' => ''];
$errores = [];

if (es_post()) {
    csrf_verificar();
    if (limite_superado('sin_sticker', 120, 3600)) {
        error_demasiados_intentos();
    }
    $v = [
        'categoria_id'  => (int) ($_POST['categoria_id'] ?? 0),
        'marca_modelo'  => mb_substr(entrada('marca_modelo'), 0, 200),
        'serie'         => mb_substr(entrada('serie'), 0, 60),
        'peso'          => mb_substr(entrada('peso'), 0, 10),
        'sticker_libre' => mb_substr(entrada('sticker_libre'), 0, 80),
    ];
    $resultado = equipo_sin_sticker_registrar($v, $_FILES['foto'] ?? null, $actor);
    $errores = $resultado['errores'];

    if (!$errores) {
        limite_anotar('sin_sticker');
        if ($resultado['reporte']) {
            aviso('info', 'El equipo quedó registrado con el sticker ' . $resultado['sticker'] . '. Pégaselo antes de guardarlo.');
            redirigir('operario/retener.php?id=' . $resultado['equipo_id'] . ($lote_id ? '&lote=' . $lote_id : ''));
        }
        if ($resultado['asociado']) {
            aviso('exito', 'Coincide con ' . $resultado['asociado'] . '. Quedó asociado a esa entrega y su sticker anterior se anuló.');
        }
        redirigir('operario/sin-sticker.php?listo=' . $resultado['equipo_id'] . ($lote_id ? '&lote=' . $lote_id : ''));
    }
}

// --- Resultado: el sticker que hay que pegarle -------------------------------
$listo = !empty($_GET['listo']) ? equipo_recepcion((int) $_GET['listo']) : null;
if (!empty($_GET['listo']) && (!$listo || !$listo['sticker'])) {
    redirigir('operario/sin-sticker.php');
}

if ($listo) {
    $interno = str_starts_with($listo['sticker'], 'RTI-IN-');
    vista_interno_abrir(['titulo' => 'Equipo registrado', 'activa' => 'sin-sticker']);
    ?>
<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url($volver)) ?>">Recepción</a> / Equipo sin sticker</p>
    <h1>Equipo registrado</h1>
  </div>
  <?= vista_estado_interno($listo['estado']) ?>
</div>

<?= vista_ayuda_interna('op-sin-sticker') ?>

<section class="tarjeta">
  <div class="resultado">
    <span class="resultado__icono"><?= icono('check-lg') ?></span>
    <h2><?= e(equipo_nombre($listo)) ?></h2>
    <p class="etiqueta-codigo"><span><?= $interno ? 'Sticker interno' : 'Sticker' ?></span><strong><?= e($listo['sticker']) ?></strong></p>
    <?php if ($listo['canal'] === 'anonima'): ?>
    <p>Quedó como <strong>donación anónima</strong>: sin dueño, puntos ni correos. Entrega <?= e($listo['entrega']) ?>.</p>
    <?php else: ?>
    <p>Quedó asociado a la entrega <strong><?= e($listo['entrega']) ?></strong> de <?= e(rtrim(dueno_corto($listo), '.')) ?>.</p>
    <?php endif; ?>
    <p><?= $interno ? 'Imprime el sticker y pégalo en el equipo antes de dejarlo en la bandeja.' : 'El equipo ya trae pegado ese sticker: no hay que imprimir nada.' ?></p>
    <div class="fila-botones">
      <?php if ($interno): ?>
      <a class="boton" href="<?= e(url('operario/sticker-pdf.php?equipo=' . (int) $listo['id'])) ?>" target="_blank" rel="noopener"><?= icono('printer') ?> Imprimir sticker</a>
      <?php endif; ?>
      <?php if ($listo['estado'] === 'recibido'): ?>
      <a class="boton boton--secundario" href="<?= e(url('operario/clasificar.php?id=' . (int) $listo['id'])) ?>">Clasificar ahora</a>
      <?php endif; ?>
      <a class="boton boton--secundario" href="<?= e(url('operario/sin-sticker.php' . ($lote_id ? '?lote=' . $lote_id : ''))) ?>">Registrar otro</a>
      <a href="<?= e(url($volver)) ?>">Volver a Recepción</a>
    </div>
  </div>
</section>
    <?php
    vista_interno_cerrar();
    exit;
}

vista_interno_abrir(['titulo' => 'Equipo sin sticker', 'activa' => 'sin-sticker']);
?>

<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url($volver)) ?>">Recepción</a> / Equipo sin sticker</p>
    <h1>Equipo sin sticker</h1>
  </div>
  <p>Para equipos que llegan sin sticker, con el sticker roto o ilegible, o con uno que nunca se vinculó.</p>
</div>

<div class="dos-columnas">
  <section class="tarjeta" aria-labelledby="registrar-titulo">
    <h2 id="registrar-titulo">Registrar el equipo</h2>
    <?= vista_errores($errores) ?>
    <form class="formulario" method="post" action="<?= e(url('operario/sin-sticker.php')) ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="lote" value="<?= $lote_id ?>">

      <fieldset class="grupo<?= isset($errores['categoria_id']) ? ' grupo--error' : '' ?>">
        <legend>Categoría</legend>
        <div class="chips">
          <?php foreach ($categorias as $c): ?>
          <label>
            <input type="radio" name="categoria_id" value="<?= (int) $c['id'] ?>" data-categoria="<?= e($c['nombre']) ?>"<?= (int) $v['categoria_id'] === (int) $c['id'] ? ' checked' : '' ?> required>
            <span><?= icono($iconos[$c['nombre']] ?? 'box-seam') ?> <?= e($c['nombre']) ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <?php if (isset($errores['categoria_id'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['categoria_id']) ?></p><?php endif; ?>
      </fieldset>

      <?= vista_campo(['nombre' => 'marca_modelo', 'etiqueta' => 'Marca y modelo, si se ve', 'valor' => $v['marca_modelo'], 'error' => $errores['marca_modelo'] ?? null,
          'opcional' => true, 'atributos' => ['maxlength' => 120, 'placeholder' => 'Notebook Lenovo T14', 'autocomplete' => 'off']]) ?>

      <div class="rejilla-auto">
        <?= vista_campo(['nombre' => 'serie', 'etiqueta' => 'N° de serie o IMEI, si se ve', 'valor' => $v['serie'], 'error' => $errores['serie'] ?? null, 'opcional' => true,
            'ayuda' => 'Con la serie buscamos si alguien ya lo había declarado.',
            'atributos' => ['maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false',
                'data-serie-foto' => true, 'data-serie-comprobar' => url('api/serie.php')]]) ?>
        <?= vista_campo(['nombre' => 'peso', 'etiqueta' => 'Peso (kg)', 'valor' => $v['peso'], 'error' => $errores['peso'] ?? null,
            'ayuda' => 'Con coma o punto, por ejemplo 2,1.', 'atributos' => ['inputmode' => 'decimal', 'maxlength' => 7, 'autocomplete' => 'off',
                'data-rangos' => json_encode(alertas_rangos_peso(), JSON_UNESCAPED_UNICODE)]]) ?>
      </div>

      <div class="campo<?= isset($errores['foto']) ? ' campo--error' : '' ?>" data-vision data-vision-radios="categoria_id" data-vision-elegir>
        <label for="campo-foto">Foto del equipo <span class="campo__opcional">(opcional)</span></label>
        <div class="foto-subir">
          <div class="foto-subir__vista" data-foto-vista><?= icono('image') ?></div>
          <div>
            <input type="file" id="campo-foto" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" data-foto-campo data-vision-foto aria-describedby="campo-foto-ayuda">
            <p id="campo-foto-ayuda">JPG, PNG o WebP de hasta 6 MB. Al tomarla, la IA reconoce el equipo y sugiere la categoría.</p>
          </div>
        </div>
        <div data-vision-resultado role="status"></div>
        <?php if (isset($errores['foto'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['foto']) ?></p><?php endif; ?>
      </div>

      <div class="campo--sticker">
        <?= vista_campo(['nombre' => 'sticker_libre', 'etiqueta' => 'Trae un sticker libre: usar ese código', 'valor' => $v['sticker_libre'], 'error' => $errores['sticker_libre'] ?? null,
            'opcional' => true, 'ayuda' => 'Solo si viene pegado un sticker que nunca se vinculó. Si lo dejas vacío se genera un sticker interno para imprimir.',
            'atributos' => ['maxlength' => 80, 'placeholder' => 'RTI-ST-XXXXXXXX', 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false']]) ?>
      </div>

      <div class="fila-botones">
        <button class="boton" type="submit">Guardar y generar sticker</button>
        <a href="<?= e(url($volver)) ?>">Cancelar</a>
      </div>
    </form>
  </section>

  <section class="tarjeta" aria-labelledby="que-pasa-titulo">
    <h2 id="que-pasa-titulo">Qué pasa al guardar</h2>
    <dl class="explicacion">
      <dt>Si la serie calza con un equipo declarado que aún no llega</dt>
      <dd>Se asocia a la entrega de esa persona o empresa, queda Recibido y su sticker anterior se anula.</dd>
      <dt>Si no calza o no tiene serie</dt>
      <dd>Queda como donación anónima, en modalidad Donar: sin dueño, puntos ni correos.</dd>
      <dt>Si coincide con un equipo reportado</dt>
      <dd>Queda Retenido de inmediato y se avisa al supervisor.</dd>
    </dl>
    <p class="nota-chica">El sticker interno parte con <span class="codigo">RTI-IN-</span> y se imprime en una etiqueta con su código QR.</p>
  </section>
</div>

<?php vista_interno_cerrar(['scripts' => ['cuenta.js', 'vision.js', 'peso.js', 'serie.js']]);
