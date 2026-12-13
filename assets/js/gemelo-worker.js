// -- Corre el gemelo aparte para que la página no se trabe.
/*
 * RenuevaTI · Hilo aparte del gemelo digital: simula sin congelar la página.
 * Mensajes: {tipo: 'simular' | 'buscar' | 'pelicula', pedido, datos, op, …} → {tipo, pedido, …}
 */
'use strict';
importScripts('gemelo-motor.js' + self.location.search);

var cache = { clave: null, fut: null, ruta: null };
function preparar(datos, op) {
  var clave = JSON.stringify([datos, op]);
  if (cache.clave !== clave) {
    cache = { clave: clave, fut: Gemelo.futuros(datos, op), ruta: Gemelo.rutas(datos.planta, datos.puntos) };
  }
  return cache;
}

self.onmessage = function (evento) {
  var m = evento.data;
  try {
    var p = preparar(m.datos, m.op);
    var inicio = performance.now();
    if (m.tipo === 'simular') {
      var resultados = m.reglas.map(function (regla) { return Gemelo.simular(m.datos, p.fut, regla, p.ruta, { serie: true }); });
      self.postMessage({ tipo: 'simular', pedido: m.pedido, resultados: resultados, ms: Math.round(performance.now() - inicio) });
    } else if (m.tipo === 'buscar') {
      var r = Gemelo.buscar(m.datos, p.fut, p.ruta, m.paradas, m.riesgo, function (avance) {
        self.postMessage({ tipo: 'avance', pedido: m.pedido, avance: avance });
      });
      self.postMessage({ tipo: 'buscar', pedido: m.pedido, resultados: r.resultados, mejor: r.mejor, cumple: r.cumple, ms: Math.round(performance.now() - inicio) });
    } else if (m.tipo === 'pelicula') {
      self.postMessage({ tipo: 'pelicula', pedido: m.pedido, dias: Gemelo.simular(m.datos, p.fut, m.regla, p.ruta, { pelicula: m.futuro }) });
    }
  } catch (e) {
    self.postMessage({ tipo: 'error', pedido: m.pedido, mensaje: String(e && e.message || e) });
  }
};
