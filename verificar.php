<?php
// -- Página para verificar un certificado de borrado con su código o su QR, y comprobar la firma.
/**
 * P02 · Verificar certificado (CU-02, RF-12).
 * Cualquier persona puede comprobar un certificado con su código. El QR del
 * certificado abre esta misma página con el código ya escrito.
 * Nunca se muestran datos del dueño y la serie sale parcialmente oculta (RNF-07).
 *
 * Además comprueba la firma digital del certificado (ECDSA P-256): si alguien
 * cambió un dato en la base después de emitirlo, aquí se nota. Quien quiera
 * comprobarlo por su cuenta descarga el contenido firmado, la firma y la clave
 * pública, y lo verifica con OpenSSL.
 */
require __DIR__ . '/app/nucleo/arranque.php';

// La clave pública es pública: se descarga sin código ni límite.
if (entrada('descargar') === 'clave') {
    if (!firma_lista()) {
        error_pagina(404, 'Todavía no hay clave de firma', 'Se crea al emitir el primer certificado.');
    }
    firma_enviar_archivo(firma_clave_publica(), 'renuevati-clave-publica.pem', 'application/x-pem-file');
}

$entrada = mb_substr(entrada('codigo'), 0, 40);

// Si escriben aquí el código de un pasaporte digital (RTI-P-), se abre su página.
if (preg_match('/^\s*RTI[\s._-]*P/i', $entrada) && ($pasaporte = pasaporte_codigo_normalizar($entrada)) !== '') {
    redirigir('pasaporte.php?codigo=' . $pasaporte);
}

// Y si es el código de un acta de entrega (RTI-D-), la suya.
if (preg_match('/^\s*RTI[\s._-]*D/i', $entrada) && ($acta = acta_codigo_normalizar($entrada)) !== '') {
    redirigir('acta.php?codigo=' . $acta);
}

$estado = 'inicial';      // inicial | formato | no_encontrado | alterado | valido
$certificado = null;
$firma = null;
$serie_resultado = null;  // null | coincide | no_coincide

if ($entrada !== '') {
    // Límite por conexión: evita que alguien pruebe códigos (o series) al azar de forma masiva.
    if (limite_superado('verificar_certificado', 30, 300)) {
        error_demasiados_intentos();
    }
    limite_anotar('verificar_certificado');

    $codigo = certificado_codigo_normalizar($entrada);
    if ($codigo === '') {
        $estado = 'formato';
    } elseif (!($certificado = certificado_publico($codigo))) {
        $estado = 'no_encontrado';
    } else {
        $firma = certificado_firma_estado($codigo);
        $estado = $firma['estado'] === 'valida' ? 'valido' : 'alterado';
    }

    if ($estado === 'valido') {
        $descargar = entrada('descargar');
        if ($descargar === 'contenido') {
            firma_enviar_archivo($firma['contenido'], $codigo . '.txt', 'text/plain; charset=utf-8');
        }
        if ($descargar === 'firma') {
            firma_enviar_archivo($firma['firma'], $codigo . '.firma', 'application/octet-stream');
        }
        if (es_post() && $firma['con_serie']) {
            csrf_verificar();
            $serie = mb_substr(entrada('serie'), 0, 40);
            if ($serie !== '') {
                $serie_resultado = certificado_serie_coincide($codigo, $serie) ? 'coincide' : 'no_coincide';
            }
        }
    }
}

$metodos = metodos_borrado();
$enlace = fn (string $archivo): string => url('verificar.php?codigo=' . rawurlencode($certificado['codigo'] ?? '') . '&descargar=' . $archivo);

