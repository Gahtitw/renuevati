// -- El JavaScript común de todo el sitio.
/*
 * RenuevaTI · JavaScript común del sitio.
 * Todo es "mejora progresiva": si este archivo no carga, las páginas y los
 * formularios siguen funcionando, porque la validación real está en el servidor.
 */
(function () {
  'use strict';

  var raiz = document.documentElement;

  // --- Sin internet: se esconde lo que no funcionaría (dictado, ubicación, enlaces externos) ---
  window.addEventListener('offline', function () { raiz.classList.add('sin-internet'); });
  window.addEventListener('online', function () { raiz.classList.remove('sin-internet'); });

  // --- Menú del celular ---------------------------------------------------
  var botonMenu = document.querySelector('[data-menu-boton]');
  var menu = document.querySelector('[data-menu]');
  if (botonMenu && menu) {
    botonMenu.addEventListener('click', function () {
      var abierto = menu.classList.toggle('menu--abierto');
      botonMenu.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    });
    // Al elegir un enlace que lleva a una sección de la misma página, el menú se cierra.
    menu.addEventListener('click', function (evento) {
      if (evento.target.closest('a')) {
        menu.classList.remove('menu--abierto');
        botonMenu.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // --- Tamaño de letra (RNF-15): normal → grande → más grande → normal ----
  var botonLetra = document.querySelector('[data-letra-grande]');
  if (botonLetra) {
    var clases = ['', 'letra-grande', 'letra-mas-grande'];
    var nivel = raiz.classList.contains('letra-mas-grande') ? 2 : raiz.classList.contains('letra-grande') ? 1 : 0;
    var pintarLetra = function () { botonLetra.setAttribute('aria-pressed', nivel > 0 ? 'true' : 'false'); };
    pintarLetra();
    botonLetra.addEventListener('click', function () {
      nivel = (nivel + 1) % 3;
      raiz.classList.remove('letra-grande', 'letra-mas-grande');
      if (clases[nivel]) { raiz.classList.add(clases[nivel]); }
      try { localStorage.setItem('rti-letra', String(nivel)); } catch (e) { /* sin almacenamiento */ }
      pintarLetra();
    });
  }

  // --- Mostrar u ocultar la contraseña ------------------------------------
  document.querySelectorAll('[data-ver-clave]').forEach(function (boton) {
    var campo = document.getElementById(boton.getAttribute('data-ver-clave'));
    if (!campo) { return; }
    boton.addEventListener('click', function () {
      var visible = campo.type === 'password';
      campo.type = visible ? 'text' : 'password';
      boton.setAttribute('aria-pressed', visible ? 'true' : 'false');
      boton.querySelector('.bi').className = 'bi ' + (visible ? 'bi-eye-slash' : 'bi-eye');
      boton.querySelector('.solo-lectores').textContent = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
    });
  });

  // --- Medidor de contraseña ----------------------------------------------
  // Es solo una guía: la regla definitiva la aplica el servidor.
  document.querySelectorAll('[data-fuerza]').forEach(function (medidor) {
    var campo = document.getElementById(medidor.getAttribute('data-fuerza'));
    var texto = medidor.querySelector('[data-fuerza-texto]');
    var minimo = parseInt(medidor.getAttribute('data-minimo'), 10) || 10;
    if (!campo || !texto) { return; }
    var nombres = ['', 'Aceptable', 'Buena', 'Fuerte', 'Muy fuerte'];

    campo.addEventListener('input', function () {
      var clave = campo.value;
      var tipos = [/[a-zñ]/, /[A-ZÑ]/, /\d/, /[^A-Za-zñÑ\d]/].filter(function (r) { return r.test(clave); }).length;
      var puntaje = 0;
      if (clave.length >= minimo) { puntaje = 1; }
      if (clave.length >= minimo + 2 && tipos >= 2) { puntaje = 2; }
      if (clave.length >= minimo + 4 && tipos >= 3) { puntaje = 3; }
      if (clave.length >= minimo + 6 && tipos >= 3) { puntaje = 4; }
      medidor.setAttribute('data-nivel', String(puntaje));
      if (clave.length === 0) {
        texto.textContent = 'Usa al menos ' + minimo + ' caracteres. Una frase larga es mejor que una clave corta y rara.';
      } else if (puntaje === 0) {
        texto.textContent = 'Faltan ' + (minimo - clave.length) + ' caracteres para el mínimo.';
      } else {
        texto.textContent = 'Fortaleza: ' + nombres[puntaje] + '.';
      }
    });
  });

  // --- RUT: se ordena con puntos y guion al salir del campo ---------------
  document.querySelectorAll('[data-rut]').forEach(function (campo) {
    campo.addEventListener('blur', function () {
      var limpio = campo.value.replace(/[^0-9kK]/g, '').toUpperCase();
      if (limpio.length < 2) { return; }
      var numero = limpio.slice(0, -1).replace(/^0+/, '');
      var dv = limpio.slice(-1);
      campo.value = numero.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + '-' + dv;
    });
  });

  // --- Código de 6 dígitos: solo números ----------------------------------
  document.querySelectorAll('[data-solo-digitos]').forEach(function (campo) {
    campo.addEventListener('input', function () {
      campo.value = campo.value.replace(/\D/g, '').slice(0, 6);
    });
  });

  // --- Cuenta regresiva para reenviar el código ---------------------------
  document.querySelectorAll('[data-espera]').forEach(function (boton) {
    var quedan = parseInt(boton.getAttribute('data-espera'), 10) || 0;
    var original = boton.getAttribute('data-texto') || boton.textContent;
    if (quedan <= 0) { return; }
    boton.disabled = true;
    var pintar = function () { boton.textContent = original + ' (en ' + quedan + ' s)'; };
    pintar();
    var reloj = setInterval(function () {
      quedan -= 1;
      if (quedan <= 0) {
        clearInterval(reloj);
        boton.disabled = false;
        boton.textContent = original;
      } else {
        pintar();
      }
    }, 1000);
  });

  // --- Evitar el doble envío de formularios -------------------------------
  document.querySelectorAll('form[data-una-vez]').forEach(function (formulario) {
    formulario.addEventListener('submit', function () {
      var boton = formulario.querySelector('button[type="submit"]');
      if (boton) {
        // Se desactiva un instante después para que el envío alcance a salir.
        setTimeout(function () { boton.disabled = true; boton.setAttribute('aria-busy', 'true'); }, 0);
      }
    });
  });

  // --- Menú interno en celular: la sección actual queda a la vista --------
  var tiraActual = document.querySelector('.interno__tira a[aria-current="page"]');
  if (tiraActual) {
    tiraActual.parentNode.scrollLeft = Math.max(0, tiraActual.offsetLeft - 16);
  }

  // RecyclenBot ahora tiene su propio archivo: assets/js/asistente.js.
})();

/* ---------------------------------------------------------------------------
 * Guía de primeros pasos: si se ocultó, se guarda en una cookie para que el
 * servidor dibuje la página ya en ese estado, sin parpadeos.
 * ------------------------------------------------------------------------- */
(function () {
  'use strict';

  function guardarCookie(nombre, valor, ruta, borrar) {
    document.cookie = nombre + '=' + encodeURIComponent(valor) + '; path=' + (ruta || '/')
      + '; max-age=' + (borrar ? 0 : 31536000) + '; SameSite=Lax';
  }

  // Guía de primeros pasos: ocultarla o volver a mostrarla.
  document.querySelectorAll('[data-guia-ocultar]').forEach(function (boton) {
    boton.hidden = false;
    boton.addEventListener('click', function () {
      guardarCookie(boton.getAttribute('data-guia-ocultar'), '1', boton.getAttribute('data-ruta'), false);
      var guia = boton.closest('[data-guia]');
      if (guia) { guia.hidden = true; }
      var aviso = document.querySelector('[data-guia-oculta]');
      if (aviso) { aviso.hidden = false; }
    });
  });
  document.querySelectorAll('[data-guia-mostrar]').forEach(function (boton) {
    boton.hidden = false;
    boton.addEventListener('click', function () {
      guardarCookie(boton.getAttribute('data-guia-mostrar'), '', boton.getAttribute('data-ruta'), true);
      window.location.reload();
    });
  });
})();

/* Verificar la categoría (operario/clasificar.php): el botón dice qué va a pasar
   y aparece un aviso cuando se corrige lo declarado. Sin JavaScript funciona igual. */
(function () {
  'use strict';
  var formulario = document.querySelector('[data-verificar-categoria]');
  if (!formulario) { return; }
  var declarada = formulario.getAttribute('data-declarada');
  var nombreDeclarado = formulario.getAttribute('data-declarada-nombre');
  var boton = formulario.querySelector('[data-boton-verificar]');
  var aviso = formulario.querySelector('[data-correccion]');
  var texto = formulario.querySelector('[data-correccion-texto]');
  function actualizar() {
    var elegida = formulario.querySelector('input[name="categoria_id"]:checked');
    if (!elegida) { return; }
    var corrige = elegida.value !== declarada;
    var nombre = elegida.getAttribute('data-nombre');
    boton.textContent = corrige ? 'Corregir a ' + nombre : 'Sí, es ' + nombreDeclarado + ': confirmar';
    if (aviso) { aviso.hidden = !corrige; }
    if (texto && corrige) { texto.textContent = 'Vas a corregir la categoría: se declaró como ' + nombreDeclarado + ' y lo vas a dejar como ' + nombre + '.'; }
  }
  formulario.addEventListener('change', actualizar);
  actualizar();
})();

/* Botón «Copiar» (data-copiar="#id"): copia el texto del elemento indicado. Si el
   navegador no lo permite, deja el texto seleccionado para copiarlo a mano. */
(function () {
  'use strict';
  document.addEventListener('click', function (evento) {
    var boton = evento.target.closest ? evento.target.closest('[data-copiar]') : null;
    if (!boton) { return; }
    var origen = document.querySelector(boton.getAttribute('data-copiar'));
    if (!origen) { return; }
    var texto = origen.textContent.trim();
    var original = boton.getAttribute('data-texto') || boton.textContent;
    boton.setAttribute('data-texto', original);
    function avisar(mensaje) {
      boton.textContent = mensaje;
      setTimeout(function () { boton.textContent = original; }, 2000);
    }
    function seleccionar() {
      var rango = document.createRange();
      rango.selectNodeContents(origen);
      var seleccion = window.getSelection();
      seleccion.removeAllRanges();
      seleccion.addRange(rango);
      avisar('Selecciona y copia');
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(texto).then(function () { avisar('Copiado'); }, seleccionar);
    } else {
      seleccionar();
    }
  });
})();

/* App instalable: registra el service worker (sw.js, en la raíz del sitio) y
   muestra «Instalar la app» en el pie solo cuando el navegador lo permite. */
(function () {
  'use strict';
  var script = document.currentScript;
  var base = script && script.src ? script.src.replace(/assets\/js\/app\.js(\?.*)?$/, '') : null;
  if (base && 'serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(base + 'sw.js', { scope: new URL(base).pathname }).catch(function () {});
    });
  }

  var boton = document.querySelector('[data-instalar]');
  var pedido = null;
  window.addEventListener('beforeinstallprompt', function (evento) {
    evento.preventDefault();
    pedido = evento;
    if (boton) { boton.hidden = false; }
  });
  if (boton) {
    boton.addEventListener('click', function () {
      if (!pedido) { return; }
      pedido.prompt();
      pedido.userChoice.then(function () { pedido = null; boton.hidden = true; });
    });
  }
  window.addEventListener('appinstalled', function () { if (boton) { boton.hidden = true; } });
})();
