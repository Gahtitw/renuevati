// -- El mapa y el filtro de la página de comunidad.
/*
 * RenuevaTI · Página de ayuda a la comunidad: el mapa de las comunas que necesitan equipos y el filtro por comuna.
 * Sin este archivo la lista funciona igual. El fondo del mapa (con o sin internet) lo pone mapa-base.js.
 */
(function () {
  'use strict';

  var lista = document.querySelector('[data-comunidad-lista]');
  var filtro = document.querySelector('[data-comunidad-filtro]');
  var mapaEl = document.querySelector('[data-comunidad-mapa]');
  var datosEl = document.getElementById('comunidad-datos');
  if (!lista) { return; }

  var comunas = [];
  try { comunas = datosEl ? JSON.parse(datosEl.textContent) : []; } catch (error) { comunas = []; }
  var vacio = lista.querySelector('[data-comunidad-vacio]');
  var marcas = {};
  var mapa = null;

  function filtrar(comuna) {
    var visibles = 0;
    lista.querySelectorAll('[data-pedido-comuna]').forEach(function (tarjeta) {
      var calza = comuna === '' || tarjeta.getAttribute('data-pedido-comuna') === comuna;
      tarjeta.hidden = !calza;
      if (calza) { visibles += 1; }
    });
    if (vacio) { vacio.hidden = visibles > 0; }
    if (mapa && marcas[comuna]) {
      mapa.setView(marcas[comuna].getLatLng(), 13);
      marcas[comuna].openPopup();
    } else if (mapa && comuna === '') {
      mapa.closePopup();
      encuadrar();
    }
  }
  function encuadrar() {
    if (comunas.length === 1) {
      mapa.setView([comunas[0].lat, comunas[0].lng], 12);
    } else if (comunas.length) {
      mapa.fitBounds(comunas.map(function (c) { return [c.lat, c.lng]; }), { padding: [46, 46], maxZoom: 12 });
    }
  }

  if (window.L && window.RTIMapa && mapaEl && comunas.length) {
    mapaEl.textContent = '';
    mapa = L.map(mapaEl, { scrollWheelZoom: false });
    window.RTIMapa.poner(mapa);
    comunas.forEach(function (c) {
      var icono = L.divIcon({ className: 'marcador marcador--pedido', html: '<span></span>', iconSize: [34, 34], iconAnchor: [17, 34], popupAnchor: [0, -32] });
      // El globo se arma con nodos de texto: nada de la base se interpreta como HTML.
      var caja = document.createElement('div');
      var titulo = document.createElement('strong');
      titulo.textContent = c.comuna;
      caja.appendChild(titulo);
      c.pedidos.forEach(function (p) {
        var fila = document.createElement('p');
        var enlace = document.createElement('a');
        enlace.href = p.url;
        enlace.textContent = p.nombre;
        fila.appendChild(enlace);
        fila.appendChild(document.createTextNode(p.faltan === 1 ? ': falta 1 equipo' : ': faltan ' + p.faltan + ' equipos'));
        caja.appendChild(fila);
      });
      marcas[c.comuna] = L.marker([c.lat, c.lng], { icon: icono, title: c.comuna, alt: 'Pedidos en ' + c.comuna }).addTo(mapa).bindPopup(caja);
    });
    encuadrar();
    // El zoom con la rueda se activa solo después de hacer clic, para no atrapar el desplazamiento de la página.
    mapa.on('click', function () { mapa.scrollWheelZoom.enable(); });
  }

  if (filtro) {
    filtro.addEventListener('change', function () { filtrar(filtro.value); });
    filtrar(filtro.value);   // el navegador puede recordar la opción al volver atrás
  }
})();
