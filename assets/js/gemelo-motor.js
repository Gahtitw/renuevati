// -- El motor del gemelo digital (simulación).
/*
 * RenuevaTI · Motor del gemelo digital de los retiros (simulación Monte Carlo).
 *
 * Copia en miniatura la red de puntos de acopio: cada punto se llena con su ritmo real
 * (el que midieron los sensores) más azar, y un camión sale según una regla. Cada
 * simulación es un futuro posible; con cientos se sabe cuántos km recorrería el camión
 * y qué probabilidad hay de que un tacho se llene.
 *
 * - Lo que entra cada día a un tacho sigue una distribución gamma con la media y la
 *   variación de ese punto (nunca es negativa y tiene días flojos y días de mucha entrega).
 * - Todas las reglas se prueban con los mismos futuros (números aleatorios comunes): la
 *   diferencia entre dos reglas es por la regla y no por la suerte.
 * - La ruta de cada salida es la más corta posible: programación dinámica (Held-Karp) hasta
 *   11 paradas, y vecino más cercano con 2-opt si hay más. Se calcula una vez por combinación.
 *
 * Es un script clásico: sirve en la página y dentro de un Web Worker (importScripts).
 */
(function (raiz) {
  'use strict';

  var FACTOR_CALLE = 1.3;   // las calles alargan la línea recta (igual que en rutas.php)
  var EXACTA_MAX = 11;

  // Generador de números al azar con semilla (mulberry32): la misma semilla da los mismos futuros.
  function azar(semilla) {
    var a = semilla >>> 0;
    return function () {
      a = (a + 0x6D2B79F5) >>> 0;
      var t = a;
      t = Math.imul(t ^ (t >>> 15), t | 1);
      t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }
  function normal(u) {
    return Math.sqrt(-2 * Math.log(1 - u())) * Math.cos(2 * Math.PI * u());
  }
  // Gamma de escala 1 (Marsaglia y Tsang, 2000).
  function gamma(u, forma) {
    if (forma < 1) { return gamma(u, forma + 1) * Math.pow(1 - u(), 1 / forma); }
    var d = forma - 1 / 3;
    var c = 1 / Math.sqrt(9 * d);
    for (;;) {
      var x = normal(u);
      var v = Math.pow(1 + c * x, 3);
      if (v <= 0) { continue; }
      var w = 1 - u();
      if (Math.log(w) < 0.5 * x * x + d - d * v + d * Math.log(v)) { return d * v; }
    }
  }

  function kilometros(a, b) {
    var r = Math.PI / 180;
    var dlat = (b.lat - a.lat) * r;
    var dlng = (b.lng - a.lng) * r;
    var h = Math.pow(Math.sin(dlat / 2), 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.pow(Math.sin(dlng / 2), 2);
    return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(h))) * FACTOR_CALLE;
  }

  // --- Rutas ------------------------------------------------------------------
  // Devuelve una función: lista de índices de puntos → { km, orden } de la ruta más corta.
  function rutas(planta, puntos) {
    var lugares = [planta].concat(puntos);
    var d = lugares.map(function (a) { return lugares.map(function (b) { return a === b ? 0 : kilometros(a, b); }); });
    var memoria = new Map();

    function exacta(ids) {
      var n = ids.length;
      var total = 1 << n;
      var costo = new Float64Array(total * n).fill(Infinity);
      var previo = new Int8Array(total * n).fill(-1);
      for (var i = 0; i < n; i++) { costo[(1 << i) * n + i] = d[0][ids[i] + 1]; }
      for (var m = 1; m < total; m++) {
        for (var f = 0; f < n; f++) {
          var c = costo[m * n + f];
          if (!(m & (1 << f)) || c === Infinity) { continue; }
          for (var s = 0; s < n; s++) {
            if (m & (1 << s)) { continue; }
            var m2 = m | (1 << s);
            var c2 = c + d[ids[f] + 1][ids[s] + 1];
            if (c2 < costo[m2 * n + s]) { costo[m2 * n + s] = c2; previo[m2 * n + s] = f; }
          }
        }
      }
      var mejor = Infinity;
      var fin = 0;
      for (var k = 0; k < n; k++) {
        var largo = costo[(total - 1) * n + k] + d[ids[k] + 1][0];
        if (largo < mejor) { mejor = largo; fin = k; }
      }
      var orden = [];
      var masc = total - 1;
      while (fin >= 0) {
        orden.unshift(ids[fin]);
        var p = previo[masc * n + fin];
        masc &= ~(1 << fin);
        fin = p;
      }
      return { km: mejor, orden: orden };
    }
    function largo(orden) {
      var km = d[0][orden[0] + 1];
      for (var i = 1; i < orden.length; i++) { km += d[orden[i - 1] + 1][orden[i] + 1]; }
      return km + d[orden[orden.length - 1] + 1][0];
    }
    function aproximada(ids) {
      var faltan = ids.slice();
      var orden = [];
      var actual = 0;
      while (faltan.length) {
        var j = 0;
        for (var i = 1; i < faltan.length; i++) { if (d[actual][faltan[i] + 1] < d[actual][faltan[j] + 1]) { j = i; } }
        actual = faltan[j] + 1;
        orden.push(faltan.splice(j, 1)[0]);
      }
      var mejora = true;
      while (mejora) {
        mejora = false;
        for (var a = 0; a < orden.length - 1; a++) {
          for (var b = a + 1; b < orden.length; b++) {
            var otra = orden.slice(0, a).concat(orden.slice(a, b + 1).reverse(), orden.slice(b + 1));
            if (largo(otra) + 1e-9 < largo(orden)) { orden = otra; mejora = true; }
          }
        }
      }
      return { km: largo(orden), orden: orden };
    }
    return function (ids) {
      if (!ids.length) { return { km: 0, orden: [] }; }
      var clave = ids.slice().sort(function (a, b) { return a - b; }).join(',');
      var r = memoria.get(clave);
      if (!r) {
        r = ids.length <= EXACTA_MAX ? exacta(ids) : aproximada(ids);
        memoria.set(clave, r);
      }
      return r;
    };
  }

  // --- Futuros ----------------------------------------------------------------
  // Lo que entra a cada tacho cada día en cada futuro: un arreglo de S × T × N porcentajes.
  function futuros(datos, op) {
    var S = op.simulaciones;
    var T = op.dias;
    var N = datos.puntos.length;
    var u = azar(op.semilla || 20261123);
    var entra = new Float32Array(S * T * N);
    var formas = datos.puntos.map(function (p) {
      var cv = Math.max(0.05, p.variacion * op.irregularidad);
      return { forma: 1 / (cv * cv), escala: p.ritmo * op.entregas * cv * cv };
    });
    var i = 0;
    for (var s = 0; s < S; s++) {
      for (var t = 0; t < T; t++) {
        for (var n = 0; n < N; n++) { entra[i++] = gamma(u, formas[n].forma) * formas[n].escala; }
      }
    }
    var habil = new Uint8Array(T);
    for (var k = 0; k < T; k++) {
      var dia = (datos.dia_semana + k) % 7;   // 0 = domingo
      habil[k] = dia !== 0 && dia !== 6 ? 1 : 0;
    }
    return { S: S, T: T, N: N, entra: entra, habil: habil };
  }

  // --- Simulación de una regla -------------------------------------------------
  // regla: { umbral, cada (días hábiles entre salidas), anticipa (días), paradas (máximo por salida) }
  // Cada mañana hábil se decide si sale el camión; durante el día entran equipos.
  function simular(datos, fut, regla, ruta, opciones) {
    var S = fut.S, T = fut.T, N = fut.N;
    var ritmos = datos.puntos.map(function (p) { return p.ritmo; });
    var km = new Float64Array(S), viajes = new Float64Array(S), llenos = new Float64Array(S), rebalsa = new Uint8Array(S);
    var sumaRetiro = 0, retiros = 0, perdido = 0;
    var maximos = opciones && opciones.serie ? new Float32Array(S * T) : null;
    var pelicula = opciones && opciones.pelicula !== undefined ? [] : null;
    var niveles = new Float64Array(N);

    for (var s = 0; s < S; s++) {
      if (pelicula && s !== opciones.pelicula) { continue; }
      for (var n = 0; n < N; n++) { niveles[n] = datos.puntos[n].nivel; }
      var desde = regla.cada;   // días hábiles desde la última salida: el primer día hábil ya puede salir
      for (var t = 0; t < T; t++) {
        var salida = null;
        if (fut.habil[t]) {
          if (desde >= regla.cada) {
            var van = [];
            for (n = 0; n < N; n++) {
              if (niveles[n] >= regla.umbral || niveles[n] + ritmos[n] * regla.anticipa >= regla.umbral) { van.push(n); }
            }
            if (van.length > regla.paradas) {
              van.sort(function (a, b) { return (niveles[b] + ritmos[b]) - (niveles[a] + ritmos[a]); });
              van = van.slice(0, regla.paradas);
            }
            if (van.length) {
              var r = ruta(van);
              km[s] += r.km;
              viajes[s]++;
              desde = 0;
              for (var v = 0; v < van.length; v++) { sumaRetiro += niveles[van[v]]; retiros++; niveles[van[v]] = 0; }
              if (pelicula) { salida = { km: r.km, orden: r.orden }; }
            }
          }
          desde++;
        }
        var maximo = 0;
        var base = (s * T + t) * N;
        for (n = 0; n < N; n++) {
          var x = niveles[n] + fut.entra[base + n];
          if (x >= 100) {
            llenos[s]++;
            rebalsa[s] = 1;
            perdido += x - 100;
            x = 100;
          }
          niveles[n] = x;
          if (x > maximo) { maximo = x; }
        }
        if (maximos) { maximos[s * T + t] = maximo; }
        if (pelicula) { pelicula.push({ niveles: Array.from(niveles), salida: salida, habil: !!fut.habil[t] }); }
      }
    }
    if (pelicula) { return pelicula; }

    var mes = 30 / T;
    var resumen = {
      km: estadistica(km, mes), viajes: estadistica(viajes, mes), llenos: estadistica(llenos, mes),
      riesgo: rebalsa.reduce(function (a, b) { return a + b; }, 0) / S,
      retiro: retiros ? sumaRetiro / retiros : 0,
      paradas: retiros / S * mes,
      perdido: perdido / S * mes
    };
    if (maximos) {
      resumen.serie = [];
      var columna = new Float64Array(S);
      for (t = 0; t < T; t++) {
        for (s = 0; s < S; s++) { columna[s] = maximos[s * T + t]; }
        var orden = Array.from(columna).sort(function (a, b) { return a - b; });
        resumen.serie.push([cuantil(orden, 0.1), cuantil(orden, 0.5), cuantil(orden, 0.9)]);
      }
      // El futuro del medio (por km) es el que se muestra en el mapa.
      var indices = Array.from(km.keys()).sort(function (a, b) { return km[a] - km[b]; });
      resumen.tipico = indices[Math.floor(S / 2)];
    }
    return resumen;
  }

  function cuantil(ordenados, p) {
    var i = (ordenados.length - 1) * p;
    var a = Math.floor(i);
    var b = Math.ceil(i);
    return ordenados[a] + (ordenados[b] - ordenados[a]) * (i - a);
  }
  function estadistica(valores, mes) {
    var orden = Array.from(valores).sort(function (a, b) { return a - b; });
    var suma = orden.reduce(function (a, b) { return a + b; }, 0);
    return { media: suma / orden.length * mes, bajo: cuantil(orden, 0.1) * mes, alto: cuantil(orden, 0.9) * mes };
  }

  // --- Búsqueda de la mejor regla ------------------------------------------------
  // Prueba todas las combinaciones y devuelve sus resultados, con la recomendada: la de menos
  // km entre las que no pasan el riesgo aceptado (o la de menos riesgo si ninguna cumple).
  function buscar(datos, fut, ruta, paradas, riesgoMaximo, avanzar) {
    var umbrales = [40, 45, 50, 55, 60, 65, 70, 75, 80, 85, 90, 95];
    var cadas = [1, 2, 3, 4, 5];
    var anticipos = [0, 1, 2, 3];
    var total = umbrales.length * cadas.length * anticipos.length;
    var resultados = [];
    umbrales.forEach(function (umbral) {
      cadas.forEach(function (cada) {
        anticipos.forEach(function (anticipa) {
          var regla = { umbral: umbral, cada: cada, anticipa: anticipa, paradas: paradas };
          var r = simular(datos, fut, regla, ruta);
          resultados.push({ regla: regla, km: r.km.media, riesgo: r.riesgo, viajes: r.viajes.media, llenos: r.llenos.media, retiro: r.retiro });
        });
      });
      if (avanzar) { avanzar(resultados.length / total); }
    });
    var cumplen = resultados.filter(function (r) { return r.riesgo <= riesgoMaximo; });
    var mejor = (cumplen.length ? cumplen : resultados).slice().sort(function (a, b) {
      return cumplen.length ? (a.km - b.km || a.riesgo - b.riesgo) : (a.riesgo - b.riesgo || a.km - b.km);
    })[0];
    return { resultados: resultados, mejor: mejor, cumple: cumplen.length > 0 };
  }

  raiz.Gemelo = { azar: azar, gamma: gamma, kilometros: kilometros, rutas: rutas, futuros: futuros, simular: simular, buscar: buscar };
})(typeof self !== 'undefined' ? self : this);
