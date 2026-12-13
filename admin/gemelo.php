<?php
// -- Gemelo digital: simula reglas de retiro sin tocar nada real.
/**
 * Gemelo digital de los retiros.
 * Una copia simulada de la red de puntos de acopio, que parte con los niveles y ritmos
 * reales de los sensores. El administrador mueve la regla con que sale el camión y ve,
 * con cientos de futuros simulados (Monte Carlo), los kilómetros y el riesgo de que un
 * tacho se llene; y puede pedir la mejor regla. Solo simula: no cambia nada del sistema.
 * La simulación corre en el navegador (assets/js/gemelo-motor.js, en un Web Worker).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador', ['administrador']);
$datos = gemelo_datos();
$hoy = $datos['actual'];
$sin_medir = count(array_filter($datos['puntos'], fn ($p) => !$p['medido']));

/** Un control deslizante con su valor a la vista. */
$control = function (string $id, string $etiqueta, float $min, float $max, float $paso, float $valor, string $unidad, string $ayuda = ''): string {
    return '<div class="gemelo__control"><label for="gemelo-' . $id . '">' . e($etiqueta) . ' <output for="gemelo-' . $id . '" data-valor="' . $id . '"></output></label>'
        . '<input type="range" id="gemelo-' . $id . '" data-control="' . $id . '" data-unidad="' . e($unidad) . '" min="' . $min . '" max="' . $max . '" step="' . $paso . '" value="' . $valor . '"'
        . ($ayuda !== '' ? ' aria-describedby="gemelo-' . $id . '-ayuda"' : '') . '>'
        . ($ayuda !== '' ? '<p class="nota-chica" id="gemelo-' . $id . '-ayuda">' . e($ayuda) . '</p>' : '') . '</div>';
};

vista_interno_abrir(['titulo' => 'Gemelo digital', 'activa' => 'logistica', 'mapa' => true]);
?>

<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url('admin/logistica.php')) ?>">Acopio y retiros</a> / Gemelo digital</p>
    <h1>Gemelo digital de los retiros</h1>
  </div>
  <p>Una copia simulada de los tachos y el camión, con los niveles y ritmos que miden los sensores. Cambia la regla y mira qué pasaría: se simulan <?= (int) $datos['simulaciones'] ?> futuros posibles. Aquí no se cambia nada de verdad.</p>
</div>

<?= vista_ayuda_interna('adm-gemelo') ?>

<?php if (count($datos['puntos']) < 2): ?>
<?= vista_aviso('info', 'El gemelo necesita al menos dos puntos de acopio activos con ubicación.') ?>
<?php else: ?>

<noscript><?= vista_aviso('alerta', 'El gemelo digital necesita JavaScript.') ?></noscript>

