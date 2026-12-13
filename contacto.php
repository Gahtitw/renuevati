<?php
// -- Formulario de contacto: guardo el mensaje y le aviso por correo al equipo.
/**
 * Contacto. Guarda el mensaje en la base y avisa por correo al equipo.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$motivos = [
    'consulta'         => 'Tengo una consulta general',
    'empresa'          => 'Quiero donar equipos de mi empresa',
    'punto_acopio'     => 'Quiero proponer o reportar un punto de acopio',
    'certificado'      => 'Tengo un problema con un certificado',
    'datos_personales' => 'Quiero ejercer mis derechos sobre mis datos personales',
    'otro'             => 'Otro motivo',
];

$v = ['nombre' => '', 'correo' => '', 'motivo' => '', 'mensaje' => ''];
$errores = [];
$enviado = !empty($_SESSION['contacto_enviado']);
unset($_SESSION['contacto_enviado']);

if (es_post()) {
    csrf_verificar();
    if (limite_superado('contacto', 5, 3600)) {
        error_demasiados_intentos();
    }

    $v['nombre']  = texto_limpio(mb_substr(entrada('nombre'), 0, 80));
    $v['correo']  = correo_normalizar(mb_substr(entrada('correo'), 0, 120));
    $v['motivo']  = entrada('motivo');
    $v['mensaje'] = texto_limpio(mb_substr((string) ($_POST['mensaje'] ?? ''), 0, 2000));

    if (!nombre_valido($v['nombre'])) {
        $errores['nombre'] = 'Escribe tu nombre (solo letras, entre 2 y 80 caracteres).';
    }
    if (!correo_valido($v['correo'])) {
        $errores['correo'] = 'Escribe un correo válido para poder responderte.';
    }
    if (!isset($motivos[$v['motivo']])) {
        $errores['motivo'] = 'Elige el motivo de tu mensaje.';
    }
    if (mb_strlen($v['mensaje']) < 20) {
        $errores['mensaje'] = 'Cuéntanos un poco más (al menos 20 caracteres).';
    }

    if (!$errores) {
        // El campo señuelo lleno delata a un programa automático: se responde igual, pero no se guarda.
        if (entrada('sitio_web') === '') {
            limite_anotar('contacto');
            bd_consulta('INSERT INTO mensaje_contacto (nombre, correo, motivo, mensaje, creado_en) VALUES (?, ?, ?, ?, ?)',
                [$v['nombre'], $v['correo'], $v['motivo'], $v['mensaje'], ahora()]);
            $id = (int) bd()->lastInsertId();
            actividad('envio_mensaje_contacto', 'mensaje_contacto', $id);
            correo_enviar((string) config('correo.contacto'), 'Contacto web: ' . $motivos[$v['motivo']], 'contacto-recibido', [
                'nombre' => $v['nombre'], 'correo' => $v['correo'],
                'motivo' => $motivos[$v['motivo']], 'mensaje' => $v['mensaje'],
            ]);
        }
        $_SESSION['contacto_enviado'] = true;
        redirigir('contacto.php');
    }
}

vista_cabecera([
    'titulo' => 'Contacto',
    'descripcion' => 'Escríbele al equipo de RenuevaTI: consultas, donaciones de empresas, puntos de acopio y derechos sobre tus datos.',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Contacto</h1>
    <p class="bajada">Cuéntanos qué necesitas. Respondemos por correo en un plazo de dos días hábiles.</p>
  </header>

  <div class="contacto">
    <div>
      <?php if ($enviado): ?>
      <?= vista_aviso('exito', '<strong>Recibimos tu mensaje.</strong> Te responderemos al correo que nos dejaste.') ?>
      <?php else: ?>
      <?= vista_errores($errores) ?>
      <form class="formulario" method="post" action="<?= e(url('contacto.php')) ?>" data-una-vez novalidate>
        <?= csrf_campo() ?>
        <div class="campo-trampa" aria-hidden="true">
          <label for="sitio_web">No completes este campo</label>
          <input type="text" id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off">
        </div>
        <div class="formulario__fila">
          <?= vista_campo(['nombre' => 'nombre', 'etiqueta' => 'Tu nombre', 'valor' => $v['nombre'], 'error' => $errores['nombre'] ?? null,
              'atributos' => ['autocomplete' => 'name', 'maxlength' => 80]]) ?>
          <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Tu correo', 'tipo' => 'email', 'valor' => $v['correo'], 'error' => $errores['correo'] ?? null,
              'atributos' => ['autocomplete' => 'email', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
        </div>
        <div class="campo<?= isset($errores['motivo']) ? ' campo--error' : '' ?>">
          <label for="campo-motivo">Motivo</label>
          <select id="campo-motivo" name="motivo" required<?= isset($errores['motivo']) ? ' aria-invalid="true" aria-describedby="campo-motivo-error"' : '' ?>>
            <option value="">Elige una opción</option>
            <?php foreach ($motivos as $clave => $texto): ?>
            <option value="<?= e($clave) ?>"<?= $v['motivo'] === $clave ? ' selected' : '' ?>><?= e($texto) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (isset($errores['motivo'])): ?>
          <p class="campo__error" id="campo-motivo-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['motivo']) ?></p>
          <?php endif; ?>
        </div>
        <div class="campo<?= isset($errores['mensaje']) ? ' campo--error' : '' ?>">
          <label for="campo-mensaje">Mensaje</label>
          <textarea id="campo-mensaje" name="mensaje" maxlength="2000" required aria-describedby="campo-mensaje-ayuda<?= isset($errores['mensaje']) ? ' campo-mensaje-error' : '' ?>"<?= isset($errores['mensaje']) ? ' aria-invalid="true"' : '' ?>><?= e($v['mensaje']) ?></textarea>
          <p class="campo__ayuda" id="campo-mensaje-ayuda">Máximo 2.000 caracteres. No escribas contraseñas ni datos bancarios.</p>
          <?php if (isset($errores['mensaje'])): ?>
          <p class="campo__error" id="campo-mensaje-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['mensaje']) ?></p>
          <?php endif; ?>
        </div>
        <button class="boton boton--grande" type="submit"><?= icono('send') ?> Enviar mensaje</button>
        <p class="campo__ayuda">Usaremos tus datos solo para responderte. Más detalles en la <a href="<?= e(url('privacidad.php')) ?>">política de privacidad</a>.</p>
      </form>
      <?php endif; ?>
    </div>

    <aside class="panel panel--suave" aria-label="Otras formas de contacto">
      <div class="contacto__datos">
        <div><?= icono('envelope') ?><p><strong>Correo</strong><span><?= e(config('correo.contacto')) ?></span></p></div>
        <div><?= icono('geo-alt') ?><p><strong>Dónde operamos</strong><span>Región Metropolitana, Chile</span></p></div>
        <div><?= icono('patch-check') ?><p><strong>¿Dudas con un certificado?</strong><span>Primero prueba <a href="<?= e(url('verificar.php')) ?>">verificarlo aquí</a>.</span></p></div>
        <div><?= icono('robot') ?><p><strong>¿Una duda rápida?</strong><span>Pregúntale a RecyclenBot, abajo a la derecha: responde al instante.</span></p></div>
      </div>
    </aside>
  </div>
</div>

<?php vista_pie();
