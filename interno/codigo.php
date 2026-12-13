<?php
// -- Paso 2 del ingreso de trabajadores: el código de 6 números que llega por correo.
/**
 * P06b · Ingreso interno, paso 2: código de 6 dígitos (CU-19, RF-07).
 * El código vence en 10 minutos, admite 5 intentos y se puede reenviar cada 30 segundos.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

redirigir_si_hay_sesion();
sin_cache();

// Solo llega aquí quien pasó el paso 1 hace menos de 15 minutos.
$pendiente = $_SESSION['interno_pendiente'] ?? null;
if (!$pendiente || time() - (int) $pendiente['desde'] > 900) {
    unset($_SESSION['interno_pendiente']);
    aviso('info', 'Empieza el ingreso de nuevo con tu contraseña.');
    redirigir('interno/ingresar.php');
}

$trabajador_id = (int) $pendiente['id'];
$error = null;
$aviso_ok = null;

if (es_post()) {
    csrf_verificar();
    if (limite_superado('codigo_interno', 20, 900)) {
        error_demasiados_intentos();
    }

    if (entrada('accion') === 'reenviar') {
        if (interno_espera_reenvio($trabajador_id) > 0) {
            $error = 'Espera unos segundos antes de pedir otro código.';
        } else {
            $trabajador = bd_fila('SELECT * FROM trabajador WHERE id = ? AND activo = 1', [$trabajador_id]);
            if ($trabajador) {
                interno_enviar_codigo($trabajador);
                limite_anotar('codigo_interno');
                $aviso_ok = 'Enviamos un código nuevo. El anterior dejó de servir.';
            }
        }
    } else {
        $resultado = interno_verificar_codigo($trabajador_id, entrada('codigo'));
        if ($resultado['ok']) {
            redirigir('interno/inicio.php');
        }
        limite_anotar('codigo_interno');
        $error = match ($resultado['motivo']) {
            'incorrecto' => 'El código no es correcto. Te quedan ' . (int) $resultado['restantes']
                . ($resultado['restantes'] === 1 ? ' intento.' : ' intentos.'),
            'agotado' => 'Se acabaron los intentos para este código. Pide uno nuevo.',
            default => 'El código venció. Pide uno nuevo.',
        };
    }
}

$espera = interno_espera_reenvio($trabajador_id);

vista_cabecera(['titulo' => 'Código de ingreso', 'indexar' => false]);
?>

<div class="contenedor acceso acceso--centrado">
  <div class="acceso__caja">
    <h1>Ingreso interno</h1>

    <ol class="dos-pasos" aria-label="Pasos del ingreso">
      <li class="hecho"><span><?= icono('check-lg') ?></span> Contraseña</li>
      <li aria-current="step"><span>2</span> Código</li>
    </ol>

    <p>Escribe el código de 6 dígitos que enviamos a <strong><?= e(correo_oculto($pendiente['correo'])) ?></strong>.</p>

    <?php if ($error): ?><?= vista_aviso('error', e($error)) ?><?php endif; ?>
    <?php if ($aviso_ok): ?><?= vista_aviso('exito', e($aviso_ok)) ?><?php endif; ?>

    <form class="formulario" method="post" action="<?= e(url('interno/codigo.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <div class="campo campo--codigo">
        <label for="campo-codigo">Código de 6 dígitos</label>
        <input type="text" id="campo-codigo" name="codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
               autocomplete="one-time-code" required autofocus data-solo-digitos aria-describedby="codigo-ayuda">
        <p class="campo__ayuda" id="codigo-ayuda">Vence en <?= (int) config('seguridad.codigo_minutos') ?> minutos. Tras <?= (int) config('seguridad.codigo_intentos') ?> códigos erróneos hay que pedir otro. Nunca lo compartas.</p>
      </div>
      <button class="boton boton--grande boton--ancho" type="submit" name="accion" value="verificar">Verificar e ingresar</button>
    </form>

    <form method="post" action="<?= e(url('interno/codigo.php')) ?>">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="reenviar">
      <button class="boton boton--secundario boton--ancho" type="submit" data-espera="<?= (int) $espera ?>" data-texto="Reenviar código">Reenviar código</button>
    </form>

    <?= vista_nota_correo() ?>

    <div class="acceso__enlaces">
      <p><a href="<?= e(url('interno/ingresar.php')) ?>">Volver al paso anterior</a></p>
    </div>
  </div>
</div>

<?php vista_pie(['bot' => false]);
