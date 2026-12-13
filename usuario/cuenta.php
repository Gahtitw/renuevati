<?php
// -- Mi cuenta: datos, correo, contraseña, descargar mis datos y eliminar la cuenta.
/**
 * U06 · Mi cuenta (CU-17, RF-28, RF-29).
 * Editar los datos, cambiar el correo y la contraseña, ver qué datos se
 * guardan (y descargarlos) y eliminar la cuenta.
 *
 * Cada bloque es un formulario distinto; el campo oculto "accion" dice cuál se envió.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);
$es_persona = $cuenta['tipo'] === 'persona';
$errores = [];
$accion = '';

if (es_post()) {
    csrf_verificar();
    $accion = entrada('accion');

    // Los cambios que piden la contraseña actual tienen un límite de intentos por conexión.
    if (in_array($accion, ['correo', 'clave', 'eliminar'], true)) {
        if (limite_superado('clave_actual', 10, 900)) {
            error_demasiados_intentos();
        }
    }

    switch ($accion) {
        case 'datos':
            $errores = cuenta_actualizar_datos($cuenta, [
                'nombres' => mb_substr(entrada('nombres'), 0, 200),
                'apellidos' => mb_substr(entrada('apellidos'), 0, 200),
                'direccion_retiro' => mb_substr(entrada('direccion_retiro'), 0, 300),
                'aparece_en_lista' => !empty($_POST['aparece_en_lista']),
            ]);
            if (!$errores) {
                aviso('exito', 'Guardamos tus datos.');
                redirigir('usuario/cuenta.php');
            }
            break;

        case 'correo':
            $errores = cuenta_pedir_cambio_correo($cuenta, mb_substr(entrada('correo_nuevo'), 0, 120), (string) ($_POST['clave_correo'] ?? ''));
            if (isset($errores['clave_correo'])) {
                limite_anotar('clave_actual');
            }
            if (!$errores) {
                aviso('exito', 'Te enviamos un enlace al correo nuevo. El cambio se hace cuando lo abras; mientras tanto sigues entrando con el correo actual.');
                redirigir('usuario/cuenta.php');
            }
            break;

        case 'eliminar_llave':
            llave_eliminar($actor, (int) ($_POST['llave'] ?? 0))
                ? aviso('exito', 'Llave eliminada: ya no sirve para entrar.')
                : aviso('error', 'Esa llave ya no existe.');
            redirigir('usuario/cuenta.php');

        case 'clave':
            $errores = cuenta_cambiar_contrasena($cuenta, (string) ($_POST['clave_actual'] ?? ''),
                (string) ($_POST['clave_nueva'] ?? ''), (string) ($_POST['clave_nueva2'] ?? ''));
            if (isset($errores['clave_actual'])) {
                limite_anotar('clave_actual');
            }
            if (!$errores) {
                aviso('exito', 'Cambiaste tu contraseña. Las sesiones abiertas en otros dispositivos se cerraron.');
                redirigir('usuario/cuenta.php');
            }
            break;

        case 'eliminar':
            if (entrada('confirmar') !== 'ELIMINAR') {
                $errores['confirmar'] = 'Escribe la palabra ELIMINAR, en mayúsculas, para confirmar.';
            } else {
                $error = cuenta_eliminar($cuenta, (string) ($_POST['clave_eliminar'] ?? ''));
                if ($error === null) {
                    sesion_cerrar();
                    unset($_SESSION['borrador_empresa']);
                    aviso('exito', 'Eliminamos tu cuenta y tus datos personales. Gracias por haber sido parte de RenuevaTI.');
                    redirigir('index.php');
                }
                limite_anotar('clave_actual');
                $errores['clave_eliminar'] = $error;
            }
            break;
    }
    $cuenta = cuenta_por_id($actor['id']);
}

$minimo = (int) config('seguridad.contrasena_minimo');
$puede_eliminarse = cuenta_puede_eliminarse((int) $cuenta['id']);
$v = fn (string $campo, string $actual): string => $accion !== '' && isset($_POST[$campo]) ? mb_substr(entrada($campo), 0, 300) : $actual;

$llaves = count(llaves_de($actor));
$abre = fn (string $cual): string => $errores && $accion === $cual ? ' open' : '';   // la parte que tuvo un error queda abierta

vista_app_abrir(['titulo' => 'Mi cuenta', 'activa' => 'cuenta']);
?>

<div class="titulo-pagina">
  <h1>Mi cuenta</h1>
</div>

<?= vista_errores($errores) ?>

<div class="plegables">
  <details class="plegable"<?= $abre('datos') ?>>
    <summary><h2><?= $es_persona ? 'Mis datos' : 'Datos de la empresa' ?></h2> <small><?= e($es_persona ? trim($cuenta['nombres'] . ' ' . $cuenta['apellidos']) : $cuenta['razon_social']) ?></small></summary>
    <div class="plegable__cuerpo">
    <form class="formulario" method="post" action="<?= e(url('usuario/cuenta.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="datos">
      <?php if ($es_persona): ?>
      <div class="formulario__fila">
        <?= vista_campo(['nombre' => 'nombres', 'etiqueta' => 'Nombres', 'valor' => $v('nombres', (string) $cuenta['nombres']), 'error' => $errores['nombres'] ?? null,
            'atributos' => ['autocomplete' => 'given-name', 'maxlength' => 80]]) ?>
        <?= vista_campo(['nombre' => 'apellidos', 'etiqueta' => 'Apellidos', 'valor' => $v('apellidos', (string) $cuenta['apellidos']), 'error' => $errores['apellidos'] ?? null,
            'atributos' => ['autocomplete' => 'family-name', 'maxlength' => 80]]) ?>
      </div>
      <?php else: ?>
      <dl class="ficha">
        <div><dt>Razón social</dt><dd><?= e($cuenta['razon_social']) ?></dd></div>
        <div><dt>RUT</dt><dd><?= e(rut_formatear((string) $cuenta['rut'])) ?></dd></div>
      </dl>
      <p>Para corregir la razón social o el RUT, <a href="<?= e(url('contacto.php')) ?>">escríbenos</a>.</p>
      <?= vista_campo(['nombre' => 'nombres', 'etiqueta' => 'Nombre de contacto', 'valor' => $v('nombres', (string) $cuenta['nombres']), 'error' => $errores['nombres'] ?? null,
          'atributos' => ['autocomplete' => 'name', 'maxlength' => 80]]) ?>
      <?= vista_campo(['nombre' => 'direccion_retiro', 'etiqueta' => 'Dirección de retiro', 'valor' => $v('direccion_retiro', (string) $cuenta['direccion_retiro']), 'error' => $errores['direccion_retiro'] ?? null,
          'atributos' => ['autocomplete' => 'street-address', 'maxlength' => 200]]) ?>
      <div class="casilla">
        <input type="checkbox" id="aparece_en_lista" name="aparece_en_lista" value="1"<?= $cuenta['aparece_en_lista'] ? ' checked' : '' ?>>
        <label for="aparece_en_lista">Aparecer en “Empresas que donan”</label>
      </div>
      <?php endif; ?>
      <button class="boton" type="submit">Guardar cambios</button>
    </form>
    </div>
  </details>

  <details class="plegable"<?= $abre('correo') ?: ($cuenta['correo_pendiente'] ? ' open' : '') ?>>
    <summary><h2>Correo</h2> <small><?= e($cuenta['correo']) ?></small></summary>
    <div class="plegable__cuerpo">
    <?php if ($cuenta['correo_pendiente']): ?>
    <?= vista_aviso('info', 'Falta confirmar el cambio a <strong>' . e($cuenta['correo_pendiente']) . '</strong>. Abre el enlace que enviamos a esa dirección.' ) ?>
    <?= vista_nota_correo() ?>
    <?php endif; ?>
    <form class="formulario" method="post" action="<?= e(url('usuario/cuenta.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="correo">
      <?= vista_campo(['nombre' => 'correo_nuevo', 'etiqueta' => 'Correo nuevo', 'tipo' => 'email', 'valor' => $accion === 'correo' ? $v('correo_nuevo', '') : '', 'error' => $errores['correo_nuevo'] ?? null,
          'ayuda' => 'Te enviaremos un enlace a esa dirección. El cambio se hace cuando lo abras.',
          'atributos' => ['autocomplete' => 'email', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
      <?= vista_campo(['nombre' => 'clave_correo', 'etiqueta' => 'Tu contraseña', 'tipo' => 'password', 'error' => $errores['clave_correo'] ?? null,
          'atributos' => ['autocomplete' => 'current-password', 'maxlength' => 128]]) ?>
      <button class="boton" type="submit">Cambiar correo</button>
    </form>
    </div>
  </details>

  <details class="plegable"<?= $abre('clave') ?>>
    <summary><h2>Contraseña</h2> <small>Cambiarla</small></summary>
    <div class="plegable__cuerpo">
    <form class="formulario" method="post" action="<?= e(url('usuario/cuenta.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="clave">
      <?= vista_campo(['nombre' => 'clave_actual', 'etiqueta' => 'Contraseña actual', 'tipo' => 'password', 'error' => $errores['clave_actual'] ?? null,
          'atributos' => ['autocomplete' => 'current-password', 'maxlength' => 128]]) ?>
      <?= vista_campo(['nombre' => 'clave_nueva', 'etiqueta' => 'Nueva contraseña', 'tipo' => 'password', 'error' => $errores['clave_nueva'] ?? null,
          'atributos' => ['autocomplete' => 'new-password', 'maxlength' => 128, 'minlength' => $minimo]]) ?>
      <div class="fuerza" data-fuerza="campo-clave_nueva" data-minimo="<?= $minimo ?>" data-nivel="0">
        <div class="fuerza__barra"><span></span></div>
        <p data-fuerza-texto>Usa al menos <?= $minimo ?> caracteres. Una frase larga es mejor que una clave corta y rara.</p>
      </div>
      <?= vista_campo(['nombre' => 'clave_nueva2', 'etiqueta' => 'Repetir nueva contraseña', 'tipo' => 'password', 'error' => $errores['clave_nueva2'] ?? null,
          'atributos' => ['autocomplete' => 'new-password', 'maxlength' => 128]]) ?>
      <button class="boton" type="submit">Cambiar contraseña</button>
    </form>
    </div>
  </details>

  <?php if (llaves_activas()): ?>
  <details class="plegable">
    <summary><h2>Entrar sin contraseña</h2> <small><?= $llaves ? ($llaves === 1 ? '1 llave de acceso' : $llaves . ' llaves de acceso') : 'Con huella, rostro o PIN' ?></small></summary>
    <div class="plegable__cuerpo" id="llaves">
      <?= vista_llaves($actor, 'usuario/cuenta.php') ?>
    </div>
  </details>
  <?php endif; ?>

  <details class="plegable">
    <summary><h2>Qué datos guardamos</h2> <small>Verlos y descargarlos</small></summary>
    <div class="plegable__cuerpo">
    <dl class="ficha">
      <div><dt>De tu cuenta</dt><dd><?= $es_persona ? 'Nombres, apellidos y correo' : 'Razón social, RUT, contacto, dirección y correo' ?></dd></div>
      <div><dt>Aceptaste la política el</dt><dd><?= e(fecha_cl($cuenta['acepto_politica_en'])) ?></dd></div>
      <div><dt>De tus equipos</dt><dd>Tipo, modelo, serie, sticker, recorrido y fotos</dd></div>
      <div><dt>Contraseña</dt><dd>Solo un hash: nadie puede leerla</dd></div>
      <?php if (llaves_activas()): ?><div><dt>Llaves de acceso</dt><dd>Solo su clave pública: tu huella no sale del dispositivo</dd></div><?php endif; ?>
    </dl>
    <p>Las fotos se borran 6 meses después de que el equipo se finaliza. Más detalles en la <a href="<?= e(url('privacidad.php')) ?>">política de privacidad</a>.</p>
    <a class="boton boton--secundario" href="<?= e(url('usuario/mis-datos.php')) ?>"><?= icono('download') ?> Descargar mis datos</a>
    </div>
  </details>

  <details class="plegable plegable--peligro"<?= $abre('eliminar') ?>>
    <summary><h2>Eliminar mi cuenta</h2></summary>
    <div class="plegable__cuerpo">
  <?php if (!$puede_eliminarse): ?>
  <p>No puedes eliminar la cuenta mientras tengas un equipo en revisión<?= $es_persona ? '' : ' o un retiro pedido o programado' ?>. <?= $es_persona ? 'Te avisaremos cuando termine.' : 'Cancela la solicitud desde tu panel o espera a que se retire.' ?></p>
  <?php else: ?>
  <p><?= $es_persona
      ? 'Borramos tus datos personales. Tus equipos ya entregados quedan como donaciones anónimas, los que solo declaraste se eliminan y tus puntos y canjes se pierden. No se puede deshacer.'
      : 'Borramos los datos de la empresa y de su contacto, y deja de aparecer en “Empresas que donan”. Los equipos ya entregados quedan como donaciones anónimas y los que solo declaraste se eliminan. No se puede deshacer.' ?></p>
  <form class="formulario" method="post" action="<?= e(url('usuario/cuenta.php')) ?>" novalidate>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="eliminar">
    <div class="formulario__fila">
      <?= vista_campo(['nombre' => 'clave_eliminar', 'etiqueta' => 'Tu contraseña', 'tipo' => 'password', 'error' => $errores['clave_eliminar'] ?? null,
          'atributos' => ['autocomplete' => 'current-password', 'maxlength' => 128]]) ?>
      <?= vista_campo(['nombre' => 'confirmar', 'etiqueta' => 'Escribe ELIMINAR para confirmar', 'error' => $errores['confirmar'] ?? null,
          'atributos' => ['autocomplete' => 'off', 'maxlength' => 10, 'autocapitalize' => 'characters']]) ?>
    </div>
    <button class="boton boton--peligro" type="submit">Eliminar mi cuenta</button>
  </form>
  <?php endif; ?>
    </div>
  </details>
</div>

<?php vista_app_cerrar(['activa' => 'cuenta', 'scripts' => ['llaves.js']]);
