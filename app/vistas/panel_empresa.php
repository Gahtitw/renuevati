<?php
// -- El bloque del panel de una empresa: sus retiros y su sello.
/**
 * Bloque propio del panel de empresa (U01e, RF-30). Muestra los retiros en curso y deja en $sello la tarjeta del
 * sello, que usuario/panel.php pone en la columna del lado. Ya viene cargada la cuenta en $cuenta.
 */
$solicitudes = array_filter(solicitudes_retiro_de_empresa((int) $cuenta['id']), fn ($s) => in_array($s['estado'], ['pendiente', 'programada'], true));
$tiene_sello = empresa_tiene_sello($cuenta);
$codigo_sello = '<a href="' . url_absoluta('empresas.php') . '">' . "\n"
    . '  <img src="sello-empresa-donante-renuevati.svg" alt="Empresa donante RenuevaTI" width="150">' . "\n" . '</a>';
?>
<?php if ($solicitudes): ?>
<section class="tarjeta" aria-labelledby="retiros-titulo">
  <h2 id="retiros-titulo">Retiros en curso</h2>
  <table class="tabla tabla--fichas">
    <thead><tr><th scope="col">Entrega</th><th scope="col">Equipos</th><th scope="col">Fecha</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
    <tbody>
      <?php foreach ($solicitudes as $s): ?>
      <tr>
        <td class="tabla__principal"><span class="codigo"><?= e($s['entrega']) ?></span><small><?= e($s['direccion']) ?></small></td>
        <td data-etiqueta="Equipos"><?= (int) $s['equipos'] ?></td>
        <td><?= $s['estado'] === 'programada' && $s['fecha_programada']
            ? '<span class="estado estado--proceso">Programado: ' . e(fecha_cl($s['fecha_programada'])) . '</span>'
            : '<span class="estado estado--alerta">Por programar</span><small>Prefieres ' . e(fecha_cl($s['fecha_preferida_1'])) . ($s['fecha_preferida_2'] ? ' o ' . e(fecha_cl($s['fecha_preferida_2'])) : '') . '</small>' ?></td>
        <td class="tabla__acciones">
          <?php if ($s['estado'] === 'pendiente'): ?>
          <a class="enlace-peligro" href="<?= e(url('usuario/cancelar-retiro.php?solicitud=' . (int) $s['id'])) ?>">Cancelar<span class="solo-lectores"> la solicitud de la entrega <?= e($s['entrega']) ?></span></a>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php ob_start(); ?>
<section class="tarjeta" aria-labelledby="sello-titulo">
  <h2 id="sello-titulo">Tu sello</h2>
  <?php if ($tiene_sello): ?>
  <div class="sello-fila">
    <img class="sello" src="<?= e(url('usuario/sello.php')) ?>" alt="Sello Empresa donante RenuevaTI" width="96" height="96">
    <a class="boton boton--secundario boton--chico" href="<?= e(url('usuario/sello.php?descargar=1')) ?>"><?= icono('download') ?> Descargar</a>
  </div>
  <details class="sello__codigo">
    <summary>Cómo ponerlo en tu sitio web</summary>
    <p>Sube el archivo del sello a tu sitio y pega este código donde quieras mostrarlo.</p>
    <pre><code><?= e($codigo_sello) ?></code></pre>
  </details>
  <?php else: ?>
  <p>Estará disponible cuando recibamos en la planta tu primer equipo donado.</p>
  <?php endif; ?>
</section>
<?php $sello = ob_get_clean();
