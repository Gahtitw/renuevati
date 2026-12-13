<?php
// -- Registro de actividad: todo lo que pasó, encadenado para que nadie pueda cambiarlo sin que se note.
/**
 * A06 · Registro de actividad (CU-33, RF-68, RNF-10).
 * Solo lectura: no existe ninguna acción para editar ni borrar el registro.
 * Se puede filtrar y exportar a CSV. Lo ven el administrador y el supervisor.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador', 'supervisor']);

$filtros = [
    'quien'  => mb_substr(entrada('quien'), 0, 20),
    'accion' => mb_substr(entrada('accion'), 0, 60),
    'desde'  => mb_substr(entrada('desde'), 0, 10),
    'hasta'  => mb_substr(entrada('hasta'), 0, 10),
];
$consulta = http_build_query(array_filter($filtros, fn ($x) => $x !== ''));

// --- Exportar a CSV: mismas filas que el filtro, hasta 5.000 ---
if (isset($_GET['exportar'])) {
    [$filas] = registro_consultar($filtros, 5000);
    actividad('exporto_registro', 'sistema', null, null, count($filas) . ' filas');

    // Una celda que empieza con = + - o @ se podría ejecutar como fórmula al abrirla en Excel: se le antepone un apóstrofo.
    $seguro = fn (?string $t): string => preg_match('/^[=+\-@]/', (string) $t) ? "'" . $t : (string) $t;

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="registro-actividad-' . date('Y-m-d') . '.csv"');
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");
    fputcsv($salida, ['Fecha y hora', 'Quién', 'Rol', 'Acción', 'Sobre', 'Antes', 'Después', 'IP'], ';', '"', '');
    foreach ($filas as $f) {
        [$nombre, $rol] = registro_actor($f);
        fputcsv($salida, array_map($seguro, [fecha_hora_cl($f['creado_en']), $nombre, $rol, accion_nombre($f['accion']),
            registro_objeto($f), $f['antes'], $f['despues'], $f['ip']]), ';', '"', '');
    }
    fclose($salida);
    exit;
}

const REGISTRO_POR_PAGINA = 20;
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
[$filas, $total] = registro_consultar($filtros, REGISTRO_POR_PAGINA, ($pagina - 1) * REGISTRO_POR_PAGINA);
$paginas = max(1, (int) ceil($total / REGISTRO_POR_PAGINA));

// Integridad: se sellan los movimientos pendientes y se recalcula toda la cadena (toma milisegundos).
registro_sellar_seguro();
$cadena = registro_verificar();
$roto_id = $cadena['roto']['id'] ?? null;

// Prueba en memoria: qué pasaría si alguien cambiara un movimiento.
$probar = max(0, (int) ($_GET['probar'] ?? 0));
$prueba = $probar > 0 ? registro_simular($probar) : null;

$trabajadores = bd_filas('SELECT id, nombre FROM trabajador ORDER BY nombre');
$acciones = array_column(bd_filas('SELECT DISTINCT accion FROM registro_actividad ORDER BY accion'), 'accion');
$estados = array_map(fn ($e) => $e[0], ESTADOS_USUARIO);

vista_interno_abrir(['titulo' => 'Registro de actividad', 'activa' => 'registro']);
?>

<div class="titulo-pagina">
  <h1>Registro de actividad</h1>
  <a class="boton boton--secundario" href="<?= e(url('admin/registro.php?exportar=1' . ($consulta ? '&' . $consulta : ''))) ?>"><?= icono('download') ?> Exportar CSV</a>
</div>

<?= vista_ayuda_interna('registro') ?>

<?php if ($cadena['roto']): $r = $cadena['roto']; ?>
<?= vista_aviso('error', '<strong>Se detectó una alteración en el registro.</strong> El movimiento N° ' . numero_cl($r['secuencia'])
    . ($r['motivo'] === 'falta' ? ' ya no está: fue borrado directamente en la base de datos.' : ' (' . e(fecha_hora_cl($r['creado_en'])) . ', ' . e(accion_nombre($r['accion'])) . ') no coincide con su sello: fue modificado directamente en la base de datos.')
    . ' Revisa quién tuvo acceso a la base y compáralo con el último respaldo.') ?>
<?php else: ?>
<?= vista_aviso('exito', '<strong>Registro íntegro.</strong> Los ' . numero_cl($cadena['total']) . ' movimientos están encadenados (SHA-256) y ninguno fue modificado ni borrado. Huella: <span class="codigo">' . e(substr($cadena['huella'], 0, 16)) . '…</span>') ?>
<?php endif; ?>

<details class="tarjeta prueba-cadena" id="prueba"<?= $probar ? ' open' : '' ?>>
  <summary><?= icono('link-45deg') ?> ¿Y si alguien cambiara un movimiento en la base? Pruébalo</summary>
  <p>Se hace con una copia en memoria: no cambia nada de verdad.</p>
  <form class="formulario formulario--linea" method="get" action="<?= e(url('admin/registro.php')) ?>#prueba">
    <?= vista_campo(['nombre' => 'probar', 'etiqueta' => 'Movimiento N°', 'tipo' => 'number', 'valor' => (string) ($probar ?: max(1, (int) floor($cadena['total'] / 2))), 'atributos' => ['min' => 1, 'max' => $cadena['total']]]) ?>
    <button class="boton boton--secundario" type="submit">Simular el cambio</button>
  </form>
  <?php if ($probar && !$prueba): ?>
  <?= vista_aviso('alerta', 'No existe ese movimiento.') ?>
  <?php elseif ($prueba): ?>
  <ol class="prueba-cadena__pasos">
    <li><strong>Cambian el movimiento N° <?= numero_cl($probar) ?></strong> (<?= e(accion_nombre($prueba['fila']['accion'])) ?>, <?= e(fecha_hora_cl($prueba['fila']['creado_en'])) ?>): de «<?= e(recortar($prueba['antes'] === '' ? 'vacío' : $prueba['antes'], 60)) ?>» a «<?= e(recortar($prueba['alterado'], 70)) ?>».
      <span class="prueba-cadena__mal"><?= icono('x-octagon-fill') ?> Se detecta: el N° <?= numero_cl($prueba['simple']['secuencia'] ?? 0) ?> ya no calza con su sello.</span></li>
    <li><strong>Además recalculan su sello</strong> para esconderlo.
      <?php if ($prueba['rehecho']): ?><span class="prueba-cadena__mal"><?= icono('x-octagon-fill') ?> Se detecta igual: el N° <?= numero_cl($prueba['rehecho']['secuencia']) ?> ya no calza con el anterior.</span>
      <?php else: ?><span class="prueba-cadena__mal"><?= icono('x-octagon-fill') ?> Es el último, así que nada lo sigue, pero cambia la huella de la cadena.</span><?php endif; ?></li>
    <li><strong>Tendrían que rehacer los <?= numero_cl($prueba['siguientes']) ?> que siguen</strong>, y la huella final sería otra.
      <span><span class="codigo"><?= e(substr($prueba['huella'], 0, 20)) ?>…</span> pasaría a <span class="codigo"><?= e(substr($prueba['huella_falsa'], 0, 20)) ?>…</span>. Los pasaportes ya emitidos guardan su sello y no calzarían.</span></li>
  </ol>
  <?php endif; ?>
</details>

<details class="plegable"<?= $consulta ? ' open' : '' ?>>
  <summary><h2>Filtrar</h2> <small><?= $consulta ? 'Con filtros' : 'Por persona, acción o fecha' ?></small></summary>
  <div class="plegable__cuerpo">
  <form class="formulario formulario--ancho" method="get" action="<?= e(url('admin/registro.php')) ?>">
    <div class="rejilla-filtros">
      <div class="campo">
        <label for="campo-quien">Trabajador o usuario</label>
        <select id="campo-quien" name="quien">
          <option value="">Todos</option>
          <option value="usuarios"<?= $filtros['quien'] === 'usuarios' ? ' selected' : '' ?>>Personas y empresas</option>
          <option value="sistema"<?= $filtros['quien'] === 'sistema' ? ' selected' : '' ?>>Sistema</option>
          <?php foreach ($trabajadores as $t): ?>
          <option value="t<?= (int) $t['id'] ?>"<?= $filtros['quien'] === 't' . $t['id'] ? ' selected' : '' ?>><?= e($t['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="campo">
        <label for="campo-accion">Acción</label>
        <select id="campo-accion" name="accion">
          <option value="">Todas</option>
          <?php foreach ($acciones as $a): ?>
          <option value="<?= e($a) ?>"<?= $filtros['accion'] === $a ? ' selected' : '' ?>><?= e(accion_nombre($a)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?= vista_campo(['nombre' => 'desde', 'etiqueta' => 'Desde', 'tipo' => 'date', 'valor' => $filtros['desde'], 'opcional' => true]) ?>
      <?= vista_campo(['nombre' => 'hasta', 'etiqueta' => 'Hasta', 'tipo' => 'date', 'valor' => $filtros['hasta'], 'opcional' => true]) ?>
    </div>
    <div class="fila-botones">
      <button class="boton boton--secundario" type="submit">Filtrar</button>
      <?php if ($consulta): ?><a href="<?= e(url('admin/registro.php')) ?>">Quitar filtros</a><?php endif; ?>
      <span class="nota-chica"><?= numero_cl($total) ?> <?= $total === 1 ? 'registro' : 'registros' ?></span>
    </div>
  </form>
  </div>
</details>

<section class="tarjeta" aria-label="Registros">
  <?php if (!$filas): ?>
  <p class="tabla__vacia">No hay registros con esos filtros.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Fecha y hora</th><th scope="col">Quién</th><th scope="col">Acción</th><th scope="col">Sobre</th><th scope="col">Antes → después</th><th scope="col">IP</th></tr></thead>
      <tbody>
        <?php foreach ($filas as $f): [$nombre, $rol] = registro_actor($f);
            // En los cambios de estado se muestran los nombres de los estados, no sus claves internas.
            $antes = $f['accion'] === 'cambio_estado' ? ($estados[$f['antes']] ?? $f['antes']) : $f['antes'];
            $despues = $f['accion'] === 'cambio_estado' ? ($estados[$f['despues']] ?? $f['despues']) : $f['despues']; ?>
        <tr<?= $roto_id !== null && (int) $f['id'] === $roto_id ? ' class="fila-alterada"' : '' ?>>
          <td data-etiqueta="Fecha"><?= e(fecha_hora_cl($f['creado_en'])) ?><?= $f['secuencia'] !== null ? '<small class="sello-cadena" title="Sello SHA-256 de este movimiento">' . ((int) $f['id'] === $roto_id ? icono('exclamation-triangle-fill') . ' alterado · ' : '') . '#' . e((string) $f['secuencia']) . ' · ' . e(substr((string) $f['hash'], 0, 8)) . '</small>' : '' ?></td>
          <td class="tabla__principal"><?= e($nombre) ?><small><?= e($rol) ?></small></td>
          <td data-etiqueta="Acción"><?= e(accion_nombre($f['accion'])) ?></td>
          <td data-etiqueta="Sobre"><?= e(registro_objeto($f)) ?></td>
          <td data-etiqueta="Cambio" class="registro__cambio"><?php // Las huellas SHA-256 se acortan: completas están en el CSV.
            $corto = fn (?string $x): string => e(str_starts_with((string) $x, 'sha256:') ? substr((string) $x, 0, 23) . '…' : (string) $x); ?><?= $antes !== null || $despues !== null ? $corto($antes) . ($antes !== null && $despues !== null ? ' → ' : '') . $corto($despues) : '' ?></td>
          <td data-etiqueta="IP"><span class="codigo"><?= e($f['ip'] ?? '') ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?= vista_paginas($pagina, $paginas, url('admin/registro.php?' . ($consulta ? $consulta . '&' : '') . 'pagina='), 'Páginas del registro') ?>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
