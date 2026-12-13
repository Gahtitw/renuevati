// -- La pantalla del gemelo digital.
/*
 * RenuevaTI · Pantalla del gemelo digital: controles, gráficos y mapa.
 * La simulación corre en gemelo-worker.js; aquí solo se muestra.
 */
(function () {
  'use strict';

  var caja = document.querySelector('[data-gemelo]');
  if (!caja || !window.Worker || !window.Gemelo) { return; }
  var datos = JSON.parse(caja.querySelector('[data-gemelo-datos]').textContent);
  var aqui = document.currentScript.src;
  var worker = new Worker(aqui.replace(/gemelo\.js(\?.*)?$/, 'gemelo-worker.js') + (aqui.split('?')[1] ? '?' + aqui.split('?')[1] : ''));
  caja.hidden = false;

  var SVG = 'http://www.w3.org/2000/svg';
  var numero = function (x, d) { return new Intl.NumberFormat('es-CL', { maximumFractionDigits: d === undefined ? 0 : d }).format(x); };
  var porcentaje = function (x) { return (x > 0 && x < 0.01 ? '<1' : numero(x * 100)) + ' %'; };
  var $ = function (s) { return caja.querySelector(s); };
  var estado = $('[data-estado]');
  var ultimo = null;        // resultados de la última simulación
  var frontera = null;      // resultados de la última búsqueda
  var pedido = 0;
  var buscando = false;

  // --- Controles ------------------------------------------------------------
  var controles = {};
  [].forEach.call(caja.querySelectorAll('[data-control]'), function (c) { controles[c.getAttribute('data-control')] = c; });
  function valor(id) { return parseFloat(controles[id].value); }
  function regla() { return { umbral: valor('umbral'), cada: valor('cada'), anticipa: valor('anticipa'), paradas: valor('paradas') }; }
  function opciones() {
    return { simulaciones: datos.simulaciones, dias: valor('dias'), irregularidad: valor('irregularidad') / 100, entregas: valor('entregas') / 100, semilla: 20261123 };
  }
  function reglaHoy() { return { umbral: datos.actual.umbral, cada: datos.actual.cada, anticipa: datos.actual.anticipa, paradas: datos.actual.paradas }; }
  function mostrarValores() {
    Object.keys(controles).forEach(function (id) {
      var salida = caja.querySelector('[data-valor="' + id + '"]');
      if (!salida) { return; }
      var v = valor(id);
      var unidad = controles[id].getAttribute('data-unidad');
      if (v === 1) { unidad = unidad.replace('días hábiles', 'día hábil').replace('días', 'día').replace('paradas', 'parada'); }
      salida.textContent = numero(v) + ' ' + unidad;
    });
  }
  function textoRegla(r) {
    return 'al ' + r.umbral + ' %, ' + (r.cada === 1 ? 'cualquier día hábil' : 'cada ' + r.cada + ' días hábiles') + (r.anticipa ? ', adelantando ' + r.anticipa + (r.anticipa === 1 ? ' día' : ' días') : '');
  }

  // --- Simular ----------------------------------------------------------------
  var espera = null;
  function simular() {
    mostrarValores();
    clearTimeout(espera);
    espera = setTimeout(function () {
      pedido++;
      worker.postMessage({ tipo: 'simular', pedido: pedido, datos: datos, op: opciones(), reglas: [reglaHoy(), regla()] });
    }, 120);
  }
  worker.onmessage = function (evento) {
    var m = evento.data;
    if (m.tipo === 'avance') { estado.textContent = 'Probando reglas… ' + Math.round(m.avance * 100) + ' %'; return; }
    if (m.tipo === 'error') { estado.textContent = 'No se pudo simular: ' + m.mensaje; buscando = false; return; }
    if (m.pedido !== pedido) { return; }   // ya se pidió otra cosa
    if (m.tipo === 'simular') {
      ultimo = { hoy: m.resultados[0], tuya: m.resultados[1] };
      estado.textContent = numero(datos.simulaciones) + ' futuros de ' + valor('dias') + ' días simulados en ' + (m.ms < 1000 ? m.ms + ' ms' : numero(m.ms / 1000, 1) + ' s') + '.';
      comparar();
      dibujarSerie();
      dibujarFrontera();
      pedirPelicula();
    } else if (m.tipo === 'buscar') {
      buscando = false;
      frontera = m;
      estado.textContent = numero(m.resultados.length) + ' reglas probadas con ' + numero(datos.simulaciones) + ' futuros cada una en ' + numero(m.ms / 1000, 1) + ' s.';
      $('[data-frontera]').hidden = false;
      usar(m.mejor.regla);
    } else if (m.tipo === 'pelicula') {
      pelicula = m.dias;
      var dia = $('[data-dia]');
      dia.max = pelicula.length - 1;
      mostrarDia(Math.min(parseInt(dia.value, 10) || 0, pelicula.length - 1));
    }
  };
  function usar(r) {
    ['umbral', 'cada', 'anticipa'].forEach(function (id) { controles[id].value = r[id]; });
    simular();
  }

  // --- Comparación --------------------------------------------------------------
  function crear(etiqueta, clase, texto) {
    var el = document.createElement(etiqueta);
    if (clase) { el.className = clase; }
    if (texto !== undefined) { el.textContent = texto; }
    return el;
  }
  function rango(e, d) { return numero(e.media, d) + ' (' + numero(e.bajo, d) + ' a ' + numero(e.alto, d) + ')'; }
  function comparar() {
    var h = ultimo.hoy, t = ultimo.tuya;
    var horas = function (r) { return r.km.media / datos.kmh + r.paradas * datos.minutos_parada / 60; };
    var filas = [
      ['Riesgo de que un tacho se llene en ' + valor('dias') + ' días', porcentaje(h.riesgo), porcentaje(t.riesgo), t.riesgo - h.riesgo, 'puntos', -1, 100],
      ['Kilómetros del camión', rango(h.km), rango(t.km), t.km.media - h.km.media, 'km', -1, 1],
      ['Salidas del camión', rango(h.viajes, 1), rango(t.viajes, 1), t.viajes.media - h.viajes.media, 'salidas', -1, 1],
      ['Horas de camión', numero(horas(h), 1), numero(horas(t), 1), horas(t) - horas(h), 'horas', -1, 1],
      ['Días con un tacho lleno', numero(h.llenos.media, 1), numero(t.llenos.media, 1), t.llenos.media - h.llenos.media, 'días', -1, 1],
      ['Llenado al retirar', numero(h.retiro) + ' %', numero(t.retiro) + ' %', t.retiro - h.retiro, 'puntos', 1, 1]
    ];
    var cuerpo = $('[data-comparacion]');
    cuerpo.textContent = '';
    filas.forEach(function (f) {
      var tr = crear('tr');
      tr.appendChild(crear('td', 'tabla__principal', f[0]));
      tr.appendChild(crear('td', null, f[1]));
      tr.appendChild(crear('td', null, f[2]));
      var d = f[3] * f[6];
      var td = crear('td');
      if (Math.abs(d) < (f[4] === 'km' ? 0.5 : 0.05)) {
        td.textContent = 'Igual';
      } else {
        var mejor = d * f[5] > 0;
        var i = crear('i', 'bi bi-' + (d > 0 ? 'arrow-up' : 'arrow-down'));
        i.setAttribute('aria-hidden', 'true');
        var s = crear('span', 'gemelo__dif gemelo__dif--' + (mejor ? 'mejor' : 'peor'));
        s.appendChild(i);
        s.appendChild(document.createTextNode(' ' + numero(Math.abs(d), f[4] === 'km' || f[4] === 'puntos' ? 0 : 1) + ' ' + f[4] + (d > 0 ? ' más' : ' menos') + (f[0] === 'Llenado al retirar' ? '' : mejor ? ' (mejor)' : ' (peor)')));
        td.appendChild(s);
      }
      tr.appendChild(td);
      cuerpo.appendChild(tr);
    });
  }

  // --- Piezas de los gráficos ---------------------------------------------------
  function svg(etiqueta, atributos, texto) {
    var el = document.createElementNS(SVG, etiqueta);
    Object.keys(atributos || {}).forEach(function (a) { el.setAttribute(a, atributos[a]); });
    if (texto !== undefined) { el.textContent = texto; }
    return el;
  }
  function lienzo(destino, alto, descripcion) {
    destino.textContent = '';
    var ancho = Math.max(280, destino.clientWidth);
    var s = svg('svg', { viewBox: '0 0 ' + ancho + ' ' + alto, width: ancho, height: alto, role: 'img', 'aria-label': descripcion, 'class': 'curva__svg' });
    destino.appendChild(s);
    var globo = crear('div', 'curva__globo');
    globo.hidden = true;
    destino.appendChild(globo);
    return { svg: s, ancho: ancho, alto: alto, globo: globo };
  }
  function ponerGlobo(l, x, y, filas) {
    l.globo.textContent = '';
    filas.forEach(function (f) {
      var p = crear('p');
      if (f[2]) { p.appendChild(crear('span', 'clave clave--' + f[2])); }
      p.appendChild(crear('strong', null, f[0]));
      if (f[1]) { p.appendChild(document.createTextNode(' ' + f[1])); }
      l.globo.appendChild(p);
    });
    l.globo.hidden = false;
    var w = l.globo.offsetWidth;
    l.globo.style.left = Math.max(0, Math.min(l.ancho - w, x - w / 2)) + 'px';
    l.globo.style.top = Math.max(0, y - l.globo.offsetHeight - 12) + 'px';
  }
  function fechaDia(t, corta) {
    var f = new Date(datos.fecha + 'T12:00:00');
    f.setDate(f.getDate() + t);
    return f.toLocaleDateString('es-CL', corta ? { day: 'numeric', month: 'short' } : { weekday: 'short', day: 'numeric', month: 'short' });
  }

  // --- El tacho más lleno ---------------------------------------------------------
  function dibujarSerie() {
    var destino = $('[data-grafico-serie]');
    var h = ultimo.hoy.serie, t = ultimo.tuya.serie;
    var l = lienzo(destino, 250, 'Nivel del tacho más lleno en los próximos ' + t.length + ' días: con tu regla la mediana termina en ' + numero(t[t.length - 1][1]) + ' % y con la de hoy en ' + numero(h[h.length - 1][1]) + ' %.');
    var m = { izq: 40, der: 84, arr: 12, aba: 26 };
    var x = function (d) { return m.izq + d / (t.length - 1) * (l.ancho - m.izq - m.der); };
    var y = function (v) { return m.arr + (1 - v / 105) * (l.alto - m.arr - m.aba); };
    [0, 25, 50, 75, 100].forEach(function (v) {
      l.svg.appendChild(svg('line', { x1: m.izq, x2: l.ancho - m.der, y1: y(v), y2: y(v), 'class': v === 100 ? 'curva__limite' : 'curva__linea' }));
      l.svg.appendChild(svg('text', { x: m.izq - 8, y: y(v) + 4, 'text-anchor': 'end', 'class': 'curva__texto' }, v + ' %'));
    });
    l.svg.appendChild(svg('text', { x: l.ancho - m.der + 6, y: y(100) + 4, 'class': 'curva__texto' }, 'lleno'));
    for (var d = 0; d < t.length; d += Math.ceil(t.length / 6)) {
      l.svg.appendChild(svg('text', { x: x(d), y: l.alto - 8, 'text-anchor': d === 0 ? 'start' : 'middle', 'class': 'curva__texto' }, fechaDia(d, true)));
    }
    var camino = function (serie, k) { return serie.map(function (v, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v[k]).toFixed(1); }).join(''); };
    l.svg.appendChild(svg('path', { d: camino(t, 2) + t.slice().reverse().map(function (v, i) { return 'L' + x(t.length - 1 - i).toFixed(1) + ' ' + y(v[0]).toFixed(1); }).join('') + 'Z', 'class': 'curva__franja' }));
    l.svg.appendChild(svg('path', { d: camino(h, 1), 'class': 'curva__trazo curva__trazo--hoy' }));
    l.svg.appendChild(svg('path', { d: camino(t, 1), 'class': 'curva__trazo curva__trazo--tuya' }));
    // Etiquetas al final de cada línea, separadas si caen juntas
    var yt = y(t[t.length - 1][1]), yh = y(h[h.length - 1][1]);
    if (Math.abs(yt - yh) < 15) { var medio = (yt + yh) / 2; var arribaT = yt <= yh; yt = medio + (arribaT ? -8 : 8); yh = medio + (arribaT ? 8 : -8); }
    l.svg.appendChild(svg('text', { x: l.ancho - m.der + 6, y: yt + 4, 'class': 'curva__texto curva__texto--fuerte' }, 'Tu regla'));
    l.svg.appendChild(svg('text', { x: l.ancho - m.der + 6, y: yh + 4, 'class': 'curva__texto' }, 'Hoy'));
    // Mira: una línea vertical que sigue al mouse (o a las flechas) y muestra los dos valores
    var mira = svg('line', { y1: m.arr, y2: l.alto - m.aba, 'class': 'curva__mira', visibility: 'hidden' });
    l.svg.appendChild(mira);
    var zona = svg('rect', { x: m.izq, y: 0, width: l.ancho - m.izq - m.der, height: l.alto, 'class': 'curva__zona', tabindex: '0', role: 'slider', 'aria-label': 'Recorrer los días', 'aria-valuemin': 0, 'aria-valuemax': t.length - 1, 'aria-valuenow': 0 });
    l.svg.appendChild(zona);
    var actual = 0;
    function mostrar(i) {
      actual = Math.max(0, Math.min(t.length - 1, i));
      mira.setAttribute('x1', x(actual));
      mira.setAttribute('x2', x(actual));
      mira.setAttribute('visibility', 'visible');
      zona.setAttribute('aria-valuenow', actual);
      zona.setAttribute('aria-valuetext', fechaDia(actual) + ': tu regla ' + numero(t[actual][1]) + ' %, hoy ' + numero(h[actual][1]) + ' %');
      ponerGlobo(l, x(actual), y(Math.max(t[actual][2], h[actual][1])), [[fechaDia(actual), ''], [numero(t[actual][1]) + ' %', 'tu regla (' + numero(t[actual][0]) + ' a ' + numero(t[actual][2]) + ')', 'tuya'], [numero(h[actual][1]) + ' %', 'regla de hoy', 'hoy']]);
    }
    function ocultar() { mira.setAttribute('visibility', 'hidden'); l.globo.hidden = true; }
    zona.addEventListener('pointermove', function (e) {
      var r = l.svg.getBoundingClientRect();
      mostrar(Math.round(((e.clientX - r.left) * l.ancho / r.width - m.izq) / (l.ancho - m.izq - m.der) * (t.length - 1)));
    });
    zona.addEventListener('pointerleave', ocultar);
    zona.addEventListener('blur', ocultar);
    zona.addEventListener('focus', function () { mostrar(actual); });
    zona.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); mostrar(actual + (e.key === 'ArrowRight' ? 1 : -1)); }
    });
    var tabla = $('[data-tabla-serie]');
    tabla.textContent = '';
    for (var k = 0; k < t.length; k += 5) {
      var tr = crear('tr');
      [fechaDia(k), numero(h[k][1]) + ' %', numero(t[k][1]) + ' %', numero(t[k][0]) + ' a ' + numero(t[k][2]) + ' %'].forEach(function (c) { tr.appendChild(crear('td', null, c)); });
      tabla.appendChild(tr);
    }
  }

  // --- Frontera: todas las reglas probadas ------------------------------------------
  function dibujarFrontera() {
    if (!frontera) { return; }
    var destino = $('[data-grafico-frontera]');
    var rs = frontera.resultados.filter(function (r) { return r.viajes > 0; });
    var l = lienzo(destino, 300, numero(rs.length) + ' reglas según sus kilómetros al mes y el riesgo de que un tacho se llene. La recomendada recorre ' + numero(frontera.mejor.km) + ' km con ' + porcentaje(frontera.mejor.riesgo) + ' de riesgo.');
    var m = { izq: 48, der: 16, arr: 14, aba: 42 };
    var kms = rs.map(function (r) { return r.km; }).concat([ultimo.hoy.km.media, ultimo.tuya.km.media]);
    // Las reglas que recorren muchísimo más aplastarían el gráfico: se dejan fuera y se avisa.
    var tope = 1.6 * Math.max(ultimo.hoy.km.media, ultimo.tuya.km.media, frontera.mejor.km);
    var fuera = rs.filter(function (r) { return r.km > tope; }).length;
    rs = rs.filter(function (r) { return r.km <= tope; });
    kms = rs.map(function (r) { return r.km; }).concat([ultimo.hoy.km.media, ultimo.tuya.km.media]);
    var minimo = Math.floor(Math.min.apply(null, kms) / 100) * 100, maximo = Math.ceil(Math.max.apply(null, kms) / 100) * 100;
    var x = function (km) { return m.izq + (km - minimo) / (maximo - minimo) * (l.ancho - m.izq - m.der); };
    var y = function (r) { return m.arr + (1 - r) * (l.alto - m.arr - m.aba); };
    [0, 0.25, 0.5, 0.75, 1].forEach(function (v) {
      l.svg.appendChild(svg('line', { x1: m.izq, x2: l.ancho - m.der, y1: y(v), y2: y(v), 'class': 'curva__linea' }));
      l.svg.appendChild(svg('text', { x: m.izq - 8, y: y(v) + 4, 'text-anchor': 'end', 'class': 'curva__texto' }, numero(v * 100) + ' %'));
    });
    var paso = Math.max(100, Math.ceil((maximo - minimo) / 5 / 100) * 100);
    for (var km = minimo; km <= maximo; km += paso) { l.svg.appendChild(svg('text', { x: x(km), y: l.alto - 22, 'text-anchor': 'middle', 'class': 'curva__texto' }, numero(km))); }
    l.svg.appendChild(svg('text', { x: l.ancho - m.der, y: l.alto - 4, 'text-anchor': 'end', 'class': 'curva__texto' }, 'km al mes → menos es mejor hacia la izquierda'));
    var punto = function (px, py, clase, r, filas, accion) {
      var g = svg('g', { 'class': 'curva__punto', tabindex: '0', role: 'button', 'aria-label': filas.map(function (f) { return f[0] + ' ' + (f[1] || ''); }).join(', ') });
      g.appendChild(svg('circle', { cx: px, cy: py, r: 12, 'class': 'curva__toque' }));
      g.appendChild(clase === 'mejor'
        ? svg('path', { d: 'M' + px + ' ' + (py - 13) + 'L' + (px + 13) + ' ' + py + 'L' + px + ' ' + (py + 13) + 'L' + (px - 13) + ' ' + py + 'Z', 'class': 'marca marca--mejor' })
        : svg('circle', { cx: px, cy: py, r: r, 'class': 'marca marca--' + clase }));
      ['pointerenter', 'focus'].forEach(function (ev) { g.addEventListener(ev, function () { ponerGlobo(l, px, py, filas); }); });
      ['pointerleave', 'blur'].forEach(function (ev) { g.addEventListener(ev, function () { l.globo.hidden = true; }); });
      if (accion) {
        g.addEventListener('click', accion);
        g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); accion(); } });
      }
      l.svg.appendChild(g);
    };
    var filas = function (r) { return [[numero(r.km) + ' km', 'al mes'], [porcentaje(r.riesgo), 'de riesgo'], ['', 'Retirar ' + textoRegla(r.regla)]]; };
    rs.forEach(function (r) { if (r !== frontera.mejor) { punto(x(r.km), y(r.riesgo), 'otra', 4, filas(r), function () { usar(r.regla); }); } });
    punto(x(ultimo.hoy.km.media), y(ultimo.hoy.riesgo), 'hoy', 7, [['Regla de hoy', ''], [numero(ultimo.hoy.km.media) + ' km', 'al mes'], [porcentaje(ultimo.hoy.riesgo), 'de riesgo']]);
    punto(x(frontera.mejor.km), y(frontera.mejor.riesgo), 'mejor', 8, [['Recomendada', '']].concat(filas(frontera.mejor)), function () { usar(frontera.mejor.regla); });
    punto(x(ultimo.tuya.km.media), y(ultimo.tuya.riesgo), 'tuya', 6, [['Tu regla', ''], [numero(ultimo.tuya.km.media) + ' km', 'al mes'], [porcentaje(ultimo.tuya.riesgo), 'de riesgo']]);
    // Nombres junto a los tres puntos que importan
    var nombres = [['Hoy', ultimo.hoy.km.media, ultimo.hoy.riesgo], ['Recomendada', frontera.mejor.km, frontera.mejor.riesgo]];
    if (Math.abs(ultimo.tuya.km.media - frontera.mejor.km) > 1 || Math.abs(ultimo.tuya.riesgo - frontera.mejor.riesgo) > 0.005) { nombres.push(['Tu regla', ultimo.tuya.km.media, ultimo.tuya.riesgo]); }
    nombres.forEach(function (n) {
      var px = x(n[1]);
      var fin = px > l.ancho - 110;
      l.svg.appendChild(svg('text', { x: px + (fin ? -14 : 14), y: y(n[2]) - 8, 'text-anchor': fin ? 'end' : 'start', 'class': 'curva__texto curva__texto--fuerte curva__texto--borde' }, n[0]));
    });
    $('[data-recomendada]').textContent = (frontera.cumple
      ? 'La que recorre menos kilómetros sin pasar el riesgo que aceptas: retirar ' + textoRegla(frontera.mejor.regla) + '. Son ' + numero(frontera.mejor.km) + ' km al mes con ' + porcentaje(frontera.mejor.riesgo) + ' de riesgo.'
      : 'Ninguna regla baja del riesgo que aceptas. La más segura es retirar ' + textoRegla(frontera.mejor.regla) + ', con ' + porcentaje(frontera.mejor.riesgo) + ' de riesgo: prueba con más paradas por salida.') + (fuera ? ' No se muestran ' + fuera + ' reglas que recorren mucho más.' : '');
    var tabla = $('[data-tabla-frontera]');
    tabla.textContent = '';
    rs.slice().filter(function (r) { return r.riesgo <= Math.max(valor('riesgo'), frontera.mejor.riesgo); }).sort(function (a, b) { return a.km - b.km; }).slice(0, 8).forEach(function (r) {
      var tr = crear('tr');
      ['Retirar ' + textoRegla(r.regla), numero(r.km), numero(r.viajes, 1), porcentaje(r.riesgo)].forEach(function (c) { tr.appendChild(crear('td', null, c)); });
      tabla.appendChild(tr);
    });
  }

  // --- Mapa y película --------------------------------------------------------------
  var pelicula = null;
  var mapa = null;
  var marcas = [];
  var rutaMapa = null;
  var reloj = null;
  function pedirPelicula() {
    worker.postMessage({ tipo: 'pelicula', pedido: pedido, datos: datos, op: opciones(), regla: regla(), futuro: ultimo.tuya.tipico });
  }
  function iniciarMapa() {
    if (mapa || !window.L || !window.RTIMapa) { return; }
    mapa = L.map($('[data-mapa]'), { scrollWheelZoom: false });
    window.RTIMapa.poner(mapa, { maxZoom: 18 });
    L.circleMarker([datos.planta.lat, datos.planta.lng], { radius: 9, color: '#ffffff', weight: 2, fillColor: '#2f3a42', fillOpacity: 1 }).bindTooltip(datos.planta.nombre).addTo(mapa);
    marcas = datos.puntos.map(function (p) {
      return L.circleMarker([p.lat, p.lng], { radius: 14, color: '#ffffff', weight: 2, fillColor: '#17794f', fillOpacity: 0.95 })
        .bindTooltip('', { permanent: true, direction: 'center', className: 'gemelo__nivel' }).addTo(mapa);
    });
    mapa.fitBounds(L.latLngBounds(datos.puntos.concat([datos.planta]).map(function (p) { return [p.lat, p.lng]; })).pad(0.15));
  }
  function colorNivel(v) { return v >= 100 ? '#7f1810' : v >= 85 ? '#b42318' : v >= 60 ? '#c8800a' : '#17794f'; }
  function mostrarDia(i) {
    iniciarMapa();
    if (!pelicula || !mapa) { return; }
    var d = pelicula[i];
    $('[data-dia]').value = i;
    $('[data-dia-texto]').textContent = 'Día ' + (i + 1) + ' · ' + fechaDia(i);
    marcas.forEach(function (m, n) {
      var v = d.niveles[n];
      m.setStyle({ fillColor: colorNivel(v) });
      m.setRadius(11 + v / 14);
      m.setTooltipContent(Math.round(v) + ' %');
    });
    if (rutaMapa) { mapa.removeLayer(rutaMapa); rutaMapa = null; }
    var llenos = d.niveles.map(function (v, n) { return v >= 100 ? datos.puntos[n].comuna : null; }).filter(Boolean);
    var texto = d.habil ? 'El camión no sale.' : 'Fin de semana: el camión no sale.';
    if (d.salida) {
      var lugares = [datos.planta].concat(d.salida.orden.map(function (n) { return datos.puntos[n]; }), [datos.planta]);
      rutaMapa = L.polyline(lugares.map(function (p) { return [p.lat, p.lng]; }), { color: '#1d5c8a', weight: 4, opacity: 0.85 }).addTo(mapa);
      rutaMapa.bringToBack();
      texto = 'Sale el camión: ' + d.salida.orden.map(function (n) { return datos.puntos[n].comuna; }).join(' → ') + ' (' + numero(d.salida.km, 1) + ' km).';
    }
    $('[data-suceso]').textContent = texto + (llenos.length ? ' Tacho lleno en ' + llenos.join(', ') + '.' : '');
  }
  function detener() {
    clearInterval(reloj);
    reloj = null;
    var b = $('[data-reproducir]');
    b.querySelector('i').className = 'bi bi-play-fill';
    b.querySelector('span').textContent = 'Reproducir';
  }
  $('[data-reproducir]').addEventListener('click', function () {
    if (reloj) { detener(); return; }
    if (!pelicula) { return; }
    var i = parseInt($('[data-dia]').value, 10);
    if (i >= pelicula.length - 1) { i = -1; }
    this.querySelector('i').className = 'bi bi-pause-fill';
    this.querySelector('span').textContent = 'Pausar';
    reloj = setInterval(function () {
      i++;
      if (i >= pelicula.length) { detener(); return; }
      mostrarDia(i);
    }, 700);
  });
  $('[data-dia]').addEventListener('input', function () { detener(); mostrarDia(parseInt(this.value, 10)); });

  // --- Eventos ----------------------------------------------------------------------
  Object.keys(controles).forEach(function (id) {
    controles[id].addEventListener('input', function () {
      if (id === 'riesgo') { return; }
      if (['paradas', 'entregas', 'irregularidad', 'dias'].indexOf(id) >= 0 && frontera) { frontera = null; $('[data-frontera]').hidden = true; }
      detener();
      simular();
    });
  });
  $('[data-buscar]').addEventListener('click', function () {
    if (buscando) { return; }
    buscando = true;
    pedido++;
    estado.textContent = 'Probando reglas…';
    worker.postMessage({ tipo: 'buscar', pedido: pedido, datos: datos, op: opciones(), paradas: valor('paradas'), riesgo: valor('riesgo') });
  });
  $('[data-volver]').addEventListener('click', function () {
    var h = reglaHoy();
    ['umbral', 'cada', 'anticipa'].forEach(function (id) { controles[id].value = h[id]; });
    controles.paradas.value = Math.min(h.paradas, parseFloat(controles.paradas.max));
    controles.entregas.value = 100;
    controles.irregularidad.value = 100;
    frontera = null;
    $('[data-frontera]').hidden = true;
    simular();
  });
  var tamano = null;
  window.addEventListener('resize', function () {
    clearTimeout(tamano);
    tamano = setTimeout(function () { if (ultimo) { dibujarSerie(); dibujarFrontera(); } if (mapa) { mapa.invalidateSize(); } }, 200);
  });
  simular();
})();
