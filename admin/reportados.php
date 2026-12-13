<?php
// -- Lista de equipos reportados como robados o perdidos.
/**
 * A05 · Equipos reportados (CU-40, RF-66).
 * Lista de equipos denunciados como robados. Al agregar un reporte se compara
 * con los equipos en proceso; al dueño de un equipo retenido nunca se le dice
 * el motivo (RNF-08).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$v = ['serie_imei' => '', 'equipo_descrito' => '', 'origen' => '', 'n_denuncia' => '', 'fecha' => date('Y-m-d')];
$errores = [];

if (es_post()) {
    csrf_verificar();
    if (entrada('accion') === 'cerrar') {
        aviso(reporte_cerrar((int) ($_POST['id'] ?? 0)) ? 'exito' : 'error', 'Reporte cerrado: ya no se compara con los equipos que lleguen.');
        redirigir('admin/reportados.php');
    }
    foreach (array_keys($v) as $campo) {
        $v[$campo] = mb_substr(entrada($campo), 0, 150);
    }
    $resultado = reporte_agregar($v, $actor);
    $errores = $resultado['errores'];
    if (!$errores) {
        $mensaje = 'Reporte agregado. ';
        if ($resultado['retenidos'] > 0) {
            $mensaje .= $resultado['retenidos'] . ($resultado['retenidos'] === 1 ? ' equipo en planta coincide y quedó retenido' : ' equipos en planta coinciden y quedaron retenidos') . '; avisamos al supervisor. ';
        }
        if ($resultado['otros'] > 0) {
            $mensaje .= $resultado['otros'] . ($resultado['otros'] === 1 ? ' equipo coincide en otra etapa' : ' equipos coinciden en otra etapa') . ': búscalo por su serie para revisarlo.';
        }
        if ($resultado['retenidos'] + $resultado['otros'] === 0) {
            $mensaje .= 'Ningún equipo en proceso coincide por ahora. Si llega uno, se retendrá en la recepción.';
        }
        aviso($resultado['retenidos'] + $resultado['otros'] > 0 ? 'alerta' : 'exito', $mensaje);
        redirigir('admin/reportados.php');
    }
}

$buscar = mb_substr(entrada('buscar'), 0, 40);
$reportes = reportes_listar($buscar);

vista_interno_abrir(['titulo' => 'Equipos reportados', 'activa' => 'reportados']);
?>

<div class="titulo-pagina">
  <h1>Equipos reportados</h1>
</div>

<?= vista_ayuda_interna('adm-reportados') ?>

<div class="dos-columnas dos-columnas--lado">
  <section class="tarjeta" aria-label="Reportes">
    <form class="acciones" method="get" action="<?= e(url('admin/reportados.php')) ?>" role="search">
      <label class="solo-lectores" for="buscar-serie">Buscar por serie o IMEI</label>
      <input class="campo-chico" type="search" id="buscar-serie" name="buscar" maxlength="40" placeholder="Buscar por serie o IMEI" value="<?= e($buscar) ?>">
      <button class="boton boton--secundario boton--chico" type="submit">Buscar</button>
      <?php if ($buscar !== ''): ?><a href="<?= e(url('admin/reportados.php')) ?>">Ver todos</a><?php endif; ?>
    </form>

    <?php if (!$reportes): ?>
    <p class="tabla__vacia"><?= $buscar !== '' ? 'No hay reportes con esa serie.' : 'Todavía no hay equipos reportados.' ?></p>
    <?php else: ?>
    <div class="tabla-caja">
      <table class="tabla tabla--densa tabla--fichas">
        <thead><tr><th scope="col">Serie o IMEI</th><th scope="col">Origen</th><th scope="col">N° denuncia</th><th scope="col">Fecha</th><th scope="col">Estado</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($reportes as $r): ?>
          <tr>
            <td class="tabla__principal"><span class="codigo"><?= e($r['serie_imei']) ?></span><small><?= e($r['equipo_descrito'] ?? 'Sin descripción') ?></small></td>
            <td data-etiqueta="Origen"><?= e($r['origen']) ?></td>
            <td data-etiqueta="N° denuncia"><?= e($r['n_denuncia']) ?></td>
            <td data-etiqueta="Fecha"><?= e(fecha_cl($r['fecha'])) ?></td>
            <td>
              <?php if ($r['estado'] === 'cerrado'): ?><span class="estado estado--ok">Cerrado</span>
              <?php elseif ((int) $r['coincidencias'] > 0): ?><a class="estado estado--error" href="<?= e(url('interno/buscar.php?q=' . urlencode($r['serie_imei']))) ?>">Vigente · coincidencia</a>
              <?php else: ?><span class="estado">Vigente</span><?php endif; ?>
            </td>
            <td class="tabla__acciones">
              <?php if ($r['estado'] === 'vigente'): ?>
              <form method="post" action="<?= e(url('admin/reportados.php')) ?>">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="cerrar">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="boton boton--secundario boton--chico" type="submit">Cerrar<span class="solo-lectores"> el reporte de <?= e($r['serie_imei']) ?></span></button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <section class="tarjeta" aria-labelledby="agregar-titulo">
    <h2 id="agregar-titulo">Agregar reporte</h2>
    <form class="formulario" method="post" action="<?= e(url('admin/reportados.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="agregar">
      <?= vista_campo(['nombre' => 'serie_imei', 'etiqueta' => 'Serie o IMEI', 'valor' => $v['serie_imei'], 'error' => $errores['serie_imei'] ?? null,
          'atributos' => ['maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false']]) ?>
      <?= vista_campo(['nombre' => 'equipo_descrito', 'etiqueta' => 'Equipo descrito', 'valor' => $v['equipo_descrito'], 'error' => $errores['equipo_descrito'] ?? null, 'opcional' => true,
          'atributos' => ['maxlength' => 120, 'placeholder' => 'MacBook Air 13']]) ?>
      <?= vista_campo(['nombre' => 'origen', 'etiqueta' => 'Origen', 'valor' => $v['origen'], 'error' => $errores['origen'] ?? null,
          'atributos' => ['maxlength' => 80, 'placeholder' => 'Denuncia del dueño']]) ?>
      <?= vista_campo(['nombre' => 'n_denuncia', 'etiqueta' => 'N° de denuncia', 'valor' => $v['n_denuncia'], 'error' => $errores['n_denuncia'] ?? null,
          'atributos' => ['maxlength' => 30, 'autocomplete' => 'off']]) ?>
      <?= vista_campo(['nombre' => 'fecha', 'etiqueta' => 'Fecha de la denuncia', 'tipo' => 'date', 'valor' => $v['fecha'], 'error' => $errores['fecha'] ?? null,
          'atributos' => ['max' => date('Y-m-d')]]) ?>
      <button class="boton" type="submit">Agregar</button>
    </form>
    <p class="nota-chica">Al agregarlo se compara con los equipos en proceso. Los que están recibidos o por diagnosticar se retienen de inmediato; al dueño solo le aparece “En revisión”.</p>
  </section>
</div>

<?php vista_interno_cerrar();
