// -- Ayudas de los formularios de la persona.
/*
 * RenuevaTI · JavaScript de la zona de usuario.
 * Como en el resto del sitio, todo es una ayuda: sin este archivo los
 * formularios funcionan igual, porque las reglas se revisan en el servidor.
 */
(function () {
  'use strict';

  // --- Declarar equipo: mostrar la pregunta de la cuenta cuando corresponde ---
  // Misma regla que el servidor (RF-18): celulares y tablets siempre; computadores solo si son Mac.
  var formulario = document.querySelector('[data-declarar]');
  if (formulario) {
    var bloque = formulario.querySelector('[data-bloque-cuenta]');
    var modelo = formulario.querySelector('[data-modelo]');
    var revisar = function () {
      var elegida = formulario.querySelector('input[name="categoria_id"]:checked');
      var categoria = elegida ? elegida.getAttribute('data-categoria') : '';
      var esMac = /\b(i?mac|macbook|apple)\b/i.test(modelo ? modelo.value : '');
      var mostrar = categoria === 'Celular o tablet' || (categoria === 'Computador' && esMac);
      if (bloque) { bloque.hidden = !mostrar; }
    };
    formulario.addEventListener('change', revisar);
    if (modelo) { modelo.addEventListener('input', revisar); }

    // A quién ayudar: aparece al elegir «Donar» y solo muestra los pedidos que necesitan ese tipo de equipo.
    var ayudar = formulario.querySelector('[data-ayudar]');
    var selector = formulario.querySelector('[data-elegir-pedido]');
    var ofrece = formulario.querySelector('[data-ofrece]');
    var filtrarPedidos = function () {
      var modalidad = formulario.querySelector('input[name="modalidad"]:checked');
      var categoria = formulario.querySelector('input[name="categoria_id"]:checked');
      var dona = modalidad && modalidad.value === 'donar';
      if (ayudar) { ayudar.hidden = !dona; }
      if (ofrece) { ofrece.hidden = !!dona; }
      if (!selector || !categoria) { return; }
      Array.prototype.forEach.call(selector.options, function (opcion) {
        var necesita = opcion.getAttribute('data-categorias');
        var calza = necesita === null || necesita.split(' ').indexOf(categoria.value) !== -1;
        opcion.hidden = !calza;
        opcion.disabled = !calza;
        if (!calza && opcion.selected) { selector.value = ''; }
      });
    };
    if (ayudar) { formulario.addEventListener('change', filtrarPedidos); filtrarPedidos(); }
  }

  // --- Donar puntos: cantidades rápidas y cuánto es en pesos ------------------
  var aportar = document.querySelector('[data-aportar]');
  if (aportar) {
    var campoPuntos = aportar.querySelector('[data-aportar-puntos]');
    var rapidos = aportar.querySelector('[data-aportar-rapidos]');
    var cuenta = aportar.querySelector('[data-aportar-cuenta]');
    var valorPunto = parseInt(aportar.getAttribute('data-valor'), 10) || 0;
    var textoCuenta = cuenta ? cuenta.textContent : '';
    var miles = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var contar = function () {
      var n = parseInt(campoPuntos.value, 10) || 0;
      cuenta.textContent = (n > 0 ? miles(n) + ' puntos son $' + miles(n * valorPunto) + ' para reparar sus equipos. ' : '') + textoCuenta;
    };
    if (rapidos) { rapidos.hidden = false; }
    aportar.querySelectorAll('[data-aportar-poner]').forEach(function (boton) {
      boton.addEventListener('click', function () { campoPuntos.value = boton.getAttribute('data-aportar-poner'); contar(); campoPuntos.focus(); });
    });
    campoPuntos.addEventListener('input', contar);
  }

  // --- Sticker: botones de códigos de prueba (solo aparecen en desarrollo) ---
  var campoCodigo = document.querySelector('[data-lector-campo]');
  document.querySelectorAll('[data-usar-codigo]').forEach(function (boton) {
    boton.addEventListener('click', function () {
      if (campoCodigo) { campoCodigo.value = boton.getAttribute('data-usar-codigo'); campoCodigo.focus(); }
    });
  });

  // --- Sticker: leer el código con la cámara --------------------------------
  // La cámara solo funciona en localhost o con HTTPS; si no se puede usar,
  // el lector queda oculto y la persona escribe el código.
  var lector = document.querySelector('[data-lector]');
  if (lector && campoCodigo && window.Html5Qrcode && navigator.mediaDevices && window.isSecureContext) {
    lector.hidden = false;
    var visor = lector.querySelector('[data-lector-visor]');
    var boton = lector.querySelector('[data-lector-boton]');
    var estado = lector.querySelector('[data-lector-estado]');
    var textoBoton = boton.querySelector('span');
    var camara = null;
    var activa = false;

    var detener = function () {
      if (!camara || !activa) { return Promise.resolve(); }
      activa = false;
      return camara.stop().catch(function () {}).then(function () {
        visor.removeAttribute('data-activo');
        visor.textContent = 'Apunta la cámara al código del sticker.';
        textoBoton.textContent = 'Abrir cámara';
      });
    };

    boton.addEventListener('click', function () {
      if (activa) { detener(); estado.textContent = ''; return; }
      visor.textContent = '';
      visor.setAttribute('data-activo', '1');
      estado.textContent = 'Pidiendo permiso para usar la cámara…';
      camara = camara || new window.Html5Qrcode('lector-visor');
      camara.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 220, height: 220 } },
        function (texto) {
          // El QR del sticker trae el código; si trajera una dirección, se busca el código adentro.
          var encontrado = String(texto).toUpperCase().match(/RTI-(ST|IN)-[A-HJ-NP-Z2-9]{8}/);
          if (!encontrado) { estado.textContent = 'Ese código no es un sticker de RenuevaTI.'; return; }
          campoCodigo.value = encontrado[0];
          detener().then(function () {
            estado.textContent = 'Código leído: ' + encontrado[0] + '. Revisa y presiona Confirmar.';
            campoCodigo.focus();
          });
        },
        function () { /* se llama en cada cuadro sin código: no es un error */ }
      ).then(function () {
        activa = true;
        textoBoton.textContent = 'Cerrar cámara';
        estado.textContent = 'Acerca el sticker hasta que el código quede dentro del recuadro.';
      }).catch(function () {
        visor.removeAttribute('data-activo');
        visor.textContent = 'No pudimos abrir la cámara.';
        estado.textContent = 'Revisa el permiso de la cámara en tu navegador o escribe el código más abajo.';
      });
    });
  }

  // --- Foto: mostrar una vista previa antes de enviar -------------------------
  document.querySelectorAll('[data-foto-campo]').forEach(function (campo) {
    var vista = campo.closest('form').querySelector('[data-foto-vista]');
    campo.addEventListener('change', function () {
      var archivo = campo.files && campo.files[0];
      if (!vista || !archivo || !/^image\//.test(archivo.type)) { return; }
      var imagen = document.createElement('img');
      imagen.alt = 'Vista previa de la foto elegida';
      imagen.src = URL.createObjectURL(archivo);
      imagen.addEventListener('load', function () { URL.revokeObjectURL(imagen.src); });
      vista.textContent = '';
      vista.appendChild(imagen);
    });
  });

  // --- Imprimir (certificado) -------------------------------------------------
  document.querySelectorAll('[data-imprimir]').forEach(function (boton) {
    boton.addEventListener('click', function () { window.print(); });
  });
})();
