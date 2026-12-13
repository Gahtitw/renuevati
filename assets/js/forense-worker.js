// -- Corre el laboratorio aparte para que la página no se trabe.
/*
 * RenuevaTI · Hilo del laboratorio forense: guarda el disco y hace el trabajo pesado sin trabar la página.
 * Recibe { id, accion, ... } y responde { id, ... }. Mientras trabaja avisa con { id, avance }.
 */
'use strict';
importScripts('forense-motor.js' + self.location.search);   // con la versión, para no usar una copia vieja

var disco = null;

function estado() {
  return { archivos: disco.propio ? Forense.listar(disco).map(function (f) { return { nombre: f.nombre, tamano: f.tamano }; }) : [],
    legible: disco.propio ? Forense.esFat16(disco) : true, propio: disco.propio, tamano: disco.tamano };
}

self.onmessage = function (e) {
  var m = e.data;
  var avisar = function (a) { self.postMessage({ id: m.id, avance: a }, a.datos ? [a.datos.buffer] : []); };
  var responder = function (r) { self.postMessage(Object.assign({ id: m.id, ok: true }, r)); };
  var fallar = function (x) { self.postMessage({ id: m.id, ok: false, error: String(x && x.message || x) }); };
  try {
    switch (m.accion) {
      case 'crear':
        disco = Forense.nuevoDisco();
        m.archivos.forEach(function (f) { Forense.agregarArchivo(disco, f.nombre, new Uint8Array(f.datos)); });
        responder(estado());
        break;
      case 'abrir':
        disco = Forense.discoDeArchivo(m.archivo);
        responder(estado());
        break;
      case 'agregar':
        var puestos = [], fuera = 0;
        m.archivos.forEach(function (f) { var n = Forense.agregarArchivo(disco, f.nombre, new Uint8Array(f.datos)); if (n) { puestos.push(n); } else { fuera++; } });
        responder(Object.assign(estado(), { puestos: puestos, fuera: fuera }));
        break;
      case 'eliminar':
        (m.nombres || []).forEach(function (n) { Forense.eliminar(disco, n); });
        responder(estado());
        break;
      case 'formatear':
        Forense.formatearRapido(disco);
        responder(estado());
        break;
      case 'limpiar':
        Forense.limpiar(disco, avisar, m.pausa || 0).then(function () { responder(estado()); }, fallar);
        break;
      case 'purgar':
        Forense.purgar(disco, avisar, m.pausa || 0).then(function (como) { responder(Object.assign(estado(), { como: como })); }, fallar);
        break;
      case 'recuperar':
        Forense.recuperar(disco, avisar, m.pausa || 0).then(responder, fallar);
        break;
      case 'mapa':
        responder({ celdas: Forense.mapa(disco, m.celdas) });
        break;
      case 'hex':
        // Se muestra desde el primer byte que no es cero dentro del bloque, para que se vea qué hay.
        var leer = disco.leerSuelto || disco.leer;
        var bloque = leer(m.desde, m.dentro || m.largo), q = 0;
        while (q < bloque.length && bloque[q] === 0) { q++; }
        q = q >= bloque.length ? 0 : Math.min(q - q % 16, Math.max(0, bloque.length - m.largo));
        responder({ bytes: bloque.slice(q, q + m.largo), desde: m.desde + q });
        break;
      case 'muestrear':
        responder({ muestra: Forense.muestrear(disco, m.cuantos) });
        break;
      case 'huella':
        Forense.huella(disco).then(function (h) { responder({ huella: h }); }, fallar);
        break;
      case 'imagen':
        var copia = disco.bytes.slice();
        self.postMessage({ id: m.id, ok: true, bytes: copia }, [copia.buffer]);
        break;
      default:
        fallar('Acción desconocida');
    }
  } catch (x) {
    fallar(x);
  }
};
