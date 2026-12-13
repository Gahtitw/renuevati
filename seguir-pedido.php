<?php
// -- Aquí la organización sigue su pedido con el código que le llegó por correo.
/**
 * Seguimiento de un pedido, para la organización que lo hizo. Entra con el código que le llegó por correo
 * (RTI-A-…): ve cómo va, confirma cada entrega y puede cerrar el pedido. Con ?confirmar= abre el enlace que
 * confirma su correo. No muestra quién donó los equipos.
 */
require __DIR__ . '/app/nucleo/arranque.php';

sin_cache();
$resultado = null;   // confirmación del correo

if (entrada('confirmar') !== '') {
    if (limite_superado('seguir_pedido', 30, 300)) {
        error_demasiados_intentos();
    }
    limite_anotar('seguir_pedido');
    $resultado = pedido_confirmar(entrada('confirmar'));
    if (in_array($resultado['estado'], ['confirmado', 'ya'], true)) {
        if ($resultado['estado'] === 'confirmado') {
            aviso('exito', 'Correo confirmado. Ya estamos revisando el pedido.');
        }
        redirigir('seguir-pedido.php?codigo=' . rawurlencode($resultado['pedido']['codigo']));
    }
}

$escrito = mb_substr(entrada('codigo'), 0, 40);
$p = null;
if ($escrito !== '') {
    // Límite por conexión: nadie puede probar códigos al azar de forma masiva.
    if (limite_superado('seguir_pedido', 30, 300)) {
        error_demasiados_intentos();
    }
    limite_anotar('seguir_pedido');
    $p = pedido_por_codigo(pedido_codigo_normalizar($escrito));
    if ($p && $p['estado'] === 'sin_confirmar') {
        $p = null;
    }
}

$errores = [];
$acta_id = (int) ($_POST['acta'] ?? 0);
if ($p && es_post()) {
    csrf_verificar();
    if (entrada('accion') === 'recibido') {
        $errores = acta_confirmar($p, $acta_id, mb_substr(entrada('nombre'), 0, 120), mb_substr(entrada('mensaje'), 0, 800));
        if (!$errores) {
            aviso('exito', 'Gracias: la entrega quedó confirmada y se lo contamos a quienes donaron.');
            redirigir('seguir-pedido.php?codigo=' . rawurlencode($p['codigo']));
        }
    } elseif (entrada('accion') === 'cerrar') {
        if (entrada('seguro') !== '1') {
            aviso('error', 'Marca la casilla para cerrar el pedido.');
        } else {
            $error = pedido_cerrar((int) $p['id'], 'Lo cerró la organización', null);
            aviso($error ? 'error' : 'exito', $error ?? 'Cerraste el pedido. Lo que estaba en preparación irá a otra organización.');
        }
        redirigir('seguir-pedido.php?codigo=' . rawurlencode($p['codigo']));
    }
}

$avance = $p ? pedidos_avance([$p['id']])[(int) $p['id']] ?? null : null;
$actas = $p ? actas_de_pedido((int) $p['id']) : [];
$plazo = (int) parametro('plazo_empresas_h', '72');

vista_cabecera(['titulo' => $p ? 'Pedido ' . $p['codigo'] : 'Seguir mi pedido', 'indexar' => false, 'activa' => 'comunidad']);
?>

