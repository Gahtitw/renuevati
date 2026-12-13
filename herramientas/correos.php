<?php
// -- La bandeja de pruebas: aquí veo los correos que «envía» el sistema.
/**
 * Bandeja de correos simulados. SOLO PARA DESARROLLO.
 *
 * Con XAMPP no hay servidor de correo: cada correo se guarda en storage/correos
 * y aquí se pueden leer. Esta página responde "no encontrada" si el sitio no
 * está en modo desarrollo o si se abre desde otro computador.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$es_local = in_array(ip_cliente(), ['127.0.0.1', '::1'], true);
if (!correo_simulado() || !$es_local) {
    error_pagina(404, 'No encontramos esa página', 'Puede que la dirección esté mal escrita o que la página ya no exista.');
}
sin_cache();

$carpeta = RAIZ . '/storage/correos/';

// Ver un correo: se muestra tal como llegaría.
$ver = entrada('ver');
if ($ver !== '') {
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}\.html$/', $ver) || !is_file($carpeta . $ver)) {
        error_pagina(404, 'No encontramos ese correo', 'Puede que se haya borrado de la bandeja de pruebas.');
    }
    cabeceras_seguridad(true);   // los correos usan estilos en línea
    echo file_get_contents($carpeta . $ver);
    exit;
}

$archivos = glob($carpeta . '*.html') ?: [];
rsort($archivos);
$correos = [];
foreach (array_slice($archivos, 0, 60) as $archivo) {
    $primera = (string) fgets(fopen($archivo, 'r'));
    if (preg_match('/^<!--SOBRE (.+) -->/', $primera, $m) && ($sobre = json_decode($m[1], true))) {
        $correos[] = $sobre + ['archivo' => basename($archivo)];
    }
}

vista_cabecera(['titulo' => 'Bandeja de pruebas', 'indexar' => false]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <span class="etiqueta etiqueta--ambar"><?= icono('wrench-adjustable') ?> Solo desarrollo</span>
    <h1>Bandeja de pruebas</h1>
    <p class="bajada">Aquí quedan los correos que el sistema “envía” mientras trabajas en tu computador. Los más nuevos van primero.</p>
  </header>

  <?php if (!$correos): ?>
  <p class="estado-vacio">Todavía no hay correos. Crea una cuenta o pide recuperar una contraseña y aparecerán aquí.</p>
  <?php else: ?>
  <div class="bandeja">
    <?php foreach ($correos as $c): ?>
    <a href="<?= e(url('herramientas/correos.php?ver=' . $c['archivo'])) ?>" target="_blank" rel="noopener">
      <time><?= e(fecha_hora_cl($c['fecha'])) ?></time>
      <span><?= e($c['para']) ?></span>
      <strong><?= e($c['asunto']) ?></strong>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php vista_pie(['bot' => false]);
