<?php
// -- Paso 1 del ingreso de trabajadores: correo y contraseña.
/**
 * P06a · Ingreso interno, paso 1: contraseña (CU-19, RF-07).
 * Para operarios, técnicos, supervisores y administradores.
 * Si la contraseña es correcta se envía un código de 6 dígitos al correo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

redirigir_si_hay_sesion();
sin_cache();

$correo = '';
$error = null;

if (es_post()) {
    csrf_verificar();
    if (limite_superado('ingreso_interno', 15, 900)) {
        error_demasiados_intentos();
    }

    $correo = mb_substr(entrada('correo'), 0, 120);
    $clave = (string) ($_POST['contrasena'] ?? '');

    if ($correo === '' || $clave === '') {
        $error = 'Escribe tu correo de trabajo y tu contraseña.';
    } else {
        $resultado = interno_verificar_clave($correo, $clave);
        if ($resultado['ok']) {
            $trabajador = $resultado['trabajador'];
            interno_enviar_codigo($trabajador);
            // Todavía no hay sesión: solo se recuerda quién pasó el primer paso.
            session_regenerate_id(true);
            $_SESSION['interno_pendiente'] = [
                'id' => (int) $trabajador['id'], 'correo' => $trabajador['correo'], 'desde' => time(),
            ];
            redirigir('interno/codigo.php');
        }
        limite_anotar('ingreso_interno');
        $error = $resultado['motivo'] === 'bloqueada'
            ? 'Por seguridad bloqueamos el ingreso a esta cuenta por ' . (int) config('seguridad.bloqueo_minutos')
              . ' minutos. Podrás intentarlo de nuevo a las ' . e(date('H:i', strtotime($resultado['hasta']))) . '.'
            : 'El correo o la contraseña no son correctos.';
    }
}

vista_cabecera(['titulo' => 'Ingreso interno', 'indexar' => false]);
?>

<div class="contenedor acceso">
  <aside class="acceso__lado acceso__lado--pizarra" aria-label="Seguridad de esta cuenta">
    <h2>Acceso para el equipo de RenuevaTI</h2>
    <ul>
      <li><?= icono('shield-lock') ?><div><strong>Verificación en dos pasos</strong>Contraseña y un código que llega a tu correo de trabajo.</div></li>
      <li><?= icono('hourglass-split') ?><div><strong>Bloqueo automático</strong><?= (int) config('seguridad.bloqueo_minutos') ?> minutos tras <?= (int) config('seguridad.intentos_maximos') ?> intentos fallidos.</div></li>
      <li><?= icono('journal-check') ?><div><strong>Todo queda registrado</strong>Cada ingreso y cada acción se guardan en el registro de actividad.</div></li>
    </ul>
  </aside>

  <div class="acceso__caja">
    <h1>Ingreso interno</h1>
    <p>Operarios, técnicos, supervisores y administradores.</p>

    <ol class="dos-pasos" aria-label="Pasos del ingreso">
      <li aria-current="step"><span>1</span> Contraseña</li>
      <li><span>2</span> Código</li>
    </ol>

    <?php if ($error): ?><?= vista_aviso('error', $error) ?><?php endif; ?>

    <form class="formulario" method="post" action="<?= e(url('interno/ingresar.php')) ?>" data-una-vez novalidate>
      <?= csrf_campo() ?>
      <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo de trabajo', 'tipo' => 'email', 'valor' => $correo,
          'atributos' => ['autocomplete' => 'username', 'placeholder' => 'nombre@renuevati.cl', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
      <?= vista_campo(['nombre' => 'contrasena', 'etiqueta' => 'Contraseña', 'tipo' => 'password',
          'atributos' => ['autocomplete' => 'current-password', 'maxlength' => 128]]) ?>
      <a class="acceso__derecha" href="<?= e(url('cuenta/recuperar.php')) ?>">¿Olvidaste tu contraseña?</a>
      <button class="boton boton--grande boton--ancho" type="submit">Continuar</button>
    </form>
    <?= vista_llave_ingresar() ?>

    <div class="acceso__enlaces">
      <p>¿Buscas el ingreso de personas y empresas? <a href="<?= e(url('cuenta/ingresar.php')) ?>">Está aquí</a></p>
    </div>
  </div>
</div>

<?php vista_pie(['bot' => false, 'scripts' => ['llaves.js']]);
