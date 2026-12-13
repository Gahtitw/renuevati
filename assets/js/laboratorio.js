// -- La pantalla del laboratorio forense y su demostración narrada.
/*
 * RenuevaTI · Laboratorio forense (pantalla).
 * El disco vive en forense-worker.js; aquí se dibuja y se maneja la demostración. Los archivos de
 * ejemplo se crean en el momento con datos inventados. Nada se envía al servidor.
 */
(function () {
  'use strict';

  var lab = document.querySelector('[data-lab]');
  if (!lab || !window.Worker || !window.HTMLCanvasElement) { return; }
  var $ = function (s) { return document.querySelector(s); };
  var CELDAS = 2048, COLUMNAS = 64, FILAS = 32;   // cada bloque del mapa son 8 KB del disco
  var COLORES = { vacio: '#e9efeb', sistema: '#17794f', foto: '#c8800a', texto: '#2a78d6', azar: '#a8497b' };
  var NOMBRES = { vacio: 'vacío', sistema: 'índice del disco', foto: 'foto o documento', texto: 'texto', azar: 'cifrado, parece azar' };
  var calma = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // --- Conversación con el hilo -------------------------------------------------------
  var hilo = new Worker(lab.getAttribute('data-lab-worker'));
  var pendientes = {}, siguiente = 1;
  hilo.onmessage = function (e) {
    var m = e.data, p = pendientes[m.id];
    if (!p) { return; }
    if (m.avance) { if (p.aviso) { p.aviso(m.avance); } return; }
    delete pendientes[m.id];
    if (m.ok) { p.listo(m); } else { p.mal(new Error(m.error)); }
  };
  hilo.onerror = function () { mensaje('El laboratorio no pudo partir en este navegador.'); };
  function pedir(accion, datos, aviso) {
    return new Promise(function (listo, mal) {
      var id = siguiente++;
      pendientes[id] = { listo: listo, mal: mal, aviso: aviso };
      hilo.postMessage(Object.assign({ id: id, accion: accion }, datos || {}));
    });
  }

  // --- Estado --------------------------------------------------------------------------
  var mapa = [], mapaPrevio = [], elegida = -1, marcaHasta = -1;
  var etapa = 'lleno';        // lleno | eliminado | formateado | limpio | purgado | imagen
  var ocupado = false, demo = null, fila = null, originales = 0, muestraUltima = null, huellaUltima = null;
  var hallados = [];
  var modoImagen = false, tamano = 0;

  function crear(etiqueta, clase, texto) {
    var n = document.createElement(etiqueta);
    if (clase) { n.className = clase; }
    if (texto !== undefined) { n.textContent = texto; }
    return n;
  }
  function miles(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function decimal(n, d) { return n.toFixed(d).replace('.', ','); }
  function peso(b) { return b >= 1048576 ? decimal(b / 1048576, 1) + ' MB' : b >= 1024 ? miles(b / 1024) + ' KB' : b + ' bytes'; }
  function mensaje(t, tono) {   // tono: '' | 'alerta' (se pudo leer algo) | 'bien' (no queda nada)
    $('[data-lab-mensaje]').textContent = t;
    var caja = $('[data-lab-mensaje-caja]');
    caja.classList.toggle('lab__mensaje--alerta', tono === 'alerta');
    caja.classList.toggle('lab__mensaje--bien', tono === 'bien');
  }
  function espera(ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); }

  // --- Archivos de ejemplo: dibujos convertidos en JPG y PNG de verdad, con datos inventados ---------
  function grano(x, w, h, fuerza) {
    var d = x.getImageData(0, 0, w, h), p = d.data;
    for (var i = 0; i < p.length; i += 4) { var r = (Math.random() - 0.5) * fuerza; p[i] += r; p[i + 1] += r; p[i + 2] += r; }
    x.putImageData(d, 0, 0);
  }
  function cielo(x, w, h, arriba, abajo) {
    var g = x.createLinearGradient(0, 0, 0, h);
    g.addColorStop(0, arriba);
    g.addColorStop(1, abajo);
    x.fillStyle = g;
    x.fillRect(0, 0, w, h);
  }
  function circulo(x, cx, cy, r, color) { x.fillStyle = color; x.beginPath(); x.arc(cx, cy, r, 0, 7); x.fill(); }
  function cerro(x, w, h, base, alto, color, fase) {
    x.fillStyle = color;
    x.beginPath();
    x.moveTo(0, h);
    for (var i = 0; i <= 40; i++) { x.lineTo(w * i / 40, base - alto * (0.5 + 0.5 * Math.sin(i / 6 + fase)) * (0.6 + 0.4 * Math.sin(i / 2.3 + fase * 2))); }
    x.lineTo(w, h);
    x.fill();
  }
  function persona(x, cx, suelo, alto, ropa, piel, pelo) {
    x.fillStyle = ropa;
    x.beginPath();
    x.ellipse(cx, suelo - alto * 0.3, alto * 0.19, alto * 0.34, 0, 0, 7);
    x.fill();
    circulo(x, cx, suelo - alto * 0.76, alto * 0.155, pelo);
    circulo(x, cx, suelo - alto * 0.72, alto * 0.135, piel);
    circulo(x, cx - alto * 0.05, suelo - alto * 0.74, alto * 0.014, '#222');
    circulo(x, cx + alto * 0.05, suelo - alto * 0.74, alto * 0.014, '#222');
    x.strokeStyle = '#8a3b2b';
    x.lineWidth = alto * 0.012;
    x.beginPath();
    x.arc(cx, suelo - alto * 0.7, alto * 0.05, 0.3, 2.8);
    x.stroke();
  }
  var ESCENAS = {
    'FAMILIA.JPG': function (x, w, h) {
      cielo(x, w, h, '#7db7e8', '#f6e3c1');
      circulo(x, w * 0.82, h * 0.2, h * 0.09, '#fff3b0');
      cerro(x, w, h, h * 0.62, h * 0.2, '#7f9a8c', 1);
      cerro(x, w, h, h * 0.74, h * 0.12, '#5d8468', 3);
      x.fillStyle = '#8fb56b';
      x.fillRect(0, h * 0.78, w, h);
      persona(x, w * 0.32, h * 0.93, h * 0.55, '#c0563e', '#e9b990', '#3a2a22');
      persona(x, w * 0.52, h * 0.93, h * 0.6, '#2f5d8c', '#d9a47a', '#1d1d1d');
      persona(x, w * 0.68, h * 0.93, h * 0.38, '#e3a52d', '#efc6a0', '#6b4226');
    },
    'SELFIE.JPG': function (x, w, h) {
      cielo(x, w, h, '#3b2f63', '#d9738a');
      for (var i = 0; i < 26; i++) { circulo(x, Math.random() * w, Math.random() * h * 0.7, 6 + Math.random() * 30, 'rgba(255,230,170,' + (0.08 + Math.random() * 0.2) + ')'); }
      persona(x, w * 0.5, h * 1.25, h * 1.15, '#1f6f6a', '#e6b48c', '#2a1a16');
    },
    'PLAYA.JPG': function (x, w, h) {
      cielo(x, w, h, '#5aa7dd', '#cfe9f5');
      circulo(x, w * 0.2, h * 0.18, h * 0.08, '#fff6c8');
      x.fillStyle = '#2d7f9d';
      x.fillRect(0, h * 0.45, w, h * 0.25);
      x.strokeStyle = 'rgba(255,255,255,.7)';
      x.lineWidth = 4;
      for (var k = 0; k < 5; k++) { x.beginPath(); for (var i = 0; i <= 40; i++) { x.lineTo(w * i / 40, h * (0.5 + k * 0.04) + Math.sin(i + k * 2) * 5); } x.stroke(); }
      x.fillStyle = '#ecd6a3';
      x.fillRect(0, h * 0.68, w, h);
      persona(x, w * 0.7, h * 0.95, h * 0.36, '#d94f4f', '#d8a67c', '#402a1c');
    },
    'MASCOTA.PNG': function (x, w, h) {
      cielo(x, w, h, '#d8c3a5', '#b08d63');
      circulo(x, w * 0.5, h * 0.62, h * 0.28, '#6b4a2f');
      circulo(x, w * 0.5, h * 0.38, h * 0.2, '#7a5738');
      x.fillStyle = '#5a3d26';
      [[0.36, 0.26], [0.64, 0.26]].forEach(function (o) { x.beginPath(); x.ellipse(w * o[0], h * o[1], h * 0.07, h * 0.13, o[0] < 0.5 ? -0.5 : 0.5, 0, 7); x.fill(); });
      circulo(x, w * 0.45, h * 0.36, h * 0.022, '#111');
      circulo(x, w * 0.55, h * 0.36, h * 0.022, '#111');
      circulo(x, w * 0.5, h * 0.44, h * 0.035, '#111');
    },
    'CARNET.JPG': function (x, w, h) {
      x.fillStyle = '#e8eef2';
      x.fillRect(0, 0, w, h);
      x.fillStyle = '#31506b';
      x.fillRect(w * 0.06, h * 0.1, w * 0.88, h * 0.8);
      x.fillStyle = '#f7f3e8';
      x.fillRect(w * 0.08, h * 0.28, w * 0.84, h * 0.58);
      x.fillStyle = '#fff';
      x.font = 'bold ' + Math.round(h * 0.075) + 'px sans-serif';
      x.fillText('Biblioteca de ejemplo', w * 0.1, h * 0.22);
      x.fillStyle = '#c9d6df';
      x.fillRect(w * 0.11, h * 0.36, w * 0.22, h * 0.4);
      persona(x, w * 0.22, h * 0.8, h * 0.44, '#31506b', '#e6b48c', '#2a1a16');
      x.fillStyle = '#1b2429';
      x.font = Math.round(h * 0.062) + 'px sans-serif';
      ['Ana Ejemplo', 'Socia N° 0001', 'RUT 11.111.111-1', 'Datos inventados'].forEach(function (t, i) { x.fillText(t, w * 0.4, h * (0.44 + i * 0.1)); });
    }
  };
  function dibujar(nombre) {
    var png = /\.PNG$/.test(nombre);
    var c = document.createElement('canvas');
    c.width = png ? 1100 : 1900;
    c.height = png ? 825 : 1425;
    var x = c.getContext('2d', { willReadFrequently: true });
    ESCENAS[nombre](x, c.width, c.height);
    grano(x, c.width, c.height, 34);
    return new Promise(function (listo) {
      c.toBlob(function (b) { b.arrayBuffer().then(function (a) { listo({ nombre: nombre, datos: a }); }); }, png ? 'image/png' : 'image/jpeg', 0.9);
    });
  }
  function texto(nombre, t) { return { nombre: nombre, datos: new TextEncoder().encode(t).buffer }; }
  function pdf(nombre, lineas) {
    var cuerpo = 'BT /F1 14 Tf 50 340 Td 22 TL ' + lineas.map(function (l) { return '(' + l + ') Tj T*'; }).join(' ') + ' ET';
    var objetos = ['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>',
      '<</Type/Page/Parent 2 0 R/MediaBox[0 0 420 400]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
      '<</Length ' + cuerpo.length + '>>\nstream\n' + cuerpo + '\nendstream', '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>'];
    var t = '%PDF-1.4\n', donde = [];
    objetos.forEach(function (o, i) { donde.push(t.length); t += (i + 1) + ' 0 obj\n' + o + '\nendobj\n'; });
    var tabla = t.length;
    t += 'xref\n0 6\n0000000000 65535 f \n' + donde.map(function (p) { return ('0000000000' + p).slice(-10) + ' 00000 n \n'; }).join('');
    t += 'trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n' + tabla + '\n%%EOF\n';
    return texto(nombre, t);
  }
  function archivosDeEjemplo() {
    var ruts = ['11.111.111-1', '22.222.222-2', '33.333.333-3', '44.444.444-4', '55.555.555-5', '66.666.666-6', '77.777.777-7', '88.888.888-8', '99.999.999-9', '12.345.678-5'];
    var nombres = ['Ana', 'Beto', 'Carla', 'Dario', 'Elena', 'Fabian', 'Gina', 'Hugo', 'Ines', 'Jaime'];
    var csv = 'nombre;rut;correo;telefono\r\n' + ruts.map(function (r, i) { return nombres[i] + ' Ejemplo;' + r + ';' + nombres[i].toLowerCase() + '@ejemplo.cl;+56 9 0000 000' + i; }).join('\r\n') + '\r\n';
    return Promise.all(Object.keys(ESCENAS).map(dibujar)).then(function (fotos) {
      return fotos.concat([
        texto('CLAVES.TXT', 'MIS CLAVES (ejemplo, datos inventados)\r\n\r\nCorreo: ana@ejemplo.cl\r\nclave: Perro-Azul-42\r\n\r\nBanco de ejemplo\r\ntarjeta 4111 1111 1111 1111\r\npin: 4826-ejemplo\r\n\r\nWifi de la casa\r\npassword: tres-gatos-9\r\n'),
        texto('CONTACTO.CSV', csv),
        pdf('SUELDO.PDF', ['Liquidacion de sueldo (ejemplo)', 'Trabajadora: Ana Ejemplo', 'RUT 11.111.111-1', 'Sueldo base: $ 000.000', 'Datos inventados'])
      ]);
    });
  }

  // --- Mapa ------------------------------------------------------------------------------
  var lienzo = $('[data-lab-mapa]'), c = lienzo.getContext('2d');
  function pintar() {
    var w = lienzo.width / COLUMNAS, h = lienzo.height / FILAS;
    c.clearRect(0, 0, lienzo.width, lienzo.height);
    for (var i = 0; i < CELDAS; i++) {
      var x = (i % COLUMNAS) * w, y = Math.floor(i / COLUMNAS) * h;
      c.fillStyle = COLORES[mapa[i] ? mapa[i].clase : 'vacio'];
      c.fillRect(x + 1, y + 1, w - 2, h - 2);
      if (i === elegida) { c.strokeStyle = '#1b2429'; c.lineWidth = 4; c.strokeRect(x + 1, y + 1, w - 2, h - 2); }
    }
    if (marcaHasta >= 0) {   // por dónde va la búsqueda
      c.fillStyle = 'rgba(27, 36, 41, .85)';
      c.fillRect((marcaHasta % COLUMNAS) * w, Math.floor(marcaHasta / COLUMNAS) * h, w, h);
    }
  }
  function cuentas() {
    var n = { vacio: 0, sistema: 0, foto: 0, texto: 0, azar: 0 };
    mapa.forEach(function (m) { n[m.clase]++; });
    return n;
  }
  function leerMapa() {
    return pedir('mapa', { celdas: CELDAS }).then(function (r) {
      mapaPrevio = mapa;
      mapa = r.celdas;
      pintar();
      var n = cuentas();
      Object.keys(n).forEach(function (k) { document.querySelector('[data-lab-cuenta="' + k + '"]').textContent = miles(n[k]); });
      $('[data-lab-resumen]').textContent = miles(CELDAS - n.vacio) + ' de ' + miles(CELDAS) + ' bloques con algo';
      lienzo.setAttribute('aria-label', 'Mapa del disco: ' + Object.keys(n).map(function (k) { return n[k] + ' bloques de ' + NOMBRES[k]; }).join(', ') + '. Con las flechas se elige un bloque.');
    });
  }
  function cambiados() {
    var n = 0;
    mapa.forEach(function (m, i) { var a = mapaPrevio[i]; if (a && (a.clase !== m.clase || Math.abs(a.entropia - m.entropia) > 1e-9 || Math.abs(a.chi - m.chi) > 1e-6)) { n++; } });
    return n;
  }
  function verBloque(i) {
    if (i < 0 || i >= CELDAS || !mapa[i]) { return Promise.resolve(); }
    elegida = i;
    pintar();
    return pedir('hex', { desde: mapa[i].desde, largo: 128, dentro: 8192 }).then(function (r) {
      var lineas = [];
      for (var p = 0; p < r.bytes.length; p += 16) {
        var hex = [], letras = '';
        for (var j = p; j < p + 16 && j < r.bytes.length; j++) {
          hex.push(('0' + r.bytes[j].toString(16).toUpperCase()).slice(-2));
          letras += r.bytes[j] >= 32 && r.bytes[j] < 127 ? String.fromCharCode(r.bytes[j]) : '·';
        }
        lineas.push(('0000000' + (r.desde + p).toString(16).toUpperCase()).slice(-7) + '  ' + hex.join(' ') + '  ' + letras);
      }
      $('[data-lab-hex]').textContent = lineas.join('\n');
      $('[data-lab-hex-titulo]').textContent = 'Bloque ' + miles(i) + ': ' + NOMBRES[mapa[i].clase] + ' · entropía ' + decimal(mapa[i].entropia, 2) + ' de 8 bits por byte.';
    });
  }
  function celdaDe(e) {
    var r = lienzo.getBoundingClientRect();
    return Math.min(FILAS - 1, Math.floor((e.clientY - r.top) / r.height * FILAS)) * COLUMNAS + Math.min(COLUMNAS - 1, Math.floor((e.clientX - r.left) / r.width * COLUMNAS));
  }
  lienzo.addEventListener('click', function (e) { verBloque(celdaDe(e)); });
  lienzo.addEventListener('keydown', function (e) {
    var paso = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: COLUMNAS, ArrowUp: -COLUMNAS }[e.key];
    if (!paso) { return; }
    e.preventDefault();
    verBloque(Math.max(0, Math.min(CELDAS - 1, (elegida < 0 ? 0 : elegida) + paso)));
  });

  // --- Lo que muestra Windows ---------------------------------------------------------------
  function icono(nombre) { return /\.(jpe?g|png|gif)$/i.test(nombre) ? 'file-image' : /\.pdf$/i.test(nombre) ? 'file-pdf' : /\.(csv|xlsx)$/i.test(nombre) ? 'file-spreadsheet' : 'file-text'; }
  var listados = [];
  function mostrarEstado(r) {
    listados = r.archivos;
    tamano = r.tamano;
    modoImagen = !r.propio;
    var lista = $('[data-lab-lista]');
    lista.textContent = '';
    var usados = 0;
    r.archivos.forEach(function (f) {
      usados += f.tamano;
      var li = crear('li');
      var i = crear('i', 'bi bi-' + icono(f.nombre));
      i.setAttribute('aria-hidden', 'true');
      li.appendChild(i);
      li.appendChild(crear('span', null, f.nombre));
      li.appendChild(crear('small', null, peso(f.tamano)));
      lista.appendChild(li);
    });
    if (!r.archivos.length) {
      lista.appendChild(crear('li', 'lab__vacio', modoImagen ? 'Imagen de disco abierta: ' + peso(tamano) + '. Aquí solo se mira.' : r.legible ? 'Esta carpeta está vacía.' : 'Hay que formatear el disco para poder usarlo.'));
    }
    $('[data-lab-libre]').textContent = modoImagen ? '' : r.legible ? peso(tamano - usados) + ' libres de ' + peso(tamano) : 'Sin formato';
    return r;
  }

  // --- Botones según la etapa ------------------------------------------------------------------
  var GRUPO = { formatear: 1, eliminar: 1, recuperar: 2, limpiar: 3, purgar: 3, comprobar: 4 };
  var PASO = { lleno: 1, eliminado: 2, formateado: 2, limpio: 4, purgado: 4 };
  function refrescar(paso) {
    var vacio = etapa === 'limpio' || etapa === 'purgado';
    var permitidas = {
      formatear: !modoImagen && (etapa === 'lleno' || etapa === 'eliminado'), eliminar: !modoImagen && etapa === 'lleno',
      recuperar: true, limpiar: !modoImagen && !vacio, purgar: !modoImagen && !vacio, comprobar: vacio || modoImagen
    };
    var sugerida = modoImagen ? (hallados.length || paso === 3 ? 'comprobar' : 'recuperar') : etapa === 'lleno' ? 'formatear' : vacio ? (paso === 4 ? 'recuperar' : 'comprobar') : paso === 3 ? 'limpiar' : 'recuperar';
    document.querySelectorAll('[data-lab-accion]').forEach(function (b) {
      var a = b.getAttribute('data-lab-accion');
      b.disabled = ocupado || !permitidas[a];
      b.classList.toggle('boton--secundario', a !== sugerida);
    });
    document.querySelectorAll('[data-lab-grupo]').forEach(function (g) {
      g.classList.toggle('lab__grupo--actual', !ocupado && g.getAttribute('data-lab-grupo') === String(GRUPO[sugerida]));
    });
    $('[data-lab-agregar]').disabled = ocupado || etapa !== 'lleno' || modoImagen;
    $('[data-lab-agregar]').closest('label').classList.toggle('lab__archivo--no', ocupado || etapa !== 'lleno' || modoImagen);
    $('[data-lab-reiniciar]').disabled = ocupado;
  }
  function ocupar(si) {
    ocupado = si;
    lab.classList.toggle('lab__cuerpo--ocupado', si);
    var p = $('[data-lab-progreso]');
    p.hidden = !si;
    p.value = 0;
  }
  function avance(x) { $('[data-lab-progreso]').value = x; }

  // -- Los botones del laboratorio: formatear, recuperar, limpiar, purgar y comprobar.
  // --- Acciones ---------------------------------------------------------------------------------
  function anotar(que, cambios) {
    fila = { que: que, windows: modoImagen ? '—' : String(listados.length), cambios: cambios, recuperados: '—', personales: '—', tr: crear('tr') };
    $('[data-lab-filas]').appendChild(fila.tr);
    $('[data-lab-resultados]').hidden = false;
    escribirFila();
  }
  function escribirFila() {
    if (!fila) { return; }
    fila.tr.textContent = '';
    [fila.que, fila.windows, fila.cambios, fila.recuperados, fila.personales].forEach(function (t, i) { fila.tr.appendChild(crear(i ? 'td' : 'th', null, t)); });
    fila.tr.firstChild.setAttribute('scope', 'row');
  }
  function cambio(accion, nombre, etapaNueva, aviso) {
    ocupar(true);
    refrescar(PASO[etapaNueva]);
    return pedir(accion, { nombres: listados.map(function (f) { return f.nombre; }), pausa: calma ? 0 : 22 }, aviso).then(function (r) {
      mostrarEstado(r);
      return leerMapa().then(function () { return r; });
    }).then(function (r) {
      etapa = etapaNueva;
      var n = cambiados();
      anotar(nombre, miles(n) + ' de ' + miles(CELDAS) + ' (' + decimal(n / CELDAS * 100, 1) + ' %)');
      limpiarHallazgos();
      ocupar(false);
      refrescar(PASO[etapaNueva]);
      return verBloque(elegida).then(function () { return { r: r, n: n }; });
    });
  }
  function limpiarHallazgos() {
    hallados.forEach(function (h) { if (h.enlace) { URL.revokeObjectURL(h.enlace); } });
    hallados = [];
    $('[data-lab-prueba]').hidden = true;
    $('[data-lab-recuperados]').textContent = '';
    $('[data-lab-personales]').textContent = '';
    $('[data-lab-hallazgos-resumen]').textContent = '';
    sin('Presiona «Recuperar archivos» para leer el disco sector por sector.');
  }
  function sin(t) { var p = $('[data-lab-sin]'); p.textContent = t; p.hidden = !t; }
  var ACCIONES = {
    eliminar: function () {
      return cambio('eliminar', 'Eliminar todo', 'eliminado').then(function (x) {
        mensaje('Windows dice que el disco está vacío, pero solo cambiaron ' + miles(x.n) + ' de ' + miles(CELDAS) + ' bloques: los del índice. Las fotos siguen donde estaban.');
      });
    },
    formatear: function () {
      return cambio('formatear', 'Formato rápido', 'formateado').then(function (x) {
        mensaje('Formato listo: Windows muestra el disco vacío. Pero solo cambiaron ' + miles(x.n) + ' de ' + miles(CELDAS) + ' bloques. Mira el mapa: todo sigue ahí.');
      });
    },
    limpiar: function () {
      var ultimo = -1;
      return cambio('limpiar', 'Limpiar (NIST)', 'limpio', function (a) {
        avance(a.hecho);
        for (var i = ultimo + 1; i < Math.floor(a.hecho * CELDAS); i++) { mapa[i] = Object.assign({}, mapa[i], { clase: 'vacio' }); ultimo = i; }
        pintar();
      }).then(function () { mensaje('Se escribieron ceros en los ' + miles(tamano / 512) + ' sectores. ¿Queda algo? Intenta recuperar otra vez.'); });
    },
    purgar: function () {
      var ultimo = -1;
      return cambio('purgar', 'Purgar (NIST)', 'purgado', function (a) {
        avance(a.hecho);
        for (var i = ultimo + 1; i < Math.floor(a.hecho * CELDAS); i++) { mapa[i] = Object.assign({}, mapa[i], { clase: 'azar' }); ultimo = i; }
        pintar();
      }).then(function (x) {
        mensaje(x.r.como === 'aes' ? 'Todo quedó cifrado con AES de 256 bits y la clave ya no existe. El disco está lleno, pero de ruido. Intenta recuperar otra vez.' : 'Todo se sobrescribió con números al azar. Intenta recuperar otra vez.');
      });
    },
    recuperar: function () {
      limpiarHallazgos();
      ocupar(true);
      refrescar(3);
      mensaje('Leyendo el disco sector por sector, sin mirar el índice…');
      sin('Buscando…');
      return pedir('recuperar', { pausa: calma || modoImagen ? 0 : 26 }, function (a) {
        if (a.hallado) { mostrarHallado(a.hallado, a.datos); }
        if (a.hecho !== undefined) { avance(a.hecho); marcaHasta = Math.min(CELDAS - 1, Math.floor(a.hecho * CELDAS)); pintar(); }
      }).then(function (r) {
        marcaHasta = -1;
        pintar();
        ocupar(false);
        var datos = Object.keys(r.personales).reduce(function (n, k) { return n + r.personales[k].total; }, 0);
        $('[data-lab-hallazgos-resumen]').textContent = r.archivos.length + (r.archivos.length === 1 ? ' archivo' : ' archivos') + ' en ' + miles(r.sectores) + ' sectores';
        mostrarPersonales(r.personales, r.archivos.length);
        if (fila) { fila.recuperados = modoImagen ? String(r.archivos.length) : r.archivos.length + ' de ' + originales; fila.personales = String(datos); escribirFila(); }
        var ocultos = r.archivos.filter(function (a) { return !a.visible; }).length;
        sin(r.archivos.length ? '' : 'Se leyeron los ' + miles(r.sectores) + ' sectores y no apareció nada.');
        mensaje(r.archivos.length === 0 && datos === 0
          ? 'No se recuperó nada: 0 archivos y 0 datos personales. Esto es lo que certifica RenuevaTI.'
          : modoImagen ? 'Se encontraron ' + r.archivos.length + ' archivos y ' + datos + ' datos personales en la imagen.'
          : ocultos ? 'Windows decía «vacío» y se recuperaron ' + ocultos + ' de ' + originales + ' archivos y ' + datos + ' datos personales.'
          : 'Los ' + r.archivos.length + ' archivos están a la vista. Formatea el disco y vuelve a intentarlo.',
          r.archivos.length === 0 && datos === 0 ? 'bien' : ocultos || modoImagen ? 'alerta' : '');
        refrescar(etapa === 'lleno' ? 1 : etapa === 'limpio' || etapa === 'purgado' ? 5 : 3);
        verMesa();
      });
    },
    comprobar: function () {
      ocupar(true);
      refrescar(5);
      var cuantos = parseInt($('[data-lab-cuantos]').value, 10);
      return pedir('muestrear', { cuantos: cuantos }).then(function (r) {
        muestraUltima = r.muestra;
        return modoImagen ? null : pedir('huella').then(function (h) { return h.huella; });
      }).then(function (h) {
        huellaUltima = h;
        ocupar(false);
        mostrarPrueba();
        refrescar(5);
      });
    }
  };

  // --- Lo recuperado -----------------------------------------------------------------------------
  var MAXIMO = 48;
  function mostrarHallado(a, datos) {
    a.datos = datos;
    hallados.push(a);
    sin('');
    if (hallados.length > MAXIMO) { return; }
    var li = crear('li');
    var b = crear('button', 'lab__hallado');
    b.type = 'button';
    var vista = crear('span', 'lab__vista');
    if (a.grupo === 'foto' && datos) {
      a.enlace = URL.createObjectURL(new Blob([datos], { type: a.mime }));
      var img = crear('img');
      img.alt = '';
      img.src = a.enlace;
      img.addEventListener('error', function () { img.remove(); vista.textContent = 'Incompleta'; });
      vista.appendChild(img);
    } else {
      vista.classList.add('lab__vista--texto');
      vista.textContent = datos ? resumenTexto(a, datos).slice(0, 170) : a.tipo.toUpperCase();
    }
    b.appendChild(vista);
    b.appendChild(crear('strong', null, a.nombre));
    b.appendChild(crear('small', null, peso(a.largo) + (a.visible ? ' · a la vista' : a.metodo === 'directorio' ? ' · por el índice' : ' · por su firma')));
    b.addEventListener('click', function () { abrirFicha(a); });
    li.appendChild(b);
    $('[data-lab-recuperados]').appendChild(li);
  }
  function resumenTexto(a, datos) {
    if (a.tipo === 'txt') { return new TextDecoder().decode(datos); }
    if (a.tipo === 'pdf') {
      var t = '', m, crudo = '';
      for (var i = 0; i < datos.length && i < 200000; i++) { crudo += String.fromCharCode(datos[i]); }
      var re = /\(([^()\\]{1,200})\)\s*Tj/g;
      while ((m = re.exec(crudo))) { t += m[1] + '\n'; }
      return t || 'Documento PDF';
    }
    return 'Archivo ' + a.tipo.toUpperCase();
  }
  var ficha = $('[data-lab-ficha]');
  function abrirFicha(a) {
    if (!a.datos) { return; }
    if (!a.enlace) { a.enlace = URL.createObjectURL(new Blob([a.datos], { type: a.mime })); }
    $('[data-lab-ficha-titulo]').textContent = a.nombre;
    var cuerpo = $('[data-lab-ficha-cuerpo]');
    cuerpo.textContent = '';
    if (a.grupo === 'foto') {
      var img = crear('img', 'lab-ficha__foto');
      img.alt = 'Foto recuperada: ' + a.nombre;
      img.src = a.enlace;
      cuerpo.appendChild(img);
    } else {
      cuerpo.appendChild(crear('pre', 'lab-ficha__texto', resumenTexto(a, a.datos).slice(0, 4000)));
    }
    var bajar = $('[data-lab-ficha-bajar]');
    bajar.href = a.enlace;
    bajar.setAttribute('download', 'recuperado-' + a.nombre.replace(/[^\w.~-]/g, '_'));
    ficha.showModal();
  }
  $('[data-lab-ficha-cerrar]').addEventListener('click', function () { ficha.close(); });
  ficha.addEventListener('click', function (e) { if (e.target === ficha) { ficha.close(); } });
  var PERSONALES = { rut: ['RUT válido', 'RUT válidos', 'person-vcard'], correo: ['correo', 'correos', 'envelope'], telefono: ['teléfono', 'teléfonos', 'telephone'], clave: ['clave', 'claves', 'key'], tarjeta: ['número de tarjeta', 'números de tarjeta', 'credit-card'] };
  function mostrarPersonales(p, cuantos) {
    var caja = $('[data-lab-personales]');
    caja.textContent = '';
    var claves = Object.keys(PERSONALES).filter(function (k) { return p[k]; });
    if (hallados.length > MAXIMO) { caja.appendChild(crear('p', null, 'Se muestran los primeros ' + MAXIMO + ' de ' + hallados.length + '.')); }
    if (!claves.length) { return; }
    caja.appendChild(crear('h2', 'lab__subtitulo', 'Datos personales a la vista'));
    var ul = crear('ul');
    claves.forEach(function (k) {
      var li = crear('li');
      var i = crear('i', 'bi bi-' + PERSONALES[k][2]);
      i.setAttribute('aria-hidden', 'true');
      li.appendChild(i);
      li.appendChild(crear('strong', null, p[k].total + ' ' + PERSONALES[k][p[k].total === 1 ? 0 : 1]));
      li.appendChild(crear('small', null, p[k].ejemplos.join(' · ')));
      ul.appendChild(li);
    });
    caja.appendChild(ul);
    caja.appendChild(crear('p', 'lab__nota', 'Se muestran tapados y no se guardan.'));
  }

  // --- Prueba del borrado ---------------------------------------------------------------------------
  function mostrarPrueba() {
    var m = muestraUltima, v = $('[data-lab-veredicto]'), dl = $('[data-lab-datos]');
    $('[data-lab-prueba]').hidden = false;
    var filas = [['Sectores leídos al azar', miles(m.cuantos) + ' de ' + miles(m.sectores)], ['Sectores con datos', miles(m.conDatos)]];
    var parejo = m.pAzar > 0.001 && m.pAzar < 0.999;
    v.className = 'lab__veredicto';
    if (m.conDatos === 0) {
      v.textContent = 'Borrado comprobado: con 99 % de confianza, menos del ' + decimal(m.cota99 * 100, 2) + ' % del disco tiene datos.';
      filas.push(['Cómo se calcula', '1 − (1 − 0,99)^(1/' + miles(m.cuantos) + ') = ' + decimal(m.cota99 * 100, 2) + ' %']);
      if (huellaUltima) { filas.push(['Huella SHA-256 del disco', huellaUltima.slice(0, 24) + '… ' + (huellaUltima === CEROS_16MB ? '= la de 16 MB de ceros' : '')]); }
    } else if (parejo && m.conDatos >= m.cuantos * 0.98) {
      v.textContent = 'Borrado comprobado: los bytes no se distinguen del azar. Sin la clave, no hay nada que leer.';
      filas.push(['Chi cuadrado', decimal(m.chi, 1) + ' (el azar da cerca de 255)'], ['Probabilidad de verlo por azar', decimal(m.pAzar * 100, 1) + ' %']);
      if (huellaUltima) { filas.push(['Huella SHA-256 del disco', huellaUltima.slice(0, 24) + '…']); }
    } else {
      v.classList.add('lab__veredicto--mal');
      v.textContent = 'Este disco no está borrado: cerca del ' + decimal(m.conDatos / m.cuantos * 100, 1) + ' % de sus sectores tiene datos.';
      filas.push(['Chi cuadrado', decimal(m.chi, 1) + ' (el azar da cerca de 255)']);
    }
    dl.textContent = '';
    filas.forEach(function (f) { var d = crear('div'); d.appendChild(crear('dt', null, f[0])); d.appendChild(crear('dd', null, f[1])); dl.appendChild(d); });
    mensaje(v.textContent, v.classList.contains('lab__veredicto--mal') ? 'alerta' : 'bien');
  }
  var CEROS_16MB = '080acf35a507ac9849cfcba47dc2ad83e01b75663a516279c8b9d243b719643e';
  $('[data-lab-cuantos]').addEventListener('change', function () { if (!ocupado) { ACCIONES.comprobar(); } });
  $('[data-lab-informe]').addEventListener('click', function () {
    var t = ['RenuevaTI - Laboratorio forense', 'Informe de la prueba de borrado', new Date().toLocaleString('es-CL'), ''];
    t.push('Disco: ' + (modoImagen ? 'imagen abierta' : 'demostracion FAT16') + ', ' + peso(tamano));
    [].forEach.call($('[data-lab-datos]').children, function (d) { t.push(d.firstChild.textContent + ': ' + d.lastChild.textContent); });
    t.push('Resultado: ' + $('[data-lab-veredicto]').textContent, '', 'Lo que paso en la sesion:');
    [].forEach.call($('[data-lab-filas]').children, function (tr) { t.push('- ' + [].map.call(tr.children, function (x) { return x.textContent; }).join(' | ')); });
    var a = crear('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + t.join('\r\n') + '\r\n'], { type: 'text/plain;charset=utf-8' }));
    a.download = 'informe-borrado.txt';
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
  });

  // --- Empezar, agregar archivos, abrir una imagen ------------------------------------------------------
  function empezar() {
    ocupar(true);
    modoImagen = false;
    etapa = 'lleno';
    elegida = -1;
    fila = null;
    $('[data-lab-filas]').textContent = '';
    $('[data-lab-resultados]').hidden = true;
    limpiarHallazgos();
    mensaje('Preparando el disco…');
    return archivosDeEjemplo().then(function (lista) {
      return pedir('crear', { archivos: lista });
    }).then(mostrarEstado).then(leerMapa).then(function () {
      originales = listados.length;
      ocupar(false);
      refrescar(1);
      mensaje('Este disco tiene ' + originales + ' archivos con datos inventados. Agrega una foto tuya si quieres y dale formato rápido.');
      return verBloque(mapa.findIndex(function (m) { return m.clase === 'foto'; }));   // el primer bloque de la primera foto
    }).catch(function () { ocupar(false); mensaje('No se pudo preparar el disco. Recarga la página.'); });
  }
  function hacer(nombre) {
    if (ocupado) { return Promise.resolve(); }
    return ACCIONES[nombre]().catch(function (e) { ocupar(false); marcaHasta = -1; mensaje('No se pudo completar: ' + e.message); refrescar(1); });
  }
  document.querySelectorAll('[data-lab-accion]').forEach(function (b) {
    b.addEventListener('click', function () { detenerDemo(); hacer(b.getAttribute('data-lab-accion')); });
  });
  $('[data-lab-reiniciar]').addEventListener('click', function () { detenerDemo(); if (!ocupado) { empezar(); } });
  $('[data-lab-agregar]').addEventListener('change', function () {
    var elegidos = [].slice.call(this.files || []), campo = this;
    if (!elegidos.length || ocupado) { return; }
    detenerDemo();
    var grandes = elegidos.filter(function (f) { return f.size > 5 * 1024 * 1024; }).length;
    Promise.all(elegidos.filter(function (f) { return f.size <= 5 * 1024 * 1024; }).map(function (f) { return f.arrayBuffer().then(function (a) { return { nombre: f.name, datos: a }; }); }))
      .then(function (lista) { return pedir('agregar', { archivos: lista }); })
      .then(function (r) {
        mostrarEstado(r);
        originales = listados.length;
        return leerMapa().then(function () {
          refrescar(1);
          mensaje((r.puestos.length ? 'Agregado: ' + r.puestos.join(', ') + '. ' : '') + (r.fuera ? r.fuera + ' no cupo en el disco. ' : '') + (grandes ? 'Se omitieron archivos de más de 5 MB. ' : '') + 'Ahora dale formato rápido.');
        });
      });
    campo.value = '';
  });
  $('[data-lab-abrir]').addEventListener('change', function () {
    var f = this.files && this.files[0];
    if (!f || ocupado) { return; }
    detenerDemo();
    ocupar(true);
    limpiarHallazgos();
    $('[data-lab-filas]').textContent = '';
    this.value = '';
    pedir('abrir', { archivo: f }).then(mostrarEstado).then(function () { mapa = []; return leerMapa(); }).then(function () {
      etapa = 'imagen';
      originales = 0;
      ocupar(false);
      anotar('Imagen: ' + f.name, '—');
      refrescar(2);
      mensaje('Imagen abierta: ' + peso(f.size) + '. Presiona «Recuperar archivos».');
      return verBloque(Math.max(0, mapa.findIndex(function (m) { return m.clase !== 'vacio'; })));
    }).then(function () {
      lab.scrollIntoView({ behavior: calma ? 'auto' : 'smooth' });
    }, function (e) { ocupar(false); mensaje('No se pudo abrir la imagen: ' + e.message); });
  });

  $('[data-lab-guardar]').addEventListener('click', function () {
    if (ocupado || modoImagen) { return; }
    pedir('imagen').then(function (r) {
      var a = crear('a');
      a.href = URL.createObjectURL(new Blob([r.bytes], { type: 'application/octet-stream' }));
      a.download = 'disco-renuevati.img';
      a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
    });
  });

  // --- Pantalla completa, para proyectar ------------------------------------------------------------------
  var botonCompleta = $('[data-lab-completa]');
  if (lab.requestFullscreen) {
    botonCompleta.hidden = false;
    botonCompleta.addEventListener('click', function () { if (document.fullscreenElement) { document.exitFullscreen(); } else { lab.requestFullscreen(); } });
    document.addEventListener('fullscreenchange', function () { botonCompleta.querySelector('span').textContent = document.fullscreenElement ? 'Salir de pantalla completa' : 'Pantalla completa'; });
  }
  /** Deja a la vista el mapa y lo recuperado, si no caben en la pantalla. */
  function verMesa() {
    var mesa = $('[data-lab-mesa]');
    if (mesa.getBoundingClientRect().bottom > window.innerHeight) { document.querySelector('.lab__fila').scrollIntoView({ block: 'start', behavior: calma ? 'auto' : 'smooth' }); }
  }

  // -- La demostración narrada: los seis pasos con subtítulos y voz, uno tras otro.
  // --- Demostración narrada, sola ------------------------------------------------------------------------
  // Cada paso muestra un subtítulo que explica qué pasa y por qué, y lo lee en voz alta: con la voz natural de
  // RecyclenBot (api/voz.php, sin internet) si el servidor la tiene; si no, con una voz del navegador; y si no
  // hay ninguna, el subtítulo queda el tiempo que toma leerlo.
  var GUION = [
    ['Este es un disco de verdad, como el de un notebook que alguien va a entregar. Cada cuadrito del mapa es un bloque del disco, y tiene fotos, documentos y textos.', null],
    ['Primero hacemos lo que hace casi todo el mundo: un formato rápido. Windows ahora dice que el disco está vacío. Pero mira el mapa: solo cambiaron los bloques del índice. Las fotos siguen donde estaban.', 'formatear'],
    ['Para probarlo, leemos el disco sector por sector, como lo haría un programa de recuperación. Y aparecen otra vez las fotos y los documentos. Por eso formatear no es borrar.', 'recuperar'],
    ['En RenuevaTI borramos con el estándar NIST SP 800-88. Con el método Limpiar se escriben ceros en todos los sectores del disco, de principio a fin.', 'limpiar'],
    ['Intentamos recuperar otra vez. Ahora no aparece nada: ni archivos, ni datos personales.', 'recuperar'],
    ['Al final, el técnico comprueba el borrado: lee mil sectores al azar y calcula la confianza. Con el borrado comprobado, RenuevaTI emite un certificado firmado, que cualquiera puede verificar en la web.', 'comprobar']
  ];
  var urlVoz = lab.getAttribute('data-voz');
  var csrfVoz = lab.getAttribute('data-csrf');
  var sintesis = window.speechSynthesis && window.SpeechSynthesisUtterance ? window.speechSynthesis : null;
  var narracion = $('[data-lab-narracion]');
  var audiosVoz = {};
  var sonando = null;   // { audio, fin } de lo que se está leyendo
  function audioDe(texto) {
    if (!urlVoz || !window.URLSearchParams) { return Promise.resolve(null); }
    if (!audiosVoz[texto]) {
      var cuerpo = new URLSearchParams();
      cuerpo.set('_csrf', csrfVoz);
      cuerpo.set('texto', texto);
      audiosVoz[texto] = fetch(urlVoz, { method: 'POST', body: cuerpo, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (r) { return r && r.audio ? r.audio : null; })
        .catch(function () { return null; });
    }
    return audiosVoz[texto];
  }
  function leerConNavegador(texto) {
    return new Promise(function (listo) {
      var voces = sintesis ? sintesis.getVoices().filter(function (v) { return /^es/i.test(v.lang) && v.localService; }) : [];
      if (!voces.length) { listo(false); return; }
      var frase = new window.SpeechSynthesisUtterance(texto);
      frase.voice = voces[0];
      frase.lang = voces[0].lang;
      frase.onend = frase.onerror = function () { listo(true); };
      sonando = { fin: function () { sintesis.cancel(); listo(true); } };
      sintesis.speak(frase);
    });
  }
  function decir(texto, numero, esta) {
    narracion.hidden = false;
    $('[data-lab-narracion-paso]').textContent = 'Paso ' + numero + ' de ' + GUION.length;
    $('[data-lab-narracion-texto]').textContent = texto;
    var leerSinVoz = function () { return espera(calma ? 1500 : Math.max(2600, texto.length * 60)); };
    return audioDe(texto).then(function (url) {
      if (esta.parar) { return null; }
      if (!url) { return leerConNavegador(texto).then(function (sono) { return sono ? null : leerSinVoz(); }); }
      return new Promise(function (listo) {
        var audio = new Audio(url);
        sonando = { audio: audio, fin: listo };
        audio.onended = audio.onerror = function () { sonando = null; listo(); };
        var reproduccion = audio.play();
        if (reproduccion && reproduccion.catch) { reproduccion.catch(function () { sonando = null; leerSinVoz().then(listo); }); }
      });
    });
  }
  function callar() {
    if (sonando) { if (sonando.audio) { sonando.audio.pause(); } sonando.fin(); sonando = null; }
    if (sintesis) { sintesis.cancel(); }
  }
  var botonDemo = $('[data-lab-demo]');
  function detenerDemo() {
    if (!demo) { return; }
    demo.parar = true;
    demo = null;
    callar();
    narracion.hidden = true;
    botonDemo.querySelector('span').textContent = 'Ver la demostración narrada';
  }
  botonDemo.addEventListener('click', function () {
    if (demo) { detenerDemo(); return; }
    if (ocupado) { return; }
    var esta = demo = { parar: false };
    botonDemo.querySelector('span').textContent = 'Detener';
    GUION.forEach(function (g) { audioDe(g[0]); });   // se piden todos los audios al partir: después suenan sin esperas
    var pasos = [function () { return empezar(); }];
    GUION.forEach(function (g, i) {
      pasos.push(function () {
        narracion.scrollIntoView({ block: 'nearest', behavior: calma ? 'auto' : 'smooth' });
        // El paso ocurre mientras se explica: así se ve en el mapa lo que dice el subtítulo.
        var accion = g[1] ? espera(calma ? 200 : 900).then(function () { return esta.parar ? null : hacer(g[1]); }) : null;
        return Promise.all([decir(g[0], i + 1, esta), accion]);
      });
      pasos.push(function () { return espera(calma ? 300 : 900); });
    });
    pasos.reduce(function (cadena, paso) { return cadena.then(function () { return esta.parar ? null : paso(); }); }, Promise.resolve())
      .then(function () { if (demo === esta) { demo = null; botonDemo.querySelector('span').textContent = 'Ver la demostración narrada'; } });
  });
  lab.hidden = false;
  empezar();
})();
