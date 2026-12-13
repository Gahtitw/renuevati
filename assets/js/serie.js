// -- Lee la serie o el IMEI desde una foto de la etiqueta.
/*
 * RenuevaTI · Leer la serie o el IMEI desde una foto de la etiqueta.
 *
 * 1. Códigos de barras: casi todas las etiquetas traen la serie en uno (BarcodeDetector
 *    del navegador o, si no existe, html5-qrcode).
 * 2. Texto: reconocimiento óptico de caracteres con Tesseract (red neuronal LSTM compilada
 *    a WebAssembly), en el mismo navegador. La foto no se sube a ningún lado.
 * 3. Elegir: un IMEI se reconoce con su dígito verificador (algoritmo de Luhn); una serie,
 *    por lo que tiene al lado («S/N», «Serial»…), por su forma y por parecerse a la declarada.
 * Además revisa lo que se escribe a mano: un IMEI con un número cambiado no pasa Luhn.
 *
 * En la página: <input data-serie-foto [data-serie-declarada="…"] [data-serie-comprobar="dirección"
 * data-serie-equipo="id"]>. Con data-serie-comprobar consulta al servidor (zona interna) si la
 * serie calza con la declarada, se parece a la de un equipo reportado o está repetida.
 */
(function (raiz) {
  'use strict';

  // --- Reglas (sin página: se pueden probar solas) -----------------------------
  function normalizar(t) { return String(t).toUpperCase().replace(/[\s:]+/g, ''); }

  function imeiValido(s) {
    if (!/^\d{15}$/.test(s)) { return false; }
    var suma = 0;
    for (var i = 0; i < 15; i++) {
      var d = +s[i];
      if (i % 2) { d *= 2; if (d > 9) { d -= 9; } }
      suma += d;
    }
    return suma % 10 === 0;
  }
  var A_DIGITO = { O: '0', Q: '0', D: '0', I: '1', L: '1', '|': '1', Z: '2', S: '5', G: '6', T: '7', B: '8' };
  function comoDigitos(s) { return s.replace(/[OQDIL|ZSGTB]/g, function (c) { return A_DIGITO[c]; }); }

  var PARECIDOS = ['0O', '0Q', '0D', 'OQ', 'OD', '1I', '1L', 'IL', '5S', '8B', '2Z', '6G', 'UV', 'VY', 'MN', '7T', '4A'];
  var COSTO = {};
  PARECIDOS.forEach(function (p) { COSTO[p] = COSTO[p[1] + p[0]] = 0.5; });
  // Distancia de Damerau-Levenshtein con caracteres parecidos a mitad de precio (igual que en series.php).
  function distancia(a, b) {
    var d = [];
    for (var i = 0; i <= a.length; i++) { d[i] = [i]; }
    for (var j = 0; j <= b.length; j++) { d[0][j] = j; }
    for (i = 1; i <= a.length; i++) {
      for (j = 1; j <= b.length; j++) {
        var c = a[i - 1] === b[j - 1] ? 0 : (COSTO[a[i - 1] + b[j - 1]] || 1);
        d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + c);
        if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) { d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1); }
      }
    }
    return d[a.length][b.length];
  }

  var ETIQUETA_SERIE = /(?:^|[^A-Z])(S[\/\\|I1.\s]{0,2}N|SERIAL(?:\s*(?:NO|NUMBER|NUM|N))?|SERIE|N[°º*.]?\s*(?:DE\s*)?SERIE|SERVICE\s*TAG|SVC\s*TAG|SNID)\s*[°º]?\s*[.:#=\-]*\s*\(?S?\)?\s*([A-Z0-9][A-Z0-9\-\/]{4,24})/;
  var NO_ES_SERIE = /(?:P[\/\\|]?N|PART|MODEL(?:O|E|\s*NO)?|MOD|REV|FCC|IC|TYPE|TIPO|INPUT|OUTPUT|PROD(?:UCT)?(?:\s*(?:NO|ID|KEY))?|SKU|MAC|WI-?FI|BT|UPC|EAN|LOT|DATE|VER|HW|FW|REG)\s*[.:#=\-]*\s*$/;

  // De las líneas de texto y los códigos de barras saca los candidatos a serie, con un puntaje de 0 a 100.
  function candidatos(lineas, barras, declarada) {
    var mapa = {};
    function agregar(valor, puntaje, origen) {
      valor = normalizar(valor).replace(/^[-\/]+|[-\/]+$/g, '');
      if (!/^[A-Z0-9][A-Z0-9\-\/]{3,39}$/.test(valor)) { return; }
      if (!mapa[valor] || mapa[valor].puntaje < puntaje) { mapa[valor] = { valor: valor, puntaje: puntaje, origen: origen }; }
    }
    (barras || []).forEach(function (b) {
      var v = normalizar(b).replace(/^S(?=[A-Z0-9]{7,}$)/, function (s) { return s; });
      if (imeiValido(v)) { agregar(v, 100, 'IMEI en código de barras'); return; }
      if (/^\d{8}$|^\d{12,14}$/.test(v)) { agregar(v, 25, 'código de barras de producto'); return; }
      if (/^[A-Z0-9\-\/]{5,30}$/.test(v)) { agregar(v, 96, 'código de barras'); }   // los códigos de barras traen su propia suma de control
    });
    (lineas || []).forEach(function (linea) {
      var t = String(linea).toUpperCase().replace(/[“”"'`]/g, '').replace(/[—–]/g, '-');
      // IMEI: 15 dígitos, a veces separados por espacios o con letras que parecen números
      (t.match(/[0-9OQDILZSGTB|][0-9OQDILZSGTB|\s\/\-]{13,24}[0-9OQDILZSGTB|]/g) || []).forEach(function (trozo) {
        var limpio = comoDigitos(trozo.replace(/[\s\/\-]/g, ''));
        for (var i = 0; i + 15 <= limpio.length; i++) {
          if (imeiValido(limpio.substr(i, 15))) {
            var reales = trozo.replace(/[^0-9]/g, '').length;
            agregar(limpio.substr(i, 15), reales >= 12 ? (/IMEI/.test(t) ? 100 : 96) : 60, 'IMEI');
            break;
          }
        }
      });
      // Serie junto a su nombre
      var m = t.match(ETIQUETA_SERIE);
      if (m) {
        // Los fabricantes casi nunca usan O ni I en las series, porque se confunden con 0 y 1.
        var sinOI = m[2].replace(/O/g, '0').replace(/I/g, '1');
        if (/\d/.test(sinOI)) {
          agregar(sinOI, 88, 'junto a «' + m[1].trim() + '»');
          if (sinOI !== m[2]) { agregar(m[2], 62, 'junto a «' + m[1].trim() + '»'); }
        }
      }
      // Cualquier otro código con letras y números
      var previo = '';
      t.split(/\s+/).forEach(function (palabra) {
        var p = palabra.replace(/^[^A-Z0-9]+|[^A-Z0-9]+$/g, '');
        var digitos = p.replace(/\D/g, '').length;
        if (/^[A-Z0-9\-]{6,20}$/.test(p) && digitos >= 2 && digitos < p.length && !/^\d+(V|A|W|HZ|MAH|GB|MB|MHZ|GHZ|MM|KG|G)$/.test(p)) {
          var junto = NO_ES_SERIE.test(previo) ? 18 : 38 + Math.min(12, digitos) + (p.length >= 8 && p.length <= 14 ? 8 : 0);
          agregar(p.replace(/O/g, '0').replace(/I/g, '1'), junto, 'texto');
        }
        previo = (previo + ' ' + palabra).slice(-24);
      });
    });
    var lista = Object.keys(mapa).map(function (k) { return mapa[k]; });
    var esperada = declarada ? normalizar(declarada) : '';
    lista.forEach(function (c) {
      if (esperada.length >= 5) {
        var d = c.valor === esperada ? 0 : distancia(c.valor, esperada);
        if (d === 0) { c.puntaje = 100; c.origen = 'igual a la declarada'; c.igual = true; }
        else if (d <= 2) { c.puntaje = Math.min(99, c.puntaje + 45); c.parecida = true; }
      }
    });
    // El mismo IMEI leído con letras, o un candidato contenido en otro mejor, no aportan
    lista = lista.filter(function (c) {
      return !lista.some(function (o) { return o !== c && imeiValido(o.valor) && comoDigitos(c.valor) === o.valor; });
    });
    lista = lista.filter(function (c) {
      return !lista.some(function (o) { return o !== c && o.puntaje >= c.puntaje && o.valor.length > c.valor.length && o.valor.indexOf(c.valor) >= 0; });
    });
    return lista.sort(function (a, b) { return b.puntaje - a.puntaje; }).filter(function (c) { return c.puntaje >= 40; }).slice(0, 4);
  }

  // Junta las lecturas de varias pasadas: lo que se repite vale más.
  function juntar(listas) {
    var mapa = {};
    listas.forEach(function (lista) {
      lista.forEach(function (c) {
        var m = mapa[c.valor];
        if (!m) { mapa[c.valor] = { valor: c.valor, puntaje: c.puntaje, origen: c.origen, igual: c.igual, parecida: c.parecida, votos: 1 }; return; }
        m.votos++;
        if (c.puntaje > m.puntaje) { m.puntaje = c.puntaje; m.origen = c.origen; }
      });
    });
    return Object.keys(mapa).map(function (k) {
      var m = mapa[k];
      if (m.puntaje < 95) { m.puntaje = Math.min(94, m.puntaje + 5 * (m.votos - 1)); }
      return m;
    }).sort(function (a, b) { return b.puntaje - a.puntaje || b.votos - a.votos; }).slice(0, 4);
  }

  raiz.SerieFoto = { normalizar: normalizar, imeiValido: imeiValido, distancia: distancia, candidatos: candidatos, juntar: juntar };

  // --- Lectura de la foto --------------------------------------------------------
  var campos = document.querySelectorAll('input[data-serie-foto]');
  var actual = document.currentScript;
  var base = actual && actual.src ? actual.src.replace(/assets\/js\/serie\.js(\?.*)?$/, '') : '/';

  function cargarScript(src, integridad) {
    return new Promise(function (ok, mal) {
      var s = document.createElement('script');
      s.src = src;
      if (integridad) { s.integrity = integridad; s.crossOrigin = 'anonymous'; }
      s.onload = ok;
      s.onerror = function () { mal(new Error('No se pudo cargar ' + src)); };
      document.head.appendChild(s);
    });
  }
  var lector = null;
  function ocr() {
    if (!lector) {
      lector = cargarScript(base + 'assets/vendor/tesseract/tesseract.min.js').then(function () {
        return raiz.Tesseract.createWorker('eng', 1, {
          workerPath: base + 'assets/vendor/tesseract/worker.min.js',
          corePath: base + 'assets/vendor/tesseract/tesseract-core-simd-lstm.wasm.js',
          langPath: base + 'assets/modelos/ocr',
          workerBlobURL: false, gzip: true, cacheMethod: 'none'
        });
      });
      lector.catch(function () { lector = null; });
    }
    return lector;
  }

  // Deja la etiqueta lista para el lector: en grises, sin ruido, con umbral local (negro o blanco
  // según la luz de cada zona) y enderezada. op: { escala, desenfoque, giro (90 o 270), gris }.
  function preparar(imagen, op) {
    var ancho = imagen.width, alto = imagen.height;
    var cabe = Math.min(1, 1700 / Math.max(ancho, alto)) * (op.escala || 1);
    if (Math.max(ancho, alto) < 900) { cabe *= 900 / Math.max(ancho, alto); }
    var w = Math.round(ancho * cabe), h = Math.round(alto * cabe);
    var girada = op.giro === 90 || op.giro === 270;
    var c = document.createElement('canvas');
    c.width = girada ? h : w;
    c.height = girada ? w : h;
    var x = c.getContext('2d', { willReadFrequently: true });
    x.imageSmoothingQuality = 'high';
    x.filter = 'blur(' + (op.desenfoque || 1) + 'px)';
    x.translate(c.width / 2, c.height / 2);
    x.rotate((op.giro || 0) * Math.PI / 180);
    x.drawImage(imagen, -w / 2, -h / 2, w, h);
    x.setTransform(1, 0, 0, 1, 0, 0);
    x.filter = 'none';
    w = c.width;
    h = c.height;
    var datos = x.getImageData(0, 0, w, h);
    var p = datos.data;
    var g = new Float32Array(w * h);
    for (var i = 0; i < g.length; i++) { g[i] = (p[i * 4] * 299 + p[i * 4 + 1] * 587 + p[i * 4 + 2] * 114) / 1000; }
    // Promedio de la zona de cada píxel con una imagen integral
    var suma = new Float64Array((w + 1) * (h + 1));
    for (var y = 0; y < h; y++) {
      var fila = 0;
      for (var xx = 0; xx < w; xx++) {
        fila += g[y * w + xx];
        suma[(y + 1) * (w + 1) + xx + 1] = suma[y * (w + 1) + xx + 1] + fila;
      }
    }
    var r = Math.max(15, Math.round(w / 40));
    var tinta = new Uint8Array(w * h);
    for (y = 0; y < h; y++) {
      var y1 = Math.max(0, y - r), y2 = Math.min(h, y + r + 1);
      for (xx = 0; xx < w; xx++) {
        var x1 = Math.max(0, xx - r), x2 = Math.min(w, xx + r + 1);
        var media = (suma[y2 * (w + 1) + x2] - suma[y1 * (w + 1) + x2] - suma[y2 * (w + 1) + x1] + suma[y1 * (w + 1) + x1]) / ((x2 - x1) * (y2 - y1));
        tinta[y * w + xx] = g[y * w + xx] < media * 0.86 ? 1 : 0;
      }
    }
    var angulo = inclinacion(tinta, w, h);
    for (i = 0; i < g.length; i++) {
      var v = op.gris ? Math.max(0, Math.min(255, (g[i] - 40) * 1.5)) : (tinta[i] ? 0 : 255);
      p[i * 4] = p[i * 4 + 1] = p[i * 4 + 2] = v;
      p[i * 4 + 3] = 255;
    }
    x.putImageData(datos, 0, 0);
    if (!angulo) { return c; }
    var d = document.createElement('canvas');
    d.width = w;
    d.height = h;
    var q = d.getContext('2d');
    q.fillStyle = '#ffffff';
    q.fillRect(0, 0, w, h);
    q.translate(w / 2, h / 2);
    q.rotate(-angulo * Math.PI / 180);
    q.drawImage(c, -w / 2, -h / 2);
    return d;
  }
  // Cuánto está inclinado el texto (de -6° a 6°): con el ángulo correcto las filas de tinta quedan más marcadas.
  function inclinacion(tinta, w, h) {
    var mejor = -1, angulo = 0;
    var corrido = Math.ceil(w * 0.12);
    for (var a = -6; a <= 6; a += 0.5) {
      var pendiente = Math.tan(a * Math.PI / 180);
      var filas = new Float64Array(h + 2 * corrido + 2);
      for (var y = 0; y < h; y++) {
        for (var x = 0; x < w; x += 2) {
          if (tinta[y * w + x]) { filas[Math.round(y - x * pendiente) + corrido]++; }
        }
      }
      var v = 0;
      for (var i = 1; i < filas.length; i++) { v += (filas[i] - filas[i - 1]) * (filas[i] - filas[i - 1]); }
      if (v > mejor * 1.0001) { mejor = v; angulo = a; }
    }
    return angulo;
  }

  function codigosDeBarras(archivo) {
    if (raiz.BarcodeDetector) {
      return createImageBitmap(archivo).then(function (b) { return new raiz.BarcodeDetector().detect(b); })
        .then(function (r) { return r.map(function (x) { return x.rawValue; }); }, function () { return []; });
    }
    var listo = raiz.Html5Qrcode ? Promise.resolve()
      : cargarScript(base + 'assets/vendor/html5-qrcode/html5-qrcode.min.js');
    return listo.then(function () {
      var zona = document.createElement('div');
      zona.id = 'zona-serie-' + Math.floor(performance.now());
      zona.hidden = true;
      document.body.appendChild(zona);
      return new raiz.Html5Qrcode(zona.id, false).scanFile(archivo, false).then(function (t) { zona.remove(); return [t]; }, function () { zona.remove(); return []; });
    }).catch(function () { return []; });   // si la librería no carga, queda el texto
  }

  // Lee la foto en varias pasadas, hasta tener una serie confirmada (un IMEI válido, un código de
  // barras o la declarada) o juntar lo que dicen todas.
  var PASADAS = [
    { psm: '6', op: {} }, { psm: '11', op: {} }, { psm: '6', op: { desenfoque: 1.6, escala: 1.4 } }, { psm: '6', op: { gris: true, desenfoque: 1.2 } }
  ];
  var GIRADAS = [{ psm: '6', op: { giro: 90 } }, { psm: '6', op: { giro: 270 } }];
  function leer(archivo, declarada, contar) {
    contar('Buscando un código de barras…');
    return codigosDeBarras(archivo).then(function (barras) {
      var deBarras = candidatos([], barras, declarada);
      if (deBarras.length && deBarras[0].puntaje >= 95) { return deBarras; }
      contar('Cargando el lector de texto (la primera vez demora unos segundos)…');
      return Promise.all([createImageBitmap(archivo), ocr()]).then(function (r) {
        var imagen = r[0], w = r[1];
        var listas = [deBarras];
        function pasada(lista, i, total) {
          if (i >= lista.length) { return Promise.resolve(juntar(listas)); }
          contar('Leyendo el texto de la etiqueta… ' + Math.round(i / total * 100) + ' %');
          return w.setParameters({ tessedit_pageseg_mode: lista[i].psm })
            .then(function () { return w.recognize(preparar(imagen, lista[i].op)); })
            .then(function (x) {
              listas.push(candidatos(x.data.text.split('\n'), [], declarada));
              var junto = juntar(listas);
              if (junto.length && junto[0].puntaje >= 95) { return junto; }
              return pasada(lista, i + 1, total);
            });
        }
        return pasada(PASADAS, 0, PASADAS.length).then(function (junto) {
          return junto.length ? junto : pasada(GIRADAS, 0, GIRADAS.length);   // quizás la foto está de lado
        });
      });
    });
  }
  raiz.SerieFoto.leer = leer;
  raiz.SerieFoto.preparar = preparar;

  // --- La página -----------------------------------------------------------------
  function crear(etiqueta, clase, texto) {
    var el = document.createElement(etiqueta);
    if (clase) { el.className = clase; }
    if (texto !== undefined) { el.textContent = texto; }
    return el;
  }
  function icono(nombre) {
    var i = crear('i', 'bi bi-' + nombre);
    i.setAttribute('aria-hidden', 'true');
    return i;
  }

  [].forEach.call(campos, function (campo) {
    var caja = campo.closest('.campo') || campo.parentNode;
    var declarada = campo.getAttribute('data-serie-declarada') || '';
    var comprobar = campo.getAttribute('data-serie-comprobar');

    var barra = crear('div', 'serie-foto');
    var boton = crear('label', 'vision__boton');
    boton.appendChild(icono('upc-scan'));
    boton.appendChild(document.createTextNode(' Leer con una foto'));
    var archivo = crear('input', 'solo-lectores');
    archivo.type = 'file';
    archivo.accept = 'image/*';
    archivo.setAttribute('capture', 'environment');
    boton.appendChild(archivo);
    barra.appendChild(boton);
    var estado = crear('p', 'serie-foto__estado');
    estado.setAttribute('role', 'status');
    barra.appendChild(estado);
    var opciones = crear('div', 'serie-foto__opciones');
    barra.appendChild(opciones);
    var avisos = crear('div');
    avisos.setAttribute('role', 'status');
    barra.appendChild(avisos);
    caja.appendChild(barra);

    function usar(valor) {
      campo.value = valor;
      campo.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function mensaje(tono, texto) {
      var p = crear('p', 'serie-foto__aviso serie-foto__aviso--' + tono);
      p.appendChild(icono(tono === 'ok' ? 'check-circle-fill' : tono === 'error' ? 'shield-exclamation' : 'exclamation-triangle-fill'));
      p.appendChild(document.createTextNode(' ' + texto));
      avisos.appendChild(p);
    }

    var turno = 0;
    archivo.addEventListener('change', function () {
      var f = archivo.files && archivo.files[0];
      if (!f || !/^image\//.test(f.type)) { return; }
      var mio = ++turno;
      opciones.textContent = '';
      leer(f, declarada, function (t) { if (mio === turno) { estado.textContent = t; } }).then(function (lista) {
        if (mio !== turno) { return; }
        archivo.value = '';
        if (!lista.length) {
          estado.textContent = 'No pude leer una serie en la foto. Acércate a la etiqueta, con buena luz y sin reflejos, o escríbela a mano.';
          return;
        }
        var mejor = lista[0];
        var sola = mejor.puntaje >= 95 && campo.value.trim() === '' && (lista.length === 1 || lista[1].puntaje < 95);
        if (sola) { usar(mejor.valor); }
        estado.textContent = sola ? 'Leí ' + mejor.valor + ' (' + mejor.origen + ') y la puse por ti. Compárala con la etiqueta.'
          : 'Esto leí. Toca la que corresponda; fíjate en los caracteres subrayados, que se confunden al leer:';
        lista.forEach(function (c) {
          var b = crear('button', 'serie-foto__opcion');
          b.type = 'button';
          var codigo = crear('span', 'codigo');
          c.valor.split('').forEach(function (letra) {
            codigo.appendChild(/[0OQD1IL5S8B2Z6G7T9]/.test(letra) && c.puntaje < 95 ? crear('u', null, letra) : document.createTextNode(letra));
          });
          b.appendChild(codigo);
          b.appendChild(crear('small', null, c.igual ? 'igual a la declarada' : c.parecida ? 'parecida a la declarada' : c.origen));
          b.addEventListener('click', function () { usar(c.valor); estado.textContent = 'Listo: ' + c.valor + '. Compárala con la etiqueta.'; });
          opciones.appendChild(b);
        });
      }, function () {
        if (mio === turno) { archivo.value = ''; estado.textContent = 'No pude usar el lector en este navegador. Escribe la serie a mano.'; }
      });
    });

    // Lo escrito a mano también se revisa.
    var revisada = null;
    function revisar() {
      var valor = normalizar(campo.value);
      if (valor === revisada) { return; }
      revisada = valor;
      avisos.textContent = '';
      if (valor.length < 4) { return; }
      if (!comprobar) {
        if (/^\d{15}$/.test(valor)) { mensaje(imeiValido(valor) ? 'ok' : 'alerta', imeiValido(valor) ? 'IMEI válido.' : 'Ese IMEI no es válido: hay un número mal escrito. Revísalo en la etiqueta o marcando *#06#.'); }
        return;
      }
      var cuerpo = new URLSearchParams();
      cuerpo.set('_csrf', (campo.form && campo.form.querySelector('input[name="_csrf"]') || {}).value || '');
      cuerpo.set('serie', valor);
      cuerpo.set('equipo', campo.getAttribute('data-serie-equipo') || '');
      fetch(comprobar, { method: 'POST', body: cuerpo, credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (r) {
        if (!r || normalizar(campo.value) !== valor) { return; }
        avisos.textContent = '';
        r.mensajes.forEach(function (m) { mensaje(m.tono, m.texto); });
      }, function () { /* sin conexión: se guarda igual y el servidor revisa al recibir */ });
    }
    var espera = null;
    campo.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(revisar, 700); });
    campo.addEventListener('change', function () { clearTimeout(espera); revisar(); });
  });
})(window);