vista_cabecera([
    'titulo' => 'Verificar certificado',
    'descripcion' => 'Comprueba que un certificado de borrado de datos de RenuevaTI es auténtico escribiendo su código.',
    'activa' => 'verificar',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Verificar certificado</h1>
    <p class="bajada">Escribe el código que aparece en el certificado de borrado, o escanea su QR con la cámara de tu celular.</p>
  </header>

  <div class="verificar">
    <form class="verificar__form" method="get" action="<?= e(url('verificar.php')) ?>">
      <?= vista_campo([
          'nombre' => 'codigo', 'etiqueta' => 'Código del certificado', 'valor' => $entrada,
          'ayuda' => 'Empieza con RTI-C- y tiene 8 letras o números. No importa si usas mayúsculas.',
          'atributos' => ['placeholder' => 'RTI-C-XXXXXXXX', 'maxlength' => 40, 'autocomplete' => 'off',
                          'spellcheck' => 'false', 'autocapitalize' => 'characters'],
      ]) ?>
      <button class="boton boton--grande" type="submit"><?= icono('patch-check') ?> Verificar</button>
    </form>

    <?php if ($estado === 'valido'): ?>
    <section class="certificado" aria-labelledby="resultado-titulo">
      <div class="certificado__cabeza">
        <h2 id="resultado-titulo"><?= icono('patch-check-fill') ?> Certificado válido</h2>
        <span class="codigo"><?= e($certificado['codigo']) ?></span>
      </div>
      <dl class="certificado__datos">
        <div><dt>Fecha de borrado</dt><dd><?= e(fecha_cl($certificado['borrado_en'])) ?></dd></div>
        <div><dt>Equipo</dt><dd><?= e(trim($certificado['categoria'] . ' ' . ($certificado['marca_modelo'] ?? ''))) ?></dd></div>
        <div><dt>N° de serie o IMEI</dt><dd class="codigo"><?= e(serie_oculta($certificado['serie'])) ?></dd></div>
        <div>
          <dt>Método (NIST SP 800-88)</dt>
          <dd><?= e($metodos[$certificado['metodo']][0] ?? $certificado['metodo']) ?>
            <small><?= e($metodos[$certificado['metodo']][1] ?? '') ?></small></dd>
        </div>
        <div><dt>Técnica</dt><dd><?= e($certificado['tecnica']) ?></dd></div>
        <div><dt>Técnico responsable</dt><dd><?= e(nombre_corto($certificado['tecnico'])) ?></dd></div>
        <div><dt>Emitido el</dt><dd><?= e(fecha_hora_cl($certificado['emitido_en'])) ?></dd></div>
      </dl>

      <details class="certificado__firma">
        <summary><?= icono('shield-lock-fill') ?> <span>Firma digital válida</span> <small><?= e(FIRMA_ALGORITMO) ?></small>
          <span class="certificado__firma-ver">Cómo comprobarla <?= icono('chevron-down') ?></span></summary>
        <p>RenuevaTI firmó este certificado al emitirlo. Si alguien cambiara después cualquiera de sus datos, la firma dejaría de calzar y esta página lo avisaría.</p>
        <p>Para comprobarlo por tu cuenta, descarga el <a href="<?= e($enlace('contenido')) ?>">contenido firmado</a>, la <a href="<?= e($enlace('firma')) ?>">firma</a> y la <a href="<?= e(url('verificar.php?descargar=clave')) ?>">clave pública</a>, y ejecuta:</p>
        <pre class="comando"><code>openssl dgst -sha256 -verify renuevati-clave-publica.pem -signature <?= e($certificado['codigo']) ?>.firma <?= e($certificado['codigo']) ?>.txt</code></pre>
        <p class="nota-chica">Debe responder «Verified OK». Huella SHA-256 de la clave pública: <span class="codigo"><?= e(firma_huella()) ?></span></p>
        <?= vista_firma_probar($firma['contenido'], $firma['firma'], firma_clave_publica()) ?>
      </details>

      <?php if ($firma['con_serie']): ?>
      <form class="serie-comprobar" id="comprobar-serie" method="post" action="<?= e(url('verificar.php?codigo=' . rawurlencode($certificado['codigo']))) ?>#comprobar-serie">
        <?= csrf_campo() ?>
        <div class="serie-comprobar__fila">
          <div class="campo">
            <label for="serie-equipo">¿Tienes el equipo? Comprueba que este certificado sea suyo</label>
            <input type="text" id="serie-equipo" name="serie" maxlength="40" autocomplete="off" spellcheck="false" autocapitalize="characters" placeholder="N° de serie o IMEI del equipo" required>
          </div>
          <button class="boton boton--secundario" type="submit">Comprobar</button>
        </div>
        <?php if ($serie_resultado === 'coincide'): ?>
        <?= vista_aviso('exito', '<strong>Coincide.</strong> Este certificado corresponde al equipo con ese número de serie.') ?>
        <?php elseif ($serie_resultado === 'no_coincide'): ?>
        <?= vista_aviso('alerta', '<strong>No coincide.</strong> Ese número de serie no es el del equipo certificado. Revisa que esté bien escrito (en la etiqueta del equipo o en Ajustes, Acerca del teléfono).') ?>
        <?php endif; ?>
        <p class="nota-chica">Comparamos el número que escribes con la huella guardada en el certificado. No lo guardamos ni lo mostramos.</p>
      </form>
      <?php endif; ?>

      <p class="certificado__pie"><?= icono('eye-slash') ?> Por privacidad no mostramos datos del dueño y la serie aparece parcialmente oculta.</p>
    </section>

    <?php elseif ($estado === 'alterado'): ?>
    <?= vista_aviso('error', '<strong>No podemos confirmar este certificado.</strong> Existe un certificado con ese código, pero sus datos ya no coinciden con la firma digital de RenuevaTI: pudo ser modificado después de emitirse. No lo consideres válido y <a href="' . e(url('contacto.php')) . '">escríbenos</a> para revisarlo.') ?>

    <?php elseif ($estado === 'no_encontrado'): ?>
    <?= vista_aviso('alerta', '<strong>No encontramos un certificado con ese código.</strong> Revisa que esté bien escrito: los códigos no usan el número 0, la letra O, el número 1 ni la letra I. Si lo copiaste de un certificado en papel y sigue sin aparecer, <a href="' . e(url('contacto.php')) . '">escríbenos</a>.') ?>

    <?php elseif ($estado === 'formato'): ?>
    <?= vista_aviso('error', '<strong>Ese código no tiene la forma de un certificado.</strong> Debe verse así: <span class="codigo">RTI-C-8HWK3TQP</span> (RTI-C- seguido de 8 letras o números).') ?>
    <?php endif; ?>

    <?php if ($estado !== 'valido'): ?>
    <h2 class="solo-lectores">Ayuda</h2>
    <div class="ayuda-lista">
      <div>
        <h3><?= icono('file-earmark-text') ?> ¿Dónde está el código?</h3>
        <p>En la parte superior del certificado en PDF que enviamos por correo al dueño del equipo, junto al código QR.</p>
      </div>
      <div>
        <h3><?= icono('shield-check') ?> ¿Qué comprueba esta página?</h3>
        <p>Que lo emitió RenuevaTI, que nadie cambió sus datos (su firma digital calza) y qué método de borrado se aplicó.</p>
      </div>
    </div>
    <details class="plegable">
      <summary><h2>Los tres métodos de borrado</h2> <small>Estándar NIST SP 800-88</small></summary>
      <div class="plegable__cuerpo">
        <dl class="canje__tabla">
          <?php foreach ($metodos as [$nombre, $explicacion]): ?>
          <div><dt><?= e($nombre) ?></dt><dd><?= e($explicacion) ?></dd></div>
          <?php endforeach; ?>
        </dl>
        <p><a href="<?= e(url('laboratorio.php')) ?>">Míralo en vivo: formatear no es borrar</a></p>
      </div>
    </details>
    <?php endif; ?>
  </div>
</div>

<?php vista_pie(['scripts' => ['firma.js']]);
