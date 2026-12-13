<?php
// -- Panel del administrador: las cifras del periodo y lo que pasa ahora mismo.
/**
 * A01 · Panel de impacto (CU-34, RF-62).
 * Cifras del periodo elegido, equipos recibidos por mes, destinos y estados de hoy.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);

$meses = impacto_meses_disponibles();
$periodo = in_array($_GET['periodo'] ?? '', $meses, true) ? $_GET['periodo'] : '';
$cifras = impacto_periodo($periodo);
$por_mes = impacto_por_mes(6);
$estados = impacto_estados_hoy();
$pendientes = admin_pendientes();
// Panel en vivo: lo último que pasó y desde dónde seguir escuchando (admin/en-vivo.php).
$vivo = en_vivo_cifras();
$recientes = en_vivo_recientes(5);
$marca = en_vivo_marca_actual();

$comunidad = comunidad_cifras();

$nombres_destino = ['reacondicionar_donar' => 'Reacondicionar y donar', 'vender' => 'Vender', 'reciclar' => 'Reciclar'];
$destinos = array_fill_keys(array_keys($nombres_destino), 0);
foreach ($cifras['destinos'] as $d) {
    $destinos[$d['tipo']] = (int) $d['n'];
}
$total_destinos = max(1, array_sum($destinos));

// Medidas del gráfico de barras (en unidades del dibujo SVG).
$maximo = max(1, max($por_mes));
$ancho_barra = 56;
$separacion = 34;
$alto_util = 138;
$abreviados = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

vista_interno_abrir(['titulo' => 'Panel', 'activa' => 'panel']);
?>

<div class="titulo-pagina">
  <h1>Panel</h1>
  <form class="selector-periodo" method="get" action="<?= e(url('admin/panel.php')) ?>">
    <label for="periodo" class="solo-lectores">Periodo</label>
    <select id="periodo" name="periodo">
      <option value="">Todo el tiempo</option>
      <?php foreach ($meses as $m): ?>
      <option value="<?= e($m) ?>"<?= $periodo === $m ? ' selected' : '' ?>><?= e(mes_nombre($m)) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="boton boton--secundario boton--chico" type="submit">Ver</button>
  </form>
</div>

<?= vista_ayuda_interna('adm-panel') ?>

<?php if ($pendientes['empresas'] > 0 || $pendientes['logistica'] > 0 || $pendientes['comunidad'] > 0): ?>
<?= vista_aviso('alerta', '<strong>Tienes trabajo pendiente.</strong> '
    . ($pendientes['empresas'] > 0 ? '<a href="' . e(url('admin/empresas.php')) . '">' . $pendientes['empresas'] . ($pendientes['empresas'] === 1 ? ' empresa por revisar' : ' empresas por revisar') . '</a>. ' : '')
    . ($pendientes['comunidad'] > 0 ? '<a href="' . e(url('admin/comunidad.php')) . '">' . $pendientes['comunidad'] . ($pendientes['comunidad'] === 1 ? ' pedido de la comunidad por revisar' : ' pedidos de la comunidad por revisar') . '</a>. ' : '')
    . ($pendientes['logistica'] > 0 ? '<a href="' . e(url('admin/logistica.php')) . '">' . $pendientes['logistica'] . ($pendientes['logistica'] === 1 ? ' retiro por programar' : ' retiros por programar') . '</a>.' : '')) ?>
<?php endif; ?>

<dl class="kpis">
  <div class="kpi"><dt>Kilos recibidos</dt><dd><?= numero_cl($cifras['kilos']) ?></dd></div>
  <div class="kpi"><dt>Equipos recibidos</dt><dd><?= numero_cl($cifras['recibidos']) ?></dd></div>
  <div class="kpi"><dt>Certificados emitidos</dt><dd><?= numero_cl($cifras['certificados']) ?></dd></div>
  <div class="kpi"><dt>Equipos donados</dt><dd><?= numero_cl($cifras['donados']) ?></dd></div>
</dl>
<p class="subtitulo"><?= $periodo === '' ? 'De todo el tiempo.' : 'De ' . e(mb_strtolower(mes_nombre($periodo))) . '.' ?> A la comunidad llegaron <a href="<?= e(url('admin/comunidad.php')) ?>"><?= $comunidad['equipos'] === 1 ? '1 equipo' : numero_cl($comunidad['equipos']) . ' equipos' ?></a>, que usan <?= numero_cl($comunidad['personas']) ?> personas.</p>

<section class="tarjeta en-vivo" aria-labelledby="en-vivo-titulo" data-en-vivo
         data-url="<?= e(url('admin/en-vivo.php?desde=' . $marca[0] . '-' . $marca[1])) ?>">
  <div class="tarjeta__cabeza">
    <h2 id="en-vivo-titulo">Ahora mismo</h2>
    <p class="en-vivo__estado" data-en-vivo-estado><span class="en-vivo__punto" aria-hidden="true"></span> <span data-en-vivo-texto>Conectando…</span></p>
  </div>
  <div class="en-vivo__cuerpo">
    <dl class="en-vivo__cifras">
      <?php foreach (['movimientos_hoy' => 'Movimientos hoy', 'en_planta' => 'Equipos en planta', 'certificados_hoy' => 'Certificados hoy', 'puntos_retiro' => 'Puntos por retirar'] as $clave => $texto): ?>
      <div><dt><?= e($texto) ?></dt><dd data-cifra="<?= e($clave) ?>"><?= e($vivo[$clave]) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <ol class="en-vivo__lista" aria-label="Últimos movimientos" aria-live="polite" data-en-vivo-lista>
      <?php foreach ($recientes as $evento): ?>
      <li class="en-vivo__evento en-vivo__evento--<?= e($evento['tono']) ?>">
        <span class="en-vivo__icono"><?= icono($evento['icono']) ?></span>
        <div><strong><?= e($evento['quien']) ?></strong> <?= e($evento['texto']) ?><small><?= e($evento['detalle']) ?></small></div>
        <time><?= e($evento['hora']) ?></time>
      </li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

<div class="dos-columnas dos-columnas--lado">
  <section class="tarjeta" aria-labelledby="meses-titulo">
    <h2 id="meses-titulo">Equipos recibidos por mes</h2>
    <svg class="grafico" viewBox="0 0 <?= count($por_mes) * ($ancho_barra + $separacion) + 10 ?> 222" role="img"
         aria-label="Equipos recibidos en los últimos <?= count($por_mes) ?> meses: <?= e(implode(', ', array_map(fn ($m, $n) => $abreviados[(int) substr($m, 5) - 1] . ' ' . $n, array_keys($por_mes), $por_mes))) ?>">
      <line x1="0" y1="180" x2="<?= count($por_mes) * ($ancho_barra + $separacion) + 10 ?>" y2="180"/>
      <?php $i = 0; foreach ($por_mes as $mes => $n):
          $alto = (int) round($n / $maximo * $alto_util);
          $x = 10 + $i * ($ancho_barra + $separacion); ?>
      <rect<?= $mes === date('Y-m') ? ' class="actual"' : '' ?> x="<?= $x ?>" y="<?= 180 - $alto ?>" width="<?= $ancho_barra ?>" height="<?= max(1, $alto) ?>" rx="3"/>
      <text class="grafico__valor" x="<?= $x + $ancho_barra / 2 ?>" y="<?= 180 - $alto - 9 ?>" text-anchor="middle"><?= $n ?></text>
      <text x="<?= $x + $ancho_barra / 2 ?>" y="210" text-anchor="middle"><?= $abreviados[(int) substr($mes, 5) - 1] ?> <?= substr($mes, 2, 2) ?></text>
      <?php $i++; endforeach; ?>
    </svg>
  </section>

  <section class="tarjeta" aria-labelledby="destinos-titulo">
    <h2 id="destinos-titulo">Equipos por destino</h2>
    <?php if (array_sum($destinos) === 0): ?>
    <p>Todavía no hay destinos confirmados en este periodo.</p>
    <?php else: ?>
    <ul class="barras">
      <?php foreach ($destinos as $tipo => $n): ?>
      <li>
        <div class="barras__dato"><span><?= e($nombres_destino[$tipo]) ?></span><strong><?= $n ?> (<?= (int) round($n / $total_destinos * 100) ?> %)</strong></div>
        <progress value="<?= $n ?>" max="<?= $total_destinos ?>"><?= $n ?></progress>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>

<section class="tarjeta" aria-labelledby="estados-titulo">
  <h2 id="estados-titulo">Dónde están los equipos hoy</h2>
  <dl class="kpis">
    <?php foreach (['declarado' => 'Declarados', 'en_punto_acopio' => 'En punto de acopio', 'en_traslado' => 'En traslado', 'por_diagnosticar' => 'Por diagnosticar',
        'por_borrar' => 'Por borrar', 'por_definir_destino' => 'Por definir destino', 'con_destino' => 'Con destino', 'retenido' => 'Retenidos'] as $estado => $texto): ?>
    <div class="kpi"><dt><?= e($texto) ?></dt><dd><?= numero_cl($estados[$estado] ?? 0) ?></dd></div>
    <?php endforeach; ?>
  </dl>
</section>

<?php vista_interno_cerrar(['scripts' => ['en-vivo.js']]);
