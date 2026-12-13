<?php
// -- Página que abre el QR del pasaporte: la historia del equipo, con su firma comprobada.
/**
 * Pasaporte digital del equipo (página pública).
 *
 * La abre el QR de la etiqueta que lleva cada equipo que RenuevaTI reacondiciona y
 * dona, o vende. Muestra su historia verificada en una sola página: cuándo llegó, su
 * diagnóstico, cómo se borraron sus datos (NIST SP 800-88) y su destino. Comprueba la
 * firma digital del pasaporte, su anclaje en el registro encadenado y el certificado
 * de borrado. Nunca muestra al dueño anterior ni la serie (la serie solo se comprueba).
 *
 * También entrega el pasaporte en JSON (formato=json) y, para comprobarlo con
 * OpenSSL, el contenido firmado y la firma (descargar=contenido|firma).
 */
require __DIR__ . '/app/nucleo/arranque.php';

$entrada = mb_substr(entrada('codigo'), 0, 40);
$estado = 'inicial';       // inicial | formato | no_encontrado | en_preparacion | alterado | valido
$v = null;
$serie_resultado = null;   // null | coincide | no_coincide

if ($entrada !== '') {
    // Límite por conexión: evita que alguien pruebe códigos (o series) al azar de forma masiva.
    if (limite_superado('verificar_pasaporte', 30, 300)) {
        error_demasiados_intentos();
    }
    limite_anotar('verificar_pasaporte');

    $codigo = pasaporte_codigo_normalizar($entrada);
    if ($codigo === '') {
        $estado = 'formato';
    } else {
        $v = pasaporte_verificar($codigo);
        $estado = $v['estado'] === 'no_existe' ? 'no_encontrado' : $v['estado'];
    }

    // Versión legible por máquina.
    if (entrada('formato') === 'json') {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(in_array($estado, ['valido', 'alterado', 'en_preparacion'], true) ? 200 : 404);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $datos = in_array($estado, ['valido', 'alterado'], true) ? pasaporte_json($v) : ['codigo' => $codigo ?: null, 'estado' => $estado];
        echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    if ($estado === 'valido') {
        $descargar = entrada('descargar');
        if ($descargar === 'contenido') {
            firma_enviar_archivo($v['contenido'], $codigo . '.txt', 'text/plain; charset=utf-8');
        }
        if ($descargar === 'firma') {
            firma_enviar_archivo($v['firma'], $codigo . '.firma', 'application/octet-stream');
        }
        if (es_post() && $v['con_serie']) {
            csrf_verificar();
            $serie = mb_substr(entrada('serie'), 0, 40);
            if ($serie !== '') {
                $serie_resultado = pasaporte_serie_coincide($codigo, $serie) ? 'coincide' : 'no_coincide';
            }
        }
    }
}

$p = $v['datos'] ?? null;
$iconos = ['Computador' => 'laptop', 'Celular o tablet' => 'phone', 'Pantalla' => 'display', 'Audio' => 'headphones',
           'Periférico' => 'keyboard', 'Cables' => 'plug', 'Otro' => 'box-seam'];
$enlace = fn (string $extra): string => url('pasaporte.php?codigo=' . rawurlencode($p['codigo'] ?? '') . '&' . $extra);
$fecha = fn (?string $f): string => $f ? '<time datetime="' . e(date(DATE_ATOM, (int) strtotime($f))) . '">' . e(fecha_cl($f)) . '</time>' : '';

/** Una comprobación de la lista «Cómo lo verificamos»: tono ok, mal o espera. */
$comprobacion = function (string $tono, string $icono, string $titulo, string $detalle_html): string {
    return '<li class="comprobacion comprobacion--' . $tono . '">' . icono($icono)
        . '<div><strong>' . e($titulo) . '</strong><span>' . $detalle_html . '</span></div></li>';
};
$comprobaciones = '';
if ($v && in_array($estado, ['valido', 'alterado'], true)) {
    $comprobaciones .= ($v['firma_valida'] ?? false)
        ? $comprobacion('ok', 'shield-lock-fill', 'Firma digital válida', 'RenuevaTI firmó estos datos (' . e(FIRMA_ALGORITMO) . ') cuando el equipo salió. Si alguien los cambiara después, la firma dejaría de calzar.')
        : $comprobacion('mal', 'shield-x', 'La firma digital no calza', 'Los datos guardados ya no coinciden con los que RenuevaTI firmó.');
    $anclaje = $v['anclaje'] ?? ['estado' => 'falta'];
    $comprobaciones .= match ($anclaje['estado']) {
        'integro' => $comprobacion('ok', 'link-45deg', 'Anclado en el registro encadenado',
            'Movimiento N° ' . e(numero_cl($anclaje['secuencia'])) . ' · sello <span class="codigo">' . e(substr($anclaje['hash'], 0, 12)) . '…</span>. Guarda la huella SHA-256 de este pasaporte y calza con el movimiento anterior de la cadena; la revisión diaria recorre la cadena completa.'),
        'pendiente' => $comprobacion('espera', 'hourglass-split', 'Anclándose en el registro', 'El movimiento con su huella se sella en la cadena en unos segundos.'),
        'roto' => $comprobacion('mal', 'link-45deg', 'El anclaje en el registro no calza', 'El movimiento que guarda su huella fue modificado o ya no coincide con este pasaporte.'),
        default => $comprobacion('mal', 'link-45deg', 'Falta su anclaje en el registro', 'No encontramos el movimiento que guarda la huella de este pasaporte.'),
    };
    if ($p['certificado']) {
        $comprobaciones .= ($v['certificado'] === 'valida')
            ? $comprobacion('ok', 'patch-check-fill', 'Certificado de borrado válido', '<a class="codigo" href="' . e(url('verificar.php?codigo=' . rawurlencode($p['certificado']))) . '">' . e($p['certificado']) . '</a>, con su propia firma digital.')
            : $comprobacion('mal', 'patch-exclamation', 'El certificado de borrado no se pudo confirmar', 'Sus datos ya no coinciden con su firma digital.');
    } else {
        $comprobaciones .= $comprobacion('ok', 'shield-check', 'Sin datos que borrar', pasaporte_datos_estado($p) === 'no_guarda'
            ? 'Por su tipo, este equipo no guarda información.' : 'El técnico comprobó que no guardaba información.');
    }
    if (!empty($p['acta'])) {
        $comprobaciones .= acta_verificar($p['acta']['codigo'])['estado'] === 'valida'
            ? $comprobacion('ok', 'file-earmark-text', 'Acta de entrega válida', '<a class="codigo" href="' . e(acta_url($p['acta']['codigo'])) . '">' . e($p['acta']['codigo']) . '</a>: RenuevaTI firmó que este equipo se entregó a ' . e($p['acta']['organizacion']) . '.')
            : $comprobacion('mal', 'file-earmark-text', 'El acta de entrega no se pudo confirmar', 'Sus datos ya no coinciden con su firma digital.');
    }
}

vista_cabecera([
    'titulo' => $p && $estado === 'valido' ? 'Pasaporte digital · ' . trim((string) $p['marca_modelo']) : 'Pasaporte digital',
    'descripcion' => 'Historia verificada de un equipo reacondicionado por RenuevaTI: borrado de datos certificado, firma digital y registro encadenado.',
    'activa' => 'verificar',
    'indexar' => false,
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Pasaporte digital</h1>
    <p class="bajada">La historia verificada de un equipo que tiene una segunda vida. Escanea el QR de su etiqueta o escribe el código.</p>
  </header>

  <div class="verificar">
    <?php if ($estado !== 'valido'): ?>
    <form class="verificar__form" method="get" action="<?= e(url('pasaporte.php')) ?>">
      <?= vista_campo([
          'nombre' => 'codigo', 'etiqueta' => 'Código del pasaporte', 'valor' => $entrada,
          'ayuda' => 'Está en la etiqueta del equipo, bajo el QR. Empieza con RTI-P- y tiene 8 letras o números.',
          'atributos' => ['placeholder' => 'RTI-P-XXXXXXXX', 'maxlength' => 40, 'autocomplete' => 'off',
                          'spellcheck' => 'false', 'autocapitalize' => 'characters'],
      ]) ?>
      <button class="boton boton--grande" type="submit"><?= icono('qr-code-scan') ?> Ver pasaporte</button>
    </form>
    <?php endif; ?>

    <?php if ($estado === 'valido'): ?>
    <section class="certificado pasaporte" aria-labelledby="resultado-titulo">
      <div class="certificado__cabeza">
        <h2 id="resultado-titulo"><?= icono('patch-check-fill') ?> Historia verificada</h2>
        <span class="codigo"><?= e($p['codigo']) ?></span>
      </div>

      <div class="pasaporte__equipo">
        <span class="pasaporte__icono"><?= icono($iconos[$p['categoria']] ?? 'box-seam') ?></span>
        <div>
          <p class="pasaporte__nombre"><?= e(trim((string) $p['marca_modelo']) !== '' ? $p['marca_modelo'] : $p['categoria']) ?></p>
          <p class="pasaporte__detalle"><?= e($p['categoria']) ?><?= $p['peso_kg'] !== null ? ' · ' . e(numero_cl($p['peso_kg'], 2)) . ' kg' : '' ?><?= $p['salida'] ? ' · ' . e($p['salida'] === 'vendido' ? 'Vendido reacondicionado' : 'Reacondicionado y donado') : '' ?></p>
        </div>
      </div>

      <div class="pasaporte__seccion">
        <h3>Su historia</h3>
        <ol class="linea-tiempo">
          <?php foreach (pasaporte_hitos($p) as $h): ?>
          <li>
            <span class="linea-tiempo__icono"><?= icono($h['icono']) ?></span>
            <div>
              <p class="linea-tiempo__titulo"><?= e($h['titulo']) ?></p>
              <?php if ($h['fecha']): ?><p class="linea-tiempo__fecha"><?= $fecha($h['fecha']) ?></p><?php endif; ?>
              <p class="linea-tiempo__texto"><?= e($h['texto']) ?><?php if (!empty($h['certificado'])): ?> Certificado <a class="codigo" href="<?= e(url('verificar.php?codigo=' . rawurlencode($h['certificado']))) ?>"><?= e($h['certificado']) ?></a>.<?php endif; ?><?php if (!empty($h['acta'])): ?> Acta <a class="codigo" href="<?= e(acta_url($h['acta'])) ?>"><?= e($h['acta']) ?></a>.<?php endif; ?></p>
            </div>
          </li>
          <?php endforeach; ?>
        </ol>
      </div>

      <?php if ($p['ficha']): ?>
      <div class="pasaporte__seccion">
        <h3>Ficha técnica</h3>
        <dl class="certificado__datos">
          <?php foreach ($p['ficha'] as $campo => $valor): ?>
          <div><dt><?= e(PASAPORTE_FICHA[$campo]) ?></dt><dd><?= e($valor) ?></dd></div>
          <?php endforeach; ?>
        </dl>
      </div>
      <?php endif; ?>

      <div class="pasaporte__seccion">
        <h3>Cómo lo verificamos</h3>
        <ul class="comprobaciones"><?= $comprobaciones ?></ul>

        <details class="certificado__firma">
          <summary><?= icono('terminal') ?> <span>Compruébalo por tu cuenta</span> <small>OpenSSL y SHA-256</small>
            <span class="certificado__firma-ver">Cómo <?= icono('chevron-down') ?></span></summary>
          <p>Descarga el <a href="<?= e($enlace('descargar=contenido')) ?>">contenido firmado</a>, la <a href="<?= e($enlace('descargar=firma')) ?>">firma</a> y la <a href="<?= e(url('verificar.php?descargar=clave')) ?>">clave pública</a>, y ejecuta:</p>
          <pre class="comando"><code>openssl dgst -sha256 -verify renuevati-clave-publica.pem -signature <?= e($p['codigo']) ?>.firma <?= e($p['codigo']) ?>.txt</code></pre>
          <p>Debe responder «Verified OK». La huella SHA-256 del contenido es la que quedó anclada en el registro encadenado:</p>
          <p class="nota-chica"><span class="codigo"><?= e($v['huella']) ?></span></p>
          <p>Los mismos datos, legibles por máquina: <a href="<?= e($enlace('formato=json')) ?>">pasaporte en JSON</a>.</p>
          <?= !empty($v['contenido']) && !empty($p['firma']) ? vista_firma_probar($v['contenido'], (string) base64_decode((string) $p['firma']), firma_clave_publica()) : '' ?>
        </details>
      </div>

      <?php if ($v['con_serie']): ?>
      <form class="serie-comprobar" id="comprobar-serie" method="post" action="<?= e(url('pasaporte.php?codigo=' . rawurlencode($p['codigo']))) ?>#comprobar-serie">
        <?= csrf_campo() ?>
        <div class="serie-comprobar__fila">
          <div class="campo">
            <label for="serie-equipo">¿Tienes el equipo? Comprueba que este pasaporte sea suyo</label>
            <input type="text" id="serie-equipo" name="serie" maxlength="40" autocomplete="off" spellcheck="false" autocapitalize="characters" placeholder="N° de serie o IMEI del equipo" required>
          </div>
          <button class="boton boton--secundario" type="submit">Comprobar</button>
        </div>
        <?php if ($serie_resultado === 'coincide'): ?>
        <?= vista_aviso('exito', '<strong>Coincide.</strong> Este pasaporte corresponde al equipo con ese número de serie.') ?>
        <?php elseif ($serie_resultado === 'no_coincide'): ?>
        <?= vista_aviso('alerta', '<strong>No coincide.</strong> Ese número de serie no es el de este pasaporte. Revisa que esté bien escrito (en la etiqueta del equipo o en Ajustes, Acerca del teléfono).') ?>
        <?php endif; ?>
        <p class="nota-chica">Comparamos el número que escribes con la huella guardada en el pasaporte. No lo guardamos ni lo mostramos.</p>
      </form>
      <?php endif; ?>

      <p class="certificado__pie"><?= icono('eye-slash') ?> Por privacidad no mostramos datos de su dueño anterior ni su número de serie.</p>
    </section>

    <?php elseif ($estado === 'alterado'): ?>
    <?= vista_aviso('error', '<strong>No podemos confirmar este pasaporte.</strong> Existe, pero algo de su historia ya no coincide con lo que RenuevaTI firmó y ancló: pudo ser modificado después de emitirse. No lo consideres válido y <a href="' . e(url('contacto.php')) . '">escríbenos</a> para revisarlo.') ?>
    <ul class="comprobaciones"><?= $comprobaciones ?></ul>

    <?php elseif ($estado === 'en_preparacion'): ?>
    <?= vista_aviso('info', '<strong>Este pasaporte está en preparación.</strong> El equipo (' . e(trim($p['categoria'] . ' ' . ($p['marca_modelo'] ?? ''))) . ') todavía está en RenuevaTI: su pasaporte se firma el día que sale. Vuelve a escanearlo después.') ?>

    <?php elseif ($estado === 'no_encontrado'): ?>
    <?= vista_aviso('alerta', '<strong>No encontramos un pasaporte con ese código.</strong> Revisa que esté bien escrito: los códigos no usan el número 0, la letra O, el número 1 ni la letra I. Si sigue sin aparecer, <a href="' . e(url('contacto.php')) . '">escríbenos</a>.') ?>

    <?php elseif ($estado === 'formato'): ?>
    <?= vista_aviso('error', '<strong>Ese código no tiene la forma de un pasaporte.</strong> Debe verse así: <span class="codigo">RTI-P-7QLZDFWS</span> (RTI-P- seguido de 8 letras o números).') ?>
    <?php endif; ?>

    <?php if ($estado !== 'valido'): ?>
    <h2 class="solo-lectores">Ayuda</h2>
    <div class="ayuda-lista">
      <div>
        <h3><?= icono('qr-code') ?> ¿Qué es el pasaporte digital?</h3>
        <p>La ficha que acompaña a un equipo reacondicionado: cuenta cuándo y cómo se borraron sus datos y a qué destino fue. Sigue la idea del Pasaporte Digital de Producto que la Unión Europea crea con el Reglamento (UE) 2024/1781 de Ecodiseño.</p>
      </div>
      <div>
        <h3><?= icono('shield-check') ?> ¿Qué comprueba esta página?</h3>
        <p>Que RenuevaTI firmó el pasaporte, que su huella está anclada en el registro encadenado (nadie cambió su historia después) y que el certificado de borrado del equipo es válido. Nunca muestra al dueño anterior.</p>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php vista_pie(['scripts' => ['firma.js']]);
