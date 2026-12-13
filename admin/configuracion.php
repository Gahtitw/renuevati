<?php
// -- Valores del sistema y tabla de puntos.
/**
 * A03 · Tabla de puntos y configuración (CU-37, RF-65, RNF-22).
 * Los valores de negocio se editan aquí, sin tocar el código. Cada cambio
 * queda en el registro de actividad con quién lo hizo y cuándo.
 * También se administran las recompensas del canje.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$error_tabla = null;
$errores_param = [];
$enviado_tabla = null;
$enviado_param = null;

if (es_post()) {
    csrf_verificar();
    if (entrada('accion') === 'tabla') {
        $enviado_tabla = (array) ($_POST['puntos'] ?? []);
        [$cambios, $error_tabla] = tabla_puntos_guardar($enviado_tabla, $actor);
        if ($error_tabla === null) {
            aviso('exito', $cambios === 0 ? 'No había cambios en la tabla de puntos.' : 'Tabla de puntos guardada: ' . $cambios . ($cambios === 1 ? ' valor cambió.' : ' valores cambiaron.'));
            redirigir('admin/configuracion.php');
        }
    } elseif (entrada('accion') === 'parametros') {
        $enviado_param = (array) ($_POST['parametro'] ?? []);
        [$cambios, $errores_param] = parametros_guardar($enviado_param, $actor);
        if (!$errores_param) {
            aviso('exito', $cambios === 0 ? 'No había cambios en los parámetros.' : 'Parámetros guardados: ' . $cambios . ($cambios === 1 ? ' valor cambió.' : ' valores cambiaron.'));
            redirigir('admin/configuracion.php');
        }
    }
}

$tabla = tabla_puntos_completa();
$ultimo = tabla_puntos_ultimo_cambio();
$recompensas = recompensas_todas();
$estados = ['funciona' => 'Funciona', 'se_puede_reparar' => 'Se puede reparar', 'solo_reciclaje' => 'Solo reciclaje'];
$ver = ($_GET['ver'] ?? '') === 'recompensas' ? 'recompensas' : 'valores';

vista_interno_abrir(['titulo' => $ver === 'recompensas' ? 'Recompensas' : 'Valores', 'activa' => $ver === 'recompensas' ? 'recompensas' : 'configuracion']);
?>

<div class="titulo-pagina">
  <h1><?= $ver === 'recompensas' ? 'Recompensas' : 'Valores' ?></h1>
  <?php if ($ver === 'recompensas'): ?><a class="boton boton--secundario" href="<?= e(url('admin/recompensa.php')) ?>"><?= icono('plus-lg') ?> Nueva recompensa</a><?php endif; ?>
</div>

<?= vista_ayuda_interna('adm-configuracion') ?>

<?php if ($ver === 'valores'): ?>
<section class="tarjeta" aria-labelledby="tabla-titulo">
  <div class="tarjeta__cabeza">
    <h2 id="tabla-titulo">Tabla de puntos</h2>
    <?php if ($ultimo && $ultimo['nombre']): ?>
    <span class="subtitulo">Última modificación: <?= e(fecha_cl($ultimo['actualizado_en'])) ?>, <?= e(nombre_corto($ultimo['nombre'])) ?></span>
    <?php endif; ?>
  </div>
  <p>Es el <strong>mínimo garantizado</strong>: si el <?= (int) parametro('parte_persona', '25') ?> % de lo que vale el equipo da más, se paga eso.</p>
  <?php if ($error_tabla): ?><?= vista_aviso('error', e($error_tabla)) ?><?php endif; ?>
  <form class="formulario" method="post" action="<?= e(url('admin/configuracion.php')) ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="tabla">
    <div class="tabla-caja">
      <table class="tabla tabla--densa">
        <thead>
          <tr><th scope="col">Categoría</th><?php foreach ($estados as $texto): ?><th scope="col"><?= e($texto) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
          <?php foreach ($tabla as $categoria_id => $fila): ?>
          <tr>
            <th scope="row"><?= e($fila['nombre']) ?><?= $fila['por_kg'] ? '<br><small>puntos por kilo</small>' : '' ?></th>
            <?php foreach ($estados as $estado => $texto): $valor = $enviado_tabla[$categoria_id][$estado] ?? ($fila['valores'][$estado] ?? 0); ?>
            <td>
              <label class="solo-lectores" for="p-<?= $categoria_id ?>-<?= $estado ?>">Puntos de <?= e($fila['nombre']) ?> cuando <?= e(mb_strtolower($texto)) ?></label>
              <input class="campo-chico campo-chico--numero" type="number" id="p-<?= $categoria_id ?>-<?= $estado ?>" name="puntos[<?= $categoria_id ?>][<?= $estado ?>]" min="0" max="100000" value="<?= e((string) $valor) ?>" required>
            </td>
            <?php endforeach; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="fila-botones">
      <button class="boton" type="submit">Guardar tabla de puntos</button>
      <span class="nota-chica">Valen para los equipos que se revisen desde ahora.</span>
    </div>
  </form>
</section>

<details class="plegable"<?= $errores_param ? ' open' : '' ?>>
  <summary><h2>Parámetros</h2> <small>Plazos, umbrales y límites</small></summary>
  <div class="plegable__cuerpo">
  <form class="formulario" method="post" action="<?= e(url('admin/configuracion.php')) ?>" novalidate>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="parametros">
    <div class="rejilla-campos">
      <?php foreach (PARAMETROS_EDITABLES as $clave => [$etiqueta, $unidad, $minimo, $maximo]): ?>
      <?= vista_campo(['nombre' => 'parametro[' . $clave . ']', 'etiqueta' => $etiqueta . ' (' . $unidad . ')', 'tipo' => 'number',
          'valor' => (string) ($enviado_param[$clave] ?? parametro($clave)), 'error' => $errores_param[$clave] ?? null,
          'atributos' => ['id' => 'campo-' . $clave, 'min' => $minimo, 'max' => $maximo]]) ?>
      <?php endforeach; ?>
    </div>
    <button class="boton" type="submit">Guardar parámetros</button>
  </form>
  </div>
</details>

<?php else: ?>
<section class="tarjeta" aria-label="Recompensas del canje">
  <?php if (!$recompensas): ?>
  <p class="tabla__vacia">Todavía no hay recompensas. Sin recompensas, las personas no pueden canjear sus puntos.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Recompensa</th><th scope="col">Categoría</th><th scope="col">Cuesta</th><th scope="col">Puntos</th><th scope="col">Canjes</th><th scope="col">Estado</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($recompensas as $r): ?>
        <tr>
          <td class="tabla__principal"><?= icono($r['icono']) ?> <?= e($r['nombre']) ?><small><?= e($r['descripcion']) ?></small></td>
          <td data-etiqueta="Categoría"><?= e($r['categoria']) ?></td>
          <td data-etiqueta="Cuesta">$<?= numero_cl($r['costo']) ?></td>
          <td data-etiqueta="Puntos"><?= numero_cl($r['puntos']) ?></td>
          <td data-etiqueta="Canjes"><?= (int) $r['canjes'] ?></td>
          <td><?= $r['activo'] ? '<span class="estado estado--ok">Visible</span>' : '<span class="estado">Oculta</span>' ?></td>
          <td class="tabla__acciones"><a href="<?= e(url('admin/recompensa.php?id=' . (int) $r['id'])) ?>">Editar<span class="solo-lectores"> <?= e($r['nombre']) ?></span></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php vista_interno_cerrar();
