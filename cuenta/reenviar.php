<?php
// -- Vuelvo a enviar el enlace de confirmación si no llegó.
/**
 * Reenviar el enlace de confirmación (RF-03).
 * La respuesta es siempre la misma, exista o no la cuenta, para no revelar
 * qué correos están registrados.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

redirigir_si_hay_sesion();
sin_cache();

$correo = (string) ($_SESSION['registro_correo'] ?? '');
$enviado = false;
$error = null;

if (es_post()) {
    csrf_verificar();
    if (limite_superado('reenviar', 5, 3600)) {
        error_demasiados_intentos();
    }
    $correo = correo_normalizar(mb_substr(entrada('correo'), 0, 120));

    if (!correo_valido($correo)) {
        $error = 'Escribe un correo válido, por ejemplo nombre@correo.cl.';
    } else {
        limite_anotar('reenviar');
        $usuario = cuenta_por_correo($correo);
        if ($usuario && $usuario['estado'] === 'sin_confirmar') {
            cuenta_enviar_confirmacion($usuario);
        }
        $enviado = true;
    }
}

vista_cabecera(['titulo' => 'Reenviar confirmación', 'indexar' => false]);
?>

<div class="contenedor acceso acceso--centrado">
  <div class="acceso__caja">
    <h1>Reenviar el enlace de confirmación</h1>

    <?php if ($enviado): ?>
    <?= vista_aviso('exito', 'Si <strong>' . e($correo) . '</strong> tiene una cuenta sin confirmar, acabamos de enviarle un enlace nuevo. Vence en ' . (int) config('seguridad.confirmar_horas') . ' horas. Revisa también la carpeta de spam.') ?>
    <?= vista_nota_correo() ?>
    <div class="acceso__enlaces">
      <p><a href="<?= e(url('cuenta/ingresar.php')) ?>">Volver a iniciar sesión</a></p>
    </div>
    <?php else: ?>
    <p>Escribe el correo con que creaste la cuenta y te enviaremos un enlace nuevo.</p>
    <form class="formulario" method="post" action="<?= e(url('cuenta/reenviar.php')) ?>" data-una-vez novalidate>
      <?= csrf_campo() ?>
      <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo de tu cuenta', 'tipo' => 'email', 'valor' => $correo, 'error' => $error,
          'atributos' => ['autocomplete' => 'email', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
      <button class="boton boton--grande boton--ancho" type="submit">Enviar enlace</button>
    </form>
    <div class="acceso__enlaces">
      <p><a href="<?= e(url('cuenta/ingresar.php')) ?>">Volver a iniciar sesión</a></p>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php vista_pie(['bot' => false]);
