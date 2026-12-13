// -- El motor del laboratorio: el disco FAT16, el formato, la recuperación y el borrado.
/*
 * RenuevaTI · Motor del laboratorio forense (se usa dentro de forense-worker.js).
 *
 * 1. Un disco FAT16 de verdad en memoria: sector de arranque, dos tablas FAT, directorio raíz y datos.
 *    Se puede descargar como .img y abrir con cualquier programa que lea FAT.
 * 2. Lo que hacen Windows y RenuevaTI con él: eliminar, formatear rápido, limpiar y purgar.
 * 3. La recuperación: entradas borradas del directorio y búsqueda por firmas (file carving).
 * 4. Las medidas: entropía de Shannon, chi cuadrado y muestreo al azar con su confianza.
 *
 * Sin librerías. Todo ocurre en el navegador: ningún byte se envía al servidor.
 */
(function (raiz) {
  'use strict';

  var SECTOR = 512;

  // ===========================================================================
  // Disco FAT16
  // ===========================================================================
  var TOTAL = 16 * 1024 * 1024;
  var G = {   // geometría
    sectores: TOTAL / SECTOR, porCluster: 4, reservados: 1, fats: 2, raiz: 512, porFat: 32
  };
  G.fat1 = G.reservados * SECTOR;
  G.fat2 = G.fat1 + G.porFat * SECTOR;
  G.dir = G.fat1 + G.fats * G.porFat * SECTOR;
  G.datos = G.dir + G.raiz * 32;
  G.cluster = G.porCluster * SECTOR;
  G.clusters = Math.floor((TOTAL - G.datos) / G.cluster);

  function nuevoDisco() {
    var d = { bytes: new Uint8Array(TOTAL), tamano: TOTAL, propio: true };
    d.leer = function (desde, largo) { return d.bytes.subarray(desde, Math.min(TOTAL, desde + largo)); };
    formatearRapido(d);
    return d;
  }
  /** Una imagen de disco abierta por la persona (archivo .img): solo lectura, se lee por partes. */
  function discoDeArchivo(archivo) {
    var lector = new raiz.FileReaderSync();
    var cache = { desde: -1, datos: null };
    var BLOQUE = 4 * 1024 * 1024;
    return {
      tamano: archivo.size, propio: false,
      leer: function (desde, largo) {
        if (cache.desde < 0 || desde < cache.desde || desde + largo > cache.desde + cache.datos.length) {
          var fin = Math.min(archivo.size, desde + Math.max(BLOQUE, largo));
          cache = { desde: desde, datos: new Uint8Array(lector.readAsArrayBuffer(archivo.slice(desde, fin))) };
        }
        return cache.datos.subarray(desde - cache.desde, Math.min(cache.datos.length, desde - cache.desde + largo));
      },
      // Para el mapa, el muestreo y el visor: trozos sueltos, sin leer de más.
      leerSuelto: function (desde, largo) { return new Uint8Array(lector.readAsArrayBuffer(archivo.slice(desde, Math.min(archivo.size, desde + largo)))); }
    };
  }
  function escribir16(b, p, v) { b[p] = v & 255; b[p + 1] = (v >> 8) & 255; }
  function escribir32(b, p, v) { escribir16(b, p, v & 65535); escribir16(b, p + 2, (v >>> 16) & 65535); }
  function leer16(b, p) { return b[p] | (b[p + 1] << 8); }
  function leer32(b, p) { return (b[p] | (b[p + 1] << 8) | (b[p + 2] << 16) | (b[p + 3] << 24)) >>> 0; }
  function escribirTexto(b, p, t) { for (var i = 0; i < t.length; i++) { b[p + i] = t.charCodeAt(i) & 255; } }

  function sectorDeArranque(b) {
    b.fill(0, 0, SECTOR);
    b.set([0xEB, 0x3C, 0x90], 0);
    escribirTexto(b, 3, 'RENUEVAT');
    escribir16(b, 11, SECTOR);
    b[13] = G.porCluster;
    escribir16(b, 14, G.reservados);
    b[16] = G.fats;
    escribir16(b, 17, G.raiz);
    escribir16(b, 19, G.sectores);       // cabe en 16 bits: 32.768
    b[21] = 0xF8;
    escribir16(b, 22, G.porFat);
    escribir16(b, 24, 63);
    escribir16(b, 26, 255);
    b[36] = 0x80;
    b[38] = 0x29;
    escribir32(b, 39, 0x52544931);       // número de serie del volumen
    escribirTexto(b, 43, 'RENUEVATI  ');
    escribirTexto(b, 54, 'FAT16   ');
    b[510] = 0x55;
    b[511] = 0xAA;
  }
  function fatPoner(b, cluster, valor) {
    escribir16(b, G.fat1 + cluster * 2, valor);
    escribir16(b, G.fat2 + cluster * 2, valor);
  }
  /** Formato rápido: lo mismo que hace Windows. Rehace las tablas y deja los datos donde estaban. */
  function formatearRapido(d) {
    var b = d.bytes;
    sectorDeArranque(b);
    b.fill(0, G.fat1, G.datos);
    fatPoner(b, 0, 0xFFF8);
    fatPoner(b, 1, 0xFFFF);
    escribirTexto(b, G.dir, 'RENUEVATI  ');
    b[G.dir + 11] = 0x08;                // etiqueta del volumen
  }
  function esFat16(d) {
    var s = d.leer(0, SECTOR);
    return s.length === SECTOR && s[510] === 0x55 && s[511] === 0xAA && leer16(s, 11) === SECTOR && s[16] === 2 && leer16(s, 17) === G.raiz && leer16(s, 22) === G.porFat && s[13] === G.porCluster;
  }
  /** Nombre al estilo 8.3 (FOTO.JPG). */
  function nombreCorto(nombre, usados) {
    var m = /^(.*?)(?:\.([^.]*))?$/.exec(String(nombre).normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase());
    var base = (m[1] || 'ARCHIVO').replace(/[^A-Z0-9_-]/g, '').slice(0, 8) || 'ARCHIVO';
    var ext = (m[2] || '').replace(/[^A-Z0-9]/g, '').slice(0, 3);
    var corto = base + (ext ? '.' + ext : '');
    for (var n = 1; usados.indexOf(corto) >= 0; n++) { corto = base.slice(0, 8 - String(n).length - 1) + '~' + n + (ext ? '.' + ext : ''); }
    return corto;
  }
  function fechaDos(b, p) {
    var f = new Date();
    escribir16(b, p, (f.getHours() << 11) | (f.getMinutes() << 5) | (f.getSeconds() >> 1));
    escribir16(b, p + 2, ((f.getFullYear() - 1980) << 9) | ((f.getMonth() + 1) << 5) | f.getDate());
  }
  /** Primer espacio contiguo con esa cantidad de clusters, dejando aire entre archivos. */
  function buscarEspacio(b, cuantos) {
    var seguidos = 0;
    for (var c = 2; c < G.clusters + 2; c++) {
      seguidos = leer16(b, G.fat1 + c * 2) === 0 ? seguidos + 1 : 0;
      if (seguidos >= cuantos + 24) { return c - cuantos + 1 - 12; }
    }
    return 0;
  }
  function agregarArchivo(d, nombre, datos) {
    var b = d.bytes;
    var usados = listar(d).map(function (f) { return f.nombre; });
    var corto = nombreCorto(nombre, usados);
    var cuantos = Math.max(1, Math.ceil(datos.length / G.cluster));
    var primero = buscarEspacio(b, cuantos);
    if (!primero) { return null; }
    var entrada = -1;
    for (var i = 0; i < G.raiz; i++) {
      var marca = b[G.dir + i * 32];
      if (marca === 0 || marca === 0xE5) { entrada = G.dir + i * 32; break; }
    }
    if (entrada < 0) { return null; }
    var partes = corto.split('.');
    b.fill(0, entrada, entrada + 32);
    escribirTexto(b, entrada, (partes[0] + '        ').slice(0, 8) + ((partes[1] || '') + '   ').slice(0, 3));
    b[entrada + 11] = 0x20;
    fechaDos(b, entrada + 22);
    escribir16(b, entrada + 26, primero);
    escribir32(b, entrada + 28, datos.length);
    for (var k = 0; k < cuantos; k++) { fatPoner(b, primero + k, k === cuantos - 1 ? 0xFFFF : primero + k + 1); }
    b.set(datos, G.datos + (primero - 2) * G.cluster);
    return corto;
  }
  function entradas(d, borradas) {
    if (!esFat16(d)) { return []; }
    var lista = [];
    var dir = d.leer(G.dir, G.raiz * 32);
    for (var i = 0; i < G.raiz; i++) {
      var p = i * 32;
      var marca = dir[p];
      if (marca === 0) { if (borradas) { continue; } break; }
      if (dir[p + 11] === 0x08 || dir[p + 11] === 0x0F || (dir[p + 11] & 0x10)) { continue; }
      if ((marca === 0xE5) !== borradas) { continue; }
      var base = '', ext = '';
      for (var j = 0; j < 8; j++) { base += String.fromCharCode(dir[p + j]); }
      for (j = 8; j < 11; j++) { ext += String.fromCharCode(dir[p + j]); }
      base = (borradas ? '_' : base[0]) + base.slice(1);
      var cluster = leer16(dir, p + 26);
      if (cluster < 2 || cluster >= G.clusters + 2) { continue; }
      lista.push({ nombre: base.trim() + (ext.trim() ? '.' + ext.trim() : ''), tamano: leer32(dir, p + 28), desde: G.datos + (cluster - 2) * G.cluster, cluster: cluster, entrada: G.dir + p });
    }
    return lista;
  }
  function listar(d) { return entradas(d, false); }
  /** Eliminar un archivo, igual que Windows al vaciar la papelera: marca la entrada y libera su cadena. */
  function eliminar(d, nombre) {
    var f = listar(d).filter(function (x) { return x.nombre === nombre; })[0];
    if (!f) { return false; }
    var c = f.cluster;
    for (var n = 0; c >= 2 && c < 0xFFF0 && n < G.clusters; n++) {
      var siguiente = leer16(d.bytes, G.fat1 + c * 2);
      fatPoner(d.bytes, c, 0);
      c = siguiente;
    }
    d.bytes[f.entrada] = 0xE5;
    return true;
  }

  // ===========================================================================
  // Recuperación por firmas: se reconoce cada archivo por cómo empieza y se sigue su estructura hasta el final
  // ===========================================================================
  var LIMITE = 40 * 1024 * 1024;
  function igual(b, p, firma) {
    for (var i = 0; i < firma.length; i++) { if (b[p + i] !== firma[i]) { return false; } }
    return true;
  }
  function ascii(b, p, n) {
    var t = '';
    for (var i = 0; i < n; i++) { t += String.fromCharCode(b[p + i]); }
    return t;
  }
  function be16(b, p) { return (b[p] << 8) | b[p + 1]; }
  function be32(b, p) { return ((b[p] << 24) | (b[p + 1] << 16) | (b[p + 2] << 8) | b[p + 3]) >>> 0; }

  /** Lee bytes sueltos desde un inicio, cargando de a 1 MB. Fuera del disco devuelve -1. */
  function lectorDesde(d, ini) {
    var PASO = 1024 * 1024, base = -1, b = null;
    return function (p) {
      if (base < 0 || p < base || p >= base + b.length) {
        if (ini + p >= d.tamano || p >= LIMITE) { return -1; }
        base = p - p % PASO;
        b = d.leer(ini + base, Math.min(PASO, d.tamano - ini - base));
      }
      return b[p - base];
    };
  }
  function finJpeg(d, ini) {
    var b = lectorDesde(d, ini);
    var p = 2, escaneos = 0, a, s;
    for (;;) {
      a = b(p);
      s = b(p + 1);
      if (a !== 0xFF || s < 0) { return 0; }
      if (s === 0xFF) { p++; continue; }
      if (s === 0xD9) { return escaneos ? p + 2 : 0; }
      if (s === 0x01 || (s >= 0xD0 && s <= 0xD8)) { p += 2; continue; }
      if (s < 0xC0) { return 0; }
      var largo = (b(p + 2) << 8) | b(p + 3);
      if (largo < 2) { return 0; }
      p += 2 + largo;
      if (s === 0xDA) {                    // datos de la imagen: hasta una marca que no sea relleno ni reinicio
        escaneos++;
        for (a = b(p), s = b(p + 1); s >= 0 && !(a === 0xFF && s !== 0 && s !== 0xFF && !(s >= 0xD0 && s <= 0xD7)); p++) { a = s; s = b(p + 2); }
      }
    }
  }
  function finPng(d, ini) {
    var p = 8;
    for (var n = 0; n < 20000; n++) {
      var c = d.leer(ini + p, 8);
      if (c.length < 8) { return 0; }
      var largo = be32(c, 0), tipo = ascii(c, 4, 4);
      if (!/^[A-Za-z]{4}$/.test(tipo) || largo > LIMITE) { return 0; }
      p += 12 + largo;
      if (tipo === 'IEND') { return p; }
      if (p > LIMITE) { return 0; }
    }
    return 0;
  }
  function finGif(d, ini) {
    var b = d.leer(ini, Math.min(8 * 1024 * 1024, d.tamano - ini));
    var p = 13 + (b[10] & 0x80 ? 3 * (2 << (b[10] & 7)) : 0);
    function subbloques() { while (p < b.length && b[p] !== 0) { p += b[p] + 1; } p++; }
    while (p < b.length) {
      if (b[p] === 0x3B) { return p + 1; }
      if (b[p] === 0x21) { p += 2; subbloques(); }
      else if (b[p] === 0x2C) { p += 10 + (b[p + 9] & 0x80 ? 3 * (2 << (b[p + 9] & 7)) : 0) + 1; subbloques(); }
      else { return 0; }
    }
    return 0;
  }
  function buscar(d, ini, patron, tope) {
    var paso = 1024 * 1024;
    for (var p = ini; p < tope; p += paso) {
      var b = d.leer(p, Math.min(paso + patron.length, d.tamano - p));
      for (var i = b.indexOf(patron[0]); i >= 0 && i + patron.length <= b.length; i = b.indexOf(patron[0], i + 1)) {
        if (igual(b, i, patron)) { return p + i; }
      }
    }
    return -1;
  }
  function finPdf(d, ini) {
    var p = ini, tope = Math.min(d.tamano, ini + LIMITE);
    for (var n = 0; n < 64; n++) {
      var q = buscar(d, p, [0x25, 0x25, 0x45, 0x4F, 0x46], tope);   // %%EOF
      if (q < 0) { return 0; }
      // Un PDF puede tener varios %%EOF: el último es el que no sigue con más PDF en su sector.
      var resto = d.leer(q + 5, 64);
      var sigue = false;
      for (var i = 0; i < resto.length; i++) { if (resto[i] !== 10 && resto[i] !== 13 && resto[i] !== 0 && resto[i] !== 32) { sigue = true; break; } if (resto[i] === 0) { break; } }
      if (!sigue) {   // el salto de línea final es parte del archivo
        var extra = resto[0] === 13 && resto[1] === 10 ? 2 : (resto[0] === 10 || resto[0] === 13 ? 1 : 0);
        return q + 5 + extra - ini;
      }
      p = q + 5;
    }
    return 0;
  }
  function finZip(d, ini) {
    var q = buscar(d, ini, [0x50, 0x4B, 0x05, 0x06], Math.min(d.tamano, ini + LIMITE));
    if (q < 0) { return 0; }
    var f = d.leer(q, 22);
    return q + 22 + leer16(f, 20) - ini;
  }
  function finMp4(d, ini) {
    var p = 0;
    for (var n = 0; n < 64; n++) {
      var c = d.leer(ini + p, 8);
      if (c.length < 8) { break; }
      var largo = be32(c, 0), tipo = ascii(c, 4, 4);
      if (largo < 8 || largo > LIMITE || !/^[a-z0-9 ]{4}$/i.test(tipo)) { break; }
      p += largo;
    }
    return p;
  }
  function tipoZip(d, ini, largo) {
    var t = ascii(d.leer(ini, Math.min(largo, 4096)), 0, Math.min(largo, 4096));
    return /word\//.test(t) ? 'docx' : /xl\//.test(t) ? 'xlsx' : /ppt\//.test(t) ? 'pptx' : 'zip';
  }
  /** ¿Qué archivo empieza en este sector? Devuelve { tipo, mime, grupo, largo } o null. */
  function reconocer(d, ini, s) {
    var largo;
    if (s[0] === 0xFF && s[1] === 0xD8 && s[2] === 0xFF) { largo = finJpeg(d, ini); return largo ? { tipo: 'jpg', mime: 'image/jpeg', grupo: 'foto', largo: largo } : null; }
    if (s[0] === 0x89 && igual(s, 0, [0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A])) { largo = finPng(d, ini); return largo ? { tipo: 'png', mime: 'image/png', grupo: 'foto', largo: largo } : null; }
    if (s[0] === 0x47 && /^GIF8[79]a$/.test(ascii(s, 0, 6))) { largo = finGif(d, ini); return largo ? { tipo: 'gif', mime: 'image/gif', grupo: 'foto', largo: largo } : null; }
    if (s[0] === 0x25 && ascii(s, 0, 5) === '%PDF-') { largo = finPdf(d, ini); return largo ? { tipo: 'pdf', mime: 'application/pdf', grupo: 'documento', largo: largo } : null; }
    if (s[0] === 0x50 && igual(s, 0, [0x50, 0x4B, 0x03, 0x04])) { largo = finZip(d, ini); return largo ? { tipo: tipoZip(d, ini, largo), mime: 'application/zip', grupo: 'documento', largo: largo } : null; }
    if (ascii(s, 4, 4) === 'ftyp') { largo = finMp4(d, ini); return largo > 1024 ? { tipo: 'mp4', mime: 'video/mp4', grupo: 'video', largo: largo } : null; }
    largo = finTexto(d, ini, s);
    return largo ? { tipo: 'txt', mime: 'text/plain', grupo: 'documento', largo: largo } : null;
  }
  function imprimible(c) { return c === 9 || c === 10 || c === 13 || (c >= 32 && c < 127) || c >= 0xC2; }
  function finTexto(d, ini, s) {
    var i, n = 0;
    for (i = 0; i < 48 && s[i] !== 0; i++) { if (!imprimible(s[i])) { return 0; } n++; }
    if (n < 24) { return 0; }
    var b = d.leer(ini, Math.min(256 * 1024, d.tamano - ini));
    for (i = 0; i < b.length && b[i] !== 0; i++) {
      if (!imprimible(b[i]) && !(b[i] >= 0x80 && b[i] <= 0xBF)) { break; }   // 80–BF: continuación de UTF-8
    }
    // Texto de verdad: con espacios o saltos de línea y mayoría de letras y números.
    var letras = 0, blancos = 0;
    for (var j = 0; j < i; j++) { var c = b[j]; if (c === 32 || c === 10 || c === 9 || c === 59) { blancos++; } if ((c >= 48 && c <= 57) || (c >= 65 && c <= 90) || (c >= 97 && c <= 122)) { letras++; } }
    return i >= 40 && blancos >= i / 40 && letras >= i * 0.5 ? i : 0;
  }

  // ===========================================================================
  // Datos personales que se leen a simple vista en el disco (se cuentan y se muestran tapados)
  // ===========================================================================
  function rutValido(texto) {
    var t = texto.replace(/[.\-]/g, '').toUpperCase();
    var suma = 0, factor = 2;
    for (var i = t.length - 2; i >= 0; i--) { suma += parseInt(t[i], 10) * factor; factor = factor === 7 ? 2 : factor + 1; }
    var dv = 11 - suma % 11;
    return t[t.length - 1] === (dv === 11 ? '0' : dv === 10 ? 'K' : String(dv));
  }
  function luhn(t) {
    var suma = 0;
    for (var i = 0; i < t.length; i++) { var n = parseInt(t[t.length - 1 - i], 10); if (i % 2) { n *= 2; if (n > 9) { n -= 9; } } suma += n; }
    return suma % 10 === 0 && !/^(\d)\1+$/.test(t);
  }
  var PATRONES = [
    ['rut', /(?:^|[^\d.])(\d{1,2}\.\d{3}\.\d{3}-[\dkK])(?![\dkK])/g, rutValido, function (t) { return t.slice(0, t.indexOf('.') + 2) + '••.•••-' + t.slice(-1); }],
    ['correo', /([a-z0-9][a-z0-9._-]{1,40}@[a-z0-9-]{2,40}\.(?:cl|com|org|net|es))(?![a-z0-9])/gi, null, function (t) { return t[0] + '•••' + t.slice(t.indexOf('@')); }],
    ['telefono', /(\+?56 ?9 ?\d{4} ?\d{4})(?!\d)/g, null, function (t) { return t.slice(0, t.indexOf('9') + 1) + ' •••• ' + t.replace(/\s/g, '').slice(-4); }],
    ['clave', /((?:clave|contraseña|contrase\xc3\xb1a|password|pin)\s*[:=]\s*\S{4,40})/gi, null, function (t) { return t.replace(/([:=]\s*\S)\S+/, '$1•••••'); }],
    ['tarjeta', /(?:^|\D)(\d{4}[ -]\d{4}[ -]\d{4}[ -]\d{4})(?!\d)/g, function (t) { return luhn(t.replace(/\D/g, '')); }, function (t) { return '•••• •••• •••• ' + t.slice(-4); }]
  ];
  function buscarPersonales(b, encontrados) {
    var t = '';
    for (var i = 0; i < b.length; i += 8192) { t += String.fromCharCode.apply(null, b.subarray(i, Math.min(b.length, i + 8192))); }
    PATRONES.forEach(function (p) {
      var m;
      p[1].lastIndex = 0;
      while ((m = p[1].exec(t))) {
        if (p[2] && !p[2](m[1])) { continue; }
        var lista = encontrados[p[0]] || (encontrados[p[0]] = { total: 0, ejemplos: [], vistos: {} });
        if (lista.vistos[m[1]]) { continue; }
        lista.vistos[m[1]] = true;
        lista.total++;
        if (lista.ejemplos.length < 3) { lista.ejemplos.push(p[3](m[1])); }
      }
    });
  }
  function hayTexto(b) {   // filtro rápido: ¿vale la pena buscar datos personales en este trozo?
    var seguidos = 0;
    for (var i = 0; i < b.length; i++) { if (b[i] >= 32 && b[i] < 127) { if (++seguidos >= 12) { return true; } } else { seguidos = 0; } }
    return false;
  }

  /**
   * Recupera lo que se pueda. Va avisando con aviso({ hecho, hallado }).
   * Devuelve { archivos, personales, sectores, milisegundos }.
   */
  function recuperar(d, aviso, pausa) {
    var inicio = Date.now();
    var visibles = {}, porNombre = {};
    listar(d).forEach(function (f) { visibles[f.desde] = f.nombre; });
    entradas(d, true).forEach(function (f) { porNombre[f.desde] = f; });
    var archivos = [], personales = {};
    var TROZO = 256 * 1024;
    var p = 0, limite = 0;

    function trozo() {
      var fin = Math.min(d.tamano, limite + TROZO);
      var b = d.leer(limite, fin - limite);
      if (hayTexto(b)) { buscarPersonales(b, personales); }
      while (p < fin) {
        var s = d.leer(p, SECTOR);
        if (s.length < 48) { break; }
        var r = (s[0] | s[1] | s[2] | s[3] | s[4]) === 0 ? null : reconocer(d, p, s);
        if (r && !(d.propio && p < G.datos && esFat16(d))) {
          var previo = porNombre[p];
          var a = { desde: p, largo: r.largo, tipo: r.tipo, mime: r.mime, grupo: r.grupo, visible: visibles[p] || null,
            nombre: visibles[p] || (previo ? previo.nombre : 'archivo-' + (archivos.length + 1) + '.' + r.tipo), metodo: previo ? 'directorio' : 'firma' };
          archivos.push(a);
          aviso({ hallado: a, datos: r.largo <= 8 * 1024 * 1024 ? d.leer(p, r.largo).slice() : null });
          p += Math.ceil(r.largo / SECTOR) * SECTOR;
        } else {
          p += SECTOR;
        }
      }
      limite = fin;
      if (p < limite) { p = limite; }
      aviso({ hecho: limite / d.tamano });
    }
    return new Promise(function (listo) {
      (function seguir() {
        var t = Date.now();
        do { trozo(); } while (limite < d.tamano && !pausa && Date.now() - t < 120);
        if (limite < d.tamano) { setTimeout(seguir, pausa || 0); return; }
        Object.keys(personales).forEach(function (k) { delete personales[k].vistos; });
        listo({ archivos: archivos, personales: personales, sectores: Math.floor(d.tamano / SECTOR), milisegundos: Date.now() - inicio });
      })();
    });
  }

  // ===========================================================================
  // Borrado
  // ===========================================================================
  function porPartes(d, paso, pausa, hacer, aviso) {
    return new Promise(function (listo, mal) {
      var p = 0;
      (function seguir() {
        Promise.resolve(hacer(p, Math.min(paso, d.tamano - p))).then(function () {
          p += paso;
          aviso({ hecho: Math.min(1, p / d.tamano), hasta: Math.min(d.tamano, p) });
          if (p >= d.tamano) { listo(); } else { setTimeout(seguir, pausa); }
        }, mal);
      })();
    });
  }
  /** Limpiar (NIST Clear): una pasada de ceros en todos los sectores. */
  function limpiar(d, aviso, pausa) {
    return porPartes(d, 256 * 1024, pausa, function (p, n) { d.bytes.fill(0, p, p + n); }, aviso);
  }
  /** Purgar (NIST Purge, borrado criptográfico): se cifra todo con una clave al azar y la clave se destruye. */
  function purgar(d, aviso, pausa) {
    var sutil = raiz.crypto && raiz.crypto.subtle;
    if (!sutil) {   // fuera de localhost o https el navegador no deja cifrar: se sobrescribe con azar
      return porPartes(d, 64 * 1024, 0, function (p, n) { raiz.crypto.getRandomValues(d.bytes.subarray(p, p + n)); }, aviso).then(function () { return 'azar'; });
    }
    return sutil.generateKey({ name: 'AES-CTR', length: 256 }, false, ['encrypt']).then(function (clave) {
      return porPartes(d, 256 * 1024, pausa, function (p, n) {
        var contador = new Uint8Array(16);
        new DataView(contador.buffer).setUint32(8, p / 16);
        return sutil.encrypt({ name: 'AES-CTR', counter: contador, length: 64 }, clave, d.bytes.subarray(p, p + n)).then(function (cifrado) { d.bytes.set(new Uint8Array(cifrado), p); });
      }, aviso);
    }).then(function () { return 'aes'; });   // aquí la clave deja de existir: nadie la guardó y no se podía exportar
  }

  // ===========================================================================
  // Medidas
  // ===========================================================================
  var LN2 = Math.log(2);
  function medir(b) {
    var h = new Uint32Array(256), n = b.length, e = 0, chi = 0, texto = 0;
    for (var i = 0; i < n; i++) { h[b[i]]++; }
    var esperado = n / 256;
    for (i = 0; i < 256; i++) {
      if (h[i]) { var f = h[i] / n; e -= f * Math.log(f) / LN2; }
      chi += (h[i] - esperado) * (h[i] - esperado) / esperado;
      if (i === 9 || i === 10 || i === 13 || (i >= 32 && i < 127)) { texto += h[i]; }
    }
    return { entropia: e, chi: chi, ceros: h[0] / n, texto: texto / n };
  }
  /** Qué parece un bloque según sus bytes. Con 255 grados de libertad, el azar da un chi cuadrado cercano a 255. */
  function clasificar(m, sistema) {
    if (m.ceros === 1) { return 'vacio'; }
    if (sistema) { return 'sistema'; }
    if (m.entropia > 7.9 && m.chi < 360) { return 'azar'; }
    if (m.entropia > 6.6) { return 'foto'; }
    if (m.texto / (1 - m.ceros) > 0.8) { return 'texto'; }   // se mira solo lo que no es cero
    return 'foto';
  }
  function mapa(d, celdas) {
    var tam = d.tamano / celdas, salida = [], leer = d.leerSuelto || d.leer;
    var fat = d.propio && esFat16(d);
    for (var i = 0; i < celdas; i++) {
      var desde = Math.floor(i * tam);
      var m = medir(leer(desde, Math.min(8192, Math.ceil(tam))));
      salida.push({ clase: clasificar(m, fat && desde < G.datos), entropia: m.entropia, chi: m.chi, desde: desde });
    }
    return salida;
  }
  function azar(maximo) {
    var t = new Uint32Array(1), tope = Math.floor(4294967296 / maximo) * maximo;
    do { raiz.crypto.getRandomValues(t); } while (t[0] >= tope);
    return t[0] % maximo;
  }
  /**
   * Lee sectores al azar y cuenta cuántos tienen datos. Si ninguno tiene, con confianza C la parte del
   * disco con datos es menor que 1 − (1 − C)^(1/n).
   */
  function muestrear(d, cuantos) {
    var sectores = Math.floor(d.tamano / SECTOR), conDatos = 0, h = new Uint32Array(256), bytes = 0, leer = d.leerSuelto || d.leer;
    for (var i = 0; i < cuantos; i++) {
      var s = leer(azar(sectores) * SECTOR, SECTOR), lleno = false;
      for (var j = 0; j < s.length; j++) { h[s[j]]++; if (s[j]) { lleno = true; } }
      bytes += s.length;
      if (lleno) { conDatos++; }
    }
    var chi = 0, esperado = bytes / 256;
    for (i = 0; i < 256; i++) { chi += (h[i] - esperado) * (h[i] - esperado) / esperado; }
    return { cuantos: cuantos, sectores: sectores, conDatos: conDatos, chi: chi, pAzar: pChi(chi, 255),
      cota95: 1 - Math.pow(0.05, 1 / cuantos), cota99: 1 - Math.pow(0.01, 1 / cuantos) };
  }
  /** Probabilidad de que el azar dé un chi cuadrado así de grande (aproximación de Wilson-Hilferty). */
  function pChi(x, k) {
    var z = (Math.pow(x / k, 1 / 3) - (1 - 2 / (9 * k))) / Math.sqrt(2 / (9 * k));
    var t = 1 / (1 + 0.2316419 * Math.abs(z));
    var cola = 0.3989423 * Math.exp(-z * z / 2) * t * (0.3193815 + t * (-0.3565638 + t * (1.781478 + t * (-1.821256 + t * 1.330274))));
    return z > 0 ? cola : 1 - cola;
  }
  function huella(d) {
    var sutil = raiz.crypto && raiz.crypto.subtle;
    if (!sutil || !d.bytes) { return Promise.resolve(null); }
    return sutil.digest('SHA-256', d.bytes).then(function (h) {
      return Array.prototype.map.call(new Uint8Array(h), function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    });
  }

  raiz.Forense = {
    SECTOR: SECTOR, TOTAL: TOTAL, geometria: G, nuevoDisco: nuevoDisco, discoDeArchivo: discoDeArchivo, agregarArchivo: agregarArchivo,
    listar: listar, borrados: function (d) { return entradas(d, true); }, eliminar: eliminar, formatearRapido: formatearRapido, esFat16: esFat16,
    recuperar: recuperar, limpiar: limpiar, purgar: purgar, medir: medir, clasificar: clasificar, mapa: mapa, muestrear: muestrear, huella: huella,
    rutValido: rutValido, luhn: luhn, pChi: pChi, nombreCorto: nombreCorto, reconocer: reconocer
  };
})(typeof self !== 'undefined' ? self : this);
