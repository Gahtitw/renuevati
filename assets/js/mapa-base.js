// -- El fondo de los mapas, con y sin internet.
/*
 * RenuevaTI · Fondo de los mapas, con y sin internet.
 *
 * Con internet se usa OpenStreetMap. Si sus imágenes no llegan, se dibuja un mapa
 * simplificado de Santiago con datos propios (comunas, río Mapocho y vías principales),
 * así los puntos y las rutas se entienden igual. Es referencial: no sirve para navegar.
 */
(function (raiz) {
  'use strict';

  var COMUNAS = [
    ['Santiago', -33.4489, -70.6577, 1], ['Providencia', -33.4314, -70.6093, 1], ['Las Condes', -33.4117, -70.5622, 1],
    ['Vitacura', -33.3870, -70.5700], ['Lo Barnechea', -33.3530, -70.5170], ['Ñuñoa', -33.4569, -70.5978, 1],
    ['La Reina', -33.4450, -70.5410], ['Macul', -33.4914, -70.5990], ['Peñalolén', -33.4860, -70.5360],
    ['La Florida', -33.5227, -70.5980, 1], ['Puente Alto', -33.6117, -70.5758, 1], ['San Joaquín', -33.4960, -70.6290],
    ['San Miguel', -33.4970, -70.6510], ['La Cisterna', -33.5290, -70.6640], ['El Bosque', -33.5620, -70.6750],
    ['La Granja', -33.5390, -70.6250], ['La Pintana', -33.5840, -70.6330], ['San Bernardo', -33.5920, -70.7000, 1],
    ['Lo Espejo', -33.5210, -70.6900], ['Cerrillos', -33.5000, -70.7160], ['Estación Central', -33.4640, -70.6980],
    ['Maipú', -33.5110, -70.7580, 1], ['Pudahuel', -33.4420, -70.7650, 1], ['Lo Prado', -33.4440, -70.7250],
    ['Cerro Navia', -33.4250, -70.7440], ['Quinta Normal', -33.4290, -70.6990], ['Renca', -33.4040, -70.7280],
    ['Quilicura', -33.3600, -70.7300, 1], ['Conchalí', -33.3830, -70.6750], ['Huechuraba', -33.3670, -70.6420],
    ['Recoleta', -33.4070, -70.6420], ['Independencia', -33.4150, -70.6650], ['Colina', -33.2010, -70.6750, 1],
    ['Lampa', -33.2850, -70.8780, 1], ['Padre Hurtado', -33.5670, -70.8170], ['Peñaflor', -33.6070, -70.8770],
    ['Buin', -33.7320, -70.7430, 1], ['Pirque', -33.6720, -70.5900], ['Calera de Tango', -33.6290, -70.7700]
  ];

  // Trazados aproximados, para orientarse.
  var MAPOCHO = [[-33.3500, -70.4900], [-33.3710, -70.5300], [-33.3890, -70.5600], [-33.4040, -70.5880], [-33.4160, -70.6050], [-33.4260, -70.6200],
    [-33.4350, -70.6370], [-33.4330, -70.6530], [-33.4260, -70.6680], [-33.4190, -70.6900], [-33.4150, -70.7150], [-33.4180, -70.7420], [-33.4350, -70.7850], [-33.4800, -70.8250], [-33.5350, -70.8650]];
  var VIAS = [
    { nombre: 'Américo Vespucio', ancho: 6, linea: [[-33.3690, -70.6870], [-33.3740, -70.6560], [-33.3800, -70.6220], [-33.3890, -70.6060], [-33.4030, -70.5800], [-33.4140, -70.5830],
      [-33.4330, -70.5750], [-33.4533, -70.5710], [-33.4700, -70.5730], [-33.4880, -70.5790], [-33.5050, -70.5900], [-33.5190, -70.5990], [-33.5330, -70.6200], [-33.5390, -70.6420],
      [-33.5370, -70.6640], [-33.5320, -70.6890], [-33.5210, -70.7080], [-33.5040, -70.7280], [-33.4820, -70.7430], [-33.4560, -70.7460], [-33.4320, -70.7530], [-33.4130, -70.7600],
      [-33.3920, -70.7560], [-33.3730, -70.7330], [-33.3660, -70.7080], [-33.3690, -70.6870]] },
    { nombre: 'Ruta 5', ancho: 5, linea: [[-33.2000, -70.7300], [-33.2900, -70.7150], [-33.3690, -70.6870], [-33.4040, -70.6740], [-33.4350, -70.6640], [-33.4600, -70.6610], [-33.4950, -70.6680],
      [-33.5320, -70.6860], [-33.5920, -70.7050], [-33.6500, -70.7180], [-33.7320, -70.7350]] },
    { nombre: 'Alameda y Apoquindo', ancho: 4, linea: [[-33.4480, -70.8300], [-33.4530, -70.7600], [-33.4560, -70.7150], [-33.4520, -70.6820], [-33.4450, -70.6600], [-33.4370, -70.6340], [-33.4260, -70.6130],
      [-33.4180, -70.6020], [-33.4140, -70.5830], [-33.4100, -70.5640], [-33.4020, -70.5380], [-33.3950, -70.5150]] },
    { nombre: 'Vicuña Mackenna', ancho: 4, linea: [[-33.4370, -70.6340], [-33.4650, -70.6240], [-33.4950, -70.6150], [-33.5190, -70.5990], [-33.5600, -70.5850], [-33.6100, -70.5760], [-33.6720, -70.5800]] },
    { nombre: 'Autopista del Sol', ancho: 4, linea: [[-33.4650, -70.6950], [-33.4900, -70.7300], [-33.5250, -70.7750], [-33.5670, -70.8250], [-33.6200, -70.8800]] }
  ];

  function simplificado(mapa) {
    var capa = L.layerGroup();
    var panel = mapa.getPane('fondo') || mapa.createPane('fondo');
    panel.style.zIndex = 210;   // sobre las imágenes del mapa y bajo los puntos y las rutas
    panel.style.pointerEvents = 'none';
    function linea(puntos, color, ancho, opacidad) {
      return L.polyline(puntos, { pane: 'fondo', color: color, weight: ancho, opacity: opacidad || 1, interactive: false, smoothFactor: 1 });
    }
    VIAS.forEach(function (v) { linea(v.linea, '#d4ddd7', v.ancho + 3).addTo(capa); });
    VIAS.forEach(function (v) { linea(v.linea, '#ffffff', v.ancho).addTo(capa); });
    linea(MAPOCHO, '#a9cfe0', 5).addTo(capa);
    COMUNAS.forEach(function (c) {
      L.marker([c[1], c[2]], {
        pane: 'fondo', interactive: false, keyboard: false,
        icon: L.divIcon({ className: 'mapa-comuna' + (c[3] ? ' mapa-comuna--grande' : ''), html: '', iconSize: [0, 0] })
      }).on('add', function () {
        var nombre = document.createElement('span');
        nombre.textContent = c[0];
        this.getElement().appendChild(nombre);
      }).addTo(capa);
    });
    return capa;
  }

  /** Pone el fondo en un mapa de Leaflet y cambia al simplificado si las imágenes no llegan. */
  function poner(mapa, opciones) {
    opciones = opciones || {};
    var imagenes = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: opciones.maxZoom || 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    });
    var propio = null;
    var llegaron = false;
    var fallas = 0;
    var caja = mapa.getContainer();

    // De lejos solo caben los nombres de las comunas grandes.
    function segunZoom() { caja.classList.toggle('mapa--lejos', mapa.getZoom() < 12); }
    mapa.on('zoomend', segunZoom);

    function usarPropio() {
      if (propio) { return; }
      mapa.removeLayer(imagenes);
      propio = simplificado(mapa).addTo(mapa);
      caja.classList.add('mapa--simplificado');
      document.documentElement.classList.add('sin-internet');   // hay red, pero no llega a internet
      segunZoom();
      mapa.attributionControl.addAttribution('Mapa simplificado (sin internet)');
    }
    function usarImagenes() {
      fallas = 0;
      imagenes.addTo(mapa);
    }
    imagenes.on('tileload', function () {
      llegaron = true;
      document.documentElement.classList.remove('sin-internet');
      if (propio) {
        mapa.removeLayer(propio);
        propio = null;
        caja.classList.remove('mapa--simplificado');
        mapa.attributionControl.removeAttribution('Mapa simplificado (sin internet)');
      }
    });
    imagenes.on('tileerror', function () {
      fallas++;
      if (!llegaron && fallas >= 2) { usarPropio(); }
    });
    raiz.addEventListener('online', usarImagenes);
    raiz.addEventListener('offline', function () { llegaron = false; usarPropio(); });
    if (navigator.onLine === false) { usarPropio(); } else { usarImagenes(); }
    return { simplificado: function () { return !!propio; } };
  }

  raiz.RTIMapa = { poner: poner };
})(window);
