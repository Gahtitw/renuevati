<?php
// -- Ingreso de personas y empresas con correo y contraseña.
/**
 * P03 · Iniciar sesión (CU-07, RF-05).
 * Tras 5 intentos fallidos la cuenta se bloquea 15 minutos.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

redirigir_si_hay_sesion();
sin_cache();

$correo = '';
$error = null;   // HTML ya escapado

if (es_post()) {
    csrf_verificar();
    // Además del bloqueo por cuenta, se limita cada conexión a 20 intentos en 15 minutos.
    if (limite_superado('ingreso', 20, 900)) {
        error_demasiados_intentos();
    }

    $correo = mb_substr(entrada('correo'), 0, 120);
    $clave = (string) ($_POST['contrasena'] ?? '');

    if ($correo === '' || $clave === '') {
        $error = 'Escribe tu correo y tu contraseña.';
    } else {
        $resultado = cuenta_ingresar($correo, $clave);
        if ($resultado['ok']) {
            redirigir('usuario/panel.php');
        }
        limite_anotar('ingreso');
        $error = match ($resultado['motivo']) {
            'bloqueada' => 'Por seguridad bloqueamos el ingreso a esta cuenta por '
                . (int) config('seguridad.bloqueo_minutos') . ' minutos. Podrás intentarlo de nuevo a las '
                . e(date('H:i', strtotime($resultado['hasta']))) . '.',
            'sin_confirmar' => 'Todavía no confirmas tu correo. Revisa tu bandeja de entrada o '
                . '<a href="' . e(url('cuenta/reenviar.php')) . '">pide un nuevo enlace</a>.',
            default => 'El correo o la contraseña no son correctos.',
        };
    }
}

vista_cabecera(['titulo' => 'Ingresar', 'indexar' => false]);
?>

<div class="contenedor acceso">
  <aside class="acceso__lado" aria-label="Qué puedes hacer con tu cuenta">
    <h2>Sigue tu equipo como si fuera un envío</h2>
    <ul>
      <li><?= icono('signpost-split') ?><div><strong>Recorrido con fechas</strong>Desde el punto de acopio hasta su destino final.</div></li>
      <li><?= icono('shield-check') ?><div><strong>Certificado de borrado</strong>Lo descargas en PDF apenas se borran tus datos.</div></li>
      <li><?= icono('gift') ?><div><strong>Puntos por cada equipo</strong>Si eliges “Ganar puntos” al declararlo.</div></li>
    </ul>
  </aside>

  <div class="acceso__caja">
    <h1>Bienvenido de vuelta</h1>
    <p>Ingresa con el correo de tu cuenta.</p>

    <?php if ($error): ?><?= vista_aviso('error', $error) ?><?php endif; ?>

    <form class="formulario" method="post" action="<?= e(url('cuenta/ingresar.php')) ?>" data-una-vez novalidate>
      <?= csrf_campo() ?>
      <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo', 'tipo' => 'email', 'valor' => $correo,
          'atributos' => ['autocomplete' => 'username', 'placeholder' => 'tucorreo@ejemplo.cl', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
      <?= vista_campo(['nombre' => 'contrasena', 'etiqueta' => 'Contraseña', 'tipo' => 'password',
          'atributos' => ['autocomplete' => 'current-password', 'maxlength' => 128]]) ?>
      <a class="acceso__derecha" href="<?= e(url('cuenta/recuperar.php')) ?>">¿Olvidaste tu contraseña?</a>
      <button class="boton boton--grande boton--ancho" type="submit">Ingresar</button>
    </form>
    <?= vista_llave_ingresar() ?>

    <div class="acceso__enlaces">
      <p>¿No tienes cuenta? <a href="<?= e(url('cuenta/crear.php')) ?>">Regístrate</a></p>
      <p>¿Trabajas en RenuevaTI? <a href="<?= e(url('interno/ingresar.php')) ?>">Ingreso interno</a></p>
    </div>
  </div>
</div>

<?php vista_pie(['bot' => false, 'scripts' => ['llaves.js']]);
