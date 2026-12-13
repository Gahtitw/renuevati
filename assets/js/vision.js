// -- La inteligencia artificial que reconoce el equipo en una foto.
/*
 * RenuevaTI · La IA reconoce el equipo en una foto (visión por computador).
 *
 * Una red neuronal convolucional, MobileNet v2 entrenada con ImageNet, corre en el
 * mismo navegador con TensorFlow.js: la foto no se envía a ningún servidor para
 * analizarla. De las 1.000 clases que distingue, las de equipos electrónicos se
 * traducen a las categorías de RenuevaTI (notebook → Computador, celular →
 * Celular o tablet, monitor → Pantalla, parlante → Audio, teclado → Periférico).
 *
 * En las páginas:
 *  - [data-vision] envuelve cada uso (si trae hidden, se muestra recién cuando este
 *    script corre, porque sin JavaScript no sirve). Opciones:
 *      data-vision-radios="categoria_id"  grupo de botones de categoría donde sugerir;
 *      data-vision-elegir                 marca sola la categoría si está segura y nadie eligió;
 *      data-vision-declarada="Computador" compara con lo que se declaró.
 *  - <input type="file" data-vision-foto>: analiza la foto que se elige.
 *  - <img data-vision-imagen>: analiza una foto ya guardada (clasificación del operario).
 *  - [data-vision-resultado] (role="status"): donde se cuenta lo que ve la IA.
 * TensorFlow.js (1,5 MB) y el modelo (13 MB) se cargan recién cuando hacen falta y
 * desde el mismo sitio, así que funciona sin internet.
 */