<div class="gemelo" data-gemelo hidden>
  <script type="application/json" data-gemelo-datos><?= json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

  <section class="tarjeta gemelo__controles" aria-labelledby="regla-titulo">
    <h2 id="regla-titulo">Tu regla</h2>
    <?= $control('umbral', 'Retirar cuando el tacho llegue a', 40, 95, 5, $hoy['umbral'], '%') ?>
    <?= $control('cada', 'El camión puede salir cada', 1, 5, 1, $hoy['cada'], 'días hábiles') ?>
    <?= $control('anticipa', 'Adelantar los que se llenan en', 0, 3, 1, $hoy['anticipa'], 'días') ?>
    <?= $control('paradas', 'Paradas máximas por salida', 2, max(3, min(12, count($datos['puntos']))), 1, min($hoy['paradas'], count($datos['puntos'])), 'paradas') ?>
    <h3>¿Y si…?</h3>
    <?= $control('entregas', 'La gente entrega', 50, 200, 10, 100, '% de lo de hoy', 'Por ejemplo, 150 % en una campaña.') ?>
    <?= $control('irregularidad', 'Qué tan irregular llega', 50, 250, 25, 100, '% de lo medido') ?>
    <div class="gemelo__control">
      <label for="gemelo-dias">Simular los próximos</label>
      <select class="campo-chico" id="gemelo-dias" data-control="dias"><option value="30">30 días</option><option value="60" selected>60 días</option><option value="90">90 días</option></select>
    </div>
    <div class="gemelo__control">
      <label for="gemelo-riesgo">Riesgo que aceptas de que un tacho se llene</label>
      <select class="campo-chico" id="gemelo-riesgo" data-control="riesgo"><option value="0.01">1 %</option><option value="0.05" selected>5 %</option><option value="0.1">10 %</option><option value="0.2">20 %</option></select>
    </div>
    <button class="boton boton--ancho" type="button" data-buscar><?= icono('magic') ?> <span>Buscar la mejor regla</span></button>
    <button class="boton boton--secundario boton--ancho" type="button" data-volver>Volver a la regla de hoy</button>
    <p class="gemelo__estado" role="status" data-estado></p>
  </section>

  <div class="gemelo__resultados">
    <section class="tarjeta" aria-labelledby="comparacion-titulo">
      <h2 id="comparacion-titulo">Qué cambia</h2>
      <div class="tabla-caja">
        <table class="tabla tabla--densa gemelo__tabla">
          <thead><tr><th scope="col">En un mes</th><th scope="col"><span class="clave clave--hoy"></span> Regla de hoy</th><th scope="col"><span class="clave clave--tuya"></span> Tu regla</th><th scope="col">Diferencia</th></tr></thead>
          <tbody data-comparacion></tbody>
        </table>
      </div>
      <p class="nota-chica">Entre paréntesis, 8 de cada 10 futuros caen en ese rango.</p>
    </section>

    <section class="tarjeta" aria-labelledby="serie-titulo">
      <h2 id="serie-titulo">El tacho más lleno, día a día</h2>
      <p class="gemelo__leyenda"><span><span class="clave clave--hoy"></span> Regla de hoy (la mitad de los futuros queda bajo la línea)</span> <span><span class="clave clave--tuya"></span> Tu regla, y en la franja 8 de cada 10 futuros</span></p>
      <div class="curva" data-grafico-serie></div>
      <details class="gemelo__datos"><summary>Ver como tabla</summary><div class="tabla-caja"><table class="tabla tabla--densa"><thead><tr><th scope="col">Día</th><th scope="col">Hoy</th><th scope="col">Tu regla</th><th scope="col">8 de cada 10</th></tr></thead><tbody data-tabla-serie></tbody></table></div></details>
    </section>

    <section class="tarjeta" aria-labelledby="frontera-titulo" data-frontera hidden>
      <h2 id="frontera-titulo">Todas las reglas probadas</h2>
      <p>Cada punto es una regla: más a la izquierda recorre menos kilómetros y más abajo tiene menos riesgo. Toca un punto para usar esa regla.</p>
      <div class="curva" data-grafico-frontera></div>
      <p data-recomendada></p>
      <details class="gemelo__datos"><summary>Ver las 8 mejores como tabla</summary><div class="tabla-caja"><table class="tabla tabla--densa"><thead><tr><th scope="col">Regla</th><th scope="col">Km al mes</th><th scope="col">Salidas</th><th scope="col">Riesgo</th></tr></thead><tbody data-tabla-frontera></tbody></table></div></details>
    </section>

    <section class="tarjeta" aria-labelledby="pelicula-titulo">
      <h2 id="pelicula-titulo">Míralo en el mapa</h2>
      <p>Un futuro típico con tu regla: los tachos se llenan y el camión sale cuando corresponde.</p>
      <div class="gemelo__mapa" data-mapa role="img" aria-label="Mapa de los puntos de acopio con su nivel simulado y la ruta del camión"></div>
      <div class="gemelo__pelicula">
        <button class="boton boton--chico" type="button" data-reproducir><?= icono('play-fill') ?> <span>Reproducir</span></button>
        <label class="solo-lectores" for="gemelo-dia">Día de la simulación</label>
        <input type="range" id="gemelo-dia" min="0" max="59" step="1" value="0" data-dia>
        <output for="gemelo-dia" data-dia-texto></output>
      </div>
      <p class="gemelo__suceso" data-suceso></p>
    </section>

    <section class="tarjeta">
      <details>
        <summary><strong>Cómo funciona y qué supone</strong></summary>
        <ul class="gemelo__supuestos">
          <li><strong>Datos reales:</strong> nivel de hoy, ritmo (regresión lineal) y variación diaria de cada punto, medidos por los sensores en los últimos 30 días.<?= $sin_medir ? ' Hay ' . $sin_medir . ' sin lecturas suficientes: se les supone el ritmo del punto del medio.' : '' ?></li>
          <li><strong>Azar:</strong> lo que entra cada día sigue una distribución gamma. Todas las reglas se prueban con los mismos futuros, así la diferencia no es suerte.</li>
          <li><strong>Camión:</strong> sale de lunes a viernes por la mañana, si corresponde. Recorre la ruta más corta posible (programación dinámica de Held-Karp), con 1,3 veces la línea recta; va a <?= (int) $datos['kmh'] ?> km/h y demora <?= (int) $datos['minutos_parada'] ?> minutos por parada.</li>
          <li><strong>Tacho lleno:</strong> el día que llega a 100 % no recibe más. El riesgo es la proporción de futuros en que eso pasa al menos una vez.</li>
        </ul>
        <p>Si una regla te convence, el nivel de retiro se cambia en <a href="<?= e(url('admin/configuracion.php')) ?>">Puntos y canjes, pestaña Valores</a>.</p>
      </details>
    </section>
  </div>
</div>
<?php endif; ?>

<?php vista_interno_cerrar(['mapa' => true, 'scripts' => ['gemelo-motor.js', 'gemelo.js']]);
