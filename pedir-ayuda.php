<?php
// -- Formulario donde una escuela u organización pide equipos, sin crear cuenta.
/**
 * Pedir equipos para una comunidad (formulario público). La organización no necesita una cuenta: confirma su
 * correo, el administrador revisa el pedido y, si lo aprueba, se publica en comunidad.php.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$categorias = pedido_categorias();
$comunas = array_keys(pedido_comunas());
$plazo = (int) parametro('plazo_empresas_h', '72');
$maximo = pedido_maximo();
$v = ['organizacion' => '', 'tipo' => '', 'rut' => '', 'comuna' => '', 'direccion' => '', 'contacto' => '', 'correo' => '', 'personas' => '', 'motivo' => '', 'items' => [], 'acepta' => false];
$errores = [];
$enviado = $_SESSION['pedido_enviado'] ?? null;
unset($_SESSION['pedido_enviado']);
$ayudas = ['Computador' => 'notebook o de escritorio', 'Celular o tablet' => '', 'Pantalla' => 'monitor', 'Audio' => 'parlantes, audífonos', 'Periférico' => 'teclado, mouse, impresora, cámara'];

if (es_post()) {
    csrf_verificar();
    if (limite_superado('pedir_ayuda', 5, 3600)) {
        error_demasiados_intentos();
    }
    foreach (['organizacion', 'tipo', 'rut', 'comuna', 'direccion', 'contacto', 'correo', 'personas'] as $campo) {
        $v[$campo] = mb_substr(entrada($campo), 0, 200);
    }
    $v['motivo'] = mb_substr(entrada('motivo'), 0, 1200);
    foreach ((array) ($_POST['items'] ?? []) as $categoria_id => $cantidad) {
        $v['items'][(int) $categoria_id] = is_string($cantidad) ? mb_substr(trim($cantidad), 0, 6) : '';
    }
    $v['acepta'] = !empty($_POST['acepta']);

    // Campo señuelo: las personas no lo ven; si viene lleno es un programa automático y no se guarda nada.
    if (entrada('sitio_web') !== '') {
        $_SESSION['pedido_enviado'] = $v['correo'];
        redirigir('pedir-ayuda.php');
    }
    $errores = pedido_crear($v)['errores'];
    if (!$errores) {
        limite_anotar('pedir_ayuda');
        $_SESSION['pedido_enviado'] = correo_normalizar($v['correo']);
        redirigir('pedir-ayuda.php');
    }
}

vista_cabecera([
    'titulo' => 'Pedir equipos para mi comunidad',
    'descripcion' => 'Escuelas, juntas de vecinos y otras organizaciones pueden pedir computadores, celulares, pantallas y accesorios reacondicionados, sin costo.',
    'activa' => 'comunidad',
]);
?>

<div class="contenedor">
  <?php if ($enviado): ?>
  <section class="mensaje">
    <span class="mensaje__icono"><?= icono('envelope-check') ?></span>
    <h1>Revisa tu correo</h1>
    <p class="bajada">Enviamos un enlace a <strong><?= e($enviado) ?></strong>. Ábrelo para confirmar el pedido: vence en <?= (int) config('seguridad.confirmar_horas') ?> horas.</p>
    <ol>
      <li>Confirmas tu correo con ese enlace.</li>
      <li>Revisamos que la organización exista y te respondemos en un plazo de <?= $plazo ?> horas.</li>
      <li>Si se aprueba, tu pedido aparece en <a href="<?= e(url('comunidad.php')) ?>">Ayuda a la comunidad</a>.</li>
    </ol>
    <?= vista_nota_correo() ?>
    <a class="boton boton--secundario" href="<?= e(url('comunidad.php')) ?>">Ver los pedidos abiertos</a>
  </section>

  <?php else: ?>
  <header class="pagina-titulo">
    <a class="articulo__volver" href="<?= e(url('comunidad.php')) ?>"><?= icono('arrow-left') ?> Ayuda a la comunidad</a>
    <h1>Pedir equipos para mi comunidad</h1>
    <p class="bajada">Para escuelas, juntas de vecinos y otras organizaciones sin fines de lucro de la Región Metropolitana. Es gratis y no necesitas una cuenta.</p>
  </header>

  <div class="contacto">
    <div>
      <?= vista_errores($errores) ?>
      <form class="formulario pedir" method="post" action="<?= e(url('pedir-ayuda.php')) ?>" data-una-vez novalidate>
        <?= csrf_campo() ?>
        <div class="campo-trampa" aria-hidden="true">
          <label for="sitio_web">No completes este campo</label>
          <input type="text" id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off">
        </div>

        <h2>La organización</h2>
        <?= vista_campo(['nombre' => 'organizacion', 'etiqueta' => 'Nombre de la organización', 'valor' => $v['organizacion'], 'error' => $errores['organizacion'] ?? null,
            'ayuda' => 'Se publica. Por ejemplo: Escuela Básica Los Boldos.', 'atributos' => ['autocomplete' => 'organization', 'maxlength' => 120]]) ?>
        <div class="formulario__fila">
          <div class="campo<?= isset($errores['tipo']) ? ' campo--error' : '' ?>">
            <label for="campo-tipo">Qué es</label>
            <select id="campo-tipo" name="tipo" required<?= isset($errores['tipo']) ? ' aria-invalid="true" aria-describedby="campo-tipo-error"' : '' ?>>
              <option value="">Elige una opción</option>
              <?php foreach (PEDIDO_TIPOS as $clave => [$nombre]): ?><option value="<?= e($clave) ?>"<?= $v['tipo'] === $clave ? ' selected' : '' ?>><?= e($nombre) ?></option><?php endforeach; ?>
            </select>
            <?php if (isset($errores['tipo'])): ?><p class="campo__error" id="campo-tipo-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['tipo']) ?></p><?php endif; ?>
          </div>
          <?= vista_campo(['nombre' => 'rut', 'etiqueta' => 'RUT de la organización', 'valor' => $v['rut'], 'error' => $errores['rut'] ?? null,
              'atributos' => ['placeholder' => '65.123.456-7', 'maxlength' => 12, 'autocomplete' => 'off', 'data-rut' => true]]) ?>
        </div>
        <div class="formulario__fila">
          <div class="campo<?= isset($errores['comuna']) ? ' campo--error' : '' ?>">
            <label for="campo-comuna">Comuna</label>
            <select id="campo-comuna" name="comuna" required<?= isset($errores['comuna']) ? ' aria-invalid="true" aria-describedby="campo-comuna-error"' : '' ?>>
              <option value="">Elige la comuna</option>
              <?php foreach ($comunas as $comuna): ?><option<?= $v['comuna'] === $comuna ? ' selected' : '' ?>><?= e($comuna) ?></option><?php endforeach; ?>
            </select>
            <?php if (isset($errores['comuna'])): ?><p class="campo__error" id="campo-comuna-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['comuna']) ?></p><?php endif; ?>
          </div>
          <?= vista_campo(['nombre' => 'direccion', 'etiqueta' => 'Dirección', 'valor' => $v['direccion'], 'error' => $errores['direccion'] ?? null,
              'ayuda' => 'Donde recibirían los equipos. No se publica.', 'atributos' => ['autocomplete' => 'street-address', 'maxlength' => 200]]) ?>
        </div>

        <h2>Lo que necesitan</h2>
        <fieldset class="grupo pedir__items<?= isset($errores['items']) ? ' grupo--error' : '' ?>"<?= isset($errores['items']) ? ' aria-describedby="items-error"' : '' ?>>
          <legend>Cuántos de cada uno <span class="campo__opcional">(hasta <?= $maximo ?> en total)</span></legend>
          <?php foreach ($categorias as $c): ?>
          <div class="pedir__item">
            <label for="item-<?= (int) $c['id'] ?>"><?= e(categoria_plural($c['nombre'])) ?><?php if (!empty($ayudas[$c['nombre']])): ?> <small><?= e($ayudas[$c['nombre']]) ?></small><?php endif; ?></label>
            <input type="number" id="item-<?= (int) $c['id'] ?>" name="items[<?= (int) $c['id'] ?>]" min="0" max="<?= $maximo ?>" step="1" inputmode="numeric" placeholder="0" value="<?= e((string) ($v['items'][(int) $c['id']] ?? '')) ?>">
          </div>
          <?php endforeach; ?>
          <?php if (isset($errores['items'])): ?><p class="campo__error" id="items-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['items']) ?></p><?php endif; ?>
        </fieldset>
        <?= vista_campo(['nombre' => 'personas', 'etiqueta' => '¿Cuántas personas los usarán?', 'tipo' => 'number', 'valor' => $v['personas'], 'error' => $errores['personas'] ?? null,
            'ayuda' => 'Se publica y sirve para repartir: un equipo va donde más personas lo comparten.', 'atributos' => ['min' => 1, 'max' => 20000, 'inputmode' => 'numeric', 'class' => 'campo-corto']]) ?>
        <div class="campo<?= isset($errores['motivo']) ? ' campo--error' : '' ?>">
          <label for="campo-motivo">¿Para qué los necesitan?</label>
          <textarea id="campo-motivo" name="motivo" maxlength="<?= PEDIDO_MOTIVO_MAX ?>" required aria-describedby="campo-motivo-ayuda<?= isset($errores['motivo']) ? ' campo-motivo-error' : '' ?>"<?= isset($errores['motivo']) ? ' aria-invalid="true"' : '' ?>><?= e($v['motivo']) ?></textarea>
          <p class="campo__ayuda" id="campo-motivo-ayuda">Se publica: cuéntalo en pocas líneas, sin nombres de personas, correos ni teléfonos.</p>
          <?php if (isset($errores['motivo'])): ?><p class="campo__error" id="campo-motivo-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['motivo']) ?></p><?php endif; ?>
        </div>

        <h2>Quién responde</h2>
        <div class="formulario__fila">
          <?= vista_campo(['nombre' => 'contacto', 'etiqueta' => 'Tu nombre', 'valor' => $v['contacto'], 'error' => $errores['contacto'] ?? null,
              'atributos' => ['autocomplete' => 'name', 'maxlength' => 80]]) ?>
          <?= vista_campo(['nombre' => 'correo', 'etiqueta' => 'Correo', 'tipo' => 'email', 'valor' => $v['correo'], 'error' => $errores['correo'] ?? null,
              'ayuda' => 'Te enviaremos un enlace para confirmar. No se publica.', 'atributos' => ['autocomplete' => 'email', 'maxlength' => 120, 'inputmode' => 'email']]) ?>
        </div>
        <div class="casilla<?= isset($errores['acepta']) ? ' casilla--error' : '' ?>">
          <input type="checkbox" id="acepta" name="acepta" value="1" required<?= $v['acepta'] ? ' checked' : '' ?><?= isset($errores['acepta']) ? ' aria-invalid="true" aria-describedby="acepta-error"' : '' ?>>
          <label for="acepta">Represento a esta organización, los equipos serán para su comunidad y no se venderán, y acepto la <a href="<?= e(url('privacidad.php')) ?>" target="_blank" rel="noopener">política de privacidad</a></label>
          <?php if (isset($errores['acepta'])): ?><p class="campo__error" id="acepta-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['acepta']) ?></p><?php endif; ?>
        </div>
        <button class="boton boton--grande" type="submit"><?= icono('send') ?> Enviar el pedido</button>
      </form>
    </div>

    <aside class="panel panel--suave" aria-labelledby="despues-titulo">
      <h2 id="despues-titulo">Qué pasa después</h2>
      <div class="contacto__datos">
        <div><?= icono('envelope-check') ?><p><strong>Confirmas tu correo</strong><span>Con el enlace que te enviamos.</span></p></div>
        <div><?= icono('clipboard-check') ?><p><strong>Revisamos el pedido</strong><span>Te respondemos en un plazo de <?= $plazo ?> horas.</span></p></div>
        <div><?= icono('megaphone') ?><p><strong>Se publica</strong><span>La gente y las empresas pueden donar para ustedes.</span></p></div>
        <div><?= icono('truck') ?><p><strong>Llegan los equipos</strong><span>Con sus datos borrados y un acta. Tú confirmas cada entrega.</span></p></div>
      </div>
      <p class="nota">El nombre, la comuna, las cantidades y el texto son públicos. El RUT, la dirección, tu nombre y tu correo no.</p>
    </aside>
  </div>
  <?php endif; ?>
</div>

<?php vista_pie(['bot' => false]);
