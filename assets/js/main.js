/* RenuevaTI · main.js */

/* ---- Sidebar móvil ---- */
function toggleSidebar() {
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebar-overlay');
  if (!sidebar) return;
  const abierta = sidebar.classList.toggle('abierta');
  if (overlay) overlay.classList.toggle('visible', abierta);
  document.body.style.overflow = abierta ? 'hidden' : '';
}

function cerrarSidebar() {
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebar-overlay');
  if (sidebar) sidebar.classList.remove('abierta');
  if (overlay) overlay.classList.remove('visible');
  document.body.style.overflow = '';
}

/* Cerrar sidebar con Escape */
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') cerrarSidebar();
});

/* ---- Pills de categoría → mostrar/ocultar campo cuenta ---- */
document.addEventListener('DOMContentLoaded', function () {
  const categoriaPills = document.querySelectorAll('input[name="categoria_id"]');
  if (categoriaPills.length === 0) return;

  /* IDs de categorías que piden la pregunta de cuenta iCloud/Google.
     Se leen del atributo data-pide-cuenta de cada pill. */
  function actualizarPreguntaCuenta() {
    const seleccionado = document.querySelector('input[name="categoria_id"]:checked');
    const panelCuenta  = document.getElementById('panel-cuenta');
    if (!panelCuenta) return;

    if (seleccionado && seleccionado.dataset.pideCuenta === '1') {
      panelCuenta.hidden = false;
      panelCuenta.querySelectorAll('input, select').forEach(el => {
        if (el.dataset.required) el.required = true;
      });
    } else {
      panelCuenta.hidden = true;
      panelCuenta.querySelectorAll('input, select').forEach(el => el.required = false);
    }
  }

  categoriaPills.forEach(p => p.addEventListener('change', actualizarPreguntaCuenta));
  actualizarPreguntaCuenta();
});

/* ---- Agregar más equipos en declarar.php ---- */
(function () {
  const btnAgregar = document.getElementById('btn-agregar-equipo');
  const contenedor = document.getElementById('equipos-contenedor');
  if (!btnAgregar || !contenedor) return;

  let total = contenedor.querySelectorAll('.equipo-card').length;

  btnAgregar.addEventListener('click', function () {
    total++;
    const plantilla = document.getElementById('equipo-tpl');
    if (!plantilla) return;
    const nuevo = plantilla.content.cloneNode(true);

    // Reemplazar índice en names e ids
    nuevo.querySelectorAll('[name]').forEach(el => {
      el.name = el.name.replace('[0]', '[' + (total - 1) + ']');
      if (el.id) el.id = el.id.replace('_0', '_' + (total - 1));
    });
    nuevo.querySelectorAll('[for]').forEach(el => {
      if (el.htmlFor) el.htmlFor = el.htmlFor.replace('_0', '_' + (total - 1));
    });
    nuevo.querySelectorAll('[data-idx]').forEach(el => {
      el.textContent = 'Equipo ' + total;
    });

    contenedor.appendChild(nuevo);

    // Re-enlazar listeners de cuenta
    contenedor.querySelectorAll('input[name$="[categoria_id]"]').forEach(p => {
      p.addEventListener('change', function () {
        const panelCuenta = this.closest('.equipo-card').querySelector('.panel-cuenta');
        if (!panelCuenta) return;
        panelCuenta.hidden = this.dataset.pideCuenta !== '1';
      });
    });
  });

  // Eliminar equipo
  document.addEventListener('click', function (e) {
    if (e.target.classList.contains('btn-eliminar-equipo')) {
      const card = e.target.closest('.equipo-card');
      if (card && contenedor.querySelectorAll('.equipo-card').length > 1) {
        card.remove();
        total--;
        // Renumerar
        contenedor.querySelectorAll('.equipo-num').forEach((el, i) => {
          el.textContent = 'Equipo ' + (i + 1);
        });
      }
    }
  });
})();

/* ---- Vista previa del sticker escaneado ---- */
(function () {
  const inputSticker = document.getElementById('codigo_sticker');
  const prevSticker  = document.getElementById('preview-sticker');
  if (!inputSticker || !prevSticker) return;

  inputSticker.addEventListener('input', function () {
    const val = this.value.trim().toUpperCase();
    prevSticker.textContent = val ? 'RTI-ST-' + val : '';
    prevSticker.style.display = val ? 'inline' : 'none';
  });
})();
