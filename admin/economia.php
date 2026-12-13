<?php
// -- La economía de los puntos: cuánto recibe la persona y cuánto le queda a RenuevaTI.
/**
 * Economía de los puntos: muestra con los equipos reales cuánto recibe la persona, cuánto cuesta y cuánto
 * le queda a RenuevaTI, deja probar otra parte para la persona y revisa que cada recompensa sea justa.
 * Las reglas y los cálculos están en app/servicios/economia.php.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$errores = [];
$enviado = null;

if (es_post()) {
    csrf_verificar();
    $enviado = (array) ($_POST['parametro'] ?? []);
    $materiales = (array) ($_POST['material'] ?? []);
    foreach (categorias() as $c) {
        $texto = preg_replace('/[^\d]/', '', (string) ($materiales[$c['id']] ?? ''));
        if ($texto === '' || (int) $texto > 100000) { $errores['material-' . $c['id']] = 'Debe ser un número entre 0 y 100.000.'; }
    }
    [$cambios, $errores_param] = $errores ? [0, []] : parametros_guardar($enviado, $actor, PARAMETROS_PUNTOS);
    $errores += $errores_param;
    if (!$errores) {
        foreach (bd_filas('SELECT id, nombre, material_kg FROM categoria') as $c) {
            $nuevo = (int) preg_replace('/[^\d]/', '', (string) $materiales[$c['id']]);
            if ($nuevo !== (int) $c['material_kg']) {
                bd_consulta('UPDATE categoria SET material_kg = ? WHERE id = ?', [$nuevo, $c['id']]);
                actividad('cambio_parametro', 'parametro', 'materiales · ' . $c['nombre'], (string) $c['material_kg'], (string) $nuevo);
                $cambios++;
            }
        }
        aviso('exito', $cambios === 0 ? 'No había cambios.' : 'Guardaste ' . $cambios . ($cambios === 1 ? ' cambio.' : ' cambios.') . ' La cuenta de esta página ya los usa.');
        redirigir('admin/economia.php');
    }
}

$p = eco_parametros();
$r = eco_resumen();
$casos = eco_casos();
$recompensas = recompensas_todas();
$estados = ['funciona' => 'Funciona', 'se_puede_reparar' => 'Se puede reparar'];
$pesos = fn (int $n): string => ($n < 0 ? '−' : '') . '$' . numero_cl(abs($n));
$vendidos_pct = $r['equipos'] ? (int) round($r['vendidos'] / $r['equipos'] * 100) : 0;
$pierde = array_filter($recompensas, fn ($x) => $x['activo'] && recompensa_justicia((int) $x['costo'], (int) $x['puntos']) !== 'justa');

// Lo que necesita el simulador, sin datos de las personas.
$datos = ['equipos' => array_map(fn ($q) => [
    'tipo' => $q['tipo'], 'estado' => $q['estado_equipo'], 'precio' => $q['precio'] === null ? null : (int) $q['precio'], 'reparacion' => (int) $q['reparacion'],
    'minimo' => (int) round((int) $q['minimo'] * ($q['por_kg'] ? (float) $q['peso_kg'] : 1)), 'guardaDatos' => (bool) $q['guarda_datos'],
    'materiales' => (int) round((float) $q['peso_kg'] * (int) $q['material_kg']),
], eco_equipos()), 'iva' => ECO_IVA] + $p;

vista_interno_abrir(['titulo' => 'Economía de los puntos', 'activa' => 'economia']);
?>

<div class="titulo-pagina">
  <h1>Economía de los puntos</h1>
</div>

<?= vista_ayuda_interna('adm-economia') ?>

<section class="tarjeta" aria-labelledby="va-titulo">
  <h2 id="va-titulo">Cómo va</h2>
  <?php if (!$r['equipos']): ?>
  <p class="tabla__vacia">Todavía no hay equipos que hayan dado puntos.</p>
  <?php else: ?>
  <dl class="kpis">
    <div class="kpi"><dt>Le quedó a RenuevaTI</dt><dd><?= e($pesos($r['queda'])) ?></dd></div>
    <div class="kpi"><dt>Recibieron las personas</dt><dd><?= e($pesos($r['puntos'])) ?></dd></div>
    <div class="kpi"><dt>Puntos sin canjear</dt><dd><?= numero_cl($r['por_canjear']) ?> <small>= <?= e($pesos(puntos_a_pesos($r['por_canjear']))) ?></small></dd></div>
    <div class="kpi"><dt>Se vendieron</dt><dd><?= (int) $r['vendidos'] ?> <small>de <?= (int) $r['equipos'] ?> equipos</small></dd></div>
  </dl>
  <h3>De cada $100 que entraron</h3>
  <?= grafico_reparto([
      ['costos', 'Costos', $r['costos']], ['iva', 'IVA', $r['iva']], ['personas', 'Las personas', $r['puntos']], ['empresa', 'RenuevaTI', $r['queda']],
  ], $r['entra']) ?>
  <?php if ($r['equilibrio'] !== null): ?>
  <?= vista_aviso($vendidos_pct >= $r['equilibrio'] ? 'exito' : 'alerta', '<strong>' . ($vendidos_pct >= $r['equilibrio'] ? 'El programa se paga solo.' : 'El programa no se paga solo.') . '</strong> Para pagar también los equipos que solo se reciclan, hay que vender '
      . (int) $r['equilibrio'] . ' de cada 100. Hoy se venden ' . $vendidos_pct . '.') ?>
  <?php endif; ?>
  <?php if ($r['equipos'] < 30 || $r['sin_reparacion']): ?>
  <p class="nota-chica"><?= $r['equipos'] < 30 ? 'Son ' . (int) $r['equipos'] . ' equipos: con tan pocos, un solo equipo mueve mucho estos números.' : '' ?><?= $r['sin_reparacion'] ? ' En ' . (int) $r['sin_reparacion'] . ' que se repararon no se anotó cuánto costó (se pide desde ahora): lo que le quedó a RenuevaTI está un poco alto.' : '' ?></p>
  <?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($r['equipos']): ?>
<section class="tarjeta" aria-labelledby="sim-titulo" data-economia="<?= e(json_encode($datos)) ?>">
  <h2 id="sim-titulo">¿Y si la parte de la persona fuera otra?</h2>
  <p>Mueve el control: se vuelve a calcular cada equipo entregado con esa parte. Aquí no se cambia nada de verdad.</p>
  <div class="eco-sim">
    <div class="eco-sim__control">
      <label for="eco-parte">Parte de la persona: <output for="eco-parte" data-parte-texto><?= (int) $p['parte'] ?> %</output></label>
      <input type="range" id="eco-parte" min="5" max="60" step="1" value="<?= (int) $p['parte'] ?>" data-parte>
      <dl class="eco-sim__cifras" aria-live="polite">
        <div><dt>Recibe cada persona, en promedio</dt><dd data-persona>—</dd></div>
        <div><dt>Le queda a RenuevaTI</dt><dd data-empresa>—</dd></div>
        <div><dt>Aguanta hasta</dt><dd data-aguanta>—</dd></div>
      </dl>
    </div>
    <div class="curva" data-curva></div>
  </div>
  <details class="detalle-tabla">
    <summary>Ver como tabla</summary>
    <div class="tabla-caja"><table class="tabla tabla--densa"><thead><tr><th scope="col">Parte</th><th scope="col">Recibe cada persona</th><th scope="col">Le queda a RenuevaTI</th></tr></thead><tbody data-tabla></tbody></table></div>
  </details>
</section>
<?php endif; ?>

<div class="plegables">
<details class="plegable">
  <summary><h2>¿Es justo en cada caso?</h2> <small>Por tipo de equipo y estado</small></summary>
  <div class="plegable__cuerpo">
  <p>Con el precio típico que han estimado los técnicos (en los que se reparan falta descontar la reparación). Bajo «conviene vender desde», la venta no alcanza para los costos y los puntos: mejor donarlo o reciclarlo.</p>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Equipo</th><th scope="col">Mínimo garantizado</th><th scope="col">Se vende típicamente en</th><th scope="col">Recibe la persona</th><th scope="col">Le queda a RenuevaTI</th><th scope="col">Conviene vender desde</th></tr></thead>
      <tbody>
        <?php foreach ($casos as $c): ?>
        <tr>
          <td class="tabla__principal"><?= e($c['categoria']) ?><small><?= e($estados[$c['estado']]) ?></small></td>
          <td data-etiqueta="Mínimo"><?= numero_cl($c['minimo']) ?> <small>= <?= e($pesos(puntos_a_pesos($c['minimo']))) ?></small></td>
          <td data-etiqueta="Precio típico"><?= $c['precio'] !== null ? e($pesos($c['precio'])) . ' <small>' . ($c['casos'] === 1 ? '1 equipo' : $c['casos'] . ' equipos') . '</small>' : '<small>Sin ventas aún</small>' ?></td>
          <td data-etiqueta="Persona"><?= $c['precio'] !== null ? e($pesos($c['persona'])) . ' <small>' . $c['persona_pct'] . ' %</small>' : '—' ?></td>
          <td data-etiqueta="RenuevaTI"><?= $c['precio'] !== null ? '<span class="estado estado--' . ($c['queda'] >= 0 ? 'ok' : 'error') . '">' . e($pesos($c['queda'])) . ' · ' . $c['queda_pct'] . ' %</span>' : '—' ?></td>
          <td data-etiqueta="Desde"><?= e($pesos($c['desde'])) ?><?= $c['estado'] === 'se_puede_reparar' ? ' <small>más la reparación</small>' : '' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </div>
</details>

<details class="plegable">
  <summary><h2>¿Cada recompensa cuesta lo que vale?</h2> <small><?= $pierde ? 'Hay ' . count($pierde) . ' por revisar' : 'Todas rinden lo mismo' ?></small></summary>
  <div class="plegable__cuerpo">
  <p>Los puntos se calculan solos: lo que le cuesta a RenuevaTI dividido por $<?= numero_cl($p['valor_punto']) ?>. Así da lo mismo en qué canjee la persona.</p>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Recompensa</th><th scope="col">Le cuesta a RenuevaTI</th><th scope="col">Puntos</th><th scope="col">Cada punto rinde</th><th scope="col">Canjes</th><th scope="col">Resultado</th></tr></thead>
      <tbody>
        <?php foreach ($recompensas as $x): if (!$x['activo']) { continue; } $j = recompensa_justicia((int) $x['costo'], (int) $x['puntos']); ?>
        <tr>
          <td class="tabla__principal"><?= icono($x['icono']) ?> <?= e($x['nombre']) ?></td>
          <td data-etiqueta="Cuesta"><?= e($pesos((int) $x['costo'])) ?></td>
          <td data-etiqueta="Puntos"><?= numero_cl($x['puntos']) ?></td>
          <td data-etiqueta="Cada punto">$<?= e(numero_cl((int) $x['costo'] / max(1, (int) $x['puntos']), 1)) ?></td>
          <td data-etiqueta="Canjes"><?= (int) $x['canjes'] ?></td>
          <td><span class="estado estado--<?= $j === 'justa' ? 'ok' : 'error' ?>"><?= ['justa' => 'Justa', 'pierde_empresa' => 'Pierde RenuevaTI', 'pierde_persona' => 'Pierde la persona'][$j] ?></span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </div>
</details>

<details class="plegable"<?= $errores ? ' open' : '' ?>>
  <summary><h2>Supuestos</h2> <small>Costos y parte de la persona</small></summary>
  <div class="plegable__cuerpo">
  <p>Son valores de partida: cámbialos por los reales de la empresa. Cada cambio queda en el registro de actividad y vale para los equipos que se revisen desde ahora.</p>
  <form class="formulario" method="post" action="<?= e(url('admin/economia.php')) ?>" novalidate>
    <?= csrf_campo() ?>
    <div class="rejilla-campos">
      <?php foreach (PARAMETROS_PUNTOS as $clave => [$etiqueta, $unidad, $minimo, $maximo]): ?>
      <?= vista_campo(['nombre' => 'parametro[' . $clave . ']', 'etiqueta' => $etiqueta . ' (' . $unidad . ')', 'tipo' => 'number',
          'valor' => (string) ($enviado[$clave] ?? parametro($clave)), 'error' => $errores[$clave] ?? null,
          'atributos' => ['id' => 'campo-' . $clave, 'min' => $minimo, 'max' => $maximo]]) ?>
      <?php endforeach; ?>
    </div>
    <h3>Lo que se recupera al reciclar (CLP por kilo)</h3>
    <div class="rejilla-campos">
      <?php foreach (bd_filas('SELECT id, nombre, material_kg FROM categoria ORDER BY id') as $c): ?>
      <?= vista_campo(['nombre' => 'material[' . (int) $c['id'] . ']', 'etiqueta' => $c['nombre'], 'tipo' => 'number',
          'valor' => (string) ($_POST['material'][$c['id']] ?? $c['material_kg']), 'error' => $errores['material-' . $c['id']] ?? null,
          'atributos' => ['id' => 'campo-material-' . (int) $c['id'], 'min' => 0, 'max' => 100000]]) ?>
      <?php endforeach; ?>
    </div>
    <div class="fila-botones">
      <button class="boton" type="submit">Guardar supuestos</button>
      <span class="nota-chica">El valor del punto ($<?= numero_cl($p['valor_punto']) ?>) no se cambia: los puntos que las personas ya ganaron valdrían otra cosa. El IVA es <?= (int) round(ECO_IVA * 100) ?> %.</span>
    </div>
  </form>
  </div>
</details>
</div>

<?php vista_interno_cerrar(['scripts' => ['economia.js']]);
