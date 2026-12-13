<?php
// -- Aquí llega el enlace del correo para confirmar una cuenta nueva.
/**
 * Confirmación del correo (CU-06, RF-03). Llega aquí el enlace del correo.
 * La persona queda Activa. La empresa queda Pendiente de revisión (RF-04).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

sin_cache();
if (limite_superado('confirmar', 30, 900)) {
    error_demasiados_intentos();
}
limite_anotar('confirmar');

$usuario = cuenta_confirmar(entrada('token'));
unset($_SESSION['registro_correo'], $_SESSION['registro_tipo']);

vista_cabecera(['titulo' => $usuario ? 'Correo confirmado' : 'El enlace no sirve', 'indexar' => false]);
?>

<div class="contenedor">
  <?php if ($usuario && !empty($usuario['correo_cambiado'])): ?>
  <section class="mensaje">
    <span class="mensaje__icono"><?= icono('envelope-check') ?></span>
    <h1>Correo actualizado</h1>
    <p class="bajada">Desde ahora entras a RenuevaTI con <strong><?= e($usuario['correo']) ?></strong>. Los avisos y certificados llegarán a esa dirección.</p>
    <a class="boton boton--grande" href="<?= e(url(actor() ? 'usuario/cuenta.php' : 'cuenta/ingresar.php')) ?>"><?= actor() ? 'Volver a mi cuenta' : 'Ingresar' ?></a>
  </section>

  <?php elseif ($usuario && $usuario['estado'] !== 'sin_confirmar' && empty($usuario['recien_confirmada'])): ?>
  <section class="mensaje">
    <span class="mensaje__icono"><?= icono('check-lg') ?></span>
    <h1>Tu correo ya estaba confirmado</h1>
    <p class="bajada">No hace falta hacer nada más. Puedes ingresar a tu cuenta.</p>
    <a class="boton boton--grande" href="<?= e(url(actor() ? 'usuario/panel.php' : 'cuenta/ingresar.php')) ?>"><?= actor() ? 'Ir a mi panel' : 'Ingresar' ?></a>
  </section>

  <?php elseif ($usuario && $usuario['tipo'] === 'empresa'): ?>
  <section class="mensaje">
    <span class="mensaje__icono"><?= icono('building-check') ?></span>
    <h1>Correo confirmado</h1>
    <p class="bajada">Recibimos el registro de <strong><?= e($usuario['razon_social']) ?></strong>. Ahora revisaremos los datos de la empresa y te responderemos en un plazo de <?= (int) parametro('plazo_empresas_h', '72') ?> horas.</p>
    <p>Mientras tanto puedes ingresar a tu cuenta, pero todavía no declarar equipos.</p>
    <a class="boton boton--grande" href="<?= e(url('cuenta/ingresar.php')) ?>">Ingresar</a>
  </section>

  <?php elseif ($usuario): ?>
  <section class="mensaje">
    <span class="mensaje__icono"><?= icono('check-lg') ?></span>
    <h1>Tu cuenta está activa</h1>
    <p class="bajada">Listo, <?= e($usuario['nombres']) ?>. Confirmaste tu correo y ya puedes ingresar para declarar tu primer equipo.</p>
    <a class="boton boton--grande" href="<?= e(url('cuenta/ingresar.php')) ?>">Ingresar</a>
  </section>

  <?php else: ?>
  <section class="mensaje">
    <span class="mensaje__icono mensaje__icono--alerta"><?= icono('link-45deg') ?></span>
    <h1>Este enlace ya no sirve</h1>
    <p class="bajada">Los enlaces de confirmación vencen en <?= (int) config('seguridad.confirmar_horas') ?> horas y se usan una sola vez.</p>
    <p>Si ya confirmaste tu correo, simplemente ingresa. Si no, pide un enlace nuevo.</p>
    <div class="fila-botones">
      <a class="boton" href="<?= e(url('cuenta/reenviar.php')) ?>">Pedir un enlace nuevo</a>
      <a class="boton boton--secundario" href="<?= e(url('cuenta/ingresar.php')) ?>">Ingresar</a>
    </div>
  </section>
  <?php endif; ?>
</div>

<?php vista_pie(['bot' => false]);