(function () {
  'use strict';

  var cajas = document.querySelectorAll('[data-vision]');
  if (!cajas.length || !window.Promise || !window.URL || !document.createElement('canvas').getContext) { return; }
  var script = document.currentScript;
  var base = script && script.src ? script.src.replace(/assets\/js\/vision\.js(\?.*)?$/, '') : '/';

  // Clases de ImageNet que son equipos electrónicos: cómo se dicen y a qué categoría van.
  var CLASES = {
    'laptop': ['un notebook', 'Computador'],
    'notebook': ['un notebook', 'Computador'],
    'desktop computer': ['un computador de escritorio', 'Computador'],
    'hard disc': ['un disco duro', 'Computador'],
    'cellular telephone': ['un celular', 'Celular o tablet'],
    'iPod': ['un celular o reproductor', 'Celular o tablet'],
    'hand-held computer': ['una tablet o computador de mano', 'Celular o tablet'],
    'monitor': ['un monitor', 'Pantalla'],
    'screen': ['una pantalla', 'Pantalla'],
    'television': ['un televisor', 'Pantalla'],
    'loudspeaker': ['un parlante', 'Audio'],
    'radio': ['una radio', 'Audio'],
    'cassette player': ['un reproductor de música', 'Audio'],
    'CD player': ['un reproductor de CD', 'Audio'],
    'tape player': ['un reproductor de música', 'Audio'],
    'microphone': ['un micrófono', 'Audio'],
    'computer keyboard': ['un teclado', 'Periférico'],
    'typewriter keyboard': ['un teclado', 'Periférico'],
    'space bar': ['un teclado', 'Periférico'],
    'mouse': ['un mouse', 'Periférico'],
    'printer': ['una impresora', 'Periférico'],
    'photocopier': ['una fotocopiadora', 'Periférico'],
    'joystick': ['un control de juegos', 'Periférico'],
    'modem': ['un módem', 'Periférico'],
    'reflex camera': ['una cámara', 'Otro'],
    'Polaroid camera': ['una cámara', 'Otro'],
    'remote control': ['un control remoto', 'Otro'],
    'projector': ['un proyector', 'Otro'],
    'dial telephone': ['un teléfono fijo', 'Otro'],
    'digital watch': ['un reloj digital', 'Otro'],
    'digital clock': ['un reloj digital', 'Otro']
  };
  var SEGURA = 0.45;   // desde aquí la sugerencia se marca sola
  var MINIMA = 0.15;   // bajo esto no hay un equipo electrónico reconocible
  var LADO = 224;      // la red mira imágenes de 224 × 224 píxeles

  // --- Carga de TensorFlow.js y del modelo (una sola vez) ----------------------
  var cargando = null;
  var listo = false;
  function cargarScript(src) {
    return new Promise(function (resolver, rechazar) {
      var s = document.createElement('script');
      s.src = src;
      s.onload = resolver;
      s.onerror = function () { rechazar(new Error('No se pudo cargar ' + src)); };
      document.head.appendChild(s);
    });
  }
  function modelo() {
    if (!cargando) {
      // TensorFlow.js trae regenerator-runtime, que crea la variable global con Function()
      // cuando no existe; la política de seguridad del sitio (CSP) no deja evaluar texto
      // como código, así que se crea antes y no hace falta abrirle 'unsafe-eval' al sitio.
      if (!('regeneratorRuntime' in window)) { window.regeneratorRuntime = null; }
      cargando = cargarScript(base + 'assets/vendor/tfjs/tf.min.js')
        .then(function () { return cargarScript(base + 'assets/vendor/tfjs/mobilenet.min.js'); })
        .then(function () {
          // El modelo trae su propio preprocesamiento (hub_input: foto × 2 − 1), así que
          // espera los colores de la foto entre 0 y 1.
          return window.mobilenet.load({ version: 2, alpha: 1.0, modelUrl: base + 'assets/modelos/mobilenet-v2/model.json', inputRange: [0, 1] });
        })
        .then(function (red) { listo = true; return red; });
      cargando.catch(function () { cargando = null; });
    }
    return cargando;
  }

  // Recorta el centro de la foto (cuadrado) y lo achica a 224 × 224: una foto de 12 megapíxeles
  // del celular no se sube entera a la tarjeta de video, y la red la ve como se entrenó.
  function preparar(imagen) {
    var ancho = imagen.naturalWidth || imagen.width;
    var alto = imagen.naturalHeight || imagen.height;
    var lado = Math.min(ancho, alto);
    var lienzo = document.createElement('canvas');
    lienzo.width = LADO;
    lienzo.height = LADO;
    var contexto = lienzo.getContext('2d');
    contexto.imageSmoothingQuality = 'high';
    contexto.drawImage(imagen, (ancho - lado) / 2, (alto - lado) / 2, lado, lado, 0, 0, LADO, LADO);
    return lienzo;
  }

  // Suma la probabilidad de las clases de cada categoría entre las 5 más probables y elige la mayor.
  function analizar(imagen) {
    return modelo().then(function (red) { return red.classify(preparar(imagen), 5); }).then(function (predicciones) {
      var porCategoria = {};
      var objeto = {};
      var clases = predicciones.map(function (p) { return [p.className.split(',')[0].trim(), p.probability]; });
      clases.forEach(function (c) {
        var clase = CLASES[c[0]];
        if (!clase) { return; }
        porCategoria[clase[1]] = (porCategoria[clase[1]] || 0) + c[1];
        if (!objeto[clase[1]] || objeto[clase[1]].p < c[1]) { objeto[clase[1]] = { nombre: clase[0], p: c[1] }; }
      });
      var categoria = null;
      var confianza = 0;
      Object.keys(porCategoria).forEach(function (c) {
        if (porCategoria[c] > confianza) { confianza = porCategoria[c]; categoria = c; }
      });
      if (confianza < MINIMA) { categoria = null; }
      return {
        categoria: categoria,
        objeto: categoria ? objeto[categoria].nombre : null,
        confianza: Math.min(confianza, 0.99),
        clases: clases
      };
    });
  }

  // --- Lo que se muestra ----------------------------------------------------------
  function crear(etiqueta, clase, texto) {
    var el = document.createElement(etiqueta);
    if (clase) { el.className = clase; }
    if (texto !== undefined && texto !== null) { el.textContent = texto; }
    return el;
  }
  function porcentaje(x) { return Math.round(x * 100) + ' %'; }
  // partes: textos sueltos y [texto] para destacarlo en negrita. La caja de estado (role="status")
  // siempre está en la página; se cambia lo de adentro para que el lector de pantalla lo lea.
  function avisar(salida, tono, icono, partes, clases) {
    var aviso = crear('div', 'vision__resultado' + (tono ? ' vision__resultado--' + tono : ''));
    var i = crear('i', 'bi bi-' + icono);
    i.setAttribute('aria-hidden', 'true');
    aviso.appendChild(i);
    var cuerpo = crear('div');
    var p = crear('p');
    partes.forEach(function (parte) { p.appendChild(Array.isArray(parte) ? crear('strong', null, parte[0]) : document.createTextNode(parte)); });
    cuerpo.appendChild(p);
    if (clases) {
      var detalle = crear('details', 'vision__detalle');
      detalle.appendChild(crear('summary', null, '¿Qué vio la red neuronal?'));
      var lista = crear('ol');
      clases.forEach(function (c) {
        lista.appendChild(crear('li', null, c[0] + ' · ' + porcentaje(c[1]) + (CLASES[c[0]] ? ' → ' + CLASES[c[0]][1] : '')));
      });
      detalle.appendChild(lista);
      detalle.appendChild(crear('p', null, 'Las 5 clases más probables de MobileNet v2 (ImageNet, nombres en inglés). Corrió en este navegador con TensorFlow.js.'));
      cuerpo.appendChild(detalle);
    }
    aviso.appendChild(cuerpo);
    salida.textContent = '';
    salida.appendChild(aviso);
  }
  function radiosDe(caja) {
    var grupo = caja.getAttribute('data-vision-radios');
    var formulario = caja.closest('form') || document;
    return grupo ? [].slice.call(formulario.querySelectorAll('input[type="radio"][name="' + grupo + '"]')) : [];
  }
  function nombreRadio(radio) { return radio.getAttribute('data-categoria') || radio.getAttribute('data-nombre') || ''; }
  function marcarSugerida(radio) {
    var marca = crear('span', 'vision__sugerida');
    marca.appendChild(crear('span', null, 'IA')).setAttribute('aria-hidden', 'true');
    marca.appendChild(crear('span', 'solo-lectores', ', sugerida por la IA'));
    (radio.nextElementSibling || radio.parentNode).appendChild(marca);
  }

  function contar(caja, salida, r) {
    var radios = radiosDe(caja);
    radios.forEach(function (radio) {
      var marca = radio.parentNode.querySelector('.vision__sugerida');
      if (marca) { marca.remove(); }
    });
    if (!r.categoria) {
      avisar(salida, null, 'question-circle', ['La IA no reconoce un equipo electrónico en la foto. Elige la categoría tú.'], r.clases);
      return;
    }
    var segura = r.confianza >= SEGURA;
    var declarada = caja.getAttribute('data-vision-declarada');
    var elegida = radios.filter(function (x) { return x.checked; })[0];
    var sugerido = radios.filter(function (x) { return nombreRadio(x) === r.categoria; })[0];
    if (sugerido) { marcarSugerida(sugerido); }
    var partes = [segura ? 'La IA reconoce ' : 'Podría ser ', [r.objeto], ' (' + porcentaje(r.confianza) + ') → ' + r.categoria + '.'];
    if (declarada) {
      if (declarada === r.categoria) {
        avisar(salida, 'ok', 'check-circle-fill', partes.concat([' Coincide con lo declarado.']), r.clases);
      } else {
        avisar(salida, segura ? 'alerta' : null, segura ? 'exclamation-triangle-fill' : 'info-circle',
          partes.concat([' Se declaró como ' + declarada + (segura ? ': revisa el equipo.' : '.')]), r.clases);
      }
      return;
    }
    if (segura && sugerido && !elegida && caja.hasAttribute('data-vision-elegir')) {
      sugerido.checked = true;
      sugerido.dispatchEvent(new Event('change', { bubbles: true }));
      avisar(salida, 'ok', 'magic', partes.concat([' La marqué por ti; puedes cambiarla.']), r.clases);
    } else if (segura && elegida && sugerido && elegida !== sugerido) {
      avisar(salida, 'alerta', 'exclamation-triangle-fill', partes.concat([' Elegiste ' + nombreRadio(elegida) + ': revisa la categoría.']), r.clases);
    } else {
      avisar(salida, segura ? 'ok' : null, segura ? 'check-circle-fill' : 'info-circle', partes, r.clases);
    }
  }

  function procesar(caja, salida, imagen, turno) {
    avisar(salida, null, 'hourglass-split', [listo ? 'Analizando la foto con la IA…' : 'Cargando la IA y analizando la foto. La primera vez descarga unos 15 MB y tarda unos segundos…']);
    analizar(imagen).then(function (r) {
      if (turno === caja.turnoVision) { contar(caja, salida, r); }
    }, function () {
      if (turno === caja.turnoVision) { avisar(salida, null, 'exclamation-circle', ['No pude usar la IA en este navegador. Elige la categoría tú.']); }
    });
  }

  [].forEach.call(cajas, function (caja) {
    var salida = caja.querySelector('[data-vision-resultado]');
    if (!salida) { return; }
    caja.hidden = false;
    caja.turnoVision = 0;
    // Una foto nueva: se analiza la imagen elegida (no se sube a ningún lado para esto).
    [].forEach.call(caja.querySelectorAll('input[type="file"][data-vision-foto]'), function (campo) {
      campo.addEventListener('change', function () {
        var archivo = campo.files && campo.files[0];
        if (!archivo || !/^image\//.test(archivo.type)) { return; }
        var turno = ++caja.turnoVision;
        var imagen = new Image();
        var direccion = URL.createObjectURL(archivo);
        imagen.onload = function () { procesar(caja, salida, imagen, turno); URL.revokeObjectURL(direccion); };
        imagen.onerror = function () {
          URL.revokeObjectURL(direccion);
          if (turno === caja.turnoVision) { avisar(salida, null, 'exclamation-circle', ['No pude abrir esa imagen. Prueba con una foto JPG o PNG.']); }
        };
        imagen.src = direccion;
      });
    });
    // Fotos ya guardadas: se analiza la primera apenas carga.
    var guardada = caja.querySelector('img[data-vision-imagen]');
    if (guardada) {
      var turno = ++caja.turnoVision;
      var empezar = function () { procesar(caja, salida, guardada, turno); };
      if (guardada.complete && guardada.naturalWidth) { empezar(); } else { guardada.addEventListener('load', empezar, { once: true }); }
    }
  });
})();
