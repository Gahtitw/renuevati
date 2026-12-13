<?php
// -- Mis puntos: canjear, donar, mis canjes e historial.
/**
 * U05 · Mis puntos (CU-16, RF-27).
 * Saldo confirmado y, en pestañas, canjear, donar, los canjes hechos y el historial. Solo para cuentas de persona.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['persona']);
$id = (int) $actor['id'];

$saldo = puntos_saldo($id);
$recompensas = recompensas_activas(30);
$canjes = canjes_de_usuario($id);
$historial = puntos_historial($id);
$sin_puntos = equipos_sin_puntos($id);
$estados_equipo = ['funciona' => 'funciona', 'se_puede_reparar' => 'se puede reparar', 'solo_reciclaje' => 'solo reciclaje'];
$eco = eco_parametros();
$pedidos = pedidos_lista(['publicado'], 12);
$vistas = ['canjear' => ['Canjear', url('usuario/puntos.php')], 'donar' => ['Donar', url('usuario/puntos.php?ver=donar')],
    'canjes' => ['Mis canjes', url('usuario/puntos.php?ver=canjes')], 'historial' => ['Historial', url('usuario/puntos.php?ver=historial')]];
$ver = isset($vistas[$_GET['ver'] ?? '']) ? $_GET['ver'] : 'canjear';
// La próxima recompensa que aún no alcanza, para mostrar cuánto falta.
$proxima = null;
foreach ($recompensas as $r) {
    if ((int) $r['puntos'] > $saldo && (!$proxima || (int) $r['puntos'] < (int) $proxima['puntos'])) {
        $proxima = $r;
    }
}

vista_app_abrir(['titulo' => 'Mis puntos', 'activa' => 'puntos']);
?>

<div class="titulo-pagina">
  <h1>Mis puntos</h1>
</div>

<div class="saldo">
  <div>
    <span>Saldo confirmado</span>
    <strong><?= numero_cl($saldo) ?> <small>puntos</small></strong>
    <span>Valen $<?= numero_cl(puntos_a_pesos($saldo)) ?> en cualquier recompensa.</span>
  </div>
  <div>
    <?php if ($proxima): ?>
    <label class="saldo__proxima" for="progreso">Te faltan <?= numero_cl((int) $proxima['puntos'] - $saldo) ?> para “<?= e($proxima['nombre']) ?>”</label>
    <progress class="saldo__progreso" id="progreso" max="<?= (int) $proxima['puntos'] ?>" value="<?= max(0, $saldo) ?>"></progress>
    <?php endif; ?>
  </div>
</div>

<?php if ($sin_puntos): ?>
<details class="plegable">
  <summary><h2><?= count($sin_puntos) === 1 ? '1 equipo aún sin puntos' : count($sin_puntos) . ' equipos aún sin puntos' ?></h2> <small>Se suman cuando el técnico define su destino</small></summary>
  <div class="plegable__cuerpo">
    <table class="tabla">
      <tbody>
        <?php foreach ($sin_puntos as $q): ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('usuario/equipo.php?id=' . (int) $q['id'])) ?>"><?= e($q['nombre']) ?></a><small>Entre <?= numero_cl(puntos_minimo($q, 'solo_reciclaje')) ?> (si se recicla) y <?= numero_cl(puntos_minimo($q, 'funciona')) ?> o más (si funciona)</small></td>
          <td class="tabla__acciones"><span class="estado estado--<?= e($q['estado'] === 'declarado' ? 'alerta' : estado_tipo($q['estado'])) ?>"><?= e(estado_texto($q['estado'])) ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p>Recibes el <?= (int) $eco['parte'] ?>&nbsp;% de lo que vale, y nunca menos que lo que aparece aquí.</p>
  </div>
</details>
<?php endif; ?>

<?= vista_pestanas('Mis puntos', $vistas, $ver) ?>

<?php if ($ver === 'canjear'): ?>
<section class="bloque" aria-labelledby="canjear-titulo">
  <h2 class="solo-lectores" id="canjear-titulo">Canjea tus puntos</h2>
  <?php if (!$recompensas): ?>
  <p>Por ahora no hay recompensas disponibles. Tus puntos siguen guardados.</p>
  <?php else: ?>
  <ul class="catalogo">
    <?php foreach ($recompensas as $r): $falta = (int) $r['puntos'] - $saldo; ?>
    <li>
      <span class="catalogo__foto"><?php if ($r['foto']): ?><img src="<?= e(url($r['foto'])) ?>" alt="" loading="lazy"><?php else: ?><?= icono($r['icono']) ?><?php endif; ?></span>
      <div class="catalogo__cuerpo">
      <strong><?= e($r['nombre']) ?></strong>
      <p><?= e($r['descripcion']) ?></p>
      <div class="catalogo__pie">
        <span class="catalogo__precio"><?= numero_cl($r['puntos']) ?> <small>puntos · $<?= numero_cl(puntos_a_pesos((int) $r['puntos'])) ?></small></span>
        <?php if ($falta <= 0): ?>
        <a class="boton boton--chico" href="<?= e(url('usuario/canjear.php?recompensa=' . (int) $r['id'])) ?>">Canjear<span class="solo-lectores"> <?= e($r['nombre']) ?></span></a>
        <?php else: ?>
        <span class="catalogo__falta">Te faltan <?= numero_cl($falta) ?> puntos</span>
        <?php endif; ?>
      </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php elseif ($ver === 'donar'): ?>
<section class="tarjeta" aria-labelledby="donar-titulo">
  <h2 class="solo-lectores" id="donar-titulo">Dona tus puntos</h2>
  <p>Pagan la reparación de los equipos que van a una escuela, una junta de vecinos u otra organización.</p>
  <?php if (!$pedidos): ?><p>Hoy no hay pedidos abiertos.</p><?php endif; ?>
  <ul class="donar-puntos">
    <?php foreach ($pedidos as $p): ?>
    <li>
      <div><a href="<?= e(url('comunidad.php?pedido=' . (int) $p['id'])) ?>"><?= e($p['organizacion']) ?></a><small><?= e($p['comuna']) ?> · <?= (int) $p['faltan'] === 1 ? 'le falta 1 equipo' : 'le faltan ' . numero_cl($p['faltan']) . ' equipos' ?></small></div>
      <a class="boton boton--secundario boton--chico" href="<?= e(url('usuario/aportar.php?pedido=' . (int) $p['id'])) ?>">Donar puntos<span class="solo-lectores"> a <?= e($p['organizacion']) ?></span></a>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<?php elseif ($ver === 'canjes'): ?>
<section class="tarjeta" aria-labelledby="canjes-titulo">
  <h2 class="solo-lectores" id="canjes-titulo">Mis canjes</h2>
  <p><?= $canjes ? 'Muestra el código en el comercio para recibir tu recompensa.' : 'Todavía no canjeas nada.' ?></p>
  <ul class="cupones">
    <?php foreach ($canjes as $c): ?>
    <li<?= $c['estado'] !== 'emitido' ? ' class="usado"' : '' ?>>
      <strong><a href="<?= e(url('usuario/canje.php?id=' . (int) $c['id'])) ?>"><?= e($c['recompensa_nombre']) ?></a></strong>
      <span class="codigo"><?= e($c['codigo']) ?></span>
      <small><?= e(fecha_cl($c['creado_en'])) ?>, <?= numero_cl($c['puntos']) ?> puntos.
        <?= match ($c['estado']) { 'usado' => 'Ya usado.', 'anulado' => 'Anulado: los puntos volvieron a tu saldo.', default => 'Disponible para usar.' } ?></small>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<?php else: ?>
<section class="tarjeta" aria-labelledby="historial-titulo">
  <h2 class="solo-lectores" id="historial-titulo">Historial</h2>
  <?php if (!$historial): ?>
  <p>Todavía no tienes movimientos. Declara un equipo eligiendo “Ganar puntos” y aparecerá aquí cuando el técnico lo revise.</p>
  <?php else: ?>
  <table class="tabla">
    <thead><tr><th scope="col">Fecha</th><th scope="col">Detalle</th><th scope="col" class="tabla__numero">Puntos</th></tr></thead>
    <tbody>
      <?php foreach ($historial as $m): ?>
      <tr>
        <td><?= e(fecha_cl($m['fecha'])) ?></td>
        <td class="tabla__principal">
          <?php if ($m['tipo'] === 'equipo'): ?>
          <a href="<?= e(url('usuario/equipo.php?id=' . (int) $m['equipo_id'])) ?>"><?= e($m['detalle']) ?></a>
          <small>Equipo entregado<?= isset($estados_equipo[$m['nota']]) ? ': ' . e($estados_equipo[$m['nota']]) : '' ?><?= ($porque = puntos_explicacion($m)) !== '' ? '. ' . e(ucfirst($porque)) . '.' : '' ?></small>
          <?php elseif ($m['tipo'] === 'aporte'): ?>
          <a href="<?= e(url('comunidad.php?pedido=' . (int) $m['nota'])) ?>"><?= e($m['detalle']) ?></a><small>Puntos donados</small>
          <?php else: ?>
          <?= e($m['detalle']) ?><small>Canje</small>
          <?php endif; ?>
        </td>
        <td class="tabla__numero <?= $m['puntos'] < 0 ? 'tabla__numero--resta' : 'tabla__numero--suma' ?>"><?= $m['puntos'] < 0 ? '−' : '+' ?><?= numero_cl(abs((int) $m['puntos'])) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php vista_app_cerrar(['activa' => 'puntos']);
