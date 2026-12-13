<?php
// -- El supervisor aprueba o rechaza lo que pidió el técnico (precios altos, ajustes grandes, pérdidas).
/**
 * S01 · Aprobaciones (CU-31, RF-61).
 * Solicitudes de los técnicos por un ajuste de puntos sobre el máximo, un precio de alto
 * valor o un destino con el que RenuevaTI quedaría perdiendo. Nadie responde una solicitud propia.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['supervisor']);

if (es_post()) {
    csrf_verificar();
    $decision = entrada('decision');
    if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
        aviso('error', 'Elige si apruebas o rechazas la solicitud.');
        redirigir('supervisor/aprobaciones.php');
    }
    $error = aprobacion_decidir((int) ($_POST['solicitud'] ?? 0), $decision === 'aprobar', mb_substr(entrada('comentario'), 0, 300), $actor);
    if ($error) {
        aviso('error', $error);
    } else {
        aviso('exito', $decision === 'aprobar'
            ? 'Solicitud aprobada. El equipo quedó Con destino y se avisó al técnico y al dueño.'
            : 'Solicitud rechazada. El equipo volvió a Por definir destino con tu comentario.');
    }
    redirigir('supervisor/aprobaciones.php');
}

$pendientes = aprobaciones_pendientes();
$resueltas = aprobaciones_resueltas();
$total = count($pendientes);
$estados = ['aprobada' => ['Aprobada', 'ok'], 'rechazada' => ['Rechazada', 'error'], 'cancelada' => ['Cancelada por el técnico', 'neutro']];

vista_interno_abrir(['titulo' => 'Aprobaciones', 'activa' => 'aprobaciones']);
?>

<div class="titulo-pagina">
  <h1>Aprobaciones pendientes</h1>
  <p><?= $total === 0 ? 'No hay solicitudes esperando.' : ($total === 1 ? 'Una solicitud.' : $total . ' solicitudes.') ?> Un técnico las pide cuando el ajuste de puntos pasa de ±<?= (int) parametro('ajuste_maximo', '20') ?> %, el precio estimado supera $<?= e(numero_cl((int) parametro('monto_alto_valor', '300000'))) ?> o RenuevaTI quedaría perdiendo con un equipo que se podía reutilizar. No puedes responder solicitudes propias.</p>
</div>

<?= vista_ayuda_interna('sup-aprobaciones') ?>

<section class="tarjeta" aria-label="Solicitudes pendientes">
  <?php if (!$pendientes): ?>
  <div class="vacio"><p>Todo al día: no hay solicitudes por responder.</p></div>
  <?php else: ?>
  <ul class="solicitudes">
    <?php foreach ($pendientes as $s): $propia = (int) $s['pedida_por'] === (int) $actor['id']; ?>
    <li>
      <div class="solicitudes__datos">
        <h2><a href="<?= e(url('interno/equipo.php?id=' . (int) $s['equipo_id'])) ?>"><?= e(equipo_nombre($s)) ?></a></h2>
        <p class="solicitudes__pedido"><?= e(aprobacion_resumen($s)) ?></p>
        <dl class="ficha">
          <div><dt>Sticker</dt><dd><span class="codigo"><?= e($s['sticker'] ?? 'Sin sticker') ?></span></dd></div>
          <div><dt>Destino propuesto</dt><dd><?= e(DESTINOS[$s['tipo']][0]) ?> · <?= e(ESTADOS_EQUIPO[$s['estado_equipo']]) ?></dd></div>
          <?php if ($s['pedido']): ?><div><dt>Iría a</dt><dd><?= e($s['pedido']) ?><?= $s['motivo_pedido'] ? '<small class="ficha__nota">No era el del reparto: ' . e($s['motivo_pedido']) . '</small>' : '' ?><?= $s['fondo'] ? '<small class="ficha__nota">Los puntos donados pagan $' . e(numero_cl($s['fondo'])) . ' de la reparación</small>' : '' ?></dd></div><?php endif; ?>
          <div><dt>Puntos</dt><dd><?= $s['modalidad'] === 'ganar_puntos' ? e(numero_cl($s['puntos_sugeridos'])) . ' sugeridos' . ($s['ajuste'] ? ', ajuste ' . ($s['ajuste'] > 0 ? '+' : '') . e(numero_cl($s['ajuste'])) . ' = ' . e(numero_cl($s['puntos_finales'])) : '') : 'No da puntos (donación)' ?></dd></div>
          <?php $c = $s['modalidad'] === 'ganar_puntos' ? aprobacion_cuenta($s) : null; ?>
          <?php if ($c): ?>
          <div><dt>Cuenta de RenuevaTI</dt><dd>Entran $<?= e(numero_cl($c['entra'])) ?>, costos e IVA $<?= e(numero_cl($c['costos'] + $c['iva'])) ?>, puntos $<?= e(numero_cl($c['puntos'])) ?>: <strong><?= $c['queda'] < 0 ? 'pierde $' . e(numero_cl(-$c['queda'])) : 'le quedan $' . e(numero_cl($c['queda'])) ?></strong></dd></div>
          <?php endif; ?>
          <div><dt>Motivo</dt><dd><?= $s['motivo'] === 'alto_valor' ? 'Precio estimado alto' : ($s['motivo'] === 'perdida' ? 'El destino no se paga solo' : e((string) $s['motivo_ajuste'])) ?></dd></div>
          <div><dt>Pedido por</dt><dd><?= e(nombre_corto($s['pedida_por_nombre'])) ?> · <?= e(fecha_hora_cl($s['pedida_en'])) ?></dd></div>
        </dl>
      </div>

      <?php if ($propia): ?>
      <p class="solicitudes__propia"><?= icono('slash-circle') ?> La pediste tú: tiene que responderla otro supervisor.</p>
      <?php else: ?>
      <form class="solicitudes__decision" method="post" action="<?= e(url('supervisor/aprobaciones.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="solicitud" value="<?= (int) $s['id'] ?>">
        <label for="comentario-<?= (int) $s['id'] ?>">Comentario <span class="campo__opcional">(obligatorio si rechazas)</span></label>
        <input class="campo-chico" type="text" id="comentario-<?= (int) $s['id'] ?>" name="comentario" maxlength="255" autocomplete="off">
        <div class="fila-botones">
          <button class="boton boton--chico" type="submit" name="decision" value="aprobar">Aprobar</button>
          <button class="boton boton--secundario boton--chico" type="submit" name="decision" value="rechazar">Rechazar</button>
        </div>
      </form>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section class="tarjeta" aria-labelledby="resueltas-titulo">
  <h2 id="resueltas-titulo">Últimas respondidas</h2>
  <?php if (!$resueltas): ?>
  <p class="tabla__vacia">Todavía no se responde ninguna solicitud.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Equipo</th><th scope="col">Solicitud</th><th scope="col">Pedida por</th><th scope="col">Respuesta</th><th scope="col">Comentario</th></tr></thead>
      <tbody>
        <?php foreach ($resueltas as $s): ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('interno/equipo.php?id=' . (int) $s['equipo_id'])) ?>"><?= e(equipo_nombre($s)) ?></a></td>
          <td data-etiqueta="Solicitud"><?= ['alto_valor' => 'Precio de alto valor', 'perdida' => 'RenuevaTI perdería'][$s['motivo']] ?? 'Ajuste de puntos' ?></td>
          <td data-etiqueta="Pedida por"><?= e(nombre_corto($s['pedida_por_nombre'])) ?></td>
          <td data-etiqueta="Respuesta"><span class="estado estado--<?= $estados[$s['estado']][1] ?>"><?= e($estados[$s['estado']][0]) ?></span>
            <small><?= $s['decidida_por_nombre'] ? e(nombre_corto($s['decidida_por_nombre'])) . ' · ' : '' ?><?= $s['decidida_en'] ? e(fecha_hora_cl($s['decidida_en'])) : '' ?></small></td>
          <td data-etiqueta="Comentario"><?= $s['comentario'] ? e($s['comentario']) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
