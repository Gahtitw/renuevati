<?php
// -- Acopio y retiros: los puntos, los retiros, la ruta del camión y los stickers.
/**
 * A04 · Puntos de acopio, stickers y retiros (CU-38, CU-39, CU-42; RF-31 a RF-38).
 * Cuatro vistas: los puntos, los retiros, la ruta sugerida y los stickers.
 *
 * El campo "accion" dice qué se envió: niveles, programar_punto, cancelar_retiro,
 * confirmar, programar_empresa, cancelar_solicitud, generar_lote o anular.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);

if (es_post()) {
    csrf_verificar();
    $accion = entrada('accion');
    $id = (int) ($_POST['id'] ?? 0);
    $tipo = 'exito';
    $mensaje = '';

    switch ($accion) {
        case 'niveles':
            $guardados = 0;
            foreach ((array) ($_POST['nivel'] ?? []) as $punto_id => $valor) {
                if (is_numeric($valor) && punto_anotar_nivel((int) $punto_id, (int) $valor)) {
                    $guardados++;
                }
            }
            $mensaje = 'Niveles guardados.';
            break;

        case 'programar_punto':
            $error = retiro_programar_punto($id, entrada('fecha'), $actor);
            [$tipo, $mensaje] = $error ? ['error', $error] : ['exito', 'Retiro programado para el ' . fecha_cl(entrada('fecha')) . '.'];
            break;

        case 'cambiar_fecha':
            $error = retiro_reprogramar($id, entrada('fecha'));
            [$tipo, $mensaje] = $error ? ['error', $error] : ['exito', 'El retiro quedó para el ' . fecha_cl(entrada('fecha')) . '.'];
            break;

        case 'cancelar_retiro':
            [$tipo, $mensaje] = retiro_cancelar_punto($id) ? ['exito', 'Retiro cancelado.'] : ['error', 'Ese retiro ya no se puede cancelar.'];
            break;

        case 'confirmar':
            [$cantidad, $error] = retiro_confirmar($id, $actor);
            [$tipo, $mensaje] = $error ? ['error', $error]
                : ['exito', 'Retiro confirmado: ' . $cantidad . ($cantidad === 1 ? ' equipo quedó' : ' equipos quedaron') . ' en traslado.'];
            break;

        case 'programar_empresa':
            $error = retiro_programar_empresa($id, entrada('fecha'), $actor);
            [$tipo, $mensaje] = $error ? ['error', $error]
                : ['exito', 'Retiro programado para el ' . fecha_cl(entrada('fecha')) . '. Cada equipo ya tiene su sticker: descarga las etiquetas y avisamos a la empresa.'];
            break;

        case 'cancelar_solicitud':
            $error = solicitud_retiro_cancelar_admin($id, entrada('motivo'));
            [$tipo, $mensaje] = $error ? ['error', $error] : ['exito', 'Solicitud cancelada. Le enviamos el motivo a la empresa.'];
            break;

        case 'generar_lote':
            [$lote_id, $error] = lote_stickers_crear((int) ($_POST['punto_id'] ?? 0), (int) ($_POST['cantidad'] ?? 0), $actor);
            [$tipo, $mensaje] = $error ? ['error', $error] : ['exito', 'Lote ' . $lote_id . ' generado. Descarga su PDF más abajo, en “Lotes de stickers”.'];
            break;

        case 'anular':
            [$ok, $error] = stickers_anular(entrada('codigo'));
            [$tipo, $mensaje] = $error ? ['error', $error] : ['exito', $ok];
            break;

        case 'programar_ruta':
            // La ruta se vuelve a calcular aquí: no se confía en una lista de puntos enviada por el navegador.
            $estado_puntos = puntos_con_estado(true);
            $ruta = ruta_sugerida($estado_puntos, puntos_prediccion(array_column($estado_puntos, 'id')));
            $programadas = 0;
            $error = null;
            foreach ($ruta['paradas'] ?? [] as $parada) {
                $error = retiro_programar_punto($parada['id'], entrada('fecha'), $actor) ?? $error;
                $programadas += $error === null ? 1 : 0;
            }
            [$tipo, $mensaje] = $programadas > 0
                ? ['exito', 'Ruta programada para el ' . fecha_cl(entrada('fecha')) . ': ' . $programadas . ($programadas === 1 ? ' retiro.' : ' retiros, en el orden sugerido.')]
                : ['error', $error ?? 'No hay puntos para la ruta.'];
            break;
    }
    if ($mensaje !== '') {
        aviso($tipo, $mensaje);
    }
    // Al programar se pasa a «Retiros», donde se confirma; si algo falló, se vuelve a donde estaba.
    $a = in_array($accion, ['generar_lote', 'anular'], true) ? 'stickers' : ($accion === 'niveles' || ($accion === 'programar_punto' && $tipo === 'error') ? 'puntos' : ($accion === 'programar_ruta' && $tipo === 'error' ? 'ruta' : 'retiros'));
    redirigir('admin/logistica.php' . ($a === 'puntos' ? '' : '?ver=' . $a));
}

$puntos = puntos_con_estado();
$predicciones = puntos_prediccion(array_column($puntos, 'id'));
$ruta = ruta_sugerida($puntos, $predicciones);
$programados = retiros_programados();
$solicitudes = array_filter(solicitudes_retiro_abiertas(), fn ($s) => $s['estado'] === 'pendiente');
$lotes = lotes_stickers(12);
$confirmados = retiros_confirmados(8);
$hoy = date('Y-m-d');
$maximo = date('Y-m-d', strtotime('+90 days'));

$por_confirmar = count(array_filter($programados, fn ($r) => $r['fecha_programada'] <= $hoy));
$vistas = [
    'puntos'   => ['Puntos', url('admin/logistica.php'), count(array_filter($puntos, fn ($p) => $p['activo'] && $p['requiere'] && !$p['retiro_id']))],
    'retiros'  => ['Retiros', url('admin/logistica.php?ver=retiros'), $por_confirmar + count($solicitudes)],
    'ruta'     => ['Ruta', url('admin/logistica.php?ver=ruta')],
    'stickers' => ['Stickers', url('admin/logistica.php?ver=stickers')],
];
$ver = isset($vistas[$_GET['ver'] ?? '']) ? $_GET['ver'] : 'puntos';

vista_interno_abrir(['titulo' => 'Acopio y retiros', 'activa' => 'logistica', 'mapa' => $ver === 'ruta' && $ruta !== null]);
?>

<div class="titulo-pagina">
  <h1>Acopio y retiros</h1>
  <?php if ($ver === 'puntos'): ?><a class="boton boton--secundario" href="<?= e(url('admin/punto.php')) ?>"><?= icono('plus-lg') ?> Nuevo punto</a><?php endif; ?>
  <?php if ($ver === 'ruta'): ?><a class="boton boton--secundario" href="<?= e(url('admin/gemelo.php')) ?>"><?= icono('boxes') ?> Gemelo digital</a><?php endif; ?>
</div>

<?= vista_ayuda_interna('adm-logistica') ?>

<?= vista_pestanas('Acopio y retiros', $vistas, $ver) ?>

<?php if ($ver === 'puntos'): ?>
<section class="tarjeta" aria-labelledby="puntos-titulo">
  <h2 class="solo-lectores" id="puntos-titulo">Puntos de acopio</h2>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Punto</th><th scope="col">Nivel</th><th scope="col">Esperando</th><th scope="col">Estado</th><th scope="col">Retiro</th></tr></thead>
      <tbody>
        <?php foreach ($puntos as $p): ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('admin/punto.php?id=' . (int) $p['id'])) ?>"><?= e($p['nombre']) ?></a><small><?= e($p['comuna']) ?></small></td>
          <td data-etiqueta="Nivel">
            <span class="nivel">
              <label class="solo-lectores" for="nivel-<?= (int) $p['id'] ?>">Nivel de <?= e($p['nombre']) ?>, en porcentaje</label>
              <input class="campo-chico campo-chico--corto" form="form-niveles" type="number" id="nivel-<?= (int) $p['id'] ?>" name="nivel[<?= (int) $p['id'] ?>]" min="0" max="100" value="<?= (int) $p['nivel_pct'] ?>"> %
            </span>
            <?php $pr = $predicciones[(int) $p['id']] ?? null; ?>
            <?php if (isset($pr['fecha']) && $p['activo'] && !$p['retiro_id']): ?>
            <small class="nivel__dato nivel__dato--prediccion"><?= $p['sensor_llave'] ? icono('broadcast') : icono('graph-up-arrow') ?> <?= e(prediccion_texto($pr)) ?></small>
            <?php elseif ($pr): ?>
            <small class="nivel__dato"><?= $p['sensor_llave'] ? icono('broadcast') . ' ' : '' ?><?= e(LECTURA_ORIGENES[$pr['ultima']['origen']] ?? '') ?> · <?= e(hace_texto($pr['ultima']['creado_en'])) ?></small>
            <?php endif; ?>
          </td>
          <td data-etiqueta="Esperando"><?= (int) $p['esperando'] ?> <?= (int) $p['esperando'] === 1 ? 'equipo' : 'equipos' ?></td>
          <td>
            <?php if (!$p['activo']): ?><span class="estado">Inactivo</span>
            <?php elseif ($p['retiro_id']): ?><span class="estado estado--proceso">Retiro el <?= e(fecha_cl($p['fecha_programada'])) ?></span>
            <?php elseif ($p['requiere']): ?><span class="estado estado--alerta">Requiere retiro: <?= e($p['motivo']) ?></span>
            <?php else: ?><span class="estado estado--ok">Al día</span><?php endif; ?>
          </td>
          <td>
            <?php if ($p['activo'] && !$p['retiro_id']): ?>
            <form class="acciones acciones--fila" method="post" action="<?= e(url('admin/logistica.php')) ?>">
              <?= csrf_campo() ?>
              <input type="hidden" name="accion" value="programar_punto">
              <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <label class="solo-lectores" for="fecha-punto-<?= (int) $p['id'] ?>">Fecha del retiro de <?= e($p['nombre']) ?></label>
              <input class="campo-chico campo-chico--fecha" type="date" id="fecha-punto-<?= (int) $p['id'] ?>" name="fecha" min="<?= $hoy ?>" max="<?= $maximo ?>" required>
              <button class="boton <?= $p['requiere'] ? '' : 'boton--secundario ' ?>boton--chico" type="submit">Programar</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form class="fila-botones" id="form-niveles" method="post" action="<?= e(url('admin/logistica.php')) ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="niveles">
    <button class="boton boton--secundario boton--chico" type="submit">Guardar niveles</button>
    <span class="nota-chica">Requiere retiro con nivel de <?= (int) parametro('nivel_retiro', '80') ?> % o más, o equipos esperando hace <?= (int) parametro('dias_sin_retiro', '14') ?> días.</span>
  </form>
</section>

<?php elseif ($ver === 'ruta'): ?>
<?php if (!$ruta): ?>
<section class="tarjeta"><p class="tabla__vacia">Ningún punto necesita retiro hoy ni en los próximos <?= RUTA_DIAS_ANTICIPO ?> días: no hay ruta que proponer.</p></section>
<?php else: $paradas = count($ruta['paradas']); ?>
<section class="tarjeta" aria-labelledby="ruta-titulo">
  <div class="tarjeta__cabeza">
    <h2 id="ruta-titulo">Ruta sugerida para el próximo retiro</h2>
    <p class="nota-chica"><?= $paradas ?> <?= $paradas === 1 ? 'parada' : 'paradas' ?> · <?= e(numero_cl($ruta['km'], 1)) ?> km · unas <?= e(intdiv($ruta['minutos'], 60) . ' h ' . str_pad((string) ($ruta['minutos'] % 60), 2, '0', STR_PAD_LEFT)) ?> min</p>
  </div>
  <div class="ruta">
    <div class="ruta__mapa" data-ruta-mapa role="img" aria-label="Mapa de la ruta sugerida desde la planta por los puntos de acopio">
      <p class="nota-chica">El mapa necesita JavaScript. El orden de las paradas está en la lista.</p>
    </div>
    <ol class="ruta__paradas">
      <li class="ruta__planta"><?= icono('building') ?> Sale de <?= e($ruta['planta']['nombre']) ?></li>
      <?php foreach ($ruta['paradas'] as $i => $parada): ?>
      <li<?= $parada['anticipado'] ? ' class="ruta__parada--anticipada"' : '' ?>>
        <span class="ruta__numero" aria-hidden="true"><?= $i + 1 ?></span>
        <div>
          <strong><?= e($parada['nombre']) ?></strong>
          <small><?= e($parada['comuna']) ?> · a <?= e(numero_cl($parada['tramo_km'], 1)) ?> km · <?= (int) $parada['nivel'] ?> % · <?= (int) $parada['esperando'] ?> <?= (int) $parada['esperando'] === 1 ? 'equipo' : 'equipos' ?></small>
          <small class="<?= $parada['anticipado'] ? 'ruta__anticipado' : 'ruta__ahora' ?>"><?= $parada['anticipado'] ? icono('graph-up-arrow') . ' Anticipado: ' . e(mb_strtolower(prediccion_texto($predicciones[$parada['id']]))) : icono('exclamation-circle') . ' ' . e($parada['motivo']) ?></small>
        </div>
      </li>
      <?php endforeach; ?>
      <li class="ruta__planta"><?= icono('building') ?> Vuelve a la planta</li>
    </ol>
  </div>
  <p class="nota-chica">Es el orden que recorre la menor distancia: <?= e(numero_cl($ruta['km'], 1)) ?> km<?= $ruta['ahorro_pct'] > 0 ? ', ' . (int) $ruta['ahorro_pct'] . ' % menos que visitarlos en el orden de la lista (' . e(numero_cl($ruta['km_lista'], 1)) . ' km)' : '' ?>. Incluye los que lo requerirán en los próximos <?= RUTA_DIAS_ANTICIPO ?> días. Distancias estimadas.</p>
  <form class="fila-botones" method="post" action="<?= e(url('admin/logistica.php')) ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="programar_ruta">
    <label for="fecha-ruta">Fecha de la ruta</label>
    <input class="campo-chico campo-chico--fecha" type="date" id="fecha-ruta" name="fecha" min="<?= $hoy ?>" max="<?= $maximo ?>" value="<?= $hoy ?>" required>
    <button class="boton boton--chico" type="submit"><?= icono('truck') ?> Programar la ruta completa</button>
  </form>
  <script type="application/json" id="ruta-datos"><?= json_encode([
      'planta' => $ruta['planta'],
      'paradas' => array_map(fn ($x) => ['nombre' => $x['nombre'], 'comuna' => $x['comuna'], 'lat' => $x['lat'], 'lng' => $x['lng'],
          'anticipado' => $x['anticipado'], 'nivel' => $x['nivel']], $ruta['paradas']),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</section>
<?php endif; ?>

<?php elseif ($ver === 'retiros'): ?>
  <section class="tarjeta" aria-labelledby="programados-titulo">
    <h2 id="programados-titulo">Programados</h2>
    <?php if (!$programados): ?>
    <p class="tabla__vacia">No hay retiros programados.</p>
    <?php else: ?>
    <div class="tabla-caja">
      <table class="tabla tabla--densa tabla--fichas">
        <thead><tr><th scope="col">Retiro</th><th scope="col">Fecha</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($programados as $r): ?>
          <tr>
            <td class="tabla__principal"><span class="codigo"><?= e($r['codigo']) ?></span> <?= $r['tipo'] === 'punto' ? 'Punto: ' . e($r['punto']) : 'Empresa: ' . e($r['razon_social']) ?>
              <small><?= (int) $r['equipos'] ?> <?= (int) $r['equipos'] === 1 ? 'equipo' : 'equipos' ?> por retirar</small></td>
            <td data-etiqueta="Fecha">
              <?= e(fecha_cl($r['fecha_programada'])) ?>
              <?php if ($r['fecha_programada'] < $hoy): ?><span class="estado estado--alerta">Atrasado</span><?php endif; ?>
              <details class="cambiar-fecha">
                <summary>Cambiar fecha<span class="solo-lectores"> del retiro <?= e($r['codigo']) ?></span></summary>
                <form method="post" action="<?= e(url('admin/logistica.php')) ?>">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="cambiar_fecha">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <label class="solo-lectores" for="fecha-retiro-<?= (int) $r['id'] ?>">Nueva fecha del retiro <?= e($r['codigo']) ?></label>
                  <input class="campo-chico campo-chico--fecha" type="date" id="fecha-retiro-<?= (int) $r['id'] ?>" name="fecha" min="<?= $hoy ?>" max="<?= $maximo ?>" value="<?= e(max($r['fecha_programada'], $hoy)) ?>" required>
                  <button class="boton boton--secundario boton--chico" type="submit">Guardar</button>
                </form>
              </details>
            </td>
            <td>
              <form class="acciones" method="post" action="<?= e(url('admin/logistica.php')) ?>">
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <?php if ($r['fecha_programada'] <= $hoy): ?>
                <button class="boton boton--chico" type="submit" name="accion" value="confirmar">Confirmar retiro</button>
                <?php endif; ?>
                <?php if ($r['tipo'] === 'punto'): ?>
                <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="cancelar_retiro">Cancelar</button>
                <?php else: ?>
                <a class="boton boton--secundario boton--chico" href="<?= e(url('admin/etiquetas-pdf.php?solicitud=' . (int) $r['solicitud_id'])) ?>" target="_blank" rel="noopener"><?= icono('file-earmark-pdf') ?> Etiquetas</a>
                <?php endif; ?>
              </form>
              <?php if ($r['tipo'] !== 'punto'): ?>
              <details class="cambiar-fecha">
                <summary>Cancelar<span class="solo-lectores"> el retiro de <?= e($r['razon_social']) ?></span></summary>
                <form method="post" action="<?= e(url('admin/logistica.php')) ?>">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="cancelar_solicitud">
                  <input type="hidden" name="id" value="<?= (int) $r['solicitud_id'] ?>">
                  <label class="solo-lectores" for="motivo-ret-<?= (int) $r['id'] ?>">Motivo para cancelar el retiro de <?= e($r['razon_social']) ?></label>
                  <input class="campo-chico" type="text" id="motivo-ret-<?= (int) $r['id'] ?>" name="motivo" maxlength="255" placeholder="Motivo" required>
                  <button class="boton boton--secundario boton--chico" type="submit">Cancelar el retiro</button>
                </form>
              </details>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <p class="nota-chica">Se confirma el día en que pasa el camión: ahí se crea el lote y sus equipos quedan En traslado.</p>
  </section>

  <?php if ($solicitudes): ?>
  <section class="tarjeta solicitudes-retiro" aria-labelledby="solicitudes-titulo">
    <h2 id="solicitudes-titulo">Solicitudes de empresas por programar</h2>
    <div class="tabla-caja">
      <table class="tabla tabla--densa tabla--fichas">
        <thead><tr><th scope="col">Empresa</th><th scope="col">Preferidas</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($solicitudes as $s): ?>
          <tr>
            <td class="tabla__principal"><?= e($s['razon_social']) ?><small><?= (int) $s['equipos'] ?> equipos · <?= e($s['entrega']) ?> · <?= e($s['direccion']) ?></small></td>
            <td data-etiqueta="Preferidas"><?= e(fecha_cl($s['fecha_preferida_1'])) ?><?= $s['fecha_preferida_2'] ? ' o ' . e(fecha_cl($s['fecha_preferida_2'])) : '' ?>
            </td>
            <td>
              <div class="acciones">
                <form method="post" action="<?= e(url('admin/logistica.php')) ?>">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="programar_empresa">
                  <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <label class="solo-lectores" for="fecha-sol-<?= (int) $s['id'] ?>">Fecha del retiro de <?= e($s['razon_social']) ?></label>
                  <input class="campo-chico campo-chico--fecha" type="date" id="fecha-sol-<?= (int) $s['id'] ?>" name="fecha" min="<?= $hoy ?>" max="<?= $maximo ?>" value="<?= e(max($s['fecha_preferida_1'], $hoy)) ?>" required>
                  <button class="boton boton--chico" type="submit">Programar</button>
                </form>
                <form method="post" action="<?= e(url('admin/logistica.php')) ?>">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="cancelar_solicitud">
                  <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <label class="solo-lectores" for="motivo-sol-<?= (int) $s['id'] ?>">Motivo para cancelar la solicitud de <?= e($s['razon_social']) ?></label>
                  <input class="campo-chico" type="text" id="motivo-sol-<?= (int) $s['id'] ?>" name="motivo" maxlength="255" placeholder="Motivo si cancelas">
                  <button class="boton boton--secundario boton--chico" type="submit">Cancelar</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="nota-chica">Al programar, cada equipo recibe un sticker y a la empresa le llega la fecha por correo.</p>
  </section>
  <?php endif; ?>

<?php if ($confirmados): ?>
<details class="plegable">
  <summary><h2>Últimos retiros confirmados</h2></summary>
  <div class="plegable__cuerpo">
    <div class="tabla-caja">
        <table class="tabla tabla--densa">
          <thead><tr><th scope="col">Lote</th><th scope="col">Origen</th><th scope="col">Equipos</th></tr></thead>
          <tbody>
            <?php foreach ($confirmados as $c): ?>
            <tr>
              <td><span class="codigo"><?= e($c['codigo']) ?></span><br><small><?= e(fecha_cl($c['confirmado_en'])) ?></small></td>
              <td><?= e($c['tipo'] === 'punto' ? $c['punto'] : $c['razon_social']) ?></td>
              <td><?= (int) $c['equipos'] ?><br><small><?= $c['recepcion_cerrada_en'] ? 'Recepción cerrada' : 'En camino o en recepción' ?></small></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
  </div>
</details>
<?php endif; ?>

<?php else: ?>
  <section class="tarjeta" aria-labelledby="lote-titulo">
    <h2 id="lote-titulo">Generar lote de stickers</h2>
    <form class="formulario" method="post" action="<?= e(url('admin/logistica.php')) ?>" data-una-vez>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="generar_lote">
      <div class="rejilla-campos rejilla-campos--dos">
        <div class="campo">
          <label for="campo-punto">Punto de destino</label>
          <select id="campo-punto" name="punto_id" required>
            <option value="">Elige un punto</option>
            <?php foreach ($puntos as $p): if (!$p['activo']) { continue; } ?>
            <option value="<?= (int) $p['id'] ?>"><?= e($p['nombre']) ?> (<?= e($p['comuna']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <?= vista_campo(['nombre' => 'cantidad', 'etiqueta' => 'Cantidad', 'tipo' => 'number', 'valor' => '48', 'ayuda' => 'Entre 1 y 500. Una hoja trae 24.',
            'atributos' => ['min' => 1, 'max' => 500]]) ?>
      </div>
      <button class="boton" type="submit">Generar lote</button>
    </form>

  </section>

  <section class="tarjeta" aria-labelledby="lotes-titulo">
    <h2 id="lotes-titulo">Lotes</h2>
    <?php if (!$lotes): ?>
    <p class="tabla__vacia">Todavía no hay lotes.</p>
    <?php else: ?>
    <div class="tabla-caja">
      <table class="tabla tabla--densa">
        <thead><tr><th scope="col">Lote</th><th scope="col">Punto</th><th scope="col">Libres</th><th scope="col"><span class="solo-lectores">PDF</span></th></tr></thead>
        <tbody>
          <?php foreach ($lotes as $l): ?>
          <tr>
            <td><?= (int) $l['id'] ?><br><small><?= e(fecha_cl($l['creado_en'])) ?></small></td>
            <td><?= e($l['punto'] ?? 'Sin punto') ?></td>
            <td><?= (int) $l['libres'] ?> de <?= (int) $l['cantidad'] ?><?= $l['anulados'] ? '<br><small>' . (int) $l['anulados'] . ' anulados</small>' : '' ?></td>
            <td class="tabla__acciones"><a href="<?= e(url('admin/stickers-pdf.php?lote=' . (int) $l['id'])) ?>" target="_blank" rel="noopener">PDF<span class="solo-lectores"> del lote <?= (int) $l['id'] ?></span></a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <details class="plegable">
    <summary><h2>Anular stickers</h2> <small>Uno, o los que quedan libres de un lote</small></summary>
    <div class="plegable__cuerpo">
      <form class="formulario" method="post" action="<?= e(url('admin/logistica.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="anular">
        <?= vista_campo(['nombre' => 'codigo', 'etiqueta' => 'Código de sticker o número de lote',
            'atributos' => ['id' => 'campo-anular', 'placeholder' => 'RTI-ST-XXXXXXXX o 12', 'maxlength' => 30, 'autocomplete' => 'off']]) ?>
        <button class="boton boton--secundario" type="submit">Anular</button>
      </form>
    </div>
  </details>
<?php endif; ?>

<?php vista_interno_cerrar(['mapa' => $ver === 'ruta' && $ruta !== null, 'scripts' => $ver === 'ruta' && $ruta ? ['ruta.js'] : []]);
