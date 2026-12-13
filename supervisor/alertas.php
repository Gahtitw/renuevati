<?php
// -- Alertas inteligentes: lo que se sale de lo normal, y por qué.
/**
 * S04 · Alertas inteligentes.
 * Lo que se sale de lo normal según lo que el sistema aprendió de sus propios datos,
 * con su explicación. El supervisor (o el administrador) decide: la marca como normal
 * o la confirma, y el sistema aprende de esa respuesta. Nadie revisa una alerta sobre
 * algo que hizo él mismo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['supervisor', 'administrador']);

if (es_post()) {
    csrf_verificar();
    $error = alerta_revisar((int) ($_POST['alerta'] ?? 0), entrada('decision'), entrada('nota'), $actor);
    aviso($error ? 'error' : 'exito', $error ?? (entrada('decision') === 'normal'
        ? 'Marcada como normal. El sistema la toma en cuenta para aprender.'
        : 'Alerta confirmada. Ese dato ya no se usa para aprender.'));
    redirigir('supervisor/alertas.php');
}

alertas_actualizar_seguro();   // al abrir la pantalla se vuelven a mirar los datos
$nuevas = alertas_lista('nueva');
$revisadas = alertas_lista('revisadas', 20);
$aciertos = alertas_aciertos();
$pesos = alertas_modelo_pesos();
$borrados = alertas_modelo_borrados();
$rafagas = alertas_modelo_rafagas();
$metodos = metodos_borrado();
$altas = count(array_filter($nuevas, fn ($a) => alerta_nivel((int) $a['puntaje']) === 'alta'));
$confirmadas = array_sum(array_column($aciertos, 0));
$total_revisadas = array_sum(array_column($aciertos, 1));
$niveles = ['alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'];

/** A qué se refiere una alerta, con su enlace. */
$sobre = function (array $a): string {
    $partes = [];
    if ($a['equipo_id']) {
        $partes[] = '<a href="' . e(url('interno/equipo.php?id=' . (int) $a['equipo_id'])) . '">' . e(equipo_nombre($a)) . '</a>'
            . ($a['sticker'] ? ' <span class="codigo">' . e($a['sticker']) . '</span>' : '') . ' ' . vista_estado_interno($a['equipo_estado']);
    }
    if ($a['usuario_id']) {
        $partes[] = e($a['usuario_tipo'] === 'empresa' ? (string) $a['razon_social'] : nombre_corto(trim($a['nombres'] . ' ' . $a['apellidos'])));
    }
    if ($a['trabajador_id']) {
        $partes[] = e(nombre_corto((string) $a['trabajador']) . ' (' . mb_strtolower(ROLES_INTERNOS[$a['trabajador_rol']] ?? '') . ')');
    }
    foreach ($a['datos']['equipos'] ?? [] as $i => $id) {
        $partes[] = '<a href="' . e(url('interno/equipo.php?id=' . (int) $id)) . '">Equipo ' . (int) $id . '</a>';
    }
    foreach ($a['datos']['otros'] ?? [] as $id) {
        $partes[] = 'el otro: <a href="' . e(url('interno/equipo.php?id=' . (int) $id)) . '">equipo ' . (int) $id . '</a>';
    }
    return implode(' · ', $partes);
};

vista_interno_abrir(['titulo' => 'Alertas inteligentes', 'activa' => 'alertas']);
?>

<div class="titulo-pagina">
  <h1>Alertas inteligentes</h1>
  <p><?= count($nuevas) === 1 ? '1 por revisar' : count($nuevas) . ' por revisar' ?><?= $total_revisadas ? ' · acertó en ' . $confirmadas . ' de ' . $total_revisadas : '' ?>. Nada se bloquea solo: tú decides y el sistema aprende.</p>
</div>

<?= vista_ayuda_interna('sup-alertas') ?>

