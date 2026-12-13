<?php
// -- El supervisor resuelve los equipos retenidos: los libera o los entrega a la policía.
/**
 * S02 · Equipos retenidos (CU-32; RF-59, RF-60).
 * Lista los casos abiertos y los resueltos. El supervisor decide: entregar el
 * equipo a Carabineros o la PDI (estado final) o liberarlo (vuelve a Recibido).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['supervisor']);
$errores = [];
$v = ['decision' => '', 'institucion' => '', 'n_parte' => '', 'notas' => ''];
$caso_id = (int) (es_post() ? ($_POST['caso'] ?? 0) : ($_GET['caso'] ?? 0));

if (es_post()) {
    csrf_verificar();
    $v = ['decision' => entrada('decision'), 'institucion' => entrada('institucion'),
          'n_parte' => mb_substr(entrada('n_parte'), 0, 40), 'notas' => mb_substr(entrada('notas'), 0, 1200)];
    $errores = caso_resolver($caso_id, $v, $actor);
    if (isset($errores['general'])) {
        aviso('error', $errores['general']);
        redirigir('supervisor/retenidos.php');
    }
    if (!$errores) {
        aviso('exito', $v['decision'] === 'liberado'
            ? 'Equipo liberado: volvió a Recibido y el operario puede clasificarlo.'
            : 'Entrega registrada. El equipo quedó Entregado a la policía; su dueño ve «Proceso cerrado».');
        redirigir('supervisor/retenidos.php');
    }
}

$abiertos = retenidos_abiertos();
$resueltos = retenidos_resueltos();
$este_mes = count(array_filter($resueltos, fn ($c) => substr((string) $c['decidido_en'], 0, 7) === date('Y-m')));

// Caso que se muestra: el pedido o, si no, el más antiguo sin resolver.
$caso = $caso_id ? caso_retencion($caso_id) : ($abiertos[0] ?? null);
if ($caso_id && !$caso) {
    error_pagina(404, 'No encontramos ese caso', 'Vuelve a la lista de equipos retenidos.');
}
$abierto = $caso && $caso['decision'] === null && $caso['estado_equipo'] === 'retenido';

vista_interno_abrir(['titulo' => 'Equipos retenidos', 'activa' => 'retenidos']);
?>

<div class="titulo-pagina">
  <h1>Equipos retenidos</h1>
  <p><?= count($abiertos) === 0 ? 'No hay casos por resolver.' : (count($abiertos) === 1 ? 'Un caso por resolver.' : count($abiertos) . ' casos por resolver.') ?> Mientras un equipo está retenido no se clasifica, no se abre ni se borra.</p>
</div>

<?= vista_ayuda_interna('sup-retenidos') ?>

<div class="dos-columnas dos-columnas--lista">
  <div class="columna">
    <section class="tarjeta" aria-labelledby="abiertos-titulo">
      <h2 id="abiertos-titulo">Por resolver (<?= count($abiertos) ?>)</h2>
      <?php if (!$abiertos): ?>
      <p class="tabla__vacia">Ningún equipo está retenido.</p>
      <?php else: ?>
      <ul class="casos">
        <?php foreach ($abiertos as $c): ?>
        <li><a href="<?= e(url('supervisor/retenidos.php?caso=' . (int) $c['id'])) ?>"<?= $caso && (int) $caso['id'] === (int) $c['id'] ? ' aria-current="true"' : '' ?>>
          <strong><?= e(equipo_nombre($c)) ?></strong>
          <span><?= $c['reporte_id'] ? 'Coincide con el reporte N° ' . e($c['n_denuncia']) : 'Retención manual' ?> · retenido el <?= e(fecha_cl($c['retenido_en'])) ?></span>
        </a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <section class="tarjeta" aria-labelledby="resueltos-titulo">
      <h2 id="resueltos-titulo">Resueltos este mes (<?= $este_mes ?>)</h2>
      <?php if (!$resueltos): ?>
      <p class="tabla__vacia">Todavía no se resuelve ningún caso.</p>
      <?php else: ?>
      <ul class="casos">
        <?php foreach ($resueltos as $c): ?>
        <li><a href="<?= e(url('supervisor/retenidos.php?caso=' . (int) $c['id'])) ?>"<?= $caso && (int) $caso['id'] === (int) $c['id'] ? ' aria-current="true"' : '' ?>>
          <strong><?= e(equipo_nombre($c)) ?></strong>
          <span><?= $c['decision'] === 'liberado' ? 'Liberado' : 'Entregado a ' . e($c['institucion'] === 'pdi' ? 'la PDI' : 'Carabineros') ?> · <?= e(fecha_cl($c['decidido_en'])) ?></span>
        </a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>

  <div class="columna">
    <?php if (!$caso): ?>
    <section class="tarjeta">
      <div class="vacio"><p>Cuando un equipo quede retenido, su caso aparecerá aquí para que lo resuelvas.</p></div>
    </section>
    <?php else: ?>
    <section class="tarjeta<?= $abierto ? ' tarjeta--destacada' : '' ?>" aria-labelledby="caso-titulo">
      <div class="tarjeta__cabeza">
        <h2 id="caso-titulo"><a href="<?= e(url('interno/equipo.php?id=' . (int) $caso['equipo_id'])) ?>"><?= e(equipo_nombre($caso)) ?></a></h2>
        <?= vista_estado_interno($caso['estado_equipo']) ?>
      </div>
      <dl class="ficha">
        <div><dt>Entregado por</dt><dd><?= e(caso_entregado_por($caso)) ?></dd></div>
        <div><dt>Sticker</dt><dd><span class="codigo"><?= e($caso['sticker'] ?? 'Sin sticker') ?></span></dd></div>
        <div><dt>Serie</dt><dd><?= ($caso['serie_leida'] ?: $caso['serie_declarada']) ? '<span class="codigo">' . e($caso['serie_leida'] ?: $caso['serie_declarada']) . '</span>' : 'Sin serie' ?><?= $caso['serie_leida'] && $caso['serie_declarada'] && $caso['serie_leida'] !== $caso['serie_declarada'] ? ' · declaró <span class="codigo">' . e($caso['serie_declarada']) . '</span>' : '' ?></dd></div>
        <?php if ($caso['reporte_id']): ?>
        <div><dt>Reporte</dt><dd>N° <?= e($caso['n_denuncia']) ?> · <?= e($caso['reporte_origen']) ?> · <?= e(fecha_cl($caso['reporte_fecha'])) ?><?= $caso['reporte_estado'] === 'cerrado' ? ' · <strong>reporte cerrado</strong>' : '' ?></dd></div>
        <?php endif; ?>
        <div><dt>Motivo</dt><dd><?= e((string) $caso['motivo']) ?></dd></div>
        <div><dt>Retenido por</dt><dd><?= $caso['retenido_por_nombre'] ? e(nombre_corto($caso['retenido_por_nombre'])) . ' (' . e(mb_strtolower(ROLES_INTERNOS[$caso['retenido_por_rol']] ?? '')) . ')' : 'El sistema' ?> · <?= e(fecha_hora_cl($caso['retenido_en'])) ?></dd></div>
        <div><dt>Ubicación</dt><dd><?= $caso['ubicacion_bodega'] ? e($caso['ubicacion_bodega']) : 'Sin anotar' ?></dd></div>
        <?php if ($caso['decision']): ?>
        <div><dt>Decisión</dt><dd><?= $caso['decision'] === 'liberado' ? 'Liberado' : 'Entregado a ' . e(INSTITUCIONES[$caso['institucion']] ?? 'la policía') . ' · parte ' . e((string) $caso['n_parte']) ?></dd></div>
        <?php if ($caso['notas']): ?><div><dt>Notas</dt><dd><?= e($caso['notas']) ?></dd></div><?php endif; ?>
        <div><dt>Resuelto por</dt><dd><?= e(nombre_corto((string) $caso['decidido_por_nombre'])) ?> · <?= e(fecha_hora_cl($caso['decidido_en'])) ?></dd></div>
        <?php endif; ?>
      </dl>

      <?php if ($abierto): ?>
      <h3>Decisión</h3>
      <?= vista_errores($errores) ?>
      <form class="formulario" method="post" action="<?= e(url('supervisor/retenidos.php')) ?>" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="caso" value="<?= (int) $caso['id'] ?>">

        <fieldset class="grupo<?= isset($errores['decision']) ? ' grupo--error' : '' ?>">
          <legend class="solo-lectores">Qué se hace con el equipo</legend>
          <div class="opciones">
            <label>
              <input type="radio" name="decision" value="entregado_policia"<?= $v['decision'] === 'entregado_policia' ? ' checked' : '' ?> required>
              <strong>Entregar a Carabineros o a la PDI</strong>
              <span>Estado final: Entregado a la policía. El dueño ve «Proceso cerrado».</span>
            </label>
            <label>
              <input type="radio" name="decision" value="liberado"<?= $v['decision'] === 'liberado' ? ' checked' : '' ?>>
              <strong>Liberar</strong>
              <span>La retención no corresponde. Vuelve a Recibido para clasificarse y no se retendrá otra vez por este mismo reporte.</span>
            </label>
          </div>
          <?php if (isset($errores['decision'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['decision']) ?></p><?php endif; ?>
        </fieldset>

        <fieldset class="grupo<?= isset($errores['institucion']) ? ' grupo--error' : '' ?>">
          <legend>Institución <span class="campo__opcional">(si se entrega)</span></legend>
          <div class="chips">
            <label><input type="radio" name="institucion" value="carabineros"<?= $v['institucion'] === 'carabineros' ? ' checked' : '' ?>><span>Carabineros</span></label>
            <label><input type="radio" name="institucion" value="pdi"<?= $v['institucion'] === 'pdi' ? ' checked' : '' ?>><span>PDI</span></label>
          </div>
          <?php if (isset($errores['institucion'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['institucion']) ?></p><?php endif; ?>
        </fieldset>

        <?= vista_campo(['nombre' => 'n_parte', 'etiqueta' => 'N° de parte o acta', 'valor' => $v['n_parte'], 'error' => $errores['n_parte'] ?? null, 'opcional' => true,
            'ayuda' => 'Obligatorio si se entrega: el número que deja la institución al recibir el equipo.', 'atributos' => ['maxlength' => 30, 'autocomplete' => 'off']]) ?>

        <div class="campo<?= isset($errores['notas']) ? ' campo--error' : '' ?>">
          <label for="campo-notas">Motivo o notas</label>
          <textarea id="campo-notas" name="notas" rows="3" maxlength="1000"<?= isset($errores['notas']) ? ' aria-invalid="true" aria-describedby="campo-notas-error"' : '' ?>><?= e($v['notas']) ?></textarea>
          <p class="campo__ayuda">Obligatorio si se libera: por qué la retención no corresponde.</p>
          <?php if (isset($errores['notas'])): ?><p class="campo__error" id="campo-notas-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['notas']) ?></p><?php endif; ?>
        </div>

        <div class="fila-botones">
          <button class="boton" type="submit">Guardar decisión</button>
        </div>
        <p class="nota-chica">La decisión no se puede deshacer y queda en el registro de actividad. Al dueño se le avisa que la revisión terminó, sin decirle el motivo.</p>
      </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
</div>

<?php vista_interno_cerrar();
