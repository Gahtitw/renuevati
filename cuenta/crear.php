<?php
// -- Formulario para crear una cuenta, de persona o de empresa.
/**
 * P04 · Crear cuenta (CU-05, CU-06, RF-01, RF-02, RF-03).
 * Un mismo formulario con dos variantes: persona o empresa.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

redirigir_si_hay_sesion();
sin_cache();

$tipo = entrada('tipo') === 'empresa' ? 'empresa' : 'persona';
$errores = [];
$v = ['nombres' => '', 'apellidos' => '', 'correo' => '', 'razon_social' => '', 'rut' => '',
      'direccion_retiro' => '', 'aparece_en_lista' => false, 'acepta' => false];

if (es_post()) {
    csrf_verificar();
    if (limite_superado('registro', 10, 3600)) {
        error_demasiados_intentos();
    }

    foreach (['nombres', 'apellidos', 'correo', 'razon_social', 'rut', 'direccion_retiro'] as $campo) {
        $v[$campo] = mb_substr(entrada($campo), 0, 200);
    }
    $v['aparece_en_lista'] = !empty($_POST['aparece_en_lista']);
    $v['acepta'] = !empty($_POST['acepta']);

    // Campo señuelo: las personas no lo ven; si viene lleno es un programa automático.
    if (entrada('sitio_web') !== '') {
        $_SESSION['registro_correo'] = $v['correo'];
        redirigir('cuenta/revisa-correo.php');
    }

    $errores = cuenta_registrar($tipo, $v + [
        'contrasena'  => (string) ($_POST['contrasena'] ?? ''),
        'contrasena2' => (string) ($_POST['contrasena2'] ?? ''),
    ]);

    if (!$errores) {
        limite_anotar('registro');
        $_SESSION['registro_correo'] = correo_normalizar($v['correo']);
        $_SESSION['registro_tipo'] = $tipo;
        redirigir('cuenta/revisa-correo.php');
    }
}

$minimo = (int) config('seguridad.contrasena_minimo');
$umbral = (int) parametro('umbral_empresa', '20');
$plazo = (int) parametro('plazo_empresas_h', '72');
$horas = (int) config('seguridad.confirmar_horas');

vista_cabecera([
    'titulo' => $tipo === 'empresa' ? 'Registrar una empresa' : 'Crear cuenta',
    'descripcion' => 'Crea tu cuenta en RenuevaTI para declarar equipos, seguir su recorrido y recibir el certificado de borrado.',
]);
?>

<div class="contenedor acceso">
  <?php if ($tipo === 'persona'): ?>
  <aside class="acceso__lado" aria-label="Cuenta de persona">
    <h2>Con tu cuenta, cada equipo deja huella</h2>
    <ul>
      <li><?= icono('qr-code-scan') ?><div><strong>Declaras y escaneas</strong>Tu equipo queda identificado con un sticker único.</div></li>
      <li><?= icono('shield-check') ?><div><strong>Recibes el certificado</strong>Te avisamos por correo cuando se borran tus datos.</div></li>
      <li><?= icono('gift') ?><div><strong>Donas o ganas puntos</strong>Tú eliges en cada equipo.</div></li>
    </ul>
  </aside>
  <?php else: ?>
  <aside class="acceso__lado" aria-label="Cuenta de empresa">
    <h2>Renueva los equipos de tu empresa sin riesgos</h2>
    <ul>
      <li><?= icono('truck') ?><div><strong>Retiro en tu dirección</strong>Cuando entregas <?= $umbral ?> equipos o más.</div></li>
      <li><?= icono('shield-check') ?><div><strong>Un certificado por equipo</strong>Respaldo del borrado de datos para tus auditorías.</div></li>
      <li><?= icono('award') ?><div><strong>Reconocimiento</strong>Las empresas siempre donan. A cambio pueden aparecer en “Empresas que donan” y reciben un sello.</div></li>
    </ul>
  </aside>
  <?php endif; ?>

  <div class="acceso__caja">
    <h1><?= $tipo === 'empresa' ? 'Registra tu empresa' : 'Crea tu cuenta' ?></h1>

    <nav class="tipo-cuenta" aria-label="Tipo de cuenta">
      <a href="<?= e(url('cuenta/crear.php')) ?>"<?= $tipo === 'persona' ? ' aria-current="true"' : '' ?>>
        <strong><?= icono('person') ?> Persona</strong><span>Donas o ganas puntos.</span>
      </a>
      <a href="<?= e(url('cuenta/crear.php?tipo=empresa')) ?>"<?= $tipo === 'empresa' ? ' aria-current="true"' : '' ?>>
        <strong><?= icono('building') ?> Empresa</strong><span>Solo donación, con retiro.</span>
      </a>
    </nav>

    <?= vista_errores($errores) ?>

    <form class="formulario" method="post" action="<?= e(url('cuenta/crear.php?tipo=' . $tipo)) ?>" data-una-vez novalidate>
      <?= csrf_campo() ?>
      <div class="campo-trampa" aria-hidden="true">
        <label for="sitio_web">No completes este campo</label>
        <input type="text" id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off">
      </div>

      <?php if ($tipo === 'persona'): ?>
      <div class="formulario__fila">
        <?= vista_campo(['nombre' => 'nombres', 'etiqueta' => 'Nombres', 'valor' => $v['nombres'], 'error' => $errores['nombres'] ?? null,
            'atributos' => ['autocomplete' => 'given-name', 'maxlength' => 80]]) ?>
        <?= vista_campo(['nombre' => 'apellidos', 'etiqueta' => 'Apellidos', 'valor' => $v['apellidos'], 'error' => $errores['apellidos'] ?? null,
            'atributos' => ['autocomplete' => 'family-name', 'maxlength' => 80]]) ?>
      </div>
      <?php else: ?>
      <?= vista_campo(['nombre' => 'razon_social', 'etiqueta' => 'Razón social', 'valor' => $v['razon_social'], 'error' => $errores['razon_social'] ?? null,
          'atributos' => ['autocomplete' => 'organization', 'maxlength' => 150]]) ?>
      <div class="formulario__fila">
        <?= vista_campo(['nombre' => 'rut', 'etiqueta' => 'RUT de la empresa', 'valor' => $v['rut'], 'error' => $errores['rut'] ?? null,
            'atributos' => ['placeholder' => '76.123.456-7', 'maxlength' => 12, 'autocomplete' => 'off', 'data-rut' => true]]) ?>
        <?= vista_campo(['nombre' => 'nombres', 'etiqueta' => 'Nombre de contacto', 'valor' => $v['nombres'], 'error' => $errores['nombres'] ?? null,
            'atributos' => ['autocomplete' => 'name', 'maxlength' => 80]]) ?>
      </div>
      <?= vista_campo(['nombre' => 'direccion_retiro', 'etiqueta' => 'Dirección de retiro', 'valor' => $v['direccion_retiro'], 'error' => $errores['direccion_retiro'] ?? null,
          'ayuda' => "Calle, número, oficina y comuna. Ahí retiramos cuando entregues {$umbral} equipos o más.",
          'atributos' => ['autocomplete' => 'street-address', 'maxlength' => 200]]) ?>
      <?php endif; ?>

      <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo', 'tipo' => 'email', 'valor' => $v['correo'], 'error' => $errores['correo'] ?? null,
          'ayuda' => 'Lo usarás para ingresar. Ahí te enviaremos los avisos y el certificado.',
          'atributos' => ['autocomplete' => 'email', 'maxlength' => 120, 'inputmode' => 'email']]) ?>

      <div class="formulario__fila">
        <?= vista_campo(['nombre' => 'contrasena', 'etiqueta' => 'Contraseña', 'tipo' => 'password', 'error' => $errores['contrasena'] ?? null,
            'atributos' => ['autocomplete' => 'new-password', 'maxlength' => 128, 'minlength' => $minimo]]) ?>
        <?= vista_campo(['nombre' => 'contrasena2', 'etiqueta' => 'Repetir contraseña', 'tipo' => 'password', 'error' => $errores['contrasena2'] ?? null,
            'atributos' => ['autocomplete' => 'new-password', 'maxlength' => 128]]) ?>
      </div>
      <div class="fuerza" data-fuerza="campo-contrasena" data-minimo="<?= $minimo ?>" data-nivel="0">
        <div class="fuerza__barra"><span></span></div>
        <p data-fuerza-texto>Usa al menos <?= $minimo ?> caracteres. Una frase larga es mejor que una clave corta y rara.</p>
      </div>

      <?php if ($tipo === 'empresa'): ?>
      <div class="casilla">
        <input type="checkbox" id="aparece_en_lista" name="aparece_en_lista" value="1"<?= $v['aparece_en_lista'] ? ' checked' : '' ?>>
        <label for="aparece_en_lista">Quiero que mi empresa aparezca en “Empresas que donan” <span class="campo__opcional">(opcional)</span></label>
      </div>
      <?php endif; ?>

      <div class="casilla<?= isset($errores['acepta']) ? ' casilla--error' : '' ?>">
        <input type="checkbox" id="acepta" name="acepta" value="1" required<?= $v['acepta'] ? ' checked' : '' ?><?= isset($errores['acepta']) ? ' aria-invalid="true" aria-describedby="acepta-error"' : '' ?>>
        <label for="acepta">Acepto los <a href="<?= e(url('terminos.php')) ?>" target="_blank" rel="noopener">términos y condiciones</a> y la <a href="<?= e(url('privacidad.php')) ?>" target="_blank" rel="noopener">política de privacidad</a></label>
        <?php if (isset($errores['acepta'])): ?>
        <p class="campo__error" id="acepta-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['acepta']) ?></p>
        <?php endif; ?>
      </div>

      <button class="boton boton--grande boton--ancho" type="submit"><?= $tipo === 'empresa' ? 'Registrar empresa' : 'Crear cuenta' ?></button>
    </form>

    <?php if ($tipo === 'empresa'): ?>
    <?= vista_aviso('info', 'Te enviaremos un correo para confirmar la cuenta (el enlace vence en ' . $horas . ' horas). Una vez confirmada, revisaremos tu empresa y te responderemos en un plazo de ' . $plazo . ' horas. Mientras tanto puedes entrar, pero no declarar equipos.') ?>
    <?php else: ?>
    <p>Te enviaremos un correo para confirmar la cuenta. El enlace vence en <?= $horas ?> horas.</p>
    <?php endif; ?>

    <div class="acceso__enlaces">
      <p>¿Ya tienes cuenta? <a href="<?= e(url('cuenta/ingresar.php')) ?>">Ingresa</a></p>
    </div>
  </div>
</div>

<?php vista_pie(['bot' => false]);
