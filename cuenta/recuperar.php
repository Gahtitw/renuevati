<?php
// -- Aquí se pide el enlace para crear una contraseña nueva.
/**
 * P05 · Recuperar contraseña (CU-08, RF-06). Sirve para usuarios y trabajadores.
 * La respuesta es siempre la misma, tenga o no cuenta el correo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

sin_cache();

$correo = '';
$enviado = false;
$error = null;
$minutos = (int) config('seguridad.recuperar_minutos');

if (es_post()) {
    csrf_verificar();
    if (limite_superado('recuperar', 5, 900)) {
        error_demasiados_intentos();
    }
    $correo = correo_normalizar(mb_substr(entrada('correo'), 0, 120));

    if (!correo_valido($correo)) {
        $error = 'Escribe un correo válido, por ejemplo nombre@correo.cl.';
    } else {
        limite_anotar('recuperar');
        cuenta_solicitar_recuperacion($correo);
        $enviado = true;
    }
}

vista_cabecera(['titulo' => 'Recuperar contraseña', 'indexar' => false]);
?>

<div class="contenedor acceso acceso--centrado">
  <div class="acceso__caja">
    <h1>Recuperar contraseña</h1>

    <?php if ($enviado): ?>
    <?= vista_aviso('exito', 'Si <strong>' . e($correo) . '</strong> tiene una cuenta, acabamos de enviarle un enlace para crear una contraseña nueva. Vence en ' . $minutos . ' minutos. Revisa también la carpeta de spam.') ?>
    <?= vista_nota_correo() ?>
    <?php else: ?>
    <p>Te enviaremos un enlace para crear una nueva. Sirve también para cuentas de trabajadores.</p>
    <form class="formulario" method="post" action="<?= e(url('cuenta/recuperar.php')) ?>" data-una-vez novalidate>
      <?= csrf_campo() ?>
      <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo de tu cuenta', 'tipo' => 'email', 'valor' => $correo, 'error' => $error,
          'ayuda' => "El enlace se usa una sola vez y vence en {$minutos} minutos.",
          'atributos' => ['autocomplete' => 'email', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
      <button class="boton boton--grande boton--ancho" type="submit">Enviar enlace</button>
    </form>
    <?php endif; ?>

    <div class="acceso__enlaces">
      <p><a href="<?= e(url('cuenta/ingresar.php')) ?>">Volver a iniciar sesión</a></p>
    </div>
  </div>
</div>

<?php vista_pie(['bot' => false]);
