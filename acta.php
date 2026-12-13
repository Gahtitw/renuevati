<?php
// -- Esta es la página que abre el QR del acta: muestra qué equipos recibió una organización y comprueba la firma.
/**
 * Acta de entrega a la comunidad (página pública). La abre el QR del acta impresa: muestra qué equipos recibió una
 * organización, comprueba la firma digital y su anclaje en el registro encadenado, y enlaza el pasaporte de cada
 * equipo. Nunca muestra quién donó ni quién recibió. Con pdf=1 entrega el acta para imprimir.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$entrada = mb_substr(entrada('codigo'), 0, 40);
$estado = 'inicial';   // inicial | formato | no_encontrada | alterada | valida
$v = null;
if ($entrada !== '') {
    if (limite_superado('verificar_acta', 30, 300)) {
        error_demasiados_intentos();
    }
    limite_anotar('verificar_acta');
    $codigo = acta_codigo_normalizar($entrada);
    if ($codigo === '') {
        $estado = 'formato';
    } else {
        $v = acta_verificar($codigo);
        $estado = $v['estado'] === 'no_existe' ? 'no_encontrada' : $v['estado'];
    }
    if ($estado === 'valida') {
        if (entrada('pdf') === '1') {
            pdf_enviar(acta_pdf($v), 'Acta-' . $codigo . '.pdf');
        }
        if (entrada('descargar') === 'contenido') {
            firma_enviar_archivo($v['contenido'], $codigo . '.txt', 'text/plain; charset=utf-8');
        }
        if (entrada('descargar') === 'firma') {
            firma_enviar_archivo($v['firma'], $codigo . '.firma', 'application/octet-stream');
        }
    }
}
$a = $v['acta'] ?? null;
$enlace = fn (string $extra): string => url('acta.php?codigo=' . rawurlencode($a['codigo'] ?? '') . '&' . $extra);

vista_cabecera(['titulo' => $a && $estado === 'valida' ? 'Acta ' . $a['codigo'] : 'Acta de entrega',
    'descripcion' => 'Comprueba qué equipos entregó RenuevaTI a una organización de la comunidad.', 'activa' => 'comunidad', 'indexar' => false]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Acta de entrega</h1>
    <p class="bajada">Qué equipos recibió una organización de la comunidad. Escanea el QR del acta o escribe su código.</p>
  </header>

  <div class="verificar">
    <?php if ($estado !== 'valida'): ?>
    <form class="verificar__form" method="get" action="<?= e(url('acta.php')) ?>">
      <?= vista_campo(['nombre' => 'codigo', 'etiqueta' => 'Código del acta', 'valor' => $entrada, 'ayuda' => 'Empieza con RTI-D- y tiene 8 letras o números.',
          'atributos' => ['placeholder' => 'RTI-D-XXXXXXXX', 'maxlength' => 40, 'autocomplete' => 'off', 'spellcheck' => 'false', 'autocapitalize' => 'characters']]) ?>
      <button class="boton boton--grande" type="submit"><?= icono('patch-check') ?> Comprobar</button>
    </form>
    <?php endif; ?>

    <?php if ($estado === 'valida'): ?>
    <section class="certificado pasaporte" aria-labelledby="resultado-titulo">
      <div class="certificado__cabeza">
        <h2 id="resultado-titulo"><?= icono('patch-check-fill') ?> Entrega verificada</h2>
        <span class="codigo"><?= e($a['codigo']) ?></span>
      </div>
      <dl class="certificado__datos">
        <div><dt>Organización</dt><dd><a href="<?= e(url('comunidad.php?pedido=' . (int) $a['pedido_id'])) ?>"><?= e($a['organizacion']) ?></a><small><?= e($a['comuna']) ?></small></dd></div>
        <div><dt>Entregado</dt><dd><?= e(fecha_hora_cl($a['entregada_en'])) ?></dd></div>
        <div><dt>Equipos</dt><dd><?= e(acta_resumen($v['equipos'])) ?></dd></div>
        <div><dt>¿Llegaron?</dt><dd><?= $a['recibida_en'] ? 'Sí, lo confirmó la organización el ' . e(fecha_hora_cl($a['recibida_en'])) : 'La organización todavía no lo confirma' ?></dd></div>
      </dl>
      <div class="pasaporte__seccion">
        <h3>Los equipos</h3>
        <ul class="entrega__equipos">
          <?php foreach ($v['equipos'] as $q): ?>
          <li><span><?= e(equipo_nombre($q)) ?> <small><?= e($q['categoria']) ?><?= $q['certificado'] ? ' · datos borrados' : '' ?></small></span>
            <?php if ($q['pasaporte']): ?><a href="<?= e(pasaporte_url($q['pasaporte'])) ?>"><?= icono('qr-code') ?> <span class="codigo"><?= e($q['pasaporte']) ?></span></a><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($a['mensaje'] && !$a['mensaje_oculto']): ?>
        <blockquote class="gracias"><?= icono('chat-quote') ?><p><?= e($a['mensaje']) ?></p><footer><?= e($a['organizacion']) ?></footer></blockquote>
        <?php endif; ?>
      </div>
      <div class="pasaporte__seccion">
        <h3>Cómo lo verificamos</h3>
        <ul class="comprobaciones">
          <li class="comprobacion"><?= icono('shield-lock-fill') ?><div><strong>Firma digital válida</strong><span>RenuevaTI firmó esta lista (<?= e(FIRMA_ALGORITMO) ?>) al entregarla, con la huella del pasaporte de cada equipo. Si alguien cambiara uno, la firma dejaría de calzar.</span></div></li>
          <?php if ($v['anclaje']['estado'] === 'integro'): ?>
          <li class="comprobacion"><?= icono('link-45deg') ?><div><strong>Anclada en el registro encadenado</strong><span>Movimiento N° <?= e(numero_cl($v['anclaje']['secuencia'])) ?> · sello <span class="codigo"><?= e(substr($v['anclaje']['hash'], 0, 12)) ?>…</span></span></div></li>
          <?php else: ?>
          <li class="comprobacion comprobacion--espera"><?= icono('hourglass-split') ?><div><strong>Anclándose en el registro</strong><span>Se sella en la cadena en unos segundos.</span></div></li>
          <?php endif; ?>
        </ul>
        <details class="certificado__firma">
          <summary><?= icono('terminal') ?> <span>Compruébalo por tu cuenta</span> <small>OpenSSL y SHA-256</small><span class="certificado__firma-ver">Cómo <?= icono('chevron-down') ?></span></summary>
          <p>Descarga el <a href="<?= e($enlace('descargar=contenido')) ?>">contenido firmado</a>, la <a href="<?= e($enlace('descargar=firma')) ?>">firma</a> y la <a href="<?= e(url('verificar.php?descargar=clave')) ?>">clave pública</a>, y ejecuta:</p>
          <pre class="comando"><code>openssl dgst -sha256 -verify renuevati-clave-publica.pem -signature <?= e($a['codigo']) ?>.firma <?= e($a['codigo']) ?>.txt</code></pre>
          <p>Debe responder «Verified OK».</p>
          <?= vista_firma_probar($v['contenido'], $v['firma'], firma_clave_publica()) ?>
        </details>
      </div>
      <p class="certificado__pie"><?= icono('eye-slash') ?> Por privacidad no mostramos quién donó los equipos ni quién los recibió.</p>
    </section>
    <p class="fila-botones"><a class="boton boton--secundario" href="<?= e($enlace('pdf=1')) ?>" target="_blank" rel="noopener"><?= icono('file-earmark-pdf') ?> Ver el acta en PDF</a></p>

    <?php elseif ($estado === 'alterada'): ?>
    <?= vista_aviso('error', '<strong>No podemos confirmar esta acta.</strong> Existe, pero sus datos ya no coinciden con lo que RenuevaTI firmó y ancló: pudo ser modificada. No la consideres válida y <a href="' . e(url('contacto.php')) . '">escríbenos</a> para revisarla.') ?>
    <ul class="comprobaciones">
      <li class="comprobacion<?= $v['firma_valida'] ? '' : ' comprobacion--mal' ?>"><?= icono($v['firma_valida'] ? 'shield-lock-fill' : 'shield-x') ?><div><strong><?= $v['firma_valida'] ? 'Firma digital válida' : 'La firma digital no calza' ?></strong><span><?= $v['firma_valida'] ? 'Los datos son los que se firmaron.' : 'Los datos guardados no son los que RenuevaTI firmó.' ?></span></div></li>
      <li class="comprobacion<?= in_array($v['anclaje']['estado'], ['integro', 'pendiente'], true) ? '' : ' comprobacion--mal' ?>"><?= icono('link-45deg') ?><div><strong><?= in_array($v['anclaje']['estado'], ['integro', 'pendiente'], true) ? 'Anclada en el registro' : 'El anclaje en el registro no calza' ?></strong><span>Compara su huella con la que quedó en el registro encadenado.</span></div></li>
    </ul>
    <?php elseif ($estado === 'no_encontrada'): ?>
    <?= vista_aviso('alerta', '<strong>No encontramos un acta con ese código.</strong> Revisa que esté bien escrito: los códigos no usan el número 0, la letra O, el número 1 ni la letra I.') ?>
    <?php elseif ($estado === 'formato'): ?>
    <?= vista_aviso('error', '<strong>Ese código no tiene la forma de un acta.</strong> Debe verse así: <span class="codigo">RTI-D-7QLZDFWS</span> (RTI-D- seguido de 8 letras o números).') ?>
    <?php endif; ?>

    <?php if ($estado !== 'valida'): ?>
    <h2 class="solo-lectores">Ayuda</h2>
    <div class="ayuda-lista">
      <div><h3><?= icono('file-earmark-text') ?> ¿Qué es un acta?</h3><p>El respaldo de cada entrega a una escuela, una junta de vecinos u otra organización: qué equipos eran y cuándo salieron. Se imprime, se firma al entregar y la organización confirma aquí que llegaron.</p></div>
      <div><h3><?= icono('heart') ?> ¿De dónde salen los equipos?</h3><p>De personas y empresas que los donaron. <a href="<?= e(url('comunidad.php')) ?>">Mira quién necesita equipos hoy</a>.</p></div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php vista_pie(['scripts' => ['firma.js']]);
