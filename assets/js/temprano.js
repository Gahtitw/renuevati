// -- Lo mínimo que corre antes de dibujar la página.
/*
 * Se carga antes de dibujar la página (sin "defer"), por eso es mínimo.
 * 1. Marca que hay JavaScript: el CSS usa la clase "js" para plegar el menú del celular.
 * 2. Aplica el tamaño de letra que la persona eligió antes, para que no "salte" al cargar.
 * 3. Marca si no hay internet: el CSS esconde lo que no funcionaría (data-necesita-internet).
 */
(function () {
  var raiz = document.documentElement;
  raiz.classList.add('js');
  if (navigator.onLine === false) { raiz.classList.add('sin-internet'); }
  try {
    var nivel = localStorage.getItem('rti-letra');
    if (nivel === '1') { raiz.classList.add('letra-grande'); }
    if (nivel === '2') { raiz.classList.add('letra-mas-grande'); }
  } catch (e) { /* almacenamiento bloqueado: se sigue con el tamaño normal */ }
})();
