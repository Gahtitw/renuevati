// -- El bot en el navegador: envía la pregunta, dibuja la respuesta y la lee en voz alta.
/*
 * RenuevaTI · RecyclenBot con IA propia.
 * Envía cada pregunta a api/asistente.php y dibuja la respuesta: texto (con
 * **negritas**), tarjeta (un certificado), lista (puntos, recompensas, equipos),
 * botones, sugerencias y el detalle de cómo entendió la pregunta.
 * Todo se arma con nodos de texto: nada de lo que llega se interpreta como HTML.
 * La conversación se guarda en esta pestaña para seguirla al cambiar de página.
 *
 * Voz: con el micrófono se dicta la pregunta (reconocimiento de voz del navegador) y las
 * respuestas se escuchan con la voz natural de RecyclenBot (api/voz.php, sin internet) o con
 * las voces del navegador (síntesis de voz).
 * Si la pregunta se dictó, la respuesta se lee sola. Si el navegador no tiene
 * estas funciones, los botones simplemente no aparecen.
 */
(function () {
  'use strict';

  var bot = document.querySelector('[data-bot]');
  if (!bot || !window.fetch || !window.URLSearchParams) { return; }
  var url = bot.getAttribute('data-bot-url');
  var abrir = bot.querySelector('[data-bot-abrir]');
  var cerrar = bot.querySelector('[data-bot-cerrar]');
  var panel = bot.querySelector('[data-bot-panel]');
  var charla = bot.querySelector('[data-bot-charla]');
  var cajaSugerencias = bot.querySelector('[data-bot-sugerencias]');
  var form = bot.querySelector('[data-bot-form]');
  var entrada = bot.querySelector('[data-bot-mensaje]');
  var token = form.querySelector('input[name="_csrf"]');
  var microfono = bot.querySelector('[data-bot-microfono]');
  var microfonoTexto = bot.querySelector('[data-bot-microfono-texto]');
  var estado = bot.querySelector('[data-bot-estado]');
  var reducido = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var CLAVE = 'rti_bot_v1';
  var historial = [];
  var ocupado = false;

  // -- Esta es la sección de la voz: lee la respuesta con la voz natural del bot o con la del navegador.
  // --- Voz: escuchar las respuestas -------------------------------------------------
  // Dos caminos. La voz natural de RecyclenBot (Piper, una red neuronal que corre en el servidor, sin
  // internet: api/voz.php) es la primera opción si el servidor la tiene. Si no, o si falla, se usan las
  // voces del navegador (Web Speech API): las de Windows, o con internet las voces naturales de Edge.
  var sintesis = window.speechSynthesis && window.SpeechSynthesisUtterance ? window.speechSynthesis : null;
  var urlVozNatural = bot.getAttribute('data-bot-voz-natural');
  var VOZ_PROPIA = 'renuevati';
  var botonLeyendo = null;
  var audioActual = null;
  var pedidoVoz = null;
  var PREFERENCIA_VOZ = 'rti_bot_voz';
  var ORDEN_VOCES = ['es-cl', 'es-419', 'es-us', 'es-mx', 'es-ar', 'es-co', 'es-es', 'es'];
  function preferenciaVoz() {
    try { return JSON.parse(localStorage.getItem(PREFERENCIA_VOZ) || '{}') || {}; } catch (e) { return {}; }
  }
  function lenguaVoz(voz) { return voz.lang.replace('_', '-').toLowerCase(); }
  function esNatural(voz) { return /natural|neural/i.test(voz.name); }
  function rangoVoz(voz) {
    for (var i = 0; i < ORDEN_VOCES.length; i++) { if (lenguaVoz(voz).indexOf(ORDEN_VOCES[i]) === 0) { return i; } }
    return ORDEN_VOCES.length;
  }
  function sinInternet() { return document.documentElement.classList.contains('sin-internet'); }
  // Voces en español del navegador: primero las naturales y las de Chile y Latinoamérica. Sin internet,
  // solo las instaladas en el equipo. De las de internet (Edge trae decenas) quedan las de Chile, México,
  // Argentina y España.
  var REGIONES_INTERNET = ['es-cl', 'es-mx', 'es-ar', 'es-es'];
  function vocesEspanol(soloInstaladas) {
    if (!sintesis) { return []; }
    return sintesis.getVoices().filter(function (v) {
      if (lenguaVoz(v).indexOf('es') !== 0) { return false; }
      if (v.localService) { return true; }
      return !(soloInstaladas || sinInternet()) && REGIONES_INTERNET.indexOf(lenguaVoz(v)) >= 0;
    })
      .sort(function (a, b) { return (esNatural(b) - esNatural(a)) || rangoVoz(a) - rangoVoz(b) || a.name.localeCompare(b.name); });
  }
  // ¿Se lee con la voz natural de RecyclenBot? Sí, salvo que la persona haya elegido otra voz.
  function usarVozPropia() {
    var elegida = preferenciaVoz().voz;
    return !!urlVozNatural && (!elegida || elegida === VOZ_PROPIA);
  }
  // La voz del navegador elegida por la persona o, si no eligió, la mejor en español.
  function vozEspanol(soloInstaladas) {
    var voces = vocesEspanol(soloInstaladas);
    var elegida = preferenciaVoz().voz;
    for (var i = 0; i < voces.length; i++) { if (voces[i].name === elegida) { return voces[i]; } }
    return voces[0] || null;
  }
  // Lo que se lee: las frases, la tarjeta y hasta tres elementos de la lista; nunca el análisis.
  function textoParaLeer(datos) {
    var partes = (datos.texto || [datos.error || '']).slice();
    if (datos.tarjeta) {
      partes.push(datos.tarjeta.titulo + '.');
      (datos.tarjeta.filas || []).forEach(function (f) { if (f[0] !== 'Código') { partes.push(f[0] + ': ' + f[1] + '.'); } });
    }
    (datos.lista || []).slice(0, 3).forEach(function (it) { partes.push(it.titulo + (it.detalle ? ', ' + it.detalle : '') + '.'); });
    return partes.join(' ').replace(/\*\*/g, '');
  }
  function marcarLectura(boton, activo, cargando) {
    if (!boton) { return; }
    boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
    boton.setAttribute('aria-busy', cargando ? 'true' : 'false');
    boton.querySelector('.bi').className = 'bi ' + (cargando ? 'bi-hourglass-split' : activo ? 'bi-stop-fill' : 'bi-volume-up-fill');
    boton.querySelector('.solo-lectores').textContent = activo ? 'Detener la lectura' : 'Escuchar la respuesta';
  }
  function detenerLectura() {
    if (sintesis) { sintesis.cancel(); }
    if (pedidoVoz) { pedidoVoz.abort(); pedidoVoz = null; }
    if (audioActual) { audioActual.pause(); audioActual = null; }
    marcarLectura(botonLeyendo, false);
    botonLeyendo = null;
  }
  function terminarLectura(boton) {
    if (botonLeyendo === boton) { marcarLectura(boton, false); botonLeyendo = null; }
    audioActual = null;
  }
  // Con la voz natural: el servidor arma el audio (o lo saca de su caché) y aquí se reproduce.
  function leerConVozPropia(datos, boton) {
    var cuerpo = new URLSearchParams();
    cuerpo.set('_csrf', token.value);
    cuerpo.set('texto', textoParaLeer(datos));
    cuerpo.set('velocidad', String(parseFloat(preferenciaVoz().velocidad) || 1));
    var control = window.AbortController ? new AbortController() : null;
    pedidoVoz = control;
    botonLeyendo = boton || null;
    marcarLectura(boton, true, true);
    // Si algo falla, se lee igual con una voz del navegador.
    var respaldo = function () {
      if (control && control.signal.aborted) { return; }
      terminarLectura(boton);
      if (sintesis) { leerConNavegador(datos, boton); }
    };
    fetch(urlVozNatural, { method: 'POST', body: cuerpo, credentials: 'same-origin', signal: control ? control.signal : undefined, headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
      .then(function (r) {
        if (pedidoVoz !== control) { return; }   // la persona ya la detuvo o pidió otra
        pedidoVoz = null;
        var audio = new Audio(r.audio);
        audioActual = audio;
        audio.onended = function () { terminarLectura(boton); };
        audio.onerror = respaldo;
        marcarLectura(boton, true, false);
        var reproduccion = audio.play();
        if (reproduccion && reproduccion.catch) { reproduccion.catch(function (e) { if (e && e.name !== 'AbortError') { respaldo(); } }); }
      })
      .catch(respaldo);
  }
  function leerConNavegador(datos, boton, soloInstaladas) {
    var frase = new window.SpeechSynthesisUtterance(textoParaLeer(datos));
    var voz = vozEspanol(soloInstaladas);
    frase.lang = voz ? voz.lang : 'es-CL';
    if (voz) { frase.voice = voz; }
    frase.rate = parseFloat(preferenciaVoz().velocidad) || 1;
    frase.onend = frase.onerror = function (e) {
      if (botonLeyendo === boton) { marcarLectura(boton, false); botonLeyendo = null; }
      // La voz era de internet y no respondió: se repite con una instalada en el equipo.
      if (e.type === 'error' && (e.error === 'network' || e.error === 'synthesis-failed') && voz && !voz.localService && !soloInstaladas) { leerConNavegador(datos, boton, true); }
    };
    botonLeyendo = boton || null;
    marcarLectura(boton, true);
    sintesis.speak(frase);
  }
  function leerEnVoz(datos, boton) {
    if (!sintesis && !urlVozNatural) { return; }
    var eraEste = boton && boton === botonLeyendo;
    detenerLectura();
    if (eraEste) { return; }   // un segundo clic en el mismo botón solo detiene la lectura
    if (usarVozPropia()) { leerConVozPropia(datos, boton); } else if (sintesis) { leerConNavegador(datos, boton); }
  }
  function botonEscuchar(datos) {
    var boton = crear('button', 'bot__escuchar');
    boton.type = 'button';
    boton.setAttribute('aria-pressed', 'false');
    var icono = crear('i', 'bi bi-volume-up-fill');
    icono.setAttribute('aria-hidden', 'true');
    boton.appendChild(icono);
    boton.appendChild(crear('span', 'solo-lectores', 'Escuchar la respuesta'));
    boton.addEventListener('click', function () { leerEnVoz(datos, boton); });
    return boton;
  }

  // --- Voz: elegir la voz y la velocidad (se recuerdan en este navegador) ---------
  var botonVoz = bot.querySelector('[data-bot-voz-abrir]');
  var cajaVoz = bot.querySelector('[data-bot-voz]');
  var listaVoces = bot.querySelector('[data-bot-voz-lista]');
  var velocidadVoz = bot.querySelector('[data-bot-voz-velocidad]');
  function guardarVoz() {
    try { localStorage.setItem(PREFERENCIA_VOZ, JSON.stringify({ voz: listaVoces.value, velocidad: velocidadVoz.value })); } catch (e) { /* sin almacenamiento: vale solo por ahora */ }
  }
  function llenarVoces() {
    var voces = vocesEspanol();
    var elegida = preferenciaVoz();
    listaVoces.textContent = '';
    if (urlVozNatural) { listaVoces.appendChild(new Option('RecyclenBot · natural, sin internet', VOZ_PROPIA)); }
    listaVoces.appendChild(new Option(urlVozNatural ? 'La mejor del navegador' : 'Automática (la mejor en español)', urlVozNatural ? 'navegador' : ''));
    voces.forEach(function (v) {
      listaVoces.appendChild(new Option(v.name.replace(/^Microsoft\s+|\s*-\s*Spanish.*$/g, '') + ' · ' + v.lang + (v.localService ? '' : ' · con internet'), v.name));
    });
    var valores = Array.prototype.map.call(listaVoces.options, function (o) { return o.value; });
    listaVoces.value = valores.indexOf(elegida.voz) >= 0 ? elegida.voz : valores[0];
    velocidadVoz.value = ['0.85', '1', '1.2'].indexOf(String(elegida.velocidad)) >= 0 ? String(elegida.velocidad) : '1';
    botonVoz.hidden = voces.length === 0 && !urlVozNatural;
  }
  if ((sintesis || urlVozNatural) && botonVoz) {
    llenarVoces();
    // Las voces cargan después de la página en algunos navegadores (Chrome, Edge).
    if (sintesis) {
      if (sintesis.addEventListener) { sintesis.addEventListener('voiceschanged', llenarVoces); } else { sintesis.onvoiceschanged = llenarVoces; }
    }
    botonVoz.addEventListener('click', function () {
      if (cajaVoz.hidden) { llenarVoces(); }   // por si se cortó internet desde que cargó la página
      cajaVoz.hidden = !cajaVoz.hidden;
      botonVoz.setAttribute('aria-expanded', cajaVoz.hidden ? 'false' : 'true');
      if (!cajaVoz.hidden) { listaVoces.focus(); }
    });
    listaVoces.addEventListener('change', guardarVoz);
    velocidadVoz.addEventListener('change', guardarVoz);
    bot.querySelector('[data-bot-voz-probar]').addEventListener('click', function () {
      leerEnVoz({ texto: ['Hola, soy RecyclenBot. Así sueno con esta voz.'] }, null);
    });
  }

  // --- Voz: dictar la pregunta (reconocimiento de voz del navegador) -------------
  var Reconocimiento = window.SpeechRecognition || window.webkitSpeechRecognition;
  var reconocedor = null;
  var escuchando = false;
  var ERRORES_VOZ = {
    'not-allowed': 'Para dictar necesito permiso para usar el micrófono. Actívalo en el candado de la barra de direcciones.',
    'service-not-allowed': 'Tu navegador no permite el dictado en esta página. Puedes escribir tu pregunta.',
    'audio-capture': 'No encontré un micrófono en este equipo. Puedes escribir tu pregunta.',
    'network': 'El dictado necesita conexión a internet. Puedes escribir tu pregunta.',
    'language-not-supported': 'Tu navegador no reconoce voz en español. Puedes escribir tu pregunta.'
  };
  function avisar(texto) {
    estado.textContent = texto || '';
    estado.hidden = !texto;
  }
  function marcarMicrofono(activo) {
    escuchando = activo;
    microfono.classList.toggle('bot__microfono--activo', activo);
    microfono.setAttribute('aria-pressed', activo ? 'true' : 'false');
    microfonoTexto.textContent = activo ? 'Terminar el dictado' : 'Dictar la pregunta';
    entrada.placeholder = activo ? 'Te escucho…' : 'Escribe tu pregunta…';
  }
  function dictar() {
    if (escuchando && reconocedor) { reconocedor.stop(); return; }
    if (ocupado) { return; }
    detenerLectura();
    var final = '';
    var error = null;
    reconocedor = new Reconocimiento();
    reconocedor.lang = 'es-CL';
    reconocedor.interimResults = true;
    reconocedor.maxAlternatives = 1;
    reconocedor.onstart = function () {
      marcarMicrofono(true);
      avisar('Te escucho… Al terminar de hablar se envía sola. Tu navegador pasa la voz a texto (en Chrome, con servidores de Google).');
    };
    // Mientras hablas, lo que se va entendiendo aparece en el campo de texto.
    reconocedor.onresult = function (e) {
      var parcial = '';
      for (var i = e.resultIndex; i < e.results.length; i++) {
        if (e.results[i].isFinal) { final += e.results[i][0].transcript; } else { parcial += e.results[i][0].transcript; }
      }
      entrada.value = (final + ' ' + parcial).replace(/\s+/g, ' ').trim();
    };
    reconocedor.onerror = function (e) {
      error = e.error;
      if (error === 'network') { document.documentElement.classList.add('sin-internet'); }   // desde aquí se esconde el micrófono
    };
    reconocedor.onend = function () {
      marcarMicrofono(false);
      var texto = (final || entrada.value).trim();
      if (error && error !== 'no-speech' && error !== 'aborted') {
        avisar(ERRORES_VOZ[error] || 'No pude usar el micrófono. Puedes escribir tu pregunta.');
        return;
      }
      if (!texto) {
        avisar(error === 'aborted' ? '' : 'No te escuché. Toca el micrófono e inténtalo de nuevo.');
        return;
      }
      avisar('');
      entrada.value = '';
      enviar(texto, null, null, true);
    };
    try {
      reconocedor.start();
    } catch (e) {
      marcarMicrofono(false);
      avisar('No pude usar el micrófono. Puedes escribir tu pregunta.');
    }
  }
  if (Reconocimiento && window.isSecureContext && microfono) {
    microfono.hidden = false;
    microfono.addEventListener('click', dictar);
  }

  // --- Memoria de la conversación (solo en esta pestaña) --------------------
  function guardar(abierto) {
    try { sessionStorage.setItem(CLAVE, JSON.stringify({ abierto: abierto, historial: historial.slice(-24) })); } catch (e) { /* sin almacenamiento, el bot funciona igual */ }
  }
  function leer() {
    try { return JSON.parse(sessionStorage.getItem(CLAVE) || 'null'); } catch (e) { return null; }
  }

  // --- Piezas de una respuesta -------------------------------------------------
  function crear(etiqueta, clase, texto) {
    var el = document.createElement(etiqueta);
    if (clase) { el.className = clase; }
    if (texto !== undefined && texto !== null) { el.textContent = texto; }
    return el;
  }
  // "**texto**" se muestra en negrita; todo lo demás es texto plano.
  function parrafo(texto) {
    var p = crear('p');
    String(texto).split(/\*\*(.+?)\*\*/).forEach(function (parte, i) {
      p.appendChild(i % 2 ? crear('strong', null, parte) : document.createTextNode(parte));
    });
    return p;
  }
  function tarjeta(t) {
    var caja = crear('div', 'bot__tarjeta bot__tarjeta--' + t.estado);
    var titulo = crear('p', 'bot__tarjeta-titulo');
    var icono = crear('i', 'bi ' + (t.estado === 'ok' ? 'bi-patch-check-fill' : t.estado === 'alerta' ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill'));
    icono.setAttribute('aria-hidden', 'true');
    titulo.appendChild(icono);
    titulo.appendChild(document.createTextNode(' ' + t.titulo));
    caja.appendChild(titulo);
    var datos = crear('dl');
    (t.filas || []).forEach(function (f) {
      var fila = crear('div');
      fila.appendChild(crear('dt', null, f[0]));
      fila.appendChild(crear('dd', null, f[1]));
      datos.appendChild(fila);
    });
    caja.appendChild(datos);
    return caja;
  }
  function lista(items) {
    var ul = crear('ul', 'bot__lista');
    items.forEach(function (it) {
      var li = crear('li');
      li.appendChild(crear('strong', null, it.titulo));
      if (it.detalle) { li.appendChild(crear('span', null, it.detalle)); }
      if (it.extra) { li.appendChild(crear('small', null, it.extra)); }
      ul.appendChild(li);
    });
    return ul;
  }
  function acciones(items) {
    var caja = crear('div', 'bot__acciones');
    items.forEach(function (a) {
      if (a.tipo === 'ubicacion') {
        var boton = crear('button', 'bot__accion', a.texto);
        boton.type = 'button';
        boton.setAttribute('data-necesita-internet', '');
        boton.addEventListener('click', usarUbicacion);
        caja.appendChild(boton);
      } else if (a.url) {
        var enlace = crear('a', 'bot__accion', a.texto);
        enlace.href = a.url;
        caja.appendChild(enlace);
      }
    });
    return caja;
  }
  function analisis(a) {
    var detalle = crear('details', 'bot__analisis');
    detalle.appendChild(crear('summary', null, '¿Cómo lo entendí?'));
    var pasos = crear('dl');
    (a.pasos || []).forEach(function (paso) {
      var fila = crear('div');
      fila.appendChild(crear('dt', null, paso[0]));
      fila.appendChild(crear('dd', null, paso[1]));
      pasos.appendChild(fila);
    });
    detalle.appendChild(pasos);
    detalle.appendChild(crear('p', 'bot__motor', a.motor + ' · ' + String(a.milisegundos).replace('.', ',') + ' ms'));
    return detalle;
  }

  // --- Mensajes -------------------------------------------------------------------
  function bajar() { charla.scrollTop = charla.scrollHeight; }
  function mensajePersona(texto) {
    var m = crear('div', 'bot__mensaje bot__mensaje--persona');
    m.appendChild(crear('p', 'bot__globo bot__globo--pregunta', texto));
    charla.appendChild(m);
    bajar();
  }
  function nodosDeTexto(el) {
    var nodos = [];
    var recorrido = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null);
    while (recorrido.nextNode()) { nodos.push(recorrido.currentNode); }
    return nodos;
  }
  // Escribe el texto de a poco, como si lo fuera tecleando. Avanza según el tiempo
  // transcurrido: dura lo mismo aunque la pestaña esté en segundo plano.
  function teclear(nodos, listo) {
    var textos = nodos.map(function (n) { var t = n.nodeValue; n.nodeValue = ''; return t; });
    var total = textos.reduce(function (s, t) { return s + t.length; }, 0);
    var duracion = Math.min(1400, 300 + total * 6);
    var inicio = Date.now();
    var escritos = 0;
    (function avanzar() {
      var meta = Math.min(total, Math.ceil((Date.now() - inicio) / duracion * total));
      var cuenta = 0;
      for (var i = 0; i < nodos.length; i++) {
        var largo = textos[i].length;
        var mostrar = Math.max(0, Math.min(largo, meta - cuenta));
        if (nodos[i].nodeValue.length !== mostrar) { nodos[i].nodeValue = textos[i].substr(0, mostrar); }
        cuenta += largo;
      }
      escritos = meta;
      bajar();
      // Temporizador y no requestAnimationFrame: este último se detiene en segundo plano.
      if (escritos < total) { setTimeout(avanzar, 16); } else { listo(); }
    })();
  }
  // leer = true cuando la pregunta se dictó: la respuesta se lee en voz alta sola.
  function mensajeBot(datos, animar, leer) {
    var m = crear('div', 'bot__mensaje');
    var globo = crear('div', 'bot__globo' + (datos.error ? ' bot__globo--error' : ''));
    (datos.texto || [datos.error || '']).forEach(function (t) { globo.appendChild(parrafo(t)); });
    m.appendChild(globo);
    charla.appendChild(m);
    var extras = crear('div', 'bot__extras');
    if (datos.tarjeta) { extras.appendChild(tarjeta(datos.tarjeta)); }
    if (datos.lista && datos.lista.length) { extras.appendChild(lista(datos.lista)); }
    if (datos.acciones && datos.acciones.length) { extras.appendChild(acciones(datos.acciones)); }
    var escuchar = (sintesis || urlVozNatural) && !datos.error ? botonEscuchar(datos) : null;
    var terminar = function () {
      if (extras.childNodes.length) {
        if (animar && !reducido) { extras.classList.add('bot__aparece'); }
        globo.appendChild(extras);
      }
      if (escuchar) { globo.appendChild(escuchar); }
      if (datos.analisis) { m.appendChild(analisis(datos.analisis)); }
      bajar();
      if (leer && escuchar) { leerEnVoz(datos, escuchar); }
    };
    if (animar && !reducido) { teclear(nodosDeTexto(globo), terminar); } else { terminar(); }
  }
  function sugerencias(items) {
    cajaSugerencias.textContent = '';
    (items || []).forEach(function (s) {
      var boton = crear('button', null, s);
      boton.type = 'button';
      boton.setAttribute('data-bot-sugerencia', '');
      cajaSugerencias.appendChild(boton);
    });
    cajaSugerencias.hidden = !(items && items.length);
  }

  // -- Aquí se envía la pregunta al servidor (api/asistente.php) y se muestra lo que responde.
  // --- Conversación con el servidor -----------------------------------------
  function enviar(mensaje, ubicacion, mostrado, porVoz) {
    if (ocupado) { return; }
    ocupado = true;
    detenerLectura();
    form.classList.add('bot__form--ocupado');
    mensajePersona(mostrado || mensaje);
    historial.push({ quien: 'persona', texto: mostrado || mensaje });
    var escribiendo = crear('div', 'bot__mensaje bot__escribiendo');
    escribiendo.setAttribute('role', 'status');
    escribiendo.setAttribute('aria-label', 'RecyclenBot está escribiendo');
    for (var k = 0; k < 3; k++) { escribiendo.appendChild(crear('span')); }
    charla.appendChild(escribiendo);
    bajar();

    var cuerpo = new URLSearchParams();
    cuerpo.append('_csrf', token ? token.value : '');
    cuerpo.append('mensaje', mensaje);
    if (ubicacion) { cuerpo.append('lat', ubicacion.lat); cuerpo.append('lng', ubicacion.lng); }
    // Una pausa breve antes de responder hace que la conversación se sienta natural.
    var pausa = new Promise(function (listo) { setTimeout(listo, reducido ? 0 : 450); });
    var pedido = fetch(url, { method: 'POST', body: cuerpo, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { error: 'No pude leer la respuesta. Recarga la página e inténtalo otra vez.' }; }); })
      .catch(function () { return { error: 'No pude conectarme. Revisa tu conexión e inténtalo otra vez.' }; });

    Promise.all([pedido, pausa]).then(function (r) {
      var datos = r[0] || {};
      escribiendo.remove();
      mensajeBot(datos, true, porVoz === true);
      sugerencias(datos.sugerencias);
      historial.push({ quien: 'bot', datos: datos });
      guardar(true);
      ocupado = false;
      form.classList.remove('bot__form--ocupado');
      entrada.focus();
    });
  }
  function usarUbicacion() {
    var sinUbicacion = { texto: ['No pude obtener tu ubicación. Escríbeme tu comuna y te digo el punto más cercano.'] };
    if (!navigator.geolocation) { mensajeBot(sinUbicacion, true); return; }
    navigator.geolocation.getCurrentPosition(function (pos) {
      enviar('', { lat: pos.coords.latitude.toFixed(5), lng: pos.coords.longitude.toFixed(5) }, 'Usar mi ubicación');
    }, function () { mensajeBot(sinUbicacion, true); }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 });
  }

  // --- Abrir, cerrar y escribir ---------------------------------------------------
  function mostrar(visible) {
    panel.hidden = !visible;
    abrir.setAttribute('aria-expanded', visible ? 'true' : 'false');
    if (visible) {
      entrada.focus();
      bajar();
    } else {
      // Al cerrar el bot se deja de escuchar y de leer.
      if (escuchando && reconocedor) { reconocedor.abort(); }
      detenerLectura();
      avisar('');
      abrir.focus();
    }
    guardar(visible);
  }
  abrir.addEventListener('click', function () { mostrar(true); });
  cerrar.addEventListener('click', function () { mostrar(false); });
  bot.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { mostrar(false); } });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var texto = entrada.value.trim();
    if (!texto) { return; }
    entrada.value = '';
    enviar(texto);
  });
  cajaSugerencias.addEventListener('click', function (e) {
    var boton = e.target.closest ? e.target.closest('[data-bot-sugerencia]') : null;
    if (boton) { enviar(boton.textContent); }
  });

  // Se retoma la conversación de esta pestaña, sin volver a animarla.
  var previo = leer();
  if (previo && previo.historial && previo.historial.length) {
    historial = previo.historial;
    historial.forEach(function (h) {
      if (h.quien === 'persona') { mensajePersona(h.texto); } else if (h.datos) { mensajeBot(h.datos, false); }
    });
    var ultimo = historial[historial.length - 1];
    if (ultimo && ultimo.quien === 'bot' && ultimo.datos) { sugerencias(ultimo.datos.sugerencias); }
  }
  if (previo && previo.abierto) {
    panel.hidden = false;
    abrir.setAttribute('aria-expanded', 'true');
    bajar();
  }
})();
