<?php
// -- Revisar un código de canje, marcarlo como usado o anularlo.
/**
 * Canjes: buscar el código que dicta el comercio, marcarlo como usado o anularlo y devolver los puntos.
 * Un código sirve una sola vez.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$estados = ['emitido' => 'Por usar', 'usado' => 'Usados', 'anulado' => 'Anulados'];
$filtro = isset($estados[$_GET['estado'] ?? '']) ? $_GET['estado'] : 'emitido';

if (es_post()) {
    csrf_verificar();
    $error = canje_atender((int) ($_POST['canje'] ?? 0), entrada('accion'), mb_substr(entrada('motivo'), 0, 300), $actor);
    $error ? aviso('error', $error) : aviso('exito', entrada('accion') === 'usado'
        ? 'Canje marcado como usado: el código ya no sirve.'
        : 'Canje anulado: los puntos volvieron a la persona y se le avisó por correo.');
    redirigir('admin/canjes.php' . ($error && entrada('codigo') !== '' ? '?codigo=' . rawurlencode(entrada('codigo')) : ''));
}

$buscado = trim((string) ($_GET['codigo'] ?? ''));
$codigo = $buscado !== '' ? canje_codigo_normalizar($buscado) : '';
$encontrado = $codigo !== '' ? canje_por_codigo($codigo) : null;
$totales = canjes_totales();
$lista = canjes_admin($filtro);
$etiquetas = ['emitido' => ['Por usar', 'alerta'], 'usado' => ['Usado', 'ok'], 'anulado' => ['Anulado', 'neutro']];

vista_interno_abrir(['titulo' => 'Canjes', 'activa' => 'canjes']);
?>

<div class="titulo-pagina">
  <h1>Canjes</h1>
  <p>Cuando una persona muestra su código en el comercio, búscalo aquí: se confirma que es real y se marca como usado para que no sirva dos veces.</p>
</div>

<?= vista_ayuda_interna('adm-canjes') ?>

<section class="tarjeta" aria-labelledby="buscar-titulo">
  <h2 id="buscar-titulo">Revisar un código</h2>
  <form class="formulario formulario--linea" method="get" action="<?= e(url('admin/canjes.php')) ?>">
    <?= vista_campo(['nombre' => 'codigo', 'etiqueta' => 'Código de canje', 'valor' => $buscado, 'atributos' => ['placeholder' => 'RTI-K-XXXXXXXX', 'maxlength' => 24, 'autocomplete' => 'off', 'spellcheck' => 'false']]) ?>
    <button class="boton" type="submit"><?= icono('search') ?> Revisar</button>
  </form>

  <?php if ($buscado !== '' && !$encontrado): ?>
  <?= vista_aviso('error', '<strong>Ese código no es de un canje.</strong> Revisa que esté bien escrito: empieza con RTI-K- y sigue con 8 letras o números.') ?>
  <?php elseif ($encontrado): ?>
  <div class="canje-hallado canje-hallado--<?= e($encontrado['estado']) ?>">
    <div>
      <p class="canje-hallado__nombre"><?= e($encontrado['recompensa_nombre']) ?> <span class="estado estado--<?= $etiquetas[$encontrado['estado']][1] ?>"><?= $etiquetas[$encontrado['estado']][0] ?></span></p>
      <dl class="ficha">
        <div><dt>Código</dt><dd><span class="codigo"><?= e($encontrado['codigo']) ?></span></dd></div>
        <div><dt>De</dt><dd><?= e(trim($encontrado['nombres'] . ' ' . mb_substr((string) $encontrado['apellidos'], 0, 1)) . '.') ?></dd></div>
        <div><dt>Canjeado</dt><dd><?= e(fecha_hora_cl($encontrado['creado_en'])) ?> · <?= numero_cl($encontrado['puntos']) ?> puntos</dd></div>
        <?php if ($encontrado['estado'] !== 'emitido'): ?>
        <div><dt><?= $encontrado['estado'] === 'usado' ? 'Usado' : 'Anulado' ?></dt><dd><?= e(fecha_hora_cl($encontrado['usado_en'] ?? $encontrado['anulado_en'])) ?><?= $encontrado['atendido_por_nombre'] ? ' · ' . e(nombre_corto($encontrado['atendido_por_nombre'])) : '' ?><?= $encontrado['motivo'] ? ' · ' . e($encontrado['motivo']) : '' ?></dd></div>
        <?php endif; ?>
      </dl>
    </div>
    <?php if ($encontrado['estado'] === 'emitido'): ?>
    <div class="canje-hallado__acciones">
      <form method="post" action="<?= e(url('admin/canjes.php')) ?>" data-una-vez>
        <?= csrf_campo() ?>
        <input type="hidden" name="canje" value="<?= (int) $encontrado['id'] ?>"><input type="hidden" name="codigo" value="<?= e($encontrado['codigo']) ?>">
        <button class="boton" type="submit" name="accion" value="usado"><?= icono('check-lg') ?> Marcar como usado</button>
      </form>
      <details>
        <summary>Anular y devolver los puntos</summary>
        <form class="formulario" method="post" action="<?= e(url('admin/canjes.php')) ?>" data-una-vez>
          <?= csrf_campo() ?>
          <input type="hidden" name="canje" value="<?= (int) $encontrado['id'] ?>"><input type="hidden" name="codigo" value="<?= e($encontrado['codigo']) ?>">
          <?= vista_campo(['nombre' => 'motivo', 'etiqueta' => 'Motivo', 'valor' => '', 'ayuda' => 'Se le envía a la persona. Por ejemplo: el comercio ya no tiene esta recompensa.', 'atributos' => ['maxlength' => 200, 'autocomplete' => 'off']]) ?>
          <button class="boton boton--secundario" type="submit" name="accion" value="anulado">Anular el canje</button>
        </form>
      </details>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<section class="tarjeta" aria-labelledby="lista-titulo">
  <h2 id="lista-titulo">Todos los canjes</h2>
  <nav class="filtros" aria-label="Filtrar canjes">
    <?php foreach ($estados as $clave => $texto): ?>
    <a href="<?= e(url('admin/canjes.php?estado=' . $clave)) ?>"<?= $filtro === $clave ? ' aria-current="true"' : '' ?>><?= e($texto) ?> <span><?= (int) $totales[$clave] ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php if (!$lista): ?>
  <p class="tabla__vacia"><?= ['emitido' => 'No hay canjes por usar.', 'usado' => 'Todavía no se usa ningún canje.', 'anulado' => 'No hay canjes anulados.'][$filtro] ?></p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Recompensa</th><th scope="col">Código</th><th scope="col">De</th><th scope="col">Canjeado</th><th scope="col">Puntos</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($lista as $c): ?>
        <tr>
          <td class="tabla__principal"><?= e($c['recompensa_nombre']) ?><small><?= e((string) $c['categoria']) ?></small></td>
          <td data-etiqueta="Código"><span class="codigo"><?= e($c['codigo']) ?></span></td>
          <td data-etiqueta="De"><?= e(trim($c['nombres'] . ' ' . mb_substr((string) $c['apellidos'], 0, 1)) . '.') ?></td>
          <td data-etiqueta="Canjeado"><?= e(fecha_cl($c['creado_en'])) ?></td>
          <td data-etiqueta="Puntos"><?= numero_cl($c['puntos']) ?></td>
          <td class="tabla__acciones"><a href="<?= e(url('admin/canjes.php?codigo=' . $c['codigo'])) ?>"><?= $c['estado'] === 'emitido' ? 'Atender' : 'Ver' ?><span class="solo-lectores"> el canje <?= e($c['codigo']) ?></span></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
