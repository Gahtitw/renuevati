// -- El mapa de la ruta del camión.
/*
 * RenuevaTI · Mapa de la ruta sugerida (logística del administrador).
 * Dibuja la planta, las paradas numeradas en el orden calculado y el recorrido
 * de ida y vuelta. Los datos los escribe PHP como JSON dentro de la página.
 */
(function () {
  'use strict';

  var mapaEl = document.querySelector('[data-ruta-mapa]');
  var datosEl = document.getElementById('ruta-datos');
  if (!mapaEl || !datosEl || !window.L || !window.RTIMapa) { return; }

  var datos;
  try { datos = JSON.parse(datosEl.textContent); } catch (e) { return; }

  mapaEl.textContent = '';
  var mapa = L.map(mapaEl, { scrollWheelZoom: false });
  window.RTIMapa.poner(mapa);

  // El contenido de los globos se arma con nodos de texto: nada de la base se interpreta como HTML.
  function globo(titulo, detalle) {
    var caja = document.createElement('div');
    var fuerte = document.createElement('strong');
    fuerte.textContent = titulo;
    caja.appendChild(fuerte);
    if (detalle) {
      caja.appendChild(document.createElement('br'));
      caja.appendChild(document.createTextNode(detalle));
    }
    return caja;
  }

  function icono(texto, clase, lado) {
    return L.divIcon({ className: 'marcador-ruta ' + clase, html: '<span>' + texto + '</span>',
      iconSize: [lado, lado], iconAnchor: [lado / 2, lado / 2], popupAnchor: [0, -lado / 2] });
  }

  var planta = [datos.planta.lat, datos.planta.lng];
  var recorrido = [planta];
  L.marker(planta, { icon: icono('P', 'marcador-ruta--planta', 32), title: datos.planta.nombre, alt: datos.planta.nombre })
    .addTo(mapa).bindPopup(globo(datos.planta.nombre, 'Salida y llegada del camión'));

  datos.paradas.forEach(function (p, i) {
    var numero = i + 1;
    var lugar = [p.lat, p.lng];
    recorrido.push(lugar);
    L.marker(lugar, {
      icon: icono(String(numero), p.anticipado ? 'marcador-ruta--anticipado' : '', 30),
      title: numero + '. ' + p.nombre,
      alt: 'Parada ' + numero + ': ' + p.nombre
    }).addTo(mapa).bindPopup(globo(numero + '. ' + p.nombre, p.comuna + ' · ' + p.nivel + ' %' + (p.anticipado ? ' · anticipado' : '')));
  });
  recorrido.push(planta);

  L.polyline(recorrido, { color: '#2f7252', weight: 4, opacity: 0.85 }).addTo(mapa);
  mapa.fitBounds(L.latLngBounds(recorrido), { padding: [30, 30] });
  // El zoom con la rueda se activa después de hacer clic, para no atrapar el desplazamiento de la página.
  mapa.on('click', function () { mapa.scrollWheelZoom.enable(); });
})();
