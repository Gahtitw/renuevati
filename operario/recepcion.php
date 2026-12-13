<?php
// -- Recepción en la planta: se lee el sticker de cada equipo que llega en el camión y se anota su peso.
/**
 * O01a · Recepción (CU-20, CU-22; RF-39, RF-40, RF-43).
 * Lista los lotes en traslado, abre uno, lee stickers con el lector o el teclado,
 * guarda la serie leída y el peso, y cierra la recepción del lote.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['operario']);

$errores = [];
$v = ['serie' => '', 'peso' => ''];
$equipo = null;
$lote_id = (int) ($_GET['lote'] ?? 0);

if (es_post()) {
    csrf_verificar();
    $accion = entrada('accion');
    $lote_id = (int) ($_POST['lote'] ?? $lote_id);
    $volver = 'operario/recepcion.php' . ($lote_id ? '?lote=' . $lote_id : '');

    // --- Leer un sticker ---------------------------------------------------
    // -- Cuando el operario lee un sticker: busco el equipo y abro su lote.
    if ($accion === 'leer') {
        $resultado = recepcion_buscar(mb_substr(entrada('codigo'), 0, 80));
        if ($resultado['error']) {
            aviso('error', $resultado['error']);
            redirigir($volver);
        }
        $q = $resultado['equipo'];
        $nombre = equipo_nombre($q);
        switch ($q['estado']) {
            case 'en_traslado':
                redirigir('operario/recepcion.php?lote=' . (int) $q['retiro_id'] . '&equipo=' . (int) $q['id']);
            case 'recibido':
                aviso('info', "{$nombre} ya estaba recibido. Ahora puedes clasificarlo.");
                redirigir('operario/clasificar.php?id=' . (int) $q['id']);
            case 'retenido':
                redirigir('operario/retener.php?id=' . (int) $q['id']);
            case 'declarado':
            case 'en_punto_acopio':
                aviso('alerta', "{$nombre} todavía no sale en un lote confirmado. Pide al administrador que confirme el retiro y vuelve a leerlo.");
                redirigir($volver);
            case 'no_recibido':
                aviso('alerta', "{$nombre} quedó como No recibido al cerrar el lote " . ($q['lote'] ?? '') . '. Regístralo con «Llegó sin sticker».');
                redirigir($volver);
            default:
                aviso('info', "{$nombre} ya pasó por recepción. Búscalo arriba por su sticker para ver en qué está.");
                redirigir($volver);
        }
    }

    // --- Guardar como Recibido (y, si se pidió, pasar a retenerlo) ----------
    // -- Cuando guarda el equipo como recibido (o lo retiene porque algo no calza).
    if ($accion === 'recibir' || $accion === 'recibir_retener') {
        $equipo_id = (int) ($_POST['equipo_id'] ?? 0);
        $v = ['serie' => mb_substr(entrada('serie'), 0, 60), 'peso' => mb_substr(entrada('peso'), 0, 10)];
        $resultado = recepcion_recibir($equipo_id, $v, $actor);
        $errores = $resultado['errores'];

        if (isset($errores['general'])) {
            aviso('error', $errores['general']);
            redirigir($volver);
        }
        if (!$errores) {
            if ($resultado['reporte']) {
                redirigir('operario/retener.php?id=' . $equipo_id . ($lote_id ? '&lote=' . $lote_id : ''));
            }
            if ($accion === 'recibir_retener') {
                redirigir('operario/retener.php?id=' . $equipo_id . ($lote_id ? '&lote=' . $lote_id : ''));
            }
            aviso('exito', 'Equipo recibido. Lee el siguiente sticker.');
            redirigir($volver);
        }
        $_GET['equipo'] = $equipo_id;   // hay errores: se vuelve a mostrar la ficha
    }

    // --- Cerrar la recepción del lote ---------------------------------------
    // -- Cerrar el lote: lo que no se leyó queda «No recibido» y se le avisa al dueño.
    if ($accion === 'cerrar') {
        if (entrada('confirmo') !== '1') {
            aviso('error', 'Marca la casilla para confirmar que revisaste el camión completo.');
            redirigir($volver);
        }
        [$no_recibidos, $error] = recepcion_cerrar($lote_id, $actor);
        if ($error) {
            aviso('error', $error);
        } else {
            aviso('exito', $no_recibidos === 0
                ? 'Recepción cerrada. Llegaron todos los equipos del lote.'
                : 'Recepción cerrada. ' . ($no_recibidos === 1 ? 'Un equipo quedó No recibido y se avisó a su dueño.' : "{$no_recibidos} equipos quedaron No recibido y se avisó a sus dueños."));
        }
        redirigir('operario/recepcion.php');
    }
}

// Equipo que se está recibiendo (viene de leer su sticker).
if (!empty($_GET['equipo'])) {
    $equipo = equipo_recepcion((int) $_GET['equipo']);
    if (!$equipo || $equipo['estado'] !== 'en_traslado') {
        aviso('info', 'Ese equipo ya no está En traslado.');
        redirigir('operario/recepcion.php' . ($lote_id ? '?lote=' . $lote_id : ''));
    }
    $lote_id = (int) $equipo['retiro_id'];
}

$lote = $lote_id ? lote_abierto($lote_id) : null;
if ($lote_id && !$lote && !$equipo) {
    aviso('info', 'Ese lote ya está cerrado o no existe.');
    redirigir('operario/recepcion.php');
}

$lotes = $lote ? [] : lotes_en_traslado();
$faltantes = $lote ? lote_faltantes((int) $lote['id']) : [];
$recibidos = $lote ? lote_recibidos((int) $lote['id']) : [];
$leidos = $lote ? (int) $lote['equipos'] - (int) $lote['faltan'] : 0;

vista_interno_abrir(['titulo' => $lote ? 'Lote ' . $lote['codigo'] : 'Recepción', 'activa' => 'recepcion']);
?>

<div class="titulo-pagina">
  <?php if ($lote): ?>
  <div>
    <p class="migas"><a href="<?= e(url('operario/recepcion.php')) ?>">Recepción</a> / Lote <?= e($lote['codigo']) ?></p>
    <h1>Lote <?= e($lote['codigo']) ?></h1>
  </div>
  <p><?= e(lote_origen($lote)) ?>. Salió del origen el <?= e(fecha_hora_cl($lote['confirmado_en'])) ?>.</p>
  <?php else: ?>
  <h1>Recepción</h1>
  <?php endif; ?>
</div>

<?= vista_ayuda_interna('op-recepcion') ?>

<div class="<?= $lote ? 'dos-columnas' : 'una-columna' ?>">
  <div class="columna">
    <section class="tarjeta" aria-labelledby="leer-titulo">
      <h2 id="leer-titulo">Leer sticker</h2>
      <form class="lector-codigo" method="post" action="<?= e(url('operario/recepcion.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="leer">
        <input type="hidden" name="lote" value="<?= (int) $lote_id ?>">
        <label for="campo-codigo">Código del sticker</label>
        <div class="lector-codigo__fila">
          <input type="text" id="campo-codigo" name="codigo" placeholder="RTI-ST-XXXXXXXX" maxlength="80" autocomplete="off" autocapitalize="characters" spellcheck="false" required<?= $equipo ? '' : ' autofocus' ?>>
          <button class="boton" type="submit"><?= icono('upc-scan') ?> Leer</button>
        </div>
      </form>
      <p><a href="<?= e(url('operario/sin-sticker.php' . ($lote ? '?lote=' . (int) $lote['id'] : ''))) ?>"><?= icono('plus-circle') ?> Llegó un equipo sin sticker</a></p>
    </section>

    <?php if ($equipo): ?>
    <section class="tarjeta tarjeta--destacada" aria-labelledby="equipo-titulo">
      <div class="tarjeta__cabeza">
        <h2 id="equipo-titulo"><?= e(equipo_nombre($equipo)) ?></h2>
        <span class="codigo"><?= e($equipo['sticker']) ?></span>
      </div>
      <dl class="ficha">
        <div><dt>Entrega</dt><dd><?= e($equipo['entrega']) ?> · <?= e(dueno_corto($equipo)) ?></dd></div>
        <div><dt>Categoría declarada</dt><dd><?= e($equipo['categoria']) ?></dd></div>
        <div><dt>Modalidad</dt><dd><?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></dd></div>
        <div><dt>Serie declarada</dt><dd><?= $equipo['serie_declarada'] ? '<span class="codigo">' . e($equipo['serie_declarada']) . '</span>' : 'No la declaró' ?></dd></div>
      </dl>

      <?= vista_errores($errores) ?>
      <form class="formulario" method="post" action="<?= e(url('operario/recepcion.php')) ?>" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="lote" value="<?= (int) $lote_id ?>">
        <input type="hidden" name="equipo_id" value="<?= (int) $equipo['id'] ?>">
        <div class="rejilla-auto">
          <?= vista_campo(['nombre' => 'serie', 'etiqueta' => 'Serie o IMEI leída', 'valor' => $v['serie'], 'error' => $errores['serie'] ?? null, 'opcional' => true,
              'ayuda' => 'La que trae la etiqueta del equipo. Déjala vacía si no tiene.',
              'atributos' => ['maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'autofocus' => true,
                  'data-serie-foto' => true, 'data-serie-declarada' => (string) $equipo['serie_declarada'], 'data-serie-equipo' => (int) $equipo['id'], 'data-serie-comprobar' => url('api/serie.php')]]) ?>
          <?= vista_campo(['nombre' => 'peso', 'etiqueta' => 'Peso (kg)', 'valor' => $v['peso'], 'error' => $errores['peso'] ?? null,
              'ayuda' => 'Con coma o punto, por ejemplo 2,1.',
              'atributos' => ['inputmode' => 'decimal', 'maxlength' => 7, 'autocomplete' => 'off',
                  'data-categoria' => (int) $equipo['categoria_id'], 'data-rangos' => json_encode(alertas_rangos_peso(), JSON_UNESCAPED_UNICODE)]]) ?>
        </div>
        <div class="fila-botones">
          <button class="boton" type="submit" name="accion" value="recibir">Guardar: Recibido</button>
          <button class="boton boton--secundario" type="submit" name="accion" value="recibir_retener">Recibir y retener</button>
          <a href="<?= e(url('operario/recepcion.php' . ($lote_id ? '?lote=' . (int) $lote_id : ''))) ?>">Cancelar</a>
        </div>
        <p class="nota-chica">Si la serie leída es distinta de la declarada se guardan las dos y el técnico lo verá en la ficha. La serie se compara con la lista de equipos reportados.</p>
      </form>
    </section>
    <?php endif; ?>

    <?php if (!$lote): ?>
    <section class="tarjeta" aria-labelledby="lotes-titulo">
      <h2 id="lotes-titulo">Lotes en traslado</h2>
      <?php if (!$lotes): ?>
      <p class="tabla__vacia">No hay lotes en traslado. Cuando el administrador confirme un retiro aparecerá aquí.</p>
      <?php else: ?>
      <div class="tabla-caja">
        <table class="tabla tabla--densa tabla--fichas">
          <thead><tr><th scope="col">Lote</th><th scope="col">Origen</th><th scope="col">Confirmado</th><th scope="col">Leídos</th><th scope="col"><span class="solo-lectores">Abrir</span></th></tr></thead>
          <tbody>
            <?php foreach ($lotes as $l): $ya = (int) $l['equipos'] - (int) $l['faltan']; ?>
            <tr>
              <td class="tabla__principal"><span class="codigo"><?= e($l['codigo']) ?></span></td>
              <td data-etiqueta="Origen"><?= e(lote_origen($l)) ?></td>
              <td data-etiqueta="Confirmado"><?= e(fecha_hora_cl($l['confirmado_en'])) ?></td>
              <td data-etiqueta="Leídos"><?= $ya ?> de <?= (int) $l['equipos'] ?></td>
              <td class="tabla__acciones"><a class="boton boton--secundario boton--chico" href="<?= e(url('operario/recepcion.php?lote=' . (int) $l['id'])) ?>">Abrir<span class="solo-lectores"> el lote <?= e($l['codigo']) ?></span></a></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($lote && $recibidos): ?>
    <section class="tarjeta" aria-labelledby="recibidos-titulo">
      <h2 id="recibidos-titulo">Ya llegaron (<?= $leidos ?>)</h2>
      <div class="tabla-caja">
        <table class="tabla tabla--densa">
          <thead><tr><th scope="col">Sticker</th><th scope="col">Equipo</th><th scope="col">Peso</th><th scope="col">Estado</th></tr></thead>
          <tbody>
            <?php foreach ($recibidos as $q): ?>
            <tr>
              <td><span class="codigo"><?= e($q['sticker'] ?? '—') ?></span></td>
              <td><a href="<?= e(url('interno/equipo.php?id=' . (int) $q['id'])) ?>"><?= e(equipo_nombre($q)) ?></a></td>
              <td><?= $q['peso_kg'] !== null ? e(numero_cl($q['peso_kg'], 2)) . ' kg' : '—' ?></td>
              <td><?= vista_estado_interno($q['estado']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($leidos > count($recibidos)): ?><p class="nota-chica">Se muestran los <?= count($recibidos) ?> más recientes.</p><?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($lote): ?>
  <div class="columna">
    <section class="tarjeta" aria-labelledby="avance-titulo">
      <h2 id="avance-titulo">Avance del lote</h2>
      <p class="avance"><strong><?= $leidos ?></strong> de <?= (int) $lote['equipos'] ?> leídos</p>
      <progress class="avance__barra" value="<?= $leidos ?>" max="<?= max(1, (int) $lote['equipos']) ?>"><?= $leidos ?> de <?= (int) $lote['equipos'] ?></progress>

      <h3>Falta leer (<?= count($faltantes) ?>)</h3>
      <?php if (!$faltantes): ?>
      <p>Llegaron todos los equipos del lote. Ya puedes cerrar la recepción.</p>
      <?php else: ?>
      <ul class="lista-faltantes">
        <?php foreach (array_slice($faltantes, 0, 60) as $q): ?>
        <li><span class="codigo"><?= e($q['sticker'] ?? 'Sin sticker') ?></span> <?= e(equipo_nombre($q)) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php if (count($faltantes) > 60): ?><p class="nota-chica">Y <?= count($faltantes) - 60 ?> más.</p><?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="tarjeta tarjeta--peligro" aria-labelledby="cerrar-titulo">
      <h2 id="cerrar-titulo">Cerrar recepción</h2>
      <?php if ($faltantes): ?>
      <p><?= count($faltantes) === 1 ? 'El equipo que no se leyó quedará' : 'Los ' . count($faltantes) . ' equipos que no se leyeron quedarán' ?> <strong>No recibido</strong> y se avisará por correo a <?= count($faltantes) === 1 ? 'su dueño' : 'sus dueños' ?>. No se puede deshacer.</p>
      <?php else: ?>
      <p>El lote quedará cerrado y dejará de aparecer en Recepción. No se puede deshacer.</p>
      <?php endif; ?>
      <form class="formulario" method="post" action="<?= e(url('operario/recepcion.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="cerrar">
        <input type="hidden" name="lote" value="<?= (int) $lote['id'] ?>">
        <div class="casilla">
          <input type="checkbox" id="campo-confirmo" name="confirmo" value="1" required>
          <label for="campo-confirmo">Revisé el camión completo y no quedan equipos de este lote por bajar.</label>
        </div>
        <button class="boton boton--peligro" type="submit">Cerrar recepción del lote <?= e($lote['codigo']) ?></button>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>

<?php vista_interno_cerrar(['scripts' => ['peso.js', 'serie.js']]);
