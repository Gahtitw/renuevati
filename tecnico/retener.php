<?php
// -- El técnico retiene un equipo sospechoso.
/**
 * Retener un equipo desde el taller (CU-25, RF-45).
 * El técnico puede retener un equipo Por diagnosticar, con motivo y ubicación.
 * El caso lo resuelve el supervisor.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['tecnico']);
$id = (int) (es_post() ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0));
$equipo = equipo_recepcion($id);

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Vuelve a la cola de trabajo y elígelo de la lista.');
}
if ($equipo['estado'] !== 'por_diagnosticar') {
    aviso('info', 'Desde el taller solo se retiene un equipo que está Por diagnosticar.');
    redirigir('tecnico/equipo.php?id=' . $id);
}

$errores = [];
$v = ['motivo' => '', 'ubicacion' => ''];

if (es_post()) {
    csrf_verificar();
    $v = ['motivo' => mb_substr(entrada('motivo'), 0, 300), 'ubicacion' => mb_substr(entrada('ubicacion'), 0, 60)];
    $errores = equipo_retener_manual($id, $v, $actor, 'tecnico');
    if (isset($errores['general'])) {
        aviso('error', $errores['general']);
        redirigir('tecnico/equipo.php?id=' . $id);
    }
    if (!$errores) {
        aviso('exito', equipo_nombre($equipo) . ' quedó Retenido y se avisó al supervisor.');
        redirigir('tecnico/cola.php');
    }
}

vista_interno_abrir(['titulo' => 'Retener equipo', 'activa' => 'cola']);
?>

<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url('tecnico/cola.php')) ?>">Cola de trabajo</a> / <a href="<?= e(url('tecnico/equipo.php?id=' . $id)) ?>"><?= e(equipo_nombre($equipo)) ?></a> / Retener</p>
    <h1>Retener <?= e(equipo_nombre($equipo)) ?></h1>
  </div>
  <?= vista_estado_interno($equipo['estado']) ?>
  <p>Sticker <span class="codigo"><?= e($equipo['sticker'] ?? 'sin sticker') ?></span> · Entrega <?= e($equipo['entrega']) ?></p>
</div>

<?= vista_ayuda_interna('op-retener') ?>

<div class="dos-columnas">
  <section class="tarjeta" aria-labelledby="form-titulo">
    <h2 id="form-titulo">Retener este equipo</h2>
    <p>Retén un equipo cuando al revisarlo algo no calza: trae datos o marcas de otra persona u organización, tiene el número de serie alterado, o no corresponde a lo declarado. El supervisor decide qué pasa con él.</p>

    <?= vista_errores($errores) ?>
    <form class="formulario" method="post" action="<?= e(url('tecnico/retener.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="campo<?= isset($errores['motivo']) ? ' campo--error' : '' ?>">
        <label for="campo-motivo">Motivo</label>
        <textarea id="campo-motivo" name="motivo" rows="3" maxlength="255" required<?= isset($errores['motivo']) ? ' aria-invalid="true" aria-describedby="campo-motivo-error"' : '' ?>><?= e($v['motivo']) ?></textarea>
        <?php if (isset($errores['motivo'])): ?><p class="campo__error" id="campo-motivo-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['motivo']) ?></p><?php endif; ?>
      </div>
      <?= vista_campo(['nombre' => 'ubicacion', 'etiqueta' => 'Ubicación en bodega', 'valor' => $v['ubicacion'], 'error' => $errores['ubicacion'] ?? null,
          'ayuda' => 'El estante o caja donde queda apartado, por ejemplo «Estante R-2».', 'atributos' => ['maxlength' => 40, 'autocomplete' => 'off']]) ?>
      <div class="fila-botones">
        <button class="boton boton--peligro" type="submit">Retener equipo</button>
        <a href="<?= e(url('tecnico/equipo.php?id=' . $id)) ?>">Cancelar</a>
      </div>
      <p class="nota-chica">Mientras esté Retenido no se diagnostica, no se abre ni se borra, y sus puntos quedan en pausa.</p>
    </form>
  </section>

  <section class="tarjeta" aria-labelledby="persona-titulo">
    <h2 id="persona-titulo">Lo que ve la persona</h2>
    <blockquote class="cita-usuario">«Tu equipo quedó en revisión. Te escribiremos cuando terminemos.»</blockquote>
    <p>Su equipo aparece como <span class="estado estado--neutro">En revisión</span>. <strong>Nunca se le dice el motivo</strong>: si pregunta, deriva la consulta al supervisor.</p>
  </section>
</div>

<?php vista_interno_cerrar();
