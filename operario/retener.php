<?php
// -- El operario retiene un equipo sospechoso.
/**
 * O01c · Equipo retenido (CU-24, CU-25; RF-44, RF-45, RF-48).
 * - Si el equipo está Recibido: el operario lo retiene a mano, con motivo y ubicación.
 * - Si ya está Retenido (por el sistema o a mano): muestra la alerta y deja anotar
 *   en qué estante quedó. El caso lo resuelve el supervisor.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['operario']);
$id = (int) (es_post() ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0));
$lote_id = (int) (es_post() ? ($_POST['lote'] ?? 0) : ($_GET['lote'] ?? 0));
$equipo = equipo_recepcion($id);

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Vuelve a Recepción y lee su sticker.');
}
if (!in_array($equipo['estado'], ['recibido', 'retenido'], true)) {
    aviso('info', 'Solo se puede retener un equipo Recibido. ' . equipo_nombre($equipo) . ' ya avanzó o todavía no llega.');
    redirigir('operario/recepcion.php');
}

$volver = 'operario/recepcion.php' . ($lote_id && lote_abierto($lote_id) ? '?lote=' . $lote_id : '');
$retenido = $equipo['estado'] === 'retenido';
$caso = $retenido ? retencion_abierta($id) : null;
$errores = [];
$v = ['motivo' => '', 'ubicacion' => (string) ($equipo['ubicacion_bodega'] ?? '')];

if (es_post()) {
    csrf_verificar();
    $v = ['motivo' => mb_substr(entrada('motivo'), 0, 300), 'ubicacion' => mb_substr(entrada('ubicacion'), 0, 60)];

    if ($retenido) {
        // Ya está retenido: solo se anota dónde quedó guardado.
        $error = equipo_ubicar($id, $v['ubicacion'], $actor);
        if ($error) {
            $errores['ubicacion'] = $error;
        } else {
            aviso('exito', 'Ubicación guardada. El supervisor verá el caso en su lista de retenidos.');
            redirigir($volver);
        }
    } else {
        $errores = equipo_retener_manual($id, $v, $actor);
        if (isset($errores['general'])) {
            aviso('error', $errores['general']);
            redirigir($volver);
        }
        if (!$errores) {
            aviso('exito', equipo_nombre($equipo) . ' quedó Retenido y se avisó al supervisor.');
            redirigir($volver);
        }
    }
}

vista_interno_abrir(['titulo' => $retenido ? 'Equipo retenido' : 'Retener equipo', 'activa' => 'recepcion']);
?>

<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url($volver)) ?>">Recepción</a> / <?= $retenido ? 'Equipo retenido' : 'Retener equipo' ?></p>
    <h1><?= e(equipo_nombre($equipo)) ?></h1>
  </div>
  <?= vista_estado_interno($equipo['estado']) ?>
  <p>Sticker <span class="codigo"><?= e($equipo['sticker'] ?? 'sin sticker') ?></span> · Entrega <?= e($equipo['entrega']) ?> · <?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></p>
</div>

<?= vista_ayuda_interna($retenido ? 'op-retenido' : 'op-retener') ?>

<?php if ($retenido && $caso && $caso['reporte_id']): ?>
<?= vista_aviso('error', '<strong>Alerta: posible equipo reportado.</strong> La serie <span class="codigo">' . e($caso['serie_imei']) . '</span> coincide con el reporte vigente de la denuncia N° '
    . e($caso['n_denuncia']) . ' (' . e(fecha_cl($caso['reporte_fecha'])) . '). El equipo quedó <strong>Retenido</strong> y se avisó al supervisor.') ?>
<?php elseif ($retenido && $caso): ?>
<?= vista_aviso('alerta', '<strong>Equipo retenido el ' . e(fecha_hora_cl($caso['retenido_en']))
    . ($caso['retenido_por_nombre'] ? ', por ' . e(rtrim(nombre_corto($caso['retenido_por_nombre']), '.')) : '') . '.</strong> Motivo: ' . e(rtrim((string) $caso['motivo'], '. ')) . '.') ?>
<?php endif; ?>

<div class="dos-columnas">
  <section class="tarjeta" aria-labelledby="form-titulo">
    <h2 id="form-titulo"><?= $retenido ? '¿Dónde quedó guardado?' : 'Retener este equipo' ?></h2>
    <?php if (!$retenido): ?>
    <p>Retén un equipo cuando algo no calza: viene abierto o dañado de forma sospechosa, trae datos de otra persona a la vista, o no corresponde a lo declarado. El supervisor decide qué pasa con él.</p>
    <?php endif; ?>

    <?= vista_errores($errores) ?>
    <form class="formulario" method="post" action="<?= e(url('operario/retener.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="hidden" name="lote" value="<?= $lote_id ?>">
      <?php if (!$retenido): ?>
      <div class="campo<?= isset($errores['motivo']) ? ' campo--error' : '' ?>">
        <label for="campo-motivo">Motivo</label>
        <textarea id="campo-motivo" name="motivo" rows="3" maxlength="255" required<?= isset($errores['motivo']) ? ' aria-invalid="true" aria-describedby="campo-motivo-error"' : '' ?>><?= e($v['motivo']) ?></textarea>
        <?php if (isset($errores['motivo'])): ?><p class="campo__error" id="campo-motivo-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['motivo']) ?></p><?php endif; ?>
      </div>
      <?php endif; ?>
      <?= vista_campo(['nombre' => 'ubicacion', 'etiqueta' => 'Ubicación en bodega', 'valor' => $v['ubicacion'], 'error' => $errores['ubicacion'] ?? null,
          'ayuda' => 'El estante o caja donde queda apartado, por ejemplo «Estante R-2».', 'atributos' => ['maxlength' => 40, 'autocomplete' => 'off']]) ?>
      <div class="fila-botones">
        <button class="boton<?= $retenido ? '' : ' boton--peligro' ?>" type="submit"><?= $retenido ? 'Guardar y volver a leer' : 'Retener equipo' ?></button>
        <a href="<?= e(url($retenido ? $volver : 'operario/clasificar.php?id=' . $id)) ?>"><?= $retenido ? 'Volver sin cambios' : 'Cancelar' ?></a>
      </div>
      <p class="nota-chica">Mientras esté Retenido no se clasifica, no se abre ni se borra, y sus puntos quedan en pausa.</p>
    </form>
  </section>

  <section class="tarjeta" aria-labelledby="persona-titulo">
    <h2 id="persona-titulo">Lo que ve la persona</h2>
    <blockquote class="cita-usuario">«Tu equipo quedó en revisión. Te escribiremos cuando terminemos.»</blockquote>
    <p>Su equipo aparece como <span class="estado estado--neutro">En revisión</span>. <strong>Nunca se le dice que está reportado</strong> ni el motivo de la retención: si pregunta, deriva la consulta al supervisor.</p>
  </section>
</div>

<?php vista_interno_cerrar();
