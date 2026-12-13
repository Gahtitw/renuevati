// -- El simulador de la economía de los puntos.
/*
 * RenuevaTI · Simulador de la parte de la persona (Economía de los puntos).
 * Vuelve a calcular cada equipo real con otra parte, con las mismas reglas que
 * app/servicios/economia.php, y dibuja cuánto le queda a RenuevaTI. No guarda nada.
 */
(function () {
  'use strict';

  var caja = document.querySelector('[data-economia]');
  if (!caja) { return; }
  var eco;
  try { eco = JSON.parse(caja.getAttribute('data-economia')); } catch (e) { return; }
  var $ = function (s) { return caja.querySelector(s); };
  var SVG = 'http://www.w3.org/2000/svg';
  var DESDE = 5, HASTA = 60;

  function miles(n) { return String(Math.round(Math.abs(n))).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function pesos(n) { return (Math.round(n) < 0 ? '−' : '') + '$' + miles(n); }

  function calcular(parte) {
    var r = { personas: 0, queda: 0 };
    eco.equipos.forEach(function (q) {
      var puntos = q.minimo;
      if (q.tipo !== 'reciclar' && q.estado !== 'solo_reciclaje' && q.precio !== null) {
        puntos = Math.max(puntos, Math.round(Math.max(0, q.precio - q.reparacion) * parte / 100 / eco.valor_punto / 10) * 10);
      }
      var entra = q.tipo === 'vender' ? q.precio : (q.tipo === 'reciclar' ? q.materiales : 0);
      var iva = q.tipo === 'vender' ? Math.round(entra - entra / (1 + eco.iva)) : 0;
      var venta = q.tipo === 'vender' ? Math.round(entra * eco.costo_venta / 100) : 0;
      var costos = venta + eco.costo_equipo + (q.guardaDatos ? eco.costo_borrado : 0) + (q.tipo === 'reciclar' ? 0 : q.reparacion);
      r.personas += puntos * eco.valor_punto;
      r.queda += entra - iva - costos - puntos * eco.valor_punto;
    });
    return r;
  }
  var serie = [];
  for (var i = DESDE; i <= HASTA; i++) { var c = calcular(i); serie.push({ parte: i, personas: c.personas, queda: c.queda }); }
  var aguanta = null;
  serie.forEach(function (s) { if (s.queda >= 0) { aguanta = s.parte; } });

  // --- Gráfico: lo que le queda a RenuevaTI según la parte ---------------------------
  var ANCHO = 640, ALTO = 250, IZQ = 78, DER = 16, ARR = 22, ABA = 34;
  var maximo = Math.max.apply(null, serie.map(function (s) { return s.queda; }).concat([0]));
  var minimo = Math.min.apply(null, serie.map(function (s) { return s.queda; }).concat([0]));
  // Escala con saltos redondos (1, 2 o 5 por potencia de 10).
  var salto = Math.pow(10, Math.floor(Math.log10((maximo - minimo || 1) / 4)));
  [1, 2, 5, 10].some(function (m) { if ((maximo - minimo) / (salto * m) <= 5) { salto *= m; return true; } return false; });
  var techo = Math.ceil(maximo / salto) * salto, piso = Math.floor(minimo / salto) * salto;
  function x(parte) { return IZQ + (parte - DESDE) / (HASTA - DESDE) * (ANCHO - IZQ - DER); }
  function y(v) { return ARR + (techo - v) / (techo - piso || 1) * (ALTO - ARR - ABA); }
  function nodo(etiqueta, atributos, texto) {
    var n = document.createElementNS(SVG, etiqueta);
    Object.keys(atributos).forEach(function (k) { n.setAttribute(k, atributos[k]); });
    if (texto) { n.textContent = texto; }
    return n;
  }
  var svg = nodo('svg', { 'class': 'curva__svg', viewBox: '0 0 ' + ANCHO + ' ' + ALTO, role: 'img',
    'aria-label': 'Lo que le queda a RenuevaTI según la parte de la persona: con 5 % le quedan ' + pesos(serie[0].queda) + ' y con 60 %, ' + pesos(serie[serie.length - 1].queda) + '.' });
  for (var v = piso; v <= techo + 1; v += salto) {
    svg.appendChild(nodo('line', { 'class': Math.abs(v) < 1 ? 'curva__limite' : 'curva__linea', x1: IZQ, x2: ANCHO - DER, y1: y(v), y2: y(v) }));
    svg.appendChild(nodo('text', { 'class': 'curva__texto', x: IZQ - 8, y: y(v) + 4, 'text-anchor': 'end' }, pesos(v)));
  }
  [10, 20, 30, 40, 50, 60].forEach(function (p) { svg.appendChild(nodo('text', { 'class': 'curva__texto', x: x(p), y: ALTO - 12, 'text-anchor': 'middle' }, p + ' %')); });
  svg.appendChild(nodo('text', { 'class': 'curva__texto', x: IZQ, y: 12 }, 'Le queda a RenuevaTI'));
  svg.appendChild(nodo('path', { 'class': 'curva__trazo curva__trazo--tuya', d: serie.map(function (s, n) { return (n ? 'L' : 'M') + x(s.parte).toFixed(1) + ' ' + y(s.queda).toFixed(1); }).join(' ') }));
  var actual = serie[Math.min(serie.length - 1, Math.max(0, eco.parte - DESDE))];
  svg.appendChild(nodo('circle', { 'class': 'eco-hoy', cx: x(actual.parte), cy: y(actual.queda), r: 5 }));
  svg.appendChild(nodo('text', { 'class': 'curva__texto curva__texto--borde', x: x(actual.parte) + 10, y: y(actual.queda) - 8, 'text-anchor': 'start' }, 'Hoy'));
  var mira = nodo('line', { 'class': 'curva__mira', y1: ARR, y2: ALTO - ABA });
  var marca = nodo('circle', { 'class': 'eco-marca', r: 6 });
  svg.appendChild(mira);
  svg.appendChild(marca);
  var zona = nodo('rect', { 'class': 'curva__zona', x: IZQ, y: ARR, width: ANCHO - IZQ - DER, height: ALTO - ARR - ABA });
  svg.appendChild(zona);
  $('[data-curva]').appendChild(svg);

  var control = $('[data-parte]');
  function mostrar() {
    var parte = parseInt(control.value, 10);
    var s = serie[parte - DESDE];
    $('[data-parte-texto]').textContent = parte + ' %' + (parte === eco.parte ? ' (la de hoy)' : '');
    $('[data-persona]').textContent = pesos(s.personas / Math.max(1, eco.equipos.length));
    $('[data-empresa]').textContent = pesos(s.queda);
    $('[data-empresa]').classList.toggle('eco-pierde', s.queda < 0);
    $('[data-aguanta]').textContent = aguanta === null ? 'No se paga' : (aguanta >= HASTA ? 'Más de ' + HASTA + ' %' : aguanta + ' %');
    mira.setAttribute('x1', x(parte));
    mira.setAttribute('x2', x(parte));
    marca.setAttribute('cx', x(parte));
    marca.setAttribute('cy', y(s.queda));
  }
  control.addEventListener('input', mostrar);
  // Tocar o arrastrar en el gráfico mueve el mismo control.
  function desdeGrafico(e) {
    var r = svg.getBoundingClientRect();
    var px = (e.clientX - r.left) / r.width * ANCHO;
    control.value = Math.max(DESDE, Math.min(HASTA, Math.round(DESDE + (px - IZQ) / (ANCHO - IZQ - DER) * (HASTA - DESDE))));
    mostrar();
  }
  zona.addEventListener('pointerdown', desdeGrafico);
  zona.addEventListener('pointermove', function (e) { if (e.buttons || e.pointerType === 'mouse') { desdeGrafico(e); } });

  var tabla = $('[data-tabla]');
  serie.filter(function (s) { return s.parte % 5 === 0; }).forEach(function (s) {
    var tr = document.createElement('tr');
    [s.parte + ' %', pesos(s.personas / Math.max(1, eco.equipos.length)), pesos(s.queda)].forEach(function (t) {
      var td = document.createElement('td');
      td.textContent = t;
      tr.appendChild(td);
    });
    tabla.appendChild(tr);
  });
  mostrar();
})();
