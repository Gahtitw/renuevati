// -- El mapa de los puntos de acopio.
/*
 * RenuevaTI · Mapa de puntos de acopio (RF-10).
 * Usa Leaflet; el fondo (con o sin internet) lo pone mapa-base.js. Los puntos vienen
 * de la base de datos, escritos por PHP como JSON dentro de la página.
 */
(function () {
  'use strict';

  var caja = document.querySelector('[data-puntos]');
  var datosEl = document.getElementById('puntos-datos');
  if (!caja || !datosEl) { return; }

  var puntos = [];
  try { puntos = JSON.parse(datosEl.textContent); } catch (e) { return; }

  var lista = caja.querySelector('[data-puntos-lista]');
  var estado = caja.querySelector('[data-puntos-estado]');
  var buscar = caja.querySelector('[data-puntos-buscar]');
  var botonUbicacion = caja.querySelector('[data-puntos-ubicacion]');
  var mapaEl = caja.querySelector('[data-puntos-mapa]');

  // Quita tildes y mayúsculas para comparar: "Ñuñoa" y "nunoa" calzan igual.
  function simple(texto) {
    return String(texto).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  }

  // --- Mapa ----------------------------------------------------------------
  var mapa = null;
  var marcadores = {};
  if (window.L && window.RTIMapa && mapaEl) {
    mapaEl.textContent = '';
    mapa = L.map(mapaEl, { scrollWheelZoom: false });
    window.RTIMapa.poner(mapa);

    var icono = L.divIcon({ className: 'marcador', html: '<span></span>', iconSize: [30, 30], iconAnchor: [15, 30], popupAnchor: [0, -30] });

    puntos.forEach(function (p) {
      // El contenido del globo se arma con nodos de texto: nada de la base se interpreta como HTML.
      var contenido = document.createElement('div');
      var nombre = document.createElement('strong');
      nombre.textContent = p.nombre;
      var direccion = document.createElement('span');
      direccion.textContent = p.direccion + ', ' + p.comuna;
      var horario = document.createElement('span');
      horario.textContent = p.horario;
      contenido.appendChild(nombre);
      contenido.appendChild(direccion);
      contenido.appendChild(document.createElement('br'));
      contenido.appendChild(horario);

      marcadores[p.id] = L.marker([p.lat, p.lng], { icon: icono, title: p.nombre, alt: 'Punto de acopio ' + p.nombre })
        .addTo(mapa).bindPopup(contenido);
    });
    encuadrar(puntos);
    // El zoom con la rueda se activa solo después de hacer clic, para no "atrapar" el desplazamiento de la página.
    mapa.on('click', function () { mapa.scrollWheelZoom.enable(); });
  }

  function encuadrar(grupo) {
    if (!mapa || grupo.length === 0) { return; }
    if (grupo.length === 1) {
      mapa.setView([grupo[0].lat, grupo[0].lng], 15);
    } else {
      mapa.fitBounds(grupo.map(function (p) { return [p.lat, p.lng]; }), { padding: [40, 40] });
    }
  }

  // --- Clic en un punto de la lista: lo muestra en el mapa -----------------
  lista.addEventListener('click', function (evento) {
    var boton = evento.target.closest('[data-punto-ver]');
    if (!boton || !mapa) { return; }
    var marcador = marcadores[boton.getAttribute('data-punto-ver')];
    if (marcador) {
      mapa.setView(marcador.getLatLng(), 16);
      marcador.openPopup();
      mapaEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  });

  // --- Buscar por comuna ---------------------------------------------------
  function filtrar() {
    var texto = simple(buscar.value.trim());
    var visibles = [];
    puntos.forEach(function (p) {
      var calza = texto === '' || simple(p.comuna).indexOf(texto) !== -1 || simple(p.nombre).indexOf(texto) !== -1;
      var fila = lista.querySelector('[data-punto="' + p.id + '"]');
      if (fila) { fila.hidden = !calza; }
      if (marcadores[p.id] && mapa) {
        if (calza) { marcadores[p.id].addTo(mapa); } else { marcadores[p.id].remove(); }
      }
      if (calza) { visibles.push(p); }
    });
    if (visibles.length === 0) {
      estado.textContent = 'No hay puntos de acopio en "' + buscar.value.trim() + '". Prueba con otra comuna.';
    } else if (texto === '') {
      estado.textContent = puntos.length + ' puntos de acopio activos.';
    } else {
      estado.textContent = visibles.length === 1 ? '1 punto encontrado.' : visibles.length + ' puntos encontrados.';
    }
    encuadrar(visibles);
  }
  if (buscar) { buscar.addEventListener('input', filtrar); }

  // --- Usar mi ubicación ---------------------------------------------------
  // La ubicación solo se usa en el navegador para ordenar la lista: no se envía al servidor.
  function distanciaKm(lat1, lng1, lat2, lng2) {
    var rad = Math.PI / 180;
    var a = Math.pow(Math.sin((lat2 - lat1) * rad / 2), 2)
          + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.pow(Math.sin((lng2 - lng1) * rad / 2), 2);
    return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  }

  var marcadorYo = null;
  if (botonUbicacion) {
    if (!navigator.geolocation) {
      botonUbicacion.hidden = true;
    }
    botonUbicacion.addEventListener('click', function () {
      estado.textContent = 'Buscando tu ubicación…';
      navigator.geolocation.getCurrentPosition(function (pos) {
        var lat = pos.coords.latitude;
        var lng = pos.coords.longitude;
        if (buscar) { buscar.value = ''; filtrar(); }

        var ordenados = puntos.map(function (p) {
          return { punto: p, km: distanciaKm(lat, lng, p.lat, p.lng) };
        }).sort(function (a, b) { return a.km - b.km; });

        ordenados.forEach(function (o) {
          var fila = lista.querySelector('[data-punto="' + o.punto.id + '"]');
          if (!fila) { return; }
          var etiqueta = fila.querySelector('[data-punto-distancia]');
          etiqueta.textContent = 'A ' + (o.km < 1 ? Math.round(o.km * 1000) + ' m' : o.km.toFixed(1).replace('.', ',') + ' km') + ' de ti';
          etiqueta.hidden = false;
          lista.appendChild(fila);   // reordena: el más cercano queda primero
        });
        lista.scrollTop = 0;

        var cercano = ordenados[0];
        estado.textContent = 'El más cercano es ' + cercano.punto.nombre + ', en ' + cercano.punto.comuna + '.';
        if (mapa) {
          if (marcadorYo) { marcadorYo.remove(); }
          marcadorYo = L.marker([lat, lng], {
            icon: L.divIcon({ className: 'marcador marcador--yo', html: '<span></span>', iconSize: [18, 18], iconAnchor: [9, 9] }),
            title: 'Tu ubicación', alt: 'Tu ubicación', keyboard: false
          }).addTo(mapa);
          mapa.fitBounds([[lat, lng], [cercano.punto.lat, cercano.punto.lng]], { padding: [60, 60], maxZoom: 15 });
          marcadores[cercano.punto.id].openPopup();
        }
      }, function (error) {
        estado.textContent = error.code === 1
          ? 'No diste permiso para usar tu ubicación. Puedes buscar por comuna.'
          : 'No pudimos obtener tu ubicación. Puedes buscar por comuna.';
      }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 });
    });
  }
})();
