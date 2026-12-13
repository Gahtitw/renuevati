<?php
// -- Después de ingresar, mando a cada trabajador a su pantalla.
/**
 * Inicio de los trabajadores después del ingreso en dos pasos.
 * Cada rol va directo a su pantalla de trabajo. Esta página solo se ve si en el
 * futuro se agrega un rol que todavía no tiene pantallas.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador');
if ($actor['rol'] === 'administrador') {
    redirigir('admin/panel.php');
}
if ($actor['rol'] === 'operario') {
    redirigir('operario/recepcion.php');
}
if ($actor['rol'] === 'tecnico') {
    redirigir('tecnico/cola.php');
}
if ($actor['rol'] === 'supervisor') {
    redirigir('supervisor/aprobaciones.php');
}

vista_interno_abrir(['titulo' => 'Inicio', 'activa' => 'inicio']);
?>

<div class="titulo-pagina">
  <h1>Hola, <?= e($actor['nombre']) ?></h1>
  <span class="estado estado--ok"><?= e(ROLES_INTERNOS[$actor['rol']] ?? $actor['rol']) ?></span>
</div>

<?= vista_aviso('info', 'Tu rol no tiene pantallas de trabajo asignadas. Puedes buscar cualquier equipo con el buscador de arriba: por sticker, serie o RUT. Si falta algo, habla con un administrador.') ?>

<section class="tarjeta">
  <h2>Tu sesión</h2>
  <p>Ingresaste con verificación en dos pasos. La sesión se cierra sola tras <?= (int) config('seguridad.sesion_interna_min') ?> minutos sin uso, y cada acción queda en el registro de actividad.</p>
</section>

<?php vista_interno_cerrar();
