// -- La calculadora de puntos.
/*
 * RenuevaTI · Calculadora de puntos (portada) y puntos ofrecidos al declarar un equipo.
 * Usa las mismas reglas que app/servicios/economia.php. Es una estimación: el técnico confirma
 * el estado y el valor, y el servidor calcula los puntos.
 */
(function () {
  'use strict';

  function miles(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function pesos(n) { return '$' + miles(n); }
  function leer(caja, atributo) {
    try { return JSON.parse(caja.getAttribute(atributo)); } catch (e) { return null; }
  }
  /** Las recompensas más caras que se pueden pagar con esos puntos. */
  function alcanzaPara(recompensas, puntos) {
    return recompensas.filter(function (r) { return r.puntos <= puntos; }).sort(function (a, b) { return b.puntos - a.puntos; }).slice(0, 2)
      .map(function (r) {
        var veces = Math.floor(puntos / r.puntos);
        return (veces > 1 ? veces + ' × ' : '') + r.nombre;
      });
  }

  // --- Calculadora de la portada -----------------------------------------------------
  var caja = document.querySelector('[data-calculadora]');
  var datos = caja && leer(caja, 'data-calculadora');
  if (caja && datos) {
    var $ = function (s) { return caja.querySelector(s); };
    var categoria = $('[data-calc-categoria]'), estado = $('[data-calc-estado]'), valor = $('[data-calc-valor]');
    var recalcular = function () {
      var c = datos.categorias.filter(function (x) { return String(x.id) === categoria.value; })[0];
      var minimo = c.minimos[estado.value] || 0;
      var reutiliza = estado.value !== 'solo_reciclaje' && !c.porKilo;
      var v = parseInt(valor.value, 10);
      $('[data-calc-caja-valor]').hidden = !reutiliza;
      $('[data-calc-valor-texto]').textContent = pesos(v);
      var porValor = reutiliza ? Math.round(v * datos.parte / 100 / datos.valorPunto / 10) * 10 : 0;
      var puntos = Math.max(minimo, porValor);
      $('[data-calc-puntos]').textContent = miles(puntos) + (c.porKilo ? ' puntos por kilo' : ' puntos');
      $('[data-calc-pesos]').textContent = '= ' + pesos(puntos * datos.valorPunto) + ' en recompensas';
      $('[data-calc-porque]').textContent = c.porKilo ? 'Se pesan al llegar a la planta.'
        : !reutiliza ? 'Puntos de reciclaje: se recuperan sus materiales.'
        : porValor >= minimo ? 'Es el ' + datos.parte + ' % de ' + pesos(v) + '.'
        : 'Es el mínimo garantizado: el ' + datos.parte + ' % de ' + pesos(v) + ' daría menos.';
      var lista = alcanzaPara(datos.recompensas, puntos + datos.bono);
      $('[data-calc-alcanza]').textContent = lista.length
        ? (datos.bono ? 'Con los ' + datos.bono + ' de bienvenida te alcanza para: ' : 'Te alcanza para: ') + lista.join(' o ') + '.' : '';
    };
    caja.hidden = false;
    caja.addEventListener('input', recalcular);
    caja.addEventListener('change', recalcular);
    recalcular();
  }

  // --- Declarar: cuánto se ofrece según la categoría elegida --------------------------
  var ofrece = document.querySelector('[data-ofrece]');
  var tabla = ofrece && leer(ofrece, 'data-ofrece');
  if (ofrece && tabla) {
    var mostrar = function () {
      var elegida = document.querySelector('input[name="categoria_id"]:checked');
      var t = elegida && tabla.categorias.filter(function (x) { return String(x.id) === elegida.value; })[0];
      if (!t) { ofrece.textContent = 'Elige la categoría y te decimos cuánto suma.'; return; }
      ofrece.textContent = t.porKilo
        ? 'Con «Ganar puntos», ' + t.nombre.toLowerCase() + ': ' + miles(t.minimos.funciona) + ' puntos por kilo.'
        : 'Con «Ganar puntos» recibes el ' + tabla.parte + '\u00a0% de lo que vale, con al menos ' + miles(t.minimos.funciona) + ' puntos (' + pesos(t.minimos.funciona * tabla.valorPunto) + ') si funciona, '
          + miles(t.minimos.se_puede_reparar) + ' si se puede reparar y ' + miles(t.minimos.solo_reciclaje) + ' si solo se recicla.'
          + (tabla.bono ? ' Como es tu primer equipo, sumas ' + tabla.bono + ' de bienvenida.' : '');
    };
    document.addEventListener('change', function (e) { if (e.target.name === 'categoria_id') { mostrar(); } });
    mostrar();
  }
})();
