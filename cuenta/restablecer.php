<?php
// -- Aquí se crea la contraseña nueva con el enlace del correo.
/**
 * Crear una contraseña nueva con el enlace del correo (CU-08, RF-06).
 * El enlace vence en 30 minutos y sirve una sola vez.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

sin_cache();
if (limite_superado('restablecer', 20, 900)) {
    error_demasiados_intentos();
}

$valor_token = entrada('token');
// Sirve para dos enlaces: recuperar la contraseña, y fijarla por primera vez (trabajador nuevo).
$token = token_vigente('recuperar_contrasena', $valor_token) ?? token_vigente('fijar_contrasena', $valor_token);
$destinatario = $token ? recuperacion_destinatario($token) : null;
$errores = [];
$listo = false;

if (!$destinatario) {
    limite_anotar('restablecer');   // solo cuentan los enlaces que no sirven
}

if ($destinatario && es_post()) {
    csrf_verificar();
    $clave = (string) ($_POST['contrasena'] ?? '');
    $clave2 = (string) ($_POST['contrasena2'] ?? '');

    if ($problema = contrasena_problema($clave, [$destinatario['correo'], $destinatario['nombre']])) {
        $errores['contrasena'] = $problema;
    } elseif (!hash_equals($clave, $clave2)) {
        $errores['contrasena2'] = 'Las dos contraseñas no coinciden.';
    } else {
        cuenta_restablecer($token, $destinatario, $clave);
        // Si había una sesión abierta en este navegador, se cierra: hay que entrar con la clave nueva.
        if (actor()) {
            sesion_cerrar();
        }
        $listo = true;
    }
}

$minimo = (int) config('seguridad.contrasena_minimo');
$ingreso = ($destinatario['tabla'] ?? '') === 'trabajador' ? 'interno/ingresar.php' : 'cuenta/ingresar.php';

vista_cabecera(['titulo' => 'Nueva contraseña', 'indexar' => false]);
?>

<div class="contenedor acceso acceso--centrado">
  <div class="acceso__caja">
    <?php if ($listo): ?>
    <h1>Contraseña actualizada</h1>
    <?= vista_aviso('exito', 'Tu contraseña nueva ya está guardada. Las sesiones que estaban abiertas con la anterior dejaron de servir.') ?>
    <a class="boton boton--grande" href="<?= e(url($ingreso)) ?>">Ingresar</a>

    <?php elseif (!$destinatario): ?>
    <h1>Este enlace ya no sirve</h1>
    <p>Los enlaces para cambiar la contraseña vencen en <?= (int) config('seguridad.recuperar_minutos') ?> minutos y se usan una sola vez. Pide uno nuevo y ábrelo apenas llegue.</p>
    <a class="boton boton--grande" href="<?= e(url('cuenta/recuperar.php')) ?>">Pedir un enlace nuevo</a>

    <?php else: ?>
    <h1>Crea una contraseña nueva</h1>
    <p>Para la cuenta <strong><?= e(correo_oculto($destinatario['correo'])) ?></strong>.</p>
    <?= vista_errores($errores) ?>
    <form class="formulario" method="post" action="<?= e(url('cuenta/restablecer.php')) ?>" data-una-vez novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="token" value="<?= e($valor_token) ?>">
      <?= vista_campo(['nombre' => 'contrasena', 'etiqueta' => 'Contraseña nueva', 'tipo' => 'password', 'error' => $errores['contrasena'] ?? null,
          'atributos' => ['autocomplete' => 'new-password', 'maxlength' => 128, 'minlength' => $minimo]]) ?>
      <div class="fuerza" data-fuerza="campo-contrasena" data-minimo="<?= $minimo ?>" data-nivel="0">
        <div class="fuerza__barra"><span></span></div>
        <p data-fuerza-texto>Usa al menos <?= $minimo ?> caracteres. Una frase larga es mejor que una clave corta y rara.</p>
      </div>
      <?= vista_campo(['nombre' => 'contrasena2', 'etiqueta' => 'Repetir contraseña nueva', 'tipo' => 'password', 'error' => $errores['contrasena2'] ?? null,
          'atributos' => ['autocomplete' => 'new-password', 'maxlength' => 128]]) ?>
      <button class="boton boton--grande boton--ancho" type="submit">Guardar contraseña</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<?php vista_pie(['bot' => false]);
