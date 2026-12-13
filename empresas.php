<?php
// -- Página para empresas: cómo donan sus equipos y qué reciben a cambio.
/**
 * Empresas: cómo donar equipos, qué reciben a cambio y quiénes ya lo hicieron.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$empresas = empresas_que_donan(24);
$umbral = (int) parametro('umbral_empresa', '20');
$plazo = (int) parametro('plazo_empresas_h', '72');

vista_cabecera([
    'titulo' => 'Empresas',
    'descripcion' => "Retiramos gratis los equipos que tu empresa renueva, desde {$umbral} unidades, con un certificado de borrado por cada uno.",
    'activa' => 'empresas',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Para empresas que renuevan equipos</h1>
    <p class="bajada">Con <?= $umbral ?> equipos o más los retiramos en tu dirección. Es gratis, y recibes un certificado de borrado por cada uno y un sello de empresa donante.</p>
    <div class="fila-botones">
      <a class="boton boton--grande" href="<?= e(url('cuenta/crear.php?tipo=empresa')) ?>">Registrar mi empresa</a>
      <a class="boton boton--secundario boton--grande" href="<?= e(url('contacto.php')) ?>">Hacer una consulta</a>
    </div>
  </header>

  <ol class="pasos pasos--pagina">
    <li><h2>Registras tu empresa</h2><p>Con su RUT. La verificamos en un plazo de <?= $plazo ?> horas.</p></li>
    <li><h2>Declaras los equipos</h2><p>Uno a uno o con una planilla, y propones una fecha.</p></li>
    <li><h2>Pasamos a buscarlos</h2><p>Si son menos de <?= $umbral ?>, los llevas a un <a href="<?= e(url('puntos-acopio.php')) ?>">punto de acopio</a>.</p></li>
    <li><h2>Recibes tus certificados</h2><p>Uno por equipo, y tu sello para el sitio web.</p></li>
  </ol>

  <?php if ($empresas): ?>
  <h2 class="titulo-bloque">Ya donaron</h2>
  <ul class="empresas">
    <?php foreach ($empresas as $emp): ?>
    <li><?php if ($emp['logo']): ?><img src="<?= e(url($emp['logo'])) ?>" alt="" loading="lazy"><?php else: ?><?= icono('building-check') ?><?php endif; ?> <?= e($emp['razon_social']) ?></li>
    <?php endforeach; ?>
  </ul>
  <p class="nota nota--pie">Empresas verificadas que aceptaron aparecer aquí. Las empresas siempre donan: sus equipos no suman puntos.</p>
  <?php endif; ?>
</div>

<?php vista_pie();
