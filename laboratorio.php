<?php
// -- Laboratorio forense: demuestro que formatear no borra, con un disco de verdad dentro del navegador y una demostración narrada.
/**
 * Laboratorio forense: demuestra que formatear no borra. Un disco FAT16 de verdad dentro del navegador se
 * llena con archivos (también los de quien mira), se formatea, se recupera y se borra como en la planta.
 * El servidor no interviene: assets/js/forense-motor.js hace todo en un hilo aparte y nada se envía.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$metodos = metodos_borrado();
vista_cabecera([
    'titulo' => 'Laboratorio forense',
    'descripcion' => 'Formatear no es borrar: llena un disco, formatéalo, recupera sus fotos y bórralo con los métodos NIST, todo dentro de tu navegador.',
    'activa' => 'laboratorio',
]);
?>

<div class="contenedor lab">
  <header class="pagina-titulo lab__titulo">
    <h1>Formatear no es borrar</h1>
    <p class="bajada">Un disco de verdad de 16 MB, dentro de tu navegador. Formatéalo, recupera lo que tenía y bórralo como en la planta. Nada sale de este equipo.</p>
  </header>

  <noscript><?= vista_aviso('alerta', 'El laboratorio necesita JavaScript.') ?></noscript>

  <div class="lab__cuerpo" data-lab data-lab-worker="<?= e(asset('js/forense-worker.js') . '&m=' . filemtime(RAIZ . '/assets/js/forense-motor.js')) ?>"<?= voz_disponible() ? ' data-voz="' . e(url('api/voz.php')) . '" data-csrf="' . e(csrf_token()) . '"' : '' ?> hidden>
    <div class="lab__grupos">
      <div class="lab__grupo" role="group" aria-labelledby="lab-g1" data-lab-grupo="1">
        <p class="lab__grupo-titulo" id="lab-g1"><b>1</b> Perder los archivos</p>
        <div class="lab__botones">
          <button class="boton boton--chico" type="button" data-lab-accion="formatear"><?= icono('eraser') ?> Formato rápido</button>
          <button class="boton boton--secundario boton--chico" type="button" data-lab-accion="eliminar"><?= icono('trash3') ?> Eliminar todo</button>
        </div>
      </div>
      <div class="lab__grupo" role="group" aria-labelledby="lab-g2" data-lab-grupo="2">
        <p class="lab__grupo-titulo" id="lab-g2"><b>2</b> Recuperarlos</p>
        <div class="lab__botones"><button class="boton boton--chico" type="button" data-lab-accion="recuperar"><?= icono('search') ?> Recuperar archivos</button></div>
      </div>
      <div class="lab__grupo" role="group" aria-labelledby="lab-g3" data-lab-grupo="3">
        <p class="lab__grupo-titulo" id="lab-g3"><b>3</b> Borrar de verdad</p>
        <div class="lab__botones">
          <button class="boton boton--chico" type="button" data-lab-accion="limpiar"><?= icono('shield-check') ?> Limpiar (NIST)</button>
          <button class="boton boton--secundario boton--chico" type="button" data-lab-accion="purgar"><?= icono('lock') ?> Purgar (NIST)</button>
        </div>
      </div>
      <div class="lab__grupo" role="group" aria-labelledby="lab-g4" data-lab-grupo="4">
        <p class="lab__grupo-titulo" id="lab-g4"><b>4</b> Comprobarlo</p>
        <div class="lab__botones"><button class="boton boton--chico" type="button" data-lab-accion="comprobar"><?= icono('clipboard-check') ?> Comprobar el borrado</button></div>
      </div>
    </div>

    <div class="lab__fila">
      <div class="lab__mensaje" data-lab-mensaje-caja>
        <p role="status" data-lab-mensaje>Preparando el disco…</p>
        <progress class="lab__progreso" max="1" value="0" data-lab-progreso hidden></progress>
      </div>
      <div class="lab__menores">
        <button class="boton boton--texto boton--chico" type="button" data-lab-demo><?= icono('play-circle') ?> <span>Ver la demostración narrada</span></button>
        <label class="boton boton--texto boton--chico lab__archivo"><?= icono('image') ?> Agregar una foto tuya
          <input class="solo-lectores" type="file" multiple accept="image/*,.pdf,.txt,.csv,.docx,.xlsx" data-lab-agregar></label>
        <button class="boton boton--texto boton--chico" type="button" data-lab-reiniciar><?= icono('arrow-counterclockwise') ?> Volver a empezar</button>
        <button class="boton boton--texto boton--chico" type="button" data-lab-completa hidden><?= icono('arrows-fullscreen') ?> <span>Pantalla completa</span></button>
      </div>
    </div>

    <?php // Subtítulos de la demostración narrada: explican cada paso mientras se lee en voz alta (laboratorio.js). ?>
    <div class="lab__narracion" data-lab-narracion hidden>
      <p class="lab__narracion-paso" data-lab-narracion-paso></p>
      <p class="lab__narracion-texto" aria-live="polite" data-lab-narracion-texto></p>
    </div>

    <div class="lab__mesa" data-lab-mesa>
      <section class="lab__caja" aria-labelledby="lab-mapa-titulo">
        <div class="lab__cabeza">
          <h2 id="lab-mapa-titulo">El disco por dentro</h2>
          <span data-lab-resumen></span>
        </div>
        <canvas class="lab__mapa" width="1280" height="560" tabindex="0" role="img" aria-label="Mapa del disco" data-lab-mapa></canvas>
        <ul class="lab__leyenda" aria-label="Qué hay en cada bloque">
          <li><span class="lab__color lab__color--sistema" aria-hidden="true"></span> Índice <b data-lab-cuenta="sistema"></b></li>
          <li><span class="lab__color lab__color--foto" aria-hidden="true"></span> Fotos y documentos <b data-lab-cuenta="foto"></b></li>
          <li><span class="lab__color lab__color--texto" aria-hidden="true"></span> Texto <b data-lab-cuenta="texto"></b></li>
          <li><span class="lab__color lab__color--azar" aria-hidden="true"></span> Cifrado <b data-lab-cuenta="azar"></b></li>
          <li><span class="lab__color lab__color--vacio" aria-hidden="true"></span> Vacío <b data-lab-cuenta="vacio"></b></li>
        </ul>
        <div>
          <p class="lab__hex-titulo" data-lab-hex-titulo>Toca un bloque para ver sus bytes.</p>
          <pre class="lab__hex" data-lab-hex aria-label="Bytes del bloque elegido, en hexadecimal"></pre>
        </div>
      </section>

      <div class="lab__panel">
        <section class="lab__ventana" aria-labelledby="lab-windows-titulo">
          <div class="lab__barra"><?= icono('hdd') ?> <h2 id="lab-windows-titulo">Lo que muestra Windows</h2><span data-lab-libre></span></div>
          <ul class="lab__lista" data-lab-lista></ul>
        </section>
        <section class="lab__ventana lab__ventana--forense" aria-labelledby="lab-hallazgos-titulo">
          <div class="lab__barra"><?= icono('search') ?> <h2 id="lab-hallazgos-titulo">Lo que hay de verdad</h2><span data-lab-hallazgos-resumen></span></div>
          <ul class="lab__recuperados" data-lab-recuperados></ul>
          <p class="lab__sin" data-lab-sin>Presiona «Recuperar archivos» para leer el disco sector por sector.</p>
        </section>
      </div>
    </div>

    <div class="lab__personales" data-lab-personales></div>

    <section class="lab__caja" aria-labelledby="lab-prueba-titulo" data-lab-prueba hidden>
      <div class="lab__cabeza">
        <h2 id="lab-prueba-titulo">Prueba del borrado</h2>
        <label class="lab__muestra">Sectores al azar
          <select data-lab-cuantos><option value="100">100</option><option value="300">300</option><option value="1000" selected>1.000</option><option value="3000">3.000</option></select>
        </label>
      </div>
      <p class="lab__veredicto" data-lab-veredicto></p>
      <dl class="lab__datos" data-lab-datos></dl>
      <p class="lab__acciones"><button class="boton boton--secundario boton--chico" type="button" data-lab-informe><?= icono('download') ?> Guardar el informe</button></p>
    </section>

    <section class="lab__caja" aria-labelledby="lab-tabla-titulo" data-lab-resultados hidden>
      <h2 id="lab-tabla-titulo">Lo que pasó en esta sesión</h2>
      <div class="tabla-caja">
        <table>
          <thead><tr><th scope="col">Qué se hizo</th><th scope="col">Archivos que muestra Windows</th><th scope="col">Bloques que cambiaron</th><th scope="col">Archivos recuperados</th><th scope="col">Datos personales a la vista</th></tr></thead>
          <tbody data-lab-filas></tbody>
        </table>
      </div>
    </section>
  </div>

  <div class="plegables lab__explica">
  <details class="plegable">
    <summary><h2>Por qué pasa</h2> <small>Eliminar, limpiar, purgar y comprobar</small></summary>
    <div class="plegable__cuerpo">
    <div class="lab__columnas">
      <div><h3>Eliminar o formatear</h3><p>Es como arrancar el índice de un libro: las páginas siguen ahí. Windows marca el espacio como libre y cualquier programa de recuperación las lee.</p></div>
      <div><h3><?= e($metodos['limpiar'][0]) ?></h3><p>Escribe ceros en todos los sectores. <?= e(preg_replace('/^[^.]*\.\s*/', '', $metodos['limpiar'][1])) ?></p></div>
      <div><h3><?= e($metodos['purgar'][0]) ?></h3><p>Cifra todo con una clave al azar de 256 bits y la destruye: sin la clave, los datos no se distinguen del ruido. <?= e(preg_replace('/^[^.]*\.\s*/', '', $metodos['purgar'][1])) ?></p></div>
      <div><h3>Comprobar</h3><p>Se leen sectores al azar. Si ninguno tiene datos, la estadística dice cuánto podría quedar como máximo. NIST SP 800-88 pide verificar cada borrado.</p></div>
    </div>
    <p>En RenuevaTI ningún equipo avanza sin su borrado y su certificado. <a href="<?= e(url('verificar.php')) ?>">Verifica uno aquí</a>.</p>
    </div>
  </details>
  <details class="plegable">
    <summary><h2>Hazlo con un pendrive de verdad</h2> <small>Y con una imagen de disco</small></summary>
    <div class="plegable__cuerpo">
    <p>Usa uno que no tenga nada importante. El programa solo lee: no puede escribir ni borrar.</p>
    <ol class="lab__instrucciones">
      <li>Copia unas fotos al pendrive y dale <strong>Formatear</strong> en Windows, con «Formato rápido» marcado.</li>
      <li>Abre PowerShell <strong>como administrador</strong> en la carpeta donde bajaste <a href="<?= e(url('assets/descargas/renuevati-imagen-pendrive.ps1')) ?>" download>renuevati-imagen-pendrive.ps1</a> y ejecuta (cambia la E por la letra de tu pendrive):
        <code class="lab__comando">powershell -ExecutionPolicy Bypass -File .\renuevati-imagen-pendrive.ps1 -Unidad E</code></li>
      <li>Abre aquí el archivo <strong>pendrive.img</strong> que se creó. Se revisa en tu navegador, no se sube.
        <label class="boton boton--secundario boton--chico lab__archivo"><?= icono('folder2-open') ?> Abrir una imagen de disco
          <input class="solo-lectores" type="file" accept=".img,.dd,.bin,.raw" data-lab-abrir></label></li>
      <li>Ahora formatéalo otra vez <strong>sin</strong> «Formato rápido» (Windows escribe ceros en todo) y repite los pasos 2 y 3: ya no aparece nada.</li>
    </ol>
    <p>¿No tienes un pendrive a mano? <button class="boton boton--secundario boton--chico" type="button" data-lab-guardar><?= icono('download') ?> Guarda el disco de ejemplo como imagen</button> y ábrelo en el paso 3. Es un FAT16 normal: también lo abre cualquier programa que lea imágenes de disco.</p>
    </div>
  </details>
  </div>
</div>

<dialog class="lab-ficha" data-lab-ficha aria-labelledby="lab-ficha-titulo">
  <div class="lab-ficha__cabeza"><h2 id="lab-ficha-titulo" data-lab-ficha-titulo></h2>
    <button class="boton boton--texto boton--chico" type="button" data-lab-ficha-cerrar><?= icono('x-lg') ?> Cerrar</button></div>
  <div data-lab-ficha-cuerpo></div>
  <p class="lab__acciones"><a class="boton boton--secundario boton--chico" data-lab-ficha-bajar download><?= icono('download') ?> Guardar el archivo recuperado</a></p>
</dialog>

<?php vista_pie(['bot' => false, 'scripts' => ['laboratorio.js']]);
