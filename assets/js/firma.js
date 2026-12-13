// -- Comprueba una firma digital dentro del navegador.
/*
 * RenuevaTI · Comprobar una firma digital en el navegador.
 * Verifica ECDSA P-256 con SHA-256 (Web Crypto) mientras se edita el texto firmado.
 */
(function () {
  'use strict';

  var caja = document.querySelector('[data-firma-prueba]');
  if (!caja || !window.crypto || !crypto.subtle) { return; }   // solo en localhost o https
  var campo = caja.querySelector('textarea');
  var estado = caja.querySelector('[data-firma-estado]');
  var original = campo.value;

  function bytes(base64) { return Uint8Array.from(atob(base64), function (c) { return c.charCodeAt(0); }); }
  /** OpenSSL entrega la firma en DER (dos enteros); Web Crypto la quiere como 64 bytes seguidos. */
  function deDer(d) {
    var p = d[1] & 0x80 ? 2 + (d[1] & 0x7f) : 2, salida = new Uint8Array(64);
    for (var i = 0; i < 2; i++) {
      var largo = d[p + 1], n = d.subarray(p + 2, p + 2 + largo);
      if (n.length > 32) { n = n.subarray(n.length - 32); }   // sin el cero inicial
      salida.set(n, i * 32 + 32 - n.length);
      p += 2 + largo;
    }
    return salida;
  }
  var firma = deDer(bytes(caja.getAttribute('data-firma')));
  var turno = 0;
  crypto.subtle.importKey('spki', bytes(caja.getAttribute('data-clave')), { name: 'ECDSA', namedCurve: 'P-256' }, false, ['verify']).then(function (clave) {
    function revisar() {
      var este = ++turno;
      var texto = new TextEncoder().encode(campo.value);
      Promise.all([crypto.subtle.verify({ name: 'ECDSA', hash: 'SHA-256' }, clave, firma, texto), crypto.subtle.digest('SHA-256', texto)]).then(function (r) {
        if (este !== turno) { return; }
        var huella = Array.prototype.map.call(new Uint8Array(r[1]), function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
        caja.classList.toggle('firma-prueba--mal', !r[0]);
        estado.textContent = (r[0] ? 'La firma calza: son los datos que RenuevaTI firmó.' : 'La firma NO calza: alguien cambió los datos.') + ' Huella SHA-256: ' + huella.slice(0, 16) + '…';
      });
    }
    campo.addEventListener('input', revisar);
    caja.querySelector('[data-firma-original]').addEventListener('click', function () { campo.value = original; revisar(); campo.focus(); });
    caja.hidden = false;
    revisar();
  }, function () { /* sin la clave no se muestra la prueba */ });
})();
