<?php
// -- Paso 1 de la entrega: declarar el equipo (qué es, cómo está y si lo dona o quiere puntos).
/**
 * U02a · Nueva entrega, paso 1: declarar el equipo (CU-09, RF-17, RF-18).
 * Pensada primero para el celular. Una entrega puede llevar varios equipos:
 * "Agregar otro equipo" guarda y deja el formulario listo para el siguiente.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);
$es_persona = $cuenta['tipo'] === 'persona';

// Una empresa pendiente o rechazada todavía no puede declarar (RF-04).
if (!cuenta_puede_declarar($cuenta)) {
    aviso('alerta', 'Podrás declarar equipos cuando tu empresa esté aprobada.');
    redirigir('usuario/panel.php');
}

if (!$es_persona) {
    redirigir('usuario/entrega-empresa.php');   // las empresas declaran por lista o planilla
}

// "Entrega en curso": los equipos que se van agregando antes de pasar a los stickers.
if (isset($_GET['nueva'])) {
    unset($_SESSION['entrega_en_curso']);
}
$entrega_id = isset($_SESSION['entrega_en_curso']) ? (int) $_SESSION['entrega_en_curso'] : null;
$en_entrega = [];
if ($entrega_id) {
    $en_entrega = array_values(array_filter(
        equipos_de_usuario((int) $cuenta['id'], 'todas', 500),
        fn ($q) => (int) $q['entrega_id'] === $entrega_id && $q['estado'] === 'declarado' && !$q['sticker']
    ));
    if (!$en_entrega) {
        $entrega_id = null;
        unset($_SESSION['entrega_en_curso']);
    }
}

$categorias = categorias();
$iconos = ['Computador' => 'laptop', 'Celular o tablet' => 'phone', 'Pantalla' => 'display', 'Audio' => 'headphones',
           'Periférico' => 'keyboard', 'Cables' => 'plug', 'Otro' => 'box-seam'];
$v = ['categoria_id' => 0, 'marca_modelo' => '', 'serie' => '', 'quito_cuenta' => '', 'modalidad' => '', 'pedido_id' => 0];

// Pedidos de la comunidad que se pueden ayudar. Si viene de un pedido, queda elegido.
$pedidos = pedidos_para_elegir();
$quiere = (int) ($_GET['pedido'] ?? $_SESSION['pedido_ayudar'] ?? 0);
if ($quiere > 0 && in_array($quiere, array_column($pedidos, 'id'), true)) {
    $_SESSION['pedido_ayudar'] = $quiere;
    $v = ['modalidad' => 'donar', 'pedido_id' => $quiere] + $v;
} else {
    unset($_SESSION['pedido_ayudar']);
}
$errores = [];

// -- Aquí recibo lo que declaró la persona, lo reviso y lo guardo antes de pasar al sticker.
if (es_post()) {
    csrf_verificar();
    if (limite_superado('declarar', 80, 3600)) {
        error_demasiados_intentos();
    }

    // Pasar a los stickers sin declarar otro equipo más.
    if (entrada('accion') === 'continuar_sin_agregar' && $en_entrega) {
        unset($_SESSION['entrega_en_curso']);
        redirigir('usuario/sticker.php?equipo=' . (int) end($en_entrega)['id']);
    }

    $v = [
        'categoria_id' => (int) ($_POST['categoria_id'] ?? 0),
        'marca_modelo' => mb_substr(entrada('marca_modelo'), 0, 200),
        'serie'        => mb_substr(entrada('serie'), 0, 60),
        'quito_cuenta' => entrada('quito_cuenta'),
        'modalidad'    => entrada('modalidad'),
        'pedido_id'    => (int) ($_POST['pedido_id'] ?? 0),
    ];
    $resultado = equipo_declarar($cuenta, $v, $entrega_id);
    $errores = $resultado['errores'];

    if (!$errores) {
        limite_anotar('declarar');
        if (entrada('accion') !== 'otro') {
            unset($_SESSION['pedido_ayudar']);
        }
        if (entrada('accion') === 'otro') {
            $_SESSION['entrega_en_curso'] = $resultado['entrega_id'];
            aviso('exito', 'Equipo agregado a esta entrega. Declara el siguiente.');
            redirigir('usuario/nueva-entrega.php');
        }
        // Continuar: se vinculan los stickers partiendo por el primer equipo de la entrega.
        unset($_SESSION['entrega_en_curso']);
        $primero = $en_entrega ? (int) end($en_entrega)['id'] : (int) $resultado['equipo_id'];
        redirigir('usuario/sticker.php?equipo=' . $primero);
    }
}

// La pregunta de la cuenta (iCloud o Google) se muestra según la categoría y el modelo.
$categoria_actual = '';
foreach ($categorias as $c) {
    if ((int) $c['id'] === (int) $v['categoria_id']) {
        $categoria_actual = $c['nombre'];
    }
}
$mostrar_cuenta = equipo_pregunta_cuenta($categoria_actual, $v['marca_modelo']) || isset($errores['quito_cuenta']);

vista_app_abrir(['titulo' => 'Nueva entrega', 'activa' => 'nueva', 'flujo' => true]);
?>

<?= vista_pasos_entrega(1) ?>

<div class="titulo-pagina">
  <h1>¿Qué equipo vas a entregar?</h1>
</div>

<?php if ($en_entrega): ?>
<section aria-labelledby="en-entrega-titulo">
  <h2 id="en-entrega-titulo" class="solo-lectores">Equipos de esta entrega</h2>
  <ul class="lista-entrega">
    <?php foreach (array_reverse($en_entrega) as $q): ?>
    <li>
      <span><strong><?= e(equipo_nombre($q)) ?></strong> <small><?= $q['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></small></span>
      <a href="<?= e(url('usuario/eliminar-equipo.php?equipo=' . (int) $q['id'] . '&volver=nueva')) ?>">Quitar<span class="solo-lectores"> <?= e(equipo_nombre($q)) ?></span></a>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?= vista_errores($errores) ?>

<form class="formulario" method="post" action="<?= e(url('usuario/nueva-entrega.php')) ?>" novalidate data-declarar>
  <?= csrf_campo() ?>

  <fieldset class="grupo<?= isset($errores['categoria_id']) ? ' grupo--error' : '' ?>">
    <legend>Categoría</legend>
    <div class="chips">
      <?php foreach ($categorias as $c): ?>
      <label>
        <input type="radio" name="categoria_id" value="<?= (int) $c['id'] ?>" data-categoria="<?= e($c['nombre']) ?>"<?= (int) $v['categoria_id'] === (int) $c['id'] ? ' checked' : '' ?> required>
        <span><?= icono($iconos[$c['nombre']] ?? 'box-seam') ?> <?= e($c['nombre']) ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?php if (isset($errores['categoria_id'])): ?>
    <p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['categoria_id']) ?></p>
    <?php endif; ?>
    <div class="vision" data-vision data-vision-radios="categoria_id" data-vision-elegir hidden>
      <label class="vision__boton">
        <?= icono('camera') ?> Reconocer con una foto
        <input class="solo-lectores" type="file" accept="image/*" data-vision-foto>
      </label>
      <p class="vision__nota">¿No sabes cuál elegir? La IA mira la foto aquí mismo, en tu navegador, y te sugiere la categoría. La foto no se sube.</p>
      <div data-vision-resultado role="status"></div>
    </div>
  </fieldset>

  <?= vista_campo(['nombre' => 'marca_modelo', 'etiqueta' => 'Marca y modelo', 'valor' => $v['marca_modelo'], 'error' => $errores['marca_modelo'] ?? null,
      'ayuda' => 'Por ejemplo: Notebook HP Pavilion 14, iPhone 11, Monitor LG 22".',
      'atributos' => ['maxlength' => 120, 'autocomplete' => 'off', 'data-modelo' => true]]) ?>

  <?= vista_campo(['nombre' => 'serie', 'etiqueta' => 'N° de serie o IMEI', 'valor' => $v['serie'], 'error' => $errores['serie'] ?? null, 'opcional' => true,
      'ayuda' => 'Está en la etiqueta del equipo. En un celular, marca *#06# para ver el IMEI.',
      'atributos' => ['maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'data-serie-foto' => true]]) ?>

  <div class="caja-suave" data-bloque-cuenta<?= $mostrar_cuenta ? '' : ' hidden' ?>>
    <fieldset class="grupo<?= isset($errores['quito_cuenta']) ? ' grupo--error' : '' ?>">
      <legend>¿Ya quitaste tu cuenta de iCloud o Google?</legend>
      <div class="chips">
        <label><input type="radio" name="quito_cuenta" value="si"<?= $v['quito_cuenta'] === 'si' ? ' checked' : '' ?>><span>Sí</span></label>
        <label><input type="radio" name="quito_cuenta" value="no"<?= $v['quito_cuenta'] === 'no' ? ' checked' : '' ?>><span>Aún no</span></label>
      </div>
      <?php if (isset($errores['quito_cuenta'])): ?>
      <p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['quito_cuenta']) ?></p>
      <?php endif; ?>
    </fieldset>
    <p>Un equipo con la cuenta de su dueño activa queda bloqueado: no se puede reutilizar y solo puede ir a reciclaje.</p>
    <details>
      <summary>Cómo hacerlo</summary>
      <ol>
        <li><strong>iPhone, iPad o Mac:</strong> entra a Ajustes, toca tu nombre arriba y elige “Cerrar sesión”. Eso también desactiva “Buscar”.</li>
        <li><strong>Android:</strong> entra a Ajustes, luego a Cuentas, toca tu cuenta de Google y elige “Quitar cuenta”.</li>
        <li>Saca la tarjeta SIM y la tarjeta de memoria si las tiene.</li>
      </ol>
    </details>
  </div>

  <?php if ($es_persona): ?>
  <fieldset class="grupo<?= isset($errores['modalidad']) ? ' grupo--error' : '' ?>">
    <legend>¿Qué quieres hacer?</legend>
    <div class="opciones">
      <label>
        <input type="radio" name="modalidad" value="donar"<?= $v['modalidad'] === 'donar' ? ' checked' : '' ?> required>
        <strong>Donar</strong>
        <span>Si sirve, va a una escuela, una junta de vecinos u otra organización. Nunca se vende.</span>
      </label>
      <label>
        <input type="radio" name="modalidad" value="ganar_puntos"<?= $v['modalidad'] === 'ganar_puntos' ? ' checked' : '' ?>>
        <strong>Ganar puntos</strong>
        <span>Puede reacondicionarse, venderse o reciclarse. Los puntos se suman cuando el técnico lo revisa.</span>
      </label>
    </div>
    <?php if ($pedidos): ?>
    <div class="caja-suave" data-ayudar<?= $v['modalidad'] === 'donar' ? '' : ' hidden' ?>><?= vista_elegir_pedido($pedidos, (int) $v['pedido_id'], $errores['pedido_id'] ?? null) ?></div>
    <?php endif; ?>
    <?php $ofrece = puntos_calculadora(); $ofrece['recompensas'] = []; $ofrece['bono'] = puntos_tiene_movimientos((int) $actor['id']) ? 0 : $ofrece['bono']; ?>
    <p class="caja-suave ofrece" role="status"<?= $v['modalidad'] === 'donar' ? ' hidden' : '' ?> data-ofrece="<?= e(json_encode($ofrece, JSON_UNESCAPED_UNICODE)) ?>">Con «Ganar puntos» recibes el <?= (int) $ofrece['parte'] ?> % de lo que vale tu equipo, con un mínimo garantizado según su categoría.</p>
    <?php if (isset($errores['modalidad'])): ?>
    <p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['modalidad']) ?></p>
    <?php endif; ?>
  </fieldset>
  <?php else: ?>
  <p class="caja-suave"><?= icono('info-circle') ?> Las empresas siempre donan: este equipo se registra como donación.</p>
  <?php endif; ?>

  <div class="acciones-flujo">
    <button class="boton boton--grande boton--ancho" type="submit" name="accion" value="continuar">Continuar al sticker</button>
    <button class="boton boton--secundario boton--ancho" type="submit" name="accion" value="otro"><?= icono('plus-lg') ?> Agregar otro equipo</button>
  </div>
</form>

<?php if ($en_entrega): ?>
<form method="post" action="<?= e(url('usuario/nueva-entrega.php')) ?>" class="acciones-flujo">
  <?= csrf_campo() ?>
  <input type="hidden" name="accion" value="continuar_sin_agregar">
  <button class="boton boton--texto enlace-centro" type="submit">No agregar más y pasar a los stickers</button>
</form>
<?php endif; ?>

<?php vista_app_cerrar(['activa' => 'nueva', 'bot' => false, 'scripts' => ['cuenta.js', 'vision.js', 'serie.js', 'calculadora.js']]);
