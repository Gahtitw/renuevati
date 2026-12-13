/*
 * RenuevaTI · Service worker de la app instalable.
 *
 * - Las páginas siempre se piden a la red: pueden tener datos personales y no
 *   se guardan en el dispositivo. Sin conexión se muestra sin-conexion.php.
 * - Los estilos, scripts e imágenes se sirven desde la caché y se actualizan
 *   en segundo plano, así el sitio carga más rápido en el celular.
 * Para forzar que todos los dispositivos renueven la caché, cambia VERSION.
 */
'use strict';

var VERSION = 'renuevati-v3';
var BASE = new URL('./', self.location).pathname;   // por ejemplo /renuevati/
var SIN_CONEXION = new URL('sin-conexion.php', self.location).href;
var PRECARGA = [
  'sin-conexion.php',
  'assets/vendor/red-hat/red-hat.css',
  'assets/vendor/red-hat/red-hat-display.woff2',
  'assets/vendor/red-hat/red-hat-text.woff2',
  'assets/css/renuevati.css',
  'assets/css/publico.css',
  'assets/img/logo-completo-sin-fondo.png',
  'assets/img/icono-192.png'
];

self.addEventListener('install', function (evento) {
  evento.waitUntil(
    caches.open(VERSION)
      .then(function (cache) { return cache.addAll(PRECARGA); })
      .then(function () { return self.skipWaiting(); })
  );
});

// Al activarse una versión nueva se borran las cachés anteriores.
self.addEventListener('activate', function (evento) {
  evento.waitUntil(
    caches.keys()
      .then(function (nombres) {
        return Promise.all(nombres.filter(function (n) { return n !== VERSION; }).map(function (n) { return caches.delete(n); }));
      })
      .then(function () { return self.clients.claim(); })
  );
});

// Guarda un archivo y borra sus versiones anteriores (los archivos llevan ?v=fecha en la dirección).
function guardar(cache, pedido, respuesta) {
  var ruta = new URL(pedido.url).pathname;
  return cache.keys()
    .then(function (claves) {
      return Promise.all(claves.filter(function (c) {
        var u = new URL(c.url);
        return u.pathname === ruta && u.search !== '' && c.url !== pedido.url;
      }).map(function (c) { return cache.delete(c); }));
    })
    .then(function () { return cache.put(pedido, respuesta); });
}

self.addEventListener('fetch', function (evento) {
  var pedido = evento.request;
  if (pedido.method !== 'GET') { return; }
  var url = new URL(pedido.url);
  if (url.origin !== self.location.origin || url.pathname.indexOf(BASE) !== 0) { return; }

  if (pedido.mode === 'navigate') {
    evento.respondWith(fetch(pedido).catch(function () { return caches.match(SIN_CONEXION); }));
    return;
  }

  if (/\/assets\/(css|js|img|vendor\/(bootstrap-icons|red-hat|leaflet|html5-qrcode))\//.test(url.pathname.slice(BASE.length - 1))) {
    evento.respondWith(caches.open(VERSION).then(function (cache) {
      return cache.match(pedido).then(function (guardada) {
        var desdeRed = fetch(pedido).then(function (respuesta) {
          if (respuesta.ok) {
            evento.waitUntil(guardar(cache, pedido, respuesta.clone()));
          }
          return respuesta;
        });
        if (guardada) {
          evento.waitUntil(desdeRed.catch(function () {}));
          return guardada;
        }
        return desdeRed;
      });
    }));
  }
});
