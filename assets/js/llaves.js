// -- El ingreso con huella en el navegador (apagado por ahora).
/*
 * RenuevaTI · Llaves de acceso (passkeys): ingreso con huella, rostro o PIN.
 *
 * Usa la API WebAuthn del navegador. La clave privada nunca sale del dispositivo; aquí
 * solo se pasa el desafío del servidor al dispositivo y su respuesta firmada de vuelta.
 *  - [data-llave-ingresar]: botón para entrar (en los ingresos).
 *  - [data-llave-agregar]: formulario para agregar una llave (con la sesión abierta).
 */
(function () {
  'use strict';

  var ingresar = document.querySelector('[data-llave-ingresar]');
  var agregar = document.querySelector('[data-llave-agregar]');
  if (!ingresar && !agregar) { return; }
  var soporta = window.isSecureContext && window.PublicKeyCredential && navigator.credentials;

  function aBytes(t) {
    var s = atob(t.replace(/-/g, '+').replace(/_/g, '/'));
    var b = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) { b[i] = s.charCodeAt(i); }
    return b.buffer;
  }
  function aTexto(buffer) {
    var b = new Uint8Array(buffer);
    var s = '';
    for (var i = 0; i < b.length; i++) { s += String.fromCharCode(b[i]); }
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function pedir(elemento, datos) {
    var cuerpo = new URLSearchParams();
    Object.keys(datos).forEach(function (k) { cuerpo.set(k, datos[k]); });
    cuerpo.set('_csrf', elemento.getAttribute('data-csrf'));
    return fetch(elemento.getAttribute('data-api'), { method: 'POST', body: cuerpo, credentials: 'same-origin' }).then(function (r) {
      return r.json().catch(function () { return { error: 'El sitio no respondió como se esperaba. Recarga la página.' }; }).then(function (j) {
        if (!r.ok) { throw { mensaje: j.error || 'No se pudo completar.' }; }
        return j;
      });
    });
  }
  function explicar(e) {
    if (e && e.mensaje) { return e.mensaje; }
    var nombre = e && e.name;
    if (nombre === 'NotAllowedError') { return 'Se canceló o se acabó el tiempo. Inténtalo de nuevo.'; }
    if (nombre === 'InvalidStateError') { return 'Este dispositivo ya tiene una llave de tu cuenta.'; }
    if (nombre === 'SecurityError') { return 'Las llaves de acceso no funcionan en esta dirección.'; }
    if (nombre === 'NotSupportedError' || nombre === 'ConstraintError') { return 'Este dispositivo no puede crear llaves de acceso: configura antes un PIN, una huella o el rostro.'; }
    return 'No se pudo usar la llave en este dispositivo.';
  }

  // --- Entrar -------------------------------------------------------------------
  if (ingresar) {
    if (!soporta) { return; }   // sin soporte, queda solo la contraseña
    var caja = ingresar.closest('[data-llave-caja]') || ingresar;
    // Si el equipo no tiene huella, rostro ni PIN, queda el celular o una llave USB, que necesitan internet.
    PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable().then(function (hay) {
      if (!hay) { caja.setAttribute('data-necesita-internet', ''); }
      caja.hidden = false;
    }, function () { caja.hidden = false; });
    var avisoIngreso = document.querySelector('[data-llave-aviso]');
    ingresar.addEventListener('click', function () {
      ingresar.disabled = true;
      avisoIngreso.textContent = 'Sigue las instrucciones de tu dispositivo…';
      pedir(ingresar, { accion: 'ingreso-opciones' }).then(function (o) {
        o.publicKey.challenge = aBytes(o.publicKey.challenge);
        return navigator.credentials.get({ publicKey: o.publicKey });
      }).then(function (c) {
        return pedir(ingresar, {
          accion: 'ingreso',
          respuesta: JSON.stringify({
            id: c.id,
            clientDataJSON: aTexto(c.response.clientDataJSON),
            authenticatorData: aTexto(c.response.authenticatorData),
            signature: aTexto(c.response.signature),
            userHandle: c.response.userHandle ? aTexto(c.response.userHandle) : ''
          })
        });
      }).then(function (r) {
        avisoIngreso.textContent = 'Listo, entrando…';
        location.href = r.ir;
      }).catch(function (e) {
        avisoIngreso.textContent = explicar(e);
        ingresar.disabled = false;
      });
    });
  }

  // --- Agregar una llave ---------------------------------------------------------
  if (agregar) {
    var aviso = agregar.querySelector('[data-llave-aviso]');
    var boton = agregar.querySelector('button');
    if (!soporta) {
      boton.disabled = true;
      aviso.textContent = window.isSecureContext ? 'Este navegador no admite llaves de acceso.' : 'Las llaves de acceso solo funcionan con https o en localhost.';
      return;
    }
    PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable().then(function (hay) {
      if (!hay) { aviso.textContent = 'Este equipo no tiene huella, rostro ni PIN configurado (en Windows: Configuración, Cuentas, Opciones de inicio de sesión). También puedes usar tu celular o una llave USB.'; }
    }, function () { /* da lo mismo: se intenta igual */ });
    agregar.addEventListener('submit', function (evento) {
      evento.preventDefault();
      boton.disabled = true;
      aviso.textContent = 'Sigue las instrucciones de tu dispositivo…';
      var nombre = agregar.querySelector('input[name="nombre"]').value;
      pedir(agregar, { accion: 'registro-opciones' }).then(function (o) {
        var p = o.publicKey;
        p.challenge = aBytes(p.challenge);
        p.user.id = aBytes(p.user.id);
        p.excludeCredentials = p.excludeCredentials.map(function (c) { return { type: c.type, id: aBytes(c.id) }; });
        return navigator.credentials.create({ publicKey: p });
      }).then(function (c) {
        return pedir(agregar, {
          accion: 'registro',
          nombre: nombre,
          respuesta: JSON.stringify({ id: c.id, clientDataJSON: aTexto(c.response.clientDataJSON), attestationObject: aTexto(c.response.attestationObject) })
        });
      }).then(function () {
        location.reload();
      }).catch(function (e) {
        aviso.textContent = explicar(e);
        boton.disabled = false;
      });
    });
  }
})();
