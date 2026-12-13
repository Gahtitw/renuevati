<?php
// -- Mi panel: lo primero que ve la persona al entrar.
/**
 * U01 · Mi panel (CU-14, RF-16).
 * Resumen de la cuenta: cifras, entregas recientes y a quién ayudó. El mapa de los puntos de acopio está en su página.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);
$es_persona = $cuenta['tipo'] === 'persona';

$resumen = resumen_usuario((int) $cuenta['id']);
$recientes = equipos_de_usuario((int) $cuenta['id'], 'todas', 5);
$puede_declarar = cuenta_puede_declarar($cuenta);
$guia = vista_guia_usuario($cuenta);
$con_guia = str_contains($guia, 'data-guia>');
$ayuda = ayuda_de_usuario((int) $cuenta['id']);
// Si venía de un pedido de la comunidad antes de entrar, se le ofrece seguir con eso.
$quiere = !empty($_SESSION['pedido_ayudar']) ? pedido_publico((int) $_SESSION['pedido_ayudar']) : null;
if ($quiere && $quiere['estado'] !== 'publicado') {
    $quiere = null;
    unset($_SESSION['pedido_ayudar']);
}

vista_app_abrir(['titulo' => 'Mi panel', 'activa' => 'panel']);
?>

<div class="titulo-pagina">
  <h1>Hola, <?= e($es_persona ? $cuenta['nombres'] : $cuenta['razon_social']) ?></h1>
  <?php if ($puede_declarar): ?>
  <a class="boton" href="<?= e(url($es_persona ? 'usuario/nueva-entrega.php?nueva=1' : 'usuario/entrega-empresa.php')) ?>"><?= icono('plus-lg') ?> Nueva entrega</a>
  <?php endif; ?>
</div>

<?php if ($quiere && $puede_declarar): ?>
<section class="tarjeta ayuda-pendiente" aria-labelledby="quiere-titulo">
  <h2 id="quiere-titulo"><?= icono('heart-fill') ?> Ibas a ayudar a <?= e($quiere['organizacion']) ?></h2>
  <p>Le faltan <?= (int) $quiere['faltan'] === 1 ? '1 equipo' : numero_cl($quiere['faltan']) . ' equipos' ?> de los que pidió.</p>
  <div class="fila-botones">
    <a class="boton" href="<?= e(url($es_persona ? 'usuario/nueva-entrega.php?nueva=1&pedido=' . (int) $quiere['id'] : 'usuario/entrega-empresa.php?pedido=' . (int) $quiere['id'])) ?>"><?= icono('box2-heart') ?> Donar <?= $es_persona ? 'mi equipo' : 'equipos' ?></a>
    <?php if ($es_persona): ?><a class="boton boton--secundario" href="<?= e(url('usuario/aportar.php?pedido=' . (int) $quiere['id'])) ?>"><?= icono('gift') ?> Donar puntos</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?= $guia ?>

<?php if ($cuenta['estado'] === 'pendiente' && !$con_guia): ?>
<?php $limite = strtotime((string) ($cuenta['correo_confirmado_en'] ?? $cuenta['creado_en'])) + (int) parametro('plazo_empresas_h', '72') * 3600; ?>
<?= vista_aviso('alerta', '<strong>Estamos revisando tu empresa.</strong> Te responderemos por correo antes del ' . e(date('d-m-Y', $limite)) . ' a las ' . e(date('H:i', $limite)) . '. Mientras tanto no puedes declarar equipos.') ?>
<?php elseif ($cuenta['estado'] === 'rechazada'): ?>
<?= vista_aviso('error', '<strong>No pudimos aprobar el registro de tu empresa.</strong> ' . ($cuenta['motivo_rechazo'] ? 'Motivo: ' . e($cuenta['motivo_rechazo']) . '. ' : '') . 'Si crees que es un error, <a href="' . e(url('contacto.php')) . '">escríbenos</a>.') ?>
<?php endif; ?>

<?php if (($resumen['sin_sticker'] ?? 0) > 0 && !$con_guia): ?>
<?= vista_aviso('alerta', ($resumen['sin_sticker'] === 1
    ? '<strong>Tienes 1 equipo declarado sin sticker.</strong> Llévalo'
    : '<strong>Tienes ' . (int) $resumen['sin_sticker'] . ' equipos declarados sin sticker.</strong> Llévalos')
    . ' a un <a href="' . e(url('puntos-acopio.php')) . '">punto de acopio</a>, pega un sticker y <a href="' . e(url('usuario/entregas.php')) . '">vincúlalo desde Mis entregas</a>.') ?>
<?php endif; ?>

<dl class="kpis kpis--tres">
  <?php if ($es_persona): ?>
  <div class="kpi kpi--saldo"><dt>Saldo confirmado</dt><dd><?= numero_cl(puntos_saldo((int) $cuenta['id'])) ?> <small>pts</small></dd></div>
  <?php else: ?>
  <div class="kpi"><dt>Equipos donados</dt><dd><?= numero_cl($resumen['donados'] ?? 0) ?></dd></div>
  <?php endif; ?>
  <div class="kpi"><dt>En proceso</dt><dd><?= numero_cl($resumen['en_proceso'] ?? 0) ?></dd></div>
  <div class="kpi"><dt>Certificados de borrado</dt><dd><?= numero_cl($resumen['certificados'] ?? 0) ?></dd></div>
</dl>

<?php if (!$es_persona && $cuenta['estado'] === 'activa') {
    require RAIZ . '/app/vistas/panel_empresa.php';
} ?>

<div class="dos-columnas">
  <section class="tarjeta" aria-labelledby="recientes-titulo">
    <div class="tarjeta__cabeza">
      <h2 id="recientes-titulo">Entregas recientes</h2>
      <?php if ($recientes): ?><a href="<?= e(url('usuario/entregas.php')) ?>">Ver todas</a><?php endif; ?>
    </div>

    <?php if (!$recientes): ?>
    <div class="vacio">
      <p>Aquí verás cada equipo que entregues y en qué paso va: cuándo llega a la planta, cuándo se borran sus datos y cuál fue su destino.</p>
      <?php if ($puede_declarar): ?>
      <a class="boton" href="<?= e(url($es_persona ? 'usuario/nueva-entrega.php?nueva=1' : 'usuario/entrega-empresa.php')) ?>">Declarar mi primer equipo</a>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <table class="tabla tabla--fichas">
      <thead><tr><th scope="col">Equipo</th><th scope="col">Estado</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($recientes as $q): ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('usuario/equipo.php?id=' . (int) $q['id'])) ?>"><?= e(equipo_nombre($q)) ?></a><small><?= e($q['categoria']) ?></small></td>
          <td><?= vista_estado($q) ?></td>
          <td class="tabla__acciones">
            <?php if (equipo_se_puede_eliminar($q)): ?>
            <a href="<?= e(url('usuario/sticker.php?equipo=' . (int) $q['id'])) ?>">Vincular<span class="solo-lectores"> sticker a <?= e(equipo_nombre($q)) ?></span></a>
            <?php else: ?>
            <a href="<?= e(url('usuario/equipo.php?id=' . (int) $q['id'])) ?>">Ver<span class="solo-lectores"> <?= e(equipo_nombre($q)) ?></span></a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <div class="pila">
    <?= $sello ?? '' ?>
    <?php if ($ayuda): ?>
    <section class="tarjeta" aria-labelledby="ayuda-titulo">
      <h2 id="ayuda-titulo">A quién ayudaste</h2>
      <ul class="ayudados">
        <?php foreach (array_slice($ayuda, 0, 3) as $a): ?>
        <li>
          <p><a href="<?= e(url('comunidad.php?pedido=' . (int) $a['id'])) ?>"><?= e($a['organizacion']) ?></a> <small><?= e(texto_enumerar(array_filter([
              $a['equipos'] ? ($a['equipos'] == 1 ? '1 equipo' : numero_cl($a['equipos']) . ' equipos') : '', $a['puntos'] ? numero_cl($a['puntos']) . ' puntos' : '']))) ?><?= $a['recibida_en'] ? ($a['equipos'] ? ' · confirmó que llegó' : ' · ya recibió equipos') : '' ?></small></p>
          <?php if ($a['mensaje']): ?><blockquote class="gracias"><?= icono('chat-quote') ?><p><?= e($a['mensaje']) ?></p></blockquote><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
    <ul class="atajos">
      <li><a href="<?= e(url('puntos-acopio.php')) ?>"><?= icono('geo-alt') ?> <span>Puntos de acopio</span></a></li>
      <li><a href="<?= e(url('comunidad.php')) ?>"><?= icono('heart') ?> <span>Quién necesita equipos</span></a></li>
      <?php if ($es_persona): ?><li><a href="<?= e(url('usuario/puntos.php')) ?>"><?= icono('gift') ?> <span>Canjear mis puntos</span></a></li><?php endif; ?>
    </ul>
  </div>
</div>

<?php vista_app_cerrar(['activa' => 'panel']);
