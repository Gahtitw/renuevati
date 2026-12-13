// -- Avisa si el peso que se escribe es raro.
/*
 * RenuevaTI · Aviso al escribir el peso.
 *
 * Compara el peso con lo que el sistema aprendió de los equipos de esa categoría
 * (data-rangos, que entrega el servidor) y avisa al momento si se sale de lo normal,
 * por ejemplo porque se corrió la coma. Nunca impide guardar.
 */
(function () {
  'use strict';

  function numero(texto) {
    var v = parseFloat(String(texto).trim().replace(',', '.'));
    return isFinite(v) && v > 0 ? v : null;
  }
  function kilos(v) {
    var t = v < 10 ? v.toFixed(v < 0.1 ? 3 : 2) : v.toFixed(1);
    return t.replace(/0+$/, '').replace(/\.$/, '').replace('.', ',') + ' kg';
  }
  // Si se corrió la coma, cuál sería el peso normal.
  function corregido(v, rango) {
    var veces = [10, 100, 1000];
    for (var i = 0; i < veces.length; i++) {
      if (v / veces[i] >= rango.minimo && v / veces[i] <= rango.maximo) { return v / veces[i]; }
      if (v * veces[i] >= rango.minimo && v * veces[i] <= rango.maximo) { return v * veces[i]; }
    }
    return null;
  }

  [].forEach.call(document.querySelectorAll('input[name="peso"][data-rangos]'), function (campo) {
    var rangos;
    try { rangos = JSON.parse(campo.getAttribute('data-rangos')); } catch (e) { return; }
    var formulario = campo.closest('form');
    var fija = campo.getAttribute('data-categoria');
    var zona = document.createElement('div');
    zona.setAttribute('role', 'status');
    (campo.closest('.campo') || campo.parentNode).appendChild(zona);
    var espera = null;

    function categoria() {
      if (fija) { return fija; }
      var elegida = formulario && formulario.querySelector('input[name="categoria_id"]:checked');
      return elegida ? elegida.value : null;
    }
    function revisar() {
      zona.textContent = '';
      var v = numero(campo.value);
      var rango = rangos[categoria()];
      if (v === null || !rango || (v >= rango.minimo && v <= rango.maximo)) { return; }
      var aviso = document.createElement('p');
      aviso.className = 'aviso-peso';
      var icono = document.createElement('i');
      icono.className = 'bi bi-exclamation-triangle-fill';
      icono.setAttribute('aria-hidden', 'true');
      aviso.appendChild(icono);
      aviso.appendChild(document.createTextNode(' ' + kilos(v) + ' es raro para ' + rango.categoria + ': lo normal es entre ' + kilos(rango.minimo) + ' y ' + kilos(rango.maximo)
        + (rango.n ? ' (aprendido de ' + rango.n + (rango.n === 1 ? ' equipo).' : ' equipos).') : '.')));
      var otro = corregido(v, rango);
      if (otro !== null) {
        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'boton boton--secundario boton--chico';
        boton.textContent = '¿Era ' + kilos(otro) + '?';
        boton.addEventListener('click', function () {
          campo.value = kilos(otro).replace(' kg', '');
          zona.textContent = '';
          campo.focus();
        });
        aviso.appendChild(document.createTextNode(' '));
        aviso.appendChild(boton);
      } else {
        aviso.appendChild(document.createTextNode(' Revisa la balanza o si es el equipo declarado. Si está bien, guárdalo igual.'));
      }
      zona.appendChild(aviso);
    }
    campo.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(revisar, 500); });
    campo.addEventListener('change', revisar);
    if (formulario && !fija) {
      formulario.addEventListener('change', function (e) { if (e.target.name === 'categoria_id') { revisar(); } });
    }
    revisar();
  });
})();
