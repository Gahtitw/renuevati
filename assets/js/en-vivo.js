// -- Actualiza el panel del administrador en tiempo real.
/*
 * RenuevaTI · Panel en vivo del administrador (admin/panel.php).
 * Se conecta a admin/en-vivo.php con EventSource (Server-Sent Events): cada
 * movimiento nuevo aparece arriba de la lista y las cifras cambian solas, sin
 * recargar la página. Si la conexión se corta, EventSource se reconecta solo y
 * retoma desde el último evento recibido.
 */
(function () {
  'use strict';

  var caja = document.querySelector('[data-en-vivo]');
  if (!caja || !window.EventSource) { return; }
  var lista = caja.querySelector('[data-en-vivo-lista]');
  var estado = caja.querySelector('[data-en-vivo-estado]');
  var textoEstado = caja.querySelector('[data-en-vivo-texto]');
  var MAXIMO = 5;
  var esperaAviso = null;

  function marcar(clase, texto) {
    estado.className = 'en-vivo__estado en-vivo__estado--' + clase;
    textoEstado.textContent = texto;
  }
  function crear(etiqueta, clase, texto) {
    var el = document.createElement(etiqueta);
    if (clase) { el.className = clase; }
    if (texto !== undefined && texto !== null) { el.textContent = texto; }
    return el;
  }
  // Todo se arma con nodos de texto: nada de lo que llega se interpreta como HTML.
  function agregar(ev) {
    var fila = crear('li', 'en-vivo__evento en-vivo__evento--' + ev.tono + ' en-vivo__evento--nuevo');
    var icono = crear('span', 'en-vivo__icono');
    var i = crear('i', 'bi bi-' + ev.icono);
    i.setAttribute('aria-hidden', 'true');
    icono.appendChild(i);
    var cuerpo = crear('div');
    cuerpo.appendChild(crear('strong', null, ev.quien));
    cuerpo.appendChild(document.createTextNode(' ' + ev.texto));
    cuerpo.appendChild(crear('small', null, ev.detalle));
    fila.appendChild(icono);
    fila.appendChild(cuerpo);
    fila.appendChild(crear('time', null, ev.hora));
    lista.insertBefore(fila, lista.firstChild);
    while (lista.children.length > MAXIMO) { lista.removeChild(lista.lastChild); }
  }
  function actualizarCifras(cifras) {
    Object.keys(cifras).forEach(function (clave) {
      var dato = caja.querySelector('[data-cifra="' + clave + '"]');
      if (dato && dato.textContent !== cifras[clave]) {
        dato.textContent = cifras[clave];
        dato.classList.remove('en-vivo__cambio');
        void dato.offsetWidth;   // reinicia la animación aunque ya se estuviera mostrando
        dato.classList.add('en-vivo__cambio');
      }
    });
  }

  var fuente = new EventSource(caja.getAttribute('data-url'));
  fuente.addEventListener('open', function () {
    clearTimeout(esperaAviso);
    marcar('activo', 'En vivo');
  });
  fuente.addEventListener('error', function () {
    clearTimeout(esperaAviso);
    if (fuente.readyState === EventSource.CLOSED) {
      // El servidor respondió sin contenido: la sesión venció o ya no hay permiso.
      marcar('cerrado', 'Desconectado: recarga la página');
      return;
    }
    // El servidor cierra la conexión cada minuto y el navegador vuelve a conectarse al tiro:
    // solo se avisa si la reconexión tarda.
    esperaAviso = setTimeout(function () { marcar('espera', 'Reconectando…'); }, 5000);
  });
  fuente.addEventListener('actividad', function (e) {
    try { agregar(JSON.parse(e.data)); } catch (x) { /* un evento mal formado no detiene el panel */ }
  });
  fuente.addEventListener('cifras', function (e) {
    try { actualizarCifras(JSON.parse(e.data)); } catch (x) { /* idem */ }
  });
  window.addEventListener('pagehide', function () { fuente.close(); });
})();