<div class="contenedor">
  <?php if (!$p): ?>
  <header class="pagina-titulo">
    <a class="articulo__volver" href="<?= e(url('comunidad.php')) ?>"><?= icono('arrow-left') ?> Ayuda a la comunidad</a>
    <h1>Seguir mi pedido</h1>
    <p class="bajada">Escribe el código que te enviamos por correo. Empieza con RTI-A-.</p>
  </header>
  <div class="verificar">
    <?php if ($resultado && $resultado['estado'] === 'vencido'): ?>
    <?= vista_aviso('alerta', '<strong>Este enlace ya no sirve.</strong> Vence en ' . (int) config('seguridad.confirmar_horas') . ' horas y se usa una sola vez. <a href="' . e(url('pedir-ayuda.php')) . '">Vuelve a enviar el pedido</a>.') ?>
    <?php elseif ($resultado && $resultado['estado'] === 'repetido'): ?>
    <?= vista_aviso('alerta', '<strong>Tu organización ya tiene un pedido en curso.</strong> Cuando termine podrán hacer otro. Si crees que es un error, <a href="' . e(url('contacto.php')) . '">escríbenos</a>.') ?>
    <?php elseif ($escrito !== ''): ?>
    <?= vista_aviso('alerta', '<strong>No encontramos un pedido con ese código.</strong> Revisa que esté bien escrito: no usa el número 0, la letra O, el número 1 ni la letra I. Si aún no confirmas tu correo, abre primero el enlace que te enviamos.') ?>
    <?php endif; ?>
    <form class="verificar__form" method="get" action="<?= e(url('seguir-pedido.php')) ?>">
      <?= vista_campo(['nombre' => 'codigo', 'etiqueta' => 'Código de seguimiento', 'valor' => $escrito,
          'atributos' => ['placeholder' => 'RTI-A-XXXXXXXX', 'maxlength' => 40, 'autocomplete' => 'off', 'spellcheck' => 'false', 'autocapitalize' => 'characters']]) ?>
      <button class="boton boton--grande" type="submit"><?= icono('search') ?> Ver mi pedido</button>
    </form>
    <h2 class="solo-lectores">Ayuda</h2>
    <div class="ayuda-lista">
      <div><h3><?= icono('question-circle') ?> ¿No tienes el código?</h3><p>Está en el correo que recibiste al confirmar el pedido. Si no lo encuentras, <a href="<?= e(url('contacto.php')) ?>">escríbenos</a> y te lo reenviamos a esa misma dirección.</p></div>
      <div><h3><?= icono('megaphone') ?> ¿Todavía no pides?</h3><p><a href="<?= e(url('pedir-ayuda.php')) ?>">Cuenta qué necesita tu organización</a>. Es gratis y no necesitas una cuenta.</p></div>
    </div>
  </div>

  <?php else: ?>
  <header class="pagina-titulo">
    <h1><?= e($p['organizacion']) ?></h1>
    <p class="bajada">Pedido <span class="codigo"><?= e($p['codigo']) ?></span> <span class="etiqueta<?= in_array($p['estado'], ['pendiente'], true) ? ' etiqueta--ambar' : ($p['estado'] === 'rechazado' ? ' etiqueta--rojo' : ($p['estado'] === 'cerrado' ? ' etiqueta--gris' : '')) ?>"><?= e(PEDIDO_ESTADOS[$p['estado']][0]) ?></span></p>
  </header>

  <div class="pedido-detalle">
    <div class="pedido-detalle__cuerpo">
      <?php if ($p['estado'] === 'pendiente'): ?>
      <?= vista_aviso('info', '<strong>Estamos revisando tu pedido.</strong> Te respondemos por correo en un plazo de ' . $plazo . ' horas desde que confirmaste (' . e(fecha_hora_cl($p['confirmado_en'])) . ').') ?>
      <?php elseif ($p['estado'] === 'rechazado'): ?>
      <?= vista_aviso('error', '<strong>No publicamos este pedido.</strong> ' . e((string) $p['motivo_decision']) . ' Puedes corregirlo y <a href="' . e(url('pedir-ayuda.php')) . '">enviarlo de nuevo</a>.') ?>
      <?php elseif ($p['estado'] === 'cerrado'): ?>
      <?= vista_aviso('alerta', '<strong>Este pedido se cerró</strong> el ' . e(fecha_cl($p['terminado_en'])) . '. ' . e((string) $p['motivo_decision']) . '.') ?>
      <?php elseif ($p['estado'] === 'completo'): ?>
      <?= vista_aviso('exito', '<strong>Pedido completo.</strong> Salieron todos los equipos. Si necesitan más, pueden <a href="' . e(url('pedir-ayuda.php')) . '">hacer otro pedido</a>.') ?>
      <?php else: ?>
      <?= vista_aviso('exito', '<strong>Tu pedido está publicado.</strong> <a href="' . e(url('comunidad.php?pedido=' . (int) $p['id'])) . '">Así lo ve la gente</a>: compártelo con tu comunidad.') ?>
      <?php endif; ?>

      <section class="panel" aria-labelledby="va-titulo">
        <h2 id="va-titulo">Cómo va</h2>
        <div class="pedido__avances"><?= $avance ? implode('', array_map('vista_avance', $avance['items'])) : '' ?></div>
      </section>

      <section aria-labelledby="entregas-titulo">
        <h2 id="entregas-titulo">Entregas</h2>
        <?php if (!$actas): ?>
        <p class="estado-vacio">Cuando salgan equipos para ustedes, aquí verás el acta y podrás confirmar que llegaron.</p>
        <?php else: ?>
        <div class="entregas-lista">
          <?php foreach ($actas as $a): $aqui = $acta_id === (int) $a['id']; ?>
          <article class="entrega">
            <header class="entrega__cabeza">
              <div>
                <h3><?= e(mb_strtoupper(mb_substr(acta_resumen($a['equipos']), 0, 1)) . mb_substr(acta_resumen($a['equipos']), 1)) ?></h3>
                <p>Salió el <?= e(fecha_hora_cl($a['entregada_en'])) ?>. Acta <a class="codigo" href="<?= e(acta_url($a['codigo'])) ?>"><?= e($a['codigo']) ?></a></p>
              </div>
              <?php if ($a['recibida_en']): ?><span class="etiqueta"><?= icono('patch-check') ?> Confirmada el <?= e(fecha_cl($a['recibida_en'])) ?></span><?php endif; ?>
            </header>
            <ul class="entrega__equipos">
              <?php foreach ($a['equipos'] as $q): ?>
              <li><span><?= e(equipo_nombre($q)) ?></span><?php if ($q['pasaporte']): ?> <a href="<?= e(pasaporte_url($q['pasaporte'])) ?>"><?= icono('qr-code') ?> Ver su historia<span class="solo-lectores"> (<?= e(equipo_nombre($q)) ?>)</span></a><?php endif; ?></li>
              <?php endforeach; ?>
            </ul>
            <?php if ($a['recibida_en'] && $a['mensaje']): ?>
            <blockquote class="gracias"><?= icono('chat-quote') ?><p><?= e($a['mensaje']) ?></p></blockquote>
            <?php elseif (!$a['recibida_en']): ?>
            <form class="formulario entrega__confirmar" method="post" action="<?= e(url('seguir-pedido.php?codigo=' . rawurlencode($p['codigo']))) ?>" novalidate data-una-vez>
              <?= csrf_campo() ?>
              <input type="hidden" name="accion" value="recibido">
              <input type="hidden" name="acta" value="<?= (int) $a['id'] ?>">
              <h4>¿Llegaron?</h4>
              <?php if ($aqui && isset($errores['general'])): ?><?= vista_aviso('error', e($errores['general'])) ?><?php endif; ?>
              <?= vista_campo(['nombre' => 'nombre', 'etiqueta' => 'Quién los recibió', 'valor' => $aqui ? entrada('nombre') : '', 'error' => $aqui ? ($errores['nombre'] ?? null) : null,
                  'ayuda' => 'No se publica.', 'atributos' => ['id' => 'nombre-' . (int) $a['id'], 'maxlength' => 80, 'autocomplete' => 'name']]) ?>
              <div class="campo<?= $aqui && isset($errores['mensaje']) ? ' campo--error' : '' ?>">
                <label for="mensaje-<?= (int) $a['id'] ?>">Mensaje para quienes donaron <span class="campo__opcional">(opcional)</span></label>
                <textarea id="mensaje-<?= (int) $a['id'] ?>" name="mensaje" maxlength="<?= ACTA_MENSAJE_MAX ?>" aria-describedby="mensaje-<?= (int) $a['id'] ?>-ayuda"><?= $aqui ? e(entrada('mensaje')) : '' ?></textarea>
                <p class="campo__ayuda" id="mensaje-<?= (int) $a['id'] ?>-ayuda">Se publica y les llega por correo. Sin nombres de personas, correos ni teléfonos.</p>
                <?php if ($aqui && isset($errores['mensaje'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['mensaje']) ?></p><?php endif; ?>
              </div>
              <button class="boton" type="submit"><?= icono('patch-check') ?> Confirmar que llegaron</button>
            </form>
            <?php endif; ?>
          </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </section>
    </div>

    <aside class="pedido-detalle__lado">
      <section class="panel panel--suave" aria-labelledby="datos-titulo">
        <h2 id="datos-titulo">Tu pedido</h2>
        <dl class="fondo fondo--texto">
          <div><dt>Pidieron</dt><dd><?= e(pedido_resumen((int) $p['id'])) ?></dd></div>
          <div><dt>Los usarán</dt><dd><?= $p['personas'] == 1 ? '1 persona' : numero_cl($p['personas']) . ' personas' ?></dd></div>
          <div><dt>Se entregan en</dt><dd><?= e($p['direccion']) ?>, <?= e($p['comuna']) ?></dd></div>
          <div><dt>Responde</dt><dd><?= e($p['contacto']) ?></dd></div>
        </dl>
        <p class="nota">Guarda el código: con él entras a esta página. ¿Algo cambió? <a href="<?= e(url('contacto.php')) ?>">Escríbenos</a>.</p>
      </section>
      <?php if (in_array($p['estado'], PEDIDO_EN_CURSO, true)): ?>
      <details class="panel cerrar-pedido">
        <summary>Ya no necesitamos los equipos</summary>
        <form class="formulario" method="post" action="<?= e(url('seguir-pedido.php?codigo=' . rawurlencode($p['codigo']))) ?>" data-una-vez>
          <?= csrf_campo() ?>
          <input type="hidden" name="accion" value="cerrar">
          <div class="casilla"><input type="checkbox" id="seguro" name="seguro" value="1" required><label for="seguro">Cerrar el pedido. Lo que esté en preparación irá a otra organización.</label></div>
          <button class="boton boton--secundario" type="submit">Cerrar el pedido</button>
        </form>
      </details>
      <?php endif; ?>
    </aside>
  </div>
  <?php endif; ?>
</div>

<?php vista_pie(['bot' => false]);
