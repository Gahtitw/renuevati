// -- Ayudas de la ficha del técnico: los puntos y la cuenta mientras escribe.
/*
 * RenuevaTI · Ayudas de la ficha del técnico.
 * Muestra los puntos y la cuenta de RenuevaTI mientras se escribe. Las reglas (puntos, tope del
 * ajuste, destinos permitidos, aprobación) las vuelve a calcular el servidor al guardar.
 */
(function () {
  'use strict';

  // Diagnóstico: al elegir el archivo del script se carga solo (el botón «Cargar» queda para quien no tiene JavaScript).
  var cargarScript = document.querySelector('[data-cargar-script]');
  if (cargarScript) {
    var archivo = cargarScript.querySelector('input[type="file"]');
    archivo.addEventListener('change', function () {
      if (!archivo.files || !archivo.files.length) { return; }
      var estado = cargarScript.querySelector('[data-cargar-estado]');
      var boton = cargarScript.querySelector('[data-cargar-boton]');
      if (estado) { estado.textContent = 'Cargando ' + archivo.files[0].name + '…'; }
      if (boton) { boton.disabled = true; }
      cargarScript.submit();
    });
  }

  var formulario = document.querySelector('[data-destino]');
  if (!formulario) { return; }

  // A quién va si se dona: solo se muestra con ese destino.
  var paraDonar = formulario.querySelector('[data-para-donar]');
  if (paraDonar) {
    var mostrarPedido = function () {
      var tipo = formulario.querySelector('input[name="tipo"]:checked');
      paraDonar.hidden = !tipo || tipo.value !== 'reacondicionar_donar';
    };
    formulario.addEventListener('change', mostrarPedido);
    mostrarPedido();
  }

  var eco = {};
  try { eco = JSON.parse(formulario.getAttribute('data-economia') || '{}'); } catch (error) { eco = {}; }
  if (!eco.minimos || formulario.getAttribute('data-da-puntos') !== '1') { return; }
  var estadoFijo = formulario.getAttribute('data-estado') || '';
  var campoAjuste = formulario.querySelector('[data-ajuste]');
  var campoPrecio = formulario.querySelector('[data-precio]');
  var campoReparacion = formulario.querySelector('[data-reparacion]');
  var cajaVenta = formulario.querySelector('[data-venta]');
  var salidaSugeridos = formulario.querySelector('[data-puntos-sugeridos]');
  var salidaPorque = formulario.querySelector('[data-puntos-porque]');
  var salidaFinales = formulario.querySelector('[data-puntos-finales]');
  var cuenta = formulario.querySelector('[data-cuenta]');
  var cuentaFilas = formulario.querySelector('[data-cuenta-filas]');
  var cuentaQueda = formulario.querySelector('[data-cuenta-queda]');

  function miles(numero) { return String(numero).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function pesos(numero) { return (numero < 0 ? '−' : '') + '$' + miles(Math.abs(numero)); }
  function elegido(nombre) {
    var campo = formulario.querySelector('input[name="' + nombre + '"]:checked');
    return campo ? campo.value : '';
  }
  function monto(campo) {
    var texto = campo ? campo.value.replace(/[\s.$]/g, '') : '';
    return /^\d{1,8}$/.test(texto) ? parseInt(texto, 10) : null;
  }

  // Mismo cálculo que puntos_calcular() y eco_cuenta() en app/servicios/economia.php.
  function puntos(estado, precio, reparacion) {
    var minimo = eco.minimos[estado];
    if (eco.soloRecicla[estado]) { return { puntos: minimo, porque: 'Puntos de reciclaje de la tabla.' }; }
    if (precio === null) { return { puntos: minimo, porque: 'Mínimo garantizado. Con el precio se calcula el ' + eco.parte + ' % de lo que vale.' }; }
    var valor = Math.max(0, precio - reparacion);
    var porValor = Math.round(valor * eco.parte / 100 / eco.valor_punto / 10) * 10;
    return porValor >= minimo
      ? { puntos: porValor, porque: eco.parte + ' % de ' + pesos(valor) + (reparacion ? ' (precio menos reparación)' : '') + '.' }
      : { puntos: minimo, porque: 'Mínimo garantizado: el ' + eco.parte + ' % de ' + pesos(valor) + ' da menos.' };
  }
  function mostrarCuenta(tipo, precio, reparacion, finales) {
    var entra = tipo === 'vender' ? (precio || 0) : (tipo === 'reciclar' ? eco.materiales : 0);
    var filas = [[tipo === 'vender' ? 'Entra por la venta' : (tipo === 'reciclar' ? 'Entra por los materiales' : 'Entra (se dona)'), entra]];
    var iva = tipo === 'vender' ? Math.round(entra - entra / (1 + eco.iva)) : 0;
    var venta = tipo === 'vender' ? Math.round(entra * eco.costo_venta / 100) : 0;
    if (iva) { filas.push(['IVA', -iva]); }
    if (venta) { filas.push(['Vender (' + eco.costo_venta + ' %)', -venta]); }
    filas.push(['Retirar y recibir', -eco.costo_equipo]);
    if (eco.guardaDatos) { filas.push(['Diagnosticar y borrar', -eco.costo_borrado]); }
    if (reparacion && tipo !== 'reciclar') { filas.push(['Repararlo', -reparacion]); }
    filas.push(['Puntos de la persona', -finales * eco.valor_punto]);
    var queda = filas.reduce(function (suma, f) { return suma + f[1]; }, 0);
    cuentaFilas.textContent = '';
    filas.forEach(function (f) {
      var caja = document.createElement('div');
      var dt = document.createElement('dt');
      var dd = document.createElement('dd');
      dt.textContent = f[0];
      dd.textContent = pesos(f[1]);
      caja.appendChild(dt);
      caja.appendChild(dd);
      cuentaFilas.appendChild(caja);
    });
    cuentaQueda.textContent = queda >= 0
      ? 'Le quedan ' + pesos(queda) + (tipo === 'vender' && entra ? ' (' + Math.round(queda / entra * 100) + ' % de la venta).' : '.')
      : 'RenuevaTI pierde ' + pesos(-queda) + '.';
    return queda;
  }

  function recalcular() {
    var estado = estadoFijo || elegido('estado_equipo');
    var tipo = elegido('tipo');
    var reutiliza = tipo === 'vender' || tipo === 'reacondicionar_donar';
    if (cajaVenta) { cajaVenta.hidden = !reutiliza; }
    if (!Object.prototype.hasOwnProperty.call(eco.minimos, estado)) {
      if (salidaSugeridos) { salidaSugeridos.textContent = '—'; }
      if (cuenta) { cuenta.hidden = true; }
      return;
    }
    var precio = reutiliza ? monto(campoPrecio) : null;
    var reparacion = reutiliza ? (monto(campoReparacion) || 0) : 0;
    var r = puntos(estado, precio, reparacion);
    if (salidaSugeridos) { salidaSugeridos.textContent = miles(r.puntos); }
    if (salidaPorque) { salidaPorque.textContent = r.porque + ' Son ' + pesos(r.puntos * eco.valor_punto) + ' en recompensas.'; }

    var texto = campoAjuste ? campoAjuste.value.replace(/[\s.]/g, '') : '';
    var ajuste = /^[+-]?\d{1,6}$/.test(texto) ? parseInt(texto, 10) : 0;
    var finales = Math.max(0, r.puntos + ajuste);
    if (salidaFinales) {
      salidaFinales.hidden = ajuste === 0;
      salidaFinales.textContent = 'Puntos finales: ' + miles(finales)
        + (r.puntos > 0 ? ' (ajuste de ' + (ajuste > 0 ? '+' : '−') + Math.round(Math.abs(ajuste) / r.puntos * 100) + ' %)' : '');
    }

    if (!cuenta || !tipo || (reutiliza && precio === null)) {
      if (cuenta) { cuenta.hidden = true; }
      return;
    }
    cuenta.hidden = false;
    var queda = mostrarCuenta(tipo, precio, reparacion, finales);
    cuenta.classList.toggle('cuenta-equipo--pierde', queda < 0);
    if (queda < 0 && !eco.soloRecicla[estado]) { cuentaQueda.textContent += ' Lo tiene que aprobar un supervisor.'; }
    else if (queda < 0) { cuentaQueda.textContent += ' Es el costo de reciclarlo bien: lo paga la venta de otros equipos.'; }
  }

  formulario.addEventListener('input', recalcular);
  formulario.addEventListener('change', recalcular);
  recalcular();
})();
