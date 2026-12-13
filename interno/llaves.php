<?php
// -- Llaves de acceso (entrar con huella): apagado por ahora en la configuración.
/**
 * Mis llaves de acceso (passkeys) de un trabajador: entrar con huella, rostro o PIN,
 * sin contraseña ni código.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador');
if (!llaves_activas()) {
    redirigir('interno/inicio.php');   // apagadas en config (seguridad.llaves_acceso)
}
sin_cache();

if (es_post()) {
    csrf_verificar();
    if (entrada('accion') === 'eliminar_llave') {
        llave_eliminar($actor, (int) ($_POST['llave'] ?? 0))
            ? aviso('exito', 'Llave eliminada: ya no sirve para entrar.')
            : aviso('error', 'Esa llave ya no existe.');
    }
    redirigir('interno/llaves.php');
}

vista_interno_abrir(['titulo' => 'Mis llaves de acceso', 'activa' => 'llaves']);
?>

<div class="titulo-pagina">
  <h1>Mis llaves de acceso</h1>
</div>

<?= vista_ayuda_interna('llaves') ?>

<section class="tarjeta" aria-label="Llaves de acceso">
  <?= vista_llaves($actor, 'interno/llaves.php') ?>
</section>

<section class="tarjeta" aria-labelledby="por-que-titulo">
  <h2 id="por-que-titulo">Por qué es más seguro</h2>
  <ul class="llaves__razones">
    <li><strong>No se puede adivinar ni robar a distancia:</strong> la clave privada queda en el chip de tu dispositivo.</li>
    <li><strong>No sirve en un sitio falso:</strong> la firma incluye el dominio de RenuevaTI.</li>
    <li><strong>Son dos factores en uno:</strong> tu dispositivo y tu huella, rostro o PIN.</li>
  </ul>
  <p class="nota-chica">Es el estándar WebAuthn (FIDO2) del W3C. Agregar o eliminar una llave queda en el registro de actividad y te avisamos por correo. Si pierdes el dispositivo, elimina su llave aquí o pide al administrador que desactive tu cuenta.</p>
</section>

<?php vista_interno_cerrar(['scripts' => ['llaves.js']]);
