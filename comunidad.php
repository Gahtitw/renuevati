<?php
// -- Esta es la página de Ayuda a la comunidad: las escuelas y organizaciones que piden equipos y cómo va cada pedido.
/**
 * Ayuda a la comunidad (página pública): qué organizaciones necesitan equipos, cómo va cada pedido y qué ya
 * llegó. Con ?pedido=ID muestra un pedido con sus entregas, cada equipo con su pasaporte digital.
 * Nunca muestra quién donó ni los datos de contacto de la organización.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$id = (int) ($_GET['pedido'] ?? 0);
if ($id > 0) {
    $p = pedido_publico($id);
    if (!$p) {
        error_pagina(404, 'No encontramos ese pedido', 'Puede que ya se haya cerrado. Mira los que siguen abiertos en la página de la comunidad.');
    }
    $abierto = $p['estado'] === 'publicado';
    $actas = actas_de_pedido($id);
    $fondo = fondo_pedido($id);
    [$tipo, $icono_tipo] = PEDIDO_TIPOS[$p['tipo']] ?? PEDIDO_TIPOS['otra'];
    $candidatos = $abierto ? reparto_candidatos() : [];

    vista_cabecera([
        'titulo' => $p['organizacion'],
        'descripcion' => recortar($p['motivo'], 150),
        'activa' => 'comunidad',
    ]);
    ?>

<div class="contenedor">
  <header class="pagina-titulo">
    <a class="articulo__volver" href="<?= e(url('comunidad.php')) ?>"><?= icono('arrow-left') ?> Ayuda a la comunidad</a>
    <h1><?= e($p['organizacion']) ?></h1>
    <p class="bajada"><?= icono($icono_tipo) ?> <?= e($tipo) ?> en <?= e($p['comuna']) ?>. Los usarán <?= $p['personas'] == 1 ? '1 persona' : numero_cl($p['personas']) . ' personas' ?>.</p>
  </header>

  <div class="pedido-detalle">
    <div class="pedido-detalle__cuerpo">
      <section class="panel" aria-labelledby="para-titulo">
        <h2 id="para-titulo">Para qué los necesitan</h2>
        <p class="pedido-detalle__motivo"><?= e($p['motivo']) ?></p>
        <div class="pedido__avances"><?= implode('', array_map('vista_avance', $p['items'])) ?></div>
      </section>

      <section aria-labelledby="llego-titulo">
        <h2 id="llego-titulo"><?= $actas ? 'Lo que ya llegó' : 'Todavía no hay entregas' ?></h2>
        <?php if (!$actas): ?>
        <p class="estado-vacio"><?= $abierto ? 'Cuando salga el primer equipo, aquí verás cuál fue y podrás revisar su historia.' : 'Este pedido terminó sin entregas.' ?></p>
        <?php else: ?>
        <div class="entregas-lista">
          <?php foreach ($actas as $a): ?>
          <article class="entrega">
            <header class="entrega__cabeza">
              <div>
                <h3><?= e(mb_strtoupper(mb_substr(acta_resumen($a['equipos']), 0, 1)) . mb_substr(acta_resumen($a['equipos']), 1)) ?></h3>
                <p>Entregado el <?= e(fecha_larga($a['entregada_en'])) ?>. <a class="codigo" href="<?= e(acta_url($a['codigo'])) ?>"><?= e($a['codigo']) ?></a></p>
              </div>
              <?php if ($a['recibida_en']): ?>
              <span class="etiqueta"><?= icono('patch-check') ?> La organización confirmó que llegó</span>
              <?php else: ?>
              <span class="etiqueta etiqueta--ambar"><?= icono('hourglass-split') ?> Falta que la organización lo confirme</span>
              <?php endif; ?>
            </header>
            <?php if ($a['mensaje'] && !$a['mensaje_oculto']): ?>
            <blockquote class="gracias"><?= icono('chat-quote') ?><p><?= e($a['mensaje']) ?></p><footer><?= e($a['organizacion']) ?></footer></blockquote>
            <?php endif; ?>
            <ul class="entrega__equipos">
              <?php foreach ($a['equipos'] as $q): ?>
              <li><span><?= e(equipo_nombre($q)) ?></span><?php if ($q['pasaporte']): ?> <a href="<?= e(pasaporte_url($q['pasaporte'])) ?>"><?= icono('qr-code') ?> Ver su historia<span class="solo-lectores"> (<?= e(equipo_nombre($q)) ?>)</span></a><?php endif; ?></li>
              <?php endforeach; ?>
            </ul>
          </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </section>
    </div>

    <aside class="pedido-detalle__lado">
      <?php if ($abierto): ?>
      <section class="panel panel--suave" aria-labelledby="ayudar-titulo">
        <h2 id="ayudar-titulo">Cómo ayudar</h2>
        <ul class="ayudar">
          <li><strong>Dona un equipo.</strong> Al declararlo queda destinado a este pedido. Borramos tus datos con certificado y te avisamos cuando llegue.</li>
          <li><strong>Dona tus puntos.</strong> Pagan la reparación de los equipos que van a esta organización.</li>
        </ul>
        <div class="pedido__acciones"><?= vista_pedido_botones($p, false) ?></div>
      </section>
      <?php else: ?>
      <section class="panel panel--suave" aria-labelledby="fin-titulo">
        <h2 id="fin-titulo"><?= $p['estado'] === 'completo' ? 'Este pedido ya se completó' : 'Este pedido se cerró' ?></h2>
        <p><?= $p['terminado_en'] ? 'El ' . e(fecha_larga($p['terminado_en'])) . '. ' : '' ?>Gracias a quienes ayudaron. Hay otras organizaciones que todavía necesitan equipos.</p>
        <a class="boton" href="<?= e(url('comunidad.php')) ?>">Ver los pedidos abiertos</a>
      </section>
      <?php endif; ?>

      <section class="panel" aria-labelledby="fondo-titulo">
        <h2 id="fondo-titulo">Puntos donados</h2>
        <?php if ($fondo['aportado'] > 0): ?>
        <dl class="fondo">
          <div><dt>Donó la gente</dt><dd>$<?= numero_cl($fondo['aportado']) ?></dd></div>
          <div><dt>Ya pagó reparaciones por</dt><dd>$<?= numero_cl($fondo['usado']) ?></dd></div>
          <div><dt>Queda para las próximas</dt><dd>$<?= numero_cl($fondo['saldo']) ?></dd></div>
        </dl>
        <p class="nota">Si sobra cuando el pedido se complete, ayuda a reparar los equipos de otros pedidos.</p>
        <?php else: ?>
        <p>Nadie ha donado puntos todavía. Cada punto vale $<?= numero_cl(eco_parametros()['valor_punto']) ?> y ayuda a reparar los equipos de este pedido.</p>
        <?php endif; ?>
      </section>
    </aside>
  </div>

  <?php if ($abierto): ?>
  <details class="plegable reparto-explica">
    <summary><h2>Cómo se decide a quién va cada equipo</h2> <small>Las reglas y la cuenta de hoy</small></summary>
    <div class="plegable__cuerpo">
    <?= vista_reparto_reglas() ?>
    <?php foreach ($p['items'] as $i): if (empty($candidatos[$i['categoria_id']]) || $i['faltan'] === 0) { continue; } $orden = reparto_ordenar($candidatos[$i['categoria_id']]); ?>
    <details class="reparto-explica__hoy">
      <summary>Si hoy alguien dona <?= e(categoria_contar($i['categoria'], 1)) ?> sin elegir pedido, va a <strong><?= e($orden[0]['organizacion']) ?></strong></summary>
      <?= vista_reparto_tabla($orden, $orden[0]['id']) ?>
    </details>
    <?php endforeach; ?>
    </div>
  </details>
  <?php endif; ?>
</div>

<?php
    vista_pie();
    exit;
}

// --- Lista de pedidos --------------------------------------------------------
$abiertos = pedidos_lista(['publicado']);
$recientes = actas_recientes(3);
$cifras = comunidad_cifras();
$comunas = pedido_comunas();
$por_comuna = [];
foreach ($abiertos as $p) {
    $por_comuna[$p['comuna']][] = ['id' => (int) $p['id'], 'nombre' => $p['organizacion'], 'faltan' => (int) $p['faltan'], 'url' => url('comunidad.php?pedido=' . (int) $p['id'])];
}
ksort($por_comuna);
$mapa = [];
foreach ($por_comuna as $comuna => $pedidos) {
    if (isset($comunas[$comuna])) {
        $mapa[] = ['comuna' => $comuna, 'lat' => $comunas[$comuna][0], 'lng' => $comunas[$comuna][1], 'pedidos' => $pedidos];
    }
}

vista_cabecera([
    'titulo' => 'Ayuda a la comunidad',
    'descripcion' => 'Escuelas, juntas de vecinos y otras organizaciones que necesitan equipos. Dona el tuyo o tus puntos y mira cuándo llega.',
    'activa' => 'comunidad',
    'mapa' => (bool) $mapa,
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Ayuda a la comunidad</h1>
    <p class="bajada">Escuelas, juntas de vecinos y otras organizaciones piden los equipos que necesitan. Dona el tuyo o tus puntos y mira cuándo llega.<?= $cifras['equipos'] > 0 ? ' Ya entregamos <strong>' . numero_cl($cifras['equipos']) . '</strong>, que usan ' . numero_cl($cifras['personas']) . ' personas.' : '' ?></p>
    <div class="fila-botones">
      <a class="boton boton--grande" href="<?= e(url('pedir-ayuda.php')) ?>"><?= icono('megaphone') ?> Pedir equipos para mi comunidad</a>
      <a class="boton boton--secundario boton--grande" href="<?= e(url('seguir-pedido.php')) ?>">Ya hice un pedido</a>
    </div>
  </header>
</div>

<section class="seccion seccion--suave comunidad-abiertos" aria-labelledby="abiertos-titulo">
  <div class="contenedor">
    <header class="seccion__cabeza seccion__cabeza--fila">
      <h2 id="abiertos-titulo">Quién necesita equipos hoy</h2>
      <?php if (count($por_comuna) > 1): ?>
      <div class="campo comunidad-filtro">
        <label for="filtro-comuna">Comuna</label>
        <select id="filtro-comuna" data-comunidad-filtro>
          <option value="">Todas</option>
          <?php foreach ($por_comuna as $comuna => $pedidos): ?><option value="<?= e($comuna) ?>"><?= e($comuna) ?> (<?= count($pedidos) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
    </header>

    <?php if (!$abiertos): ?>
    <p class="estado-vacio">Por ahora no hay pedidos abiertos. Si tu organización necesita equipos, <a href="<?= e(url('pedir-ayuda.php')) ?>">cuéntanos</a>.</p>
    <?php else: ?>
    <div class="comunidad-rejilla">
      <div class="pedidos" data-comunidad-lista>
        <?php foreach ($abiertos as $p): ?>
        <?= vista_pedido_tarjeta($p, true) ?>
        <?php endforeach; ?>
        <p class="estado-vacio" data-comunidad-vacio hidden>No hay pedidos abiertos en esa comuna.</p>
      </div>
      <?php if ($mapa): ?>
      <div class="comunidad-mapa">
        <div class="puntos__mapa" data-comunidad-mapa>El mapa necesita JavaScript. Los pedidos están en la lista.</div>
        <p class="nota">Cada marca está en el centro de la comuna, no en la dirección de la organización.</p>
        <script type="application/json" id="comunidad-datos"><?= json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($recientes): ?>
<section class="seccion" aria-labelledby="llegaron-titulo">
  <div class="contenedor">
    <header class="seccion__cabeza">
      <h2 id="llegaron-titulo">Lo que ya llegó</h2>
    </header>
    <div class="llegaron">
      <?php foreach ($recientes as $a): $resumen = acta_resumen($a['equipos']); ?>
      <article class="llegada">
        <p class="llegada__fecha"><time datetime="<?= e(date('Y-m-d', strtotime($a['entregada_en']))) ?>"><?= e(fecha_larga($a['entregada_en'])) ?></time><?php if ($a['recibida_en']): ?> · <span class="llegada__ok"><?= icono('patch-check') ?> confirmada</span><?php endif; ?></p>
        <h3><a href="<?= e(url('comunidad.php?pedido=' . (int) $a['pedido_id'])) ?>"><?= e($a['organizacion']) ?></a></h3>
        <p><?= e(mb_strtoupper(mb_substr($resumen, 0, 1)) . mb_substr($resumen, 1)) ?> en <?= e($a['comuna']) ?>.</p>
        <?php if ($a['mensaje'] && !$a['mensaje_oculto']): ?>
        <blockquote class="gracias"><?= icono('chat-quote') ?><p><?= e($a['mensaje']) ?></p></blockquote>
        <?php endif; ?>
        <p><a href="<?= e(acta_url($a['codigo'])) ?>">Ver el acta <span class="codigo"><?= e($a['codigo']) ?></span></a></p>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<div class="contenedor comunidad-mas">
  <div class="plegables">
    <details class="plegable">
      <summary><h2>Cómo funciona</h2> <small>Desde que piden hasta que llega</small></summary>
      <div class="plegable__cuerpo">
        <ol class="lista-simple">
          <li>La organización pide con un formulario y confirma su correo. Revisamos que exista antes de publicar.</li>
          <li>Donas un equipo para ese pedido, o tus puntos, que pagan las reparaciones.</li>
          <li>Borramos los datos con certificado, lo reparamos si hace falta y sale con su pasaporte digital.</li>
          <li>La entrega queda en un acta firmada que la organización confirma. Te avisamos por correo.</li>
        </ol>
      </div>
    </details>
    <details class="plegable">
      <summary><h2>Cómo se decide a quién va cada equipo</h2> <small>Una división que cualquiera puede comprobar</small></summary>
      <div class="plegable__cuerpo">
        <?= vista_reparto_reglas() ?>
        <p>Si el técnico elige otro pedido, tiene que escribir por qué y queda en el registro.</p>
      </div>
    </details>
  </div>
</div>

<?php vista_pie(['mapa' => (bool) $mapa, 'scripts' => ['comunidad.js']]);