<section aria-labelledby="por-revisar-titulo">
  <h2 id="por-revisar-titulo" class="solo-lectores">Por revisar</h2>
  <?php if (!$nuevas): ?>
  <div class="tarjeta"><div class="vacio"><p>Nada fuera de lo normal en este momento.</p></div></div>
  <?php endif; ?>
  <ul class="alertas">
    <?php foreach ($nuevas as $a): $nivel = alerta_nivel((int) $a['puntaje']); $propia = (int) $a['trabajador_id'] === (int) $actor['id']; ?>
    <li class="tarjeta alerta alerta--<?= $nivel ?>">
      <div class="alerta__cabeza">
        <span class="alerta__icono"><?= icono(ALERTA_TIPOS[$a['tipo']][1] ?? 'bell') ?></span>
        <div>
          <h3><?= e(ALERTA_TIPOS[$a['tipo']][0] ?? $a['tipo']) ?></h3>
          <p class="alerta__sobre"><?= $sobre($a) ?></p>
        </div>
        <span class="alerta__nivel"><?= icono($nivel === 'alta' ? 'exclamation-triangle-fill' : 'exclamation-circle') ?> <?= $niveles[$nivel] ?> <small>rareza <?= (int) $a['puntaje'] ?>/99</small></span>
      </div>
      <p><?= e($a['explicacion']) ?></p>
      <?php if ($a['tipo'] === 'peso' && isset($pesos[$a['datos']['categoria'] ?? ''])): $m = $pesos[$a['datos']['categoria']]; $otros = $m['muestras']; unset($otros[(int) $a['equipo_id']]); ?>
      <?= grafico_tira_peso((float) $a['datos']['valor'], array_column($otros, 'valor'), $m['minimo'], $m['maximo'], $a['datos']['categoria']) ?>
      <?php endif; ?>
      <?php if ($propia): ?>
      <p class="solicitudes__propia"><?= icono('slash-circle') ?> Es sobre algo que hiciste tú: tiene que revisarla otra persona.</p>
      <?php else: ?>
      <details class="alerta__responder"><summary>Responder</summary>
      <form class="alerta__decision" method="post" action="<?= e(url('supervisor/alertas.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="alerta" value="<?= (int) $a['id'] ?>">
        <label class="solo-lectores" for="nota-<?= (int) $a['id'] ?>">Nota de la revisión (opcional)</label>
        <input class="campo-chico" type="text" id="nota-<?= (int) $a['id'] ?>" name="nota" maxlength="255" autocomplete="off" placeholder="Nota (opcional): qué revisaste">
        <div class="fila-botones">
          <button class="boton boton--secundario boton--chico" type="submit" name="decision" value="normal"><?= icono('check2') ?> Es normal</button>
          <button class="boton boton--chico" type="submit" name="decision" value="confirmada"><?= icono('flag') ?> Confirmar alerta</button>
        </div>
      </form>
      </details>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<div class="plegables">
<details class="plegable">
  <summary><h2>Lo que aprendió el sistema</h2> <small>Peso normal de cada categoría</small></summary>
  <div class="plegable__cuerpo">
  <p>Estos rangos salen de los equipos que han pasado por la planta. Cambian solos con cada equipo nuevo; lo que se confirma como error no se usa.</p>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Categoría</th><th scope="col">Peso típico</th><th scope="col">Lo normal</th><th scope="col">Aprendido de</th></tr></thead>
      <tbody>
        <?php foreach ($pesos as $categoria => $m): ?>
        <tr>
          <td class="tabla__principal"><?= e($categoria) ?></td>
          <td data-etiqueta="Peso típico"><?= e(alertas_kilos($m['tipico'])) ?></td>
          <td data-etiqueta="Lo normal"><?= e(alertas_kilos($m['minimo'])) ?> a <?= e(alertas_kilos($m['maximo'])) ?></td>
          <td data-etiqueta="Aprendido de"><?= $m['n'] === 0 ? 'Solo conocimiento previo' : $m['n'] . ($m['n'] === 1 ? ' equipo' : ' equipos') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="nota-chica">Además: una persona declara <?= e(numero_cl($rafagas['promedio'], 1)) ?> equipos por día que declara; y un borrado demora al menos
    <?= e(implode('; ', array_map(fn ($k) => mb_strtolower($metodos[$k][0]) . ', ' . alertas_duracion($borrados[$k]['minimo']), array_keys($borrados)))) ?>.</p>
  </div>
</details>
<details class="plegable">
  <summary><h2>Qué vigila</h2> <small><?= count(ALERTA_TIPOS) ?> cosas</small></summary>
  <div class="plegable__cuerpo">
  <ul class="vigila">
    <?php foreach (ALERTA_TIPOS as $tipo => [$titulo, $icono, $que]): [$si, $de] = $aciertos[$tipo] ?? [0, 0]; ?>
    <li><?= icono($icono) ?> <div><strong><?= e($titulo) ?></strong> <span><?= e($que) ?><?= $de ? ' Acertó en ' . $si . ' de ' . $de . '.' : '' ?></span></div></li>
    <?php endforeach; ?>
  </ul>
  </div>
</details>
<?php if ($revisadas): ?>
<details class="plegable">
  <summary><h2>Últimas revisadas</h2></summary>
  <div class="plegable__cuerpo">
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Alerta</th><th scope="col">Sobre</th><th scope="col">Decisión</th><th scope="col">Nota</th></tr></thead>
      <tbody>
        <?php foreach ($revisadas as $a): ?>
        <tr>
          <td class="tabla__principal"><?= e(ALERTA_TIPOS[$a['tipo']][0] ?? $a['tipo']) ?></td>
          <td data-etiqueta="Sobre"><?= $sobre($a) ?></td>
          <td data-etiqueta="Decisión"><span class="estado estado--<?= $a['estado'] === 'confirmada' ? 'alerta' : 'ok' ?>"><?= $a['estado'] === 'confirmada' ? 'Confirmada' : 'Normal' ?></span>
            <small><?= e(nombre_corto((string) $a['revisor'])) ?> · <?= e(fecha_hora_cl($a['revisada_en'])) ?></small></td>
          <td data-etiqueta="Nota"><?= $a['nota'] ? e($a['nota']) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </div>
</details>
<?php endif; ?>
</div>

<?php vista_interno_cerrar();
