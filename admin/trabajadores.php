<?php
// -- Crear y administrar las cuentas de los trabajadores.
/**
 * A02 · Trabajadores (CU-35, RF-63).
 * Crear (recibe un enlace para fijar su contraseña), editar, activar y
 * desactivar. Los trabajadores no se eliminan.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$errores = [];
$v = ['nombre' => '', 'correo' => '', 'rol' => ''];
$editar_id = (int) ($_GET['editar'] ?? 0);

if (es_post()) {
    csrf_verificar();
    $accion = entrada('accion');
    $id = (int) ($_POST['id'] ?? 0);

    if ($accion === 'crear' || $accion === 'editar') {
        $v = ['nombre' => mb_substr(entrada('nombre'), 0, 200), 'correo' => mb_substr(entrada('correo'), 0, 120), 'rol' => entrada('rol')];
        $errores = trabajador_guardar($accion === 'editar' ? $id : null, $v, $actor);
        if (!$errores) {
            aviso('exito', $accion === 'crear'
                ? 'Creaste a ' . $v['nombre'] . '. Le enviamos un correo para que fije su contraseña.'
                : 'Guardaste los cambios de ' . $v['nombre'] . '.');
            redirigir('admin/trabajadores.php');
        }
        $editar_id = $accion === 'editar' ? $id : 0;
    } elseif ($accion === 'activar' || $accion === 'desactivar') {
        $error = trabajador_cambiar_activo($id, $accion === 'activar', $actor);
        aviso($error ? 'error' : 'exito', $error ?? ($accion === 'activar' ? 'Trabajador activado.' : 'Trabajador desactivado: ya no puede ingresar.'));
        redirigir('admin/trabajadores.php');
    } elseif ($accion === 'reenviar') {
        $t = bd_fila('SELECT * FROM trabajador WHERE id = ? AND activo = 1', [$id]);
        if ($t) {
            trabajador_enviar_enlace($t);
            aviso('exito', 'Enviamos a ' . $t['correo'] . ' un enlace nuevo para fijar su contraseña.');
        }
        redirigir('admin/trabajadores.php');
    }
}

$trabajadores = trabajadores_todos();
$editando = null;
foreach ($trabajadores as $t) {
    if ((int) $t['id'] === $editar_id) {
        $editando = $t;
        if (!$errores) {
            $v = ['nombre' => $t['nombre'], 'correo' => $t['correo'], 'rol' => $t['rol']];
        }
    }
}

vista_interno_abrir(['titulo' => 'Trabajadores', 'activa' => 'trabajadores']);
?>

<div class="titulo-pagina">
  <h1>Trabajadores</h1>
</div>

<?= vista_ayuda_interna('adm-trabajadores') ?>

<div class="dos-columnas dos-columnas--lado">
  <section class="tarjeta" aria-label="Lista de trabajadores">
    <div class="tabla-caja">
      <table class="tabla tabla--densa tabla--fichas">
        <thead><tr><th scope="col">Nombre</th><th scope="col">Rol</th><th scope="col">Estado</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
        <tbody>
          <?php foreach ($trabajadores as $t): ?>
          <tr>
            <td class="tabla__principal"><?= e($t['nombre']) ?><small><?= e($t['correo']) ?></small></td>
            <td data-etiqueta="Rol"><?= e(ROLES_INTERNOS[$t['rol']] ?? $t['rol']) ?></td>
            <td>
              <?php if (!$t['activo']): ?><span class="estado">Inactivo</span>
              <?php elseif (!$t['tiene_clave']): ?><span class="estado estado--alerta">Sin contraseña</span>
              <?php else: ?><span class="estado estado--ok">Activo</span><?php endif; ?>
            </td>
            <td>
              <div class="acciones">
                <a class="boton boton--secundario boton--chico" href="<?= e(url('admin/trabajadores.php?editar=' . (int) $t['id'])) ?>">Editar<span class="solo-lectores"> a <?= e($t['nombre']) ?></span></a>
                <form method="post" action="<?= e(url('admin/trabajadores.php')) ?>">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                  <?php if ($t['activo'] && !$t['tiene_clave']): ?>
                  <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="reenviar">Reenviar enlace</button>
                  <?php endif; ?>
                  <?php if ((int) $t['id'] !== (int) $actor['id']): ?>
                  <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="<?= $t['activo'] ? 'desactivar' : 'activar' ?>"><?= $t['activo'] ? 'Desactivar' : 'Activar' ?><span class="solo-lectores"> a <?= e($t['nombre']) ?></span></button>
                  <?php endif; ?>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="tarjeta" aria-labelledby="formulario-titulo">
    <h2 id="formulario-titulo"><?= $editando ? 'Editar trabajador' : 'Nuevo trabajador' ?></h2>
    <form class="formulario" method="post" action="<?= e(url('admin/trabajadores.php' . ($editando ? '?editar=' . (int) $editando['id'] : ''))) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="<?= $editando ? 'editar' : 'crear' ?>">
      <?php if ($editando): ?><input type="hidden" name="id" value="<?= (int) $editando['id'] ?>"><?php endif; ?>
      <?= vista_campo(['nombre' => 'nombre', 'etiqueta' => 'Nombre y apellido', 'valor' => $v['nombre'], 'error' => $errores['nombre'] ?? null,
          'atributos' => ['maxlength' => 120, 'autocomplete' => 'off']]) ?>
      <?php if ($editando): ?>
      <p><strong>Correo:</strong> <?= e($editando['correo']) ?>. El correo no se cambia: si hace falta, desactiva esta cuenta y crea otra.</p>
      <?php else: ?>
      <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo de trabajo', 'tipo' => 'email', 'valor' => $v['correo'], 'error' => $errores['correo'] ?? null,
          'atributos' => ['maxlength' => 120, 'autocomplete' => 'off', 'placeholder' => 'nombre@renuevati.cl']]) ?>
      <?php endif; ?>
      <div class="campo<?= isset($errores['rol']) ? ' campo--error' : '' ?>">
        <label for="campo-rol">Rol</label>
        <select id="campo-rol" name="rol" required>
          <option value="">Elige un rol</option>
          <?php foreach (ROLES_INTERNOS as $clave => $texto): ?>
          <option value="<?= e($clave) ?>"<?= $v['rol'] === $clave ? ' selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errores['rol'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['rol']) ?></p><?php endif; ?>
      </div>
      <div class="fila-botones">
        <button class="boton" type="submit"><?= $editando ? 'Guardar cambios' : 'Crear trabajador' ?></button>
        <?php if ($editando): ?><a class="boton boton--secundario" href="<?= e(url('admin/trabajadores.php')) ?>">Cancelar</a><?php endif; ?>
      </div>
    </form>
    <?php if (!$editando): ?>
    <p class="nota-chica">Recibirá un correo para fijar su contraseña (el enlace vence en <?= (int) config('seguridad.confirmar_horas') ?> horas). Los trabajadores se desactivan, no se eliminan.</p>
    <?= vista_nota_correo() ?>
    <?php endif; ?>
  </section>
</div>

<?php vista_interno_cerrar();
