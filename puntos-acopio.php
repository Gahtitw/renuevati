<?php
// -- Mapa y lista de los puntos de acopio, con búsqueda por comuna.
/**
 * Puntos de acopio (CU-01, RF-10): el mapa y la lista de los puntos activos, con búsqueda por comuna o ubicación.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$puntos = puntos_acopio_activos();

vista_cabecera([
    'titulo' => 'Puntos de acopio',
    'descripcion' => 'Dónde dejar tu computador o celular en desuso en la Región Metropolitana: mapa, dirección y horario de cada punto.',
    'activa' => 'puntos',
    'mapa' => (bool) $puntos,
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Puntos de acopio</h1>
    <p class="bajada">Junto a cada tacho hay una cinta de stickers: pega uno en tu equipo, escanéalo y déjalo.</p>
  </header>

  <?php if (!$puntos): ?>
  <p class="estado-vacio">Todavía no hay puntos de acopio publicados. Vuelve pronto o <a href="<?= e(url('contacto.php')) ?>">escríbenos</a> para proponer uno.</p>
  <?php else: ?>
  <div class="puntos" data-puntos>
    <div class="puntos__mapa" id="mapa-puntos" data-puntos-mapa>El mapa necesita JavaScript. La lista de puntos está disponible al lado.</div>
    <div class="puntos__panel">
      <div class="campo">
        <label for="buscar-comuna">Buscar por comuna</label>
        <input type="search" id="buscar-comuna" placeholder="Ej. Quilicura" list="lista-comunas" autocomplete="off" data-puntos-buscar>
        <datalist id="lista-comunas">
          <?php foreach (array_unique(array_column($puntos, 'comuna')) as $comuna): ?>
          <option value="<?= e($comuna) ?>"></option>
          <?php endforeach; ?>
        </datalist>
      </div>
      <button class="boton boton--secundario boton--chico" type="button" data-puntos-ubicacion data-necesita-internet><?= icono('crosshair') ?> Usar mi ubicación</button>
      <p class="puntos__estado" role="status" data-puntos-estado><?= count($puntos) ?> puntos de acopio activos.</p>
      <ul class="puntos__lista" data-puntos-lista>
        <?php foreach ($puntos as $p): ?>
        <li data-punto="<?= (int) $p['id'] ?>" data-comuna="<?= e(mb_strtolower($p['comuna'])) ?>">
          <button class="puntos__nombre" type="button" data-punto-ver="<?= (int) $p['id'] ?>"><?= e($p['nombre']) ?></button>
          <span><?= icono('geo-alt') ?><?= e($p['direccion']) ?>, <?= e($p['comuna']) ?></span>
          <span><?= icono('clock') ?><?= e($p['horario']) ?></span>
          <span class="puntos__distancia" data-punto-distancia hidden></span>
          <a href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e($p['latitud']) ?>,<?= e($p['longitud']) ?>" target="_blank" rel="noopener noreferrer" data-necesita-internet>Cómo llegar<span class="solo-lectores"> a <?= e($p['nombre']) ?> (se abre en otra pestaña)</span></a>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <script type="application/json" id="puntos-datos"><?= json_encode(array_map(fn ($p) => [
      'id' => (int) $p['id'], 'nombre' => $p['nombre'], 'comuna' => $p['comuna'], 'direccion' => $p['direccion'],
      'horario' => $p['horario'], 'lat' => (float) $p['latitud'], 'lng' => (float) $p['longitud'],
  ], $puntos), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <p class="nota nota--pie">También puedes dejar un equipo sin cuenta: cuenta como donación anónima, sin puntos ni certificado a tu nombre. Con <?= (int) parametro('umbral_empresa', '20') ?> equipos o más, <a href="<?= e(url('empresas.php')) ?>">los retiramos en tu empresa</a>.</p>
  <?php endif; ?>
</div>

<?php vista_pie(['mapa' => (bool) $puntos, 'scripts' => $puntos ? ['mapa.js'] : []]);
