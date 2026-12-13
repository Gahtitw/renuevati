<?php
// -- Certificado de borrado del equipo, para verlo o descargarlo.
/**
 * Certificado de borrado del equipo, para verlo, imprimirlo o guardarlo en PDF (CU-15, RF-26).
 *
 * Si el técnico ya generó el archivo PDF, se ofrece descargarlo. Si no, esta
 * página sirve como certificado: el botón "Imprimir o guardar en PDF" usa la
 * función de imprimir del navegador.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);
$id = (int) ($_GET['equipo'] ?? 0);
$equipo = equipo_de_usuario((int) $actor['id'], $id);

if (!$equipo || !$equipo['certificado']) {
    error_pagina(404, 'Este equipo todavía no tiene certificado', 'El certificado aparece cuando se borran los datos del equipo.');
}

$certificado = certificado_publico($equipo['certificado']);
$metodos = metodos_borrado();
$borrado = bd_fila(
    'SELECT b.herramienta, c.pdf_ruta FROM certificado c JOIN borrado b ON b.id = c.borrado_id WHERE c.codigo = ?',
    [$equipo['certificado']]
);

// Archivo PDF del certificado: se genera al borrar y, si falta, en este momento. La ruta se arma con el código, nunca con texto del usuario.
if (isset($_GET['pdf']) && ($pdf = certificado_pdf_asegurar($equipo['certificado']))) {
    actividad('descargo_certificado', 'certificado', $equipo['certificado']);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Certificado-' . $equipo['certificado'] . '.pdf"');
    header('Content-Length: ' . filesize($pdf));
    readfile($pdf);
    exit;
}

$serie = $equipo['serie_leida'] ?: $equipo['serie_declarada'];
$titular = $cuenta['tipo'] === 'empresa' ? $cuenta['razon_social'] : trim($cuenta['nombres'] . ' ' . $cuenta['apellidos']);

vista_app_abrir(['titulo' => 'Certificado ' . $equipo['certificado'], 'activa' => 'entregas']);
?>

<p class="migas no-imprimir"><a href="<?= e(url('usuario/equipo.php?id=' . $id)) ?>"><?= icono('arrow-left') ?> <?= e(equipo_nombre($equipo)) ?></a></p>

<div class="fila-botones no-imprimir">
  <button class="boton" type="button" data-imprimir><?= icono('printer') ?> Imprimir o guardar en PDF</button>
  <a class="boton boton--secundario" href="<?= e(url('usuario/certificado.php?equipo=' . $id . '&pdf=1')) ?>"><?= icono('file-earmark-pdf') ?> Descargar PDF</a>
</div>

<article class="hoja">
  <header class="hoja__cabeza">
    <img src="<?= e(asset('img/logo-completo-sin-fondo.png')) ?>" alt="RenuevaTI" width="149" height="52">
    <div class="etiqueta-codigo"><span>Certificado</span><strong><?= e($certificado['codigo']) ?></strong></div>
  </header>

  <h1>Certificado de borrado de datos</h1>
  <p>RenuevaTI certifica que los datos del equipo descrito a continuación fueron eliminados según el estándar NIST SP 800-88, con el método y la técnica indicados.</p>

  <dl class="ficha">
    <div><dt>Titular</dt><dd><?= e($titular) ?></dd></div>
    <div><dt>Equipo</dt><dd><?= e(trim($certificado['categoria'] . ' ' . ($certificado['marca_modelo'] ?? ''))) ?></dd></div>
    <div><dt>N° de serie o IMEI</dt><dd class="codigo"><?= e($serie ?: 'No registrada') ?></dd></div>
    <div><dt>Sticker</dt><dd class="codigo"><?= e($equipo['sticker'] ?? '') ?></dd></div>
    <div><dt>Fecha de borrado</dt><dd><?= e(fecha_hora_cl($certificado['borrado_en'])) ?></dd></div>
    <div><dt>Método (NIST SP 800-88)</dt><dd><?= e($metodos[$certificado['metodo']][0] ?? $certificado['metodo']) ?></dd></div>
    <div><dt>Técnica</dt><dd><?= e($certificado['tecnica']) ?></dd></div>
    <div><dt>Herramienta</dt><dd><?= e($borrado['herramienta'] ?? '') ?></dd></div>
    <div><dt>Técnico responsable</dt><dd><?= e($certificado['tecnico']) ?></dd></div>
    <div><dt>Emitido el</dt><dd><?= e(fecha_hora_cl($certificado['emitido_en'])) ?></dd></div>
  </dl>

  <p class="hoja__pie">Cualquier persona puede comprobar este certificado, sin ver los datos del titular, en
    <strong><?= e(url_absoluta('verificar.php?codigo=' . $certificado['codigo'])) ?></strong></p>
</article>

<?php vista_app_cerrar(['activa' => 'entregas', 'bot' => false, 'scripts' => ['cuenta.js']]);
