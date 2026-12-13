<?php
// -- Canjear puntos por una recompensa.
/**
 * Canjear puntos por una recompensa. Primero se muestra el resumen; el canje
 * se hace solo al confirmar. El saldo se vuelve a revisar en el servidor,
 * dentro de una transacción, para que nunca quede negativo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['persona']);
$cuenta = cuenta_por_id($actor['id']);
$recompensa = recompensa_activa((int) ($_GET['recompensa'] ?? 0));

if (!$recompensa) {
    aviso('alerta', 'Esa recompensa ya no está disponible.');
    redirigir('usuario/puntos.php');
}

$saldo = puntos_saldo((int) $cuenta['id']);
$error = null;

if (es_post()) {
    csrf_verificar();
    if (limite_superado('canjear', 10, 3600)) {
        error_demasiados_intentos();
    }
    limite_anotar('canjear');

    // Ficha de un solo uso: si la persona aprieta dos veces o reenvía el
    // formulario, el segundo envío ya no trae una ficha válida y no se canjea de nuevo.
    $ficha = (string) ($_SESSION['canje_ficha'] ?? '');
    unset($_SESSION['canje_ficha']);
    if ($ficha === '' || !hash_equals($ficha, entrada('ficha'))) {
        aviso('info', 'Ese canje ya se había enviado. Revisa tus canjes antes de intentarlo otra vez.');
        redirigir('usuario/puntos.php');
    }

    $resultado = canjear($cuenta, (int) $recompensa['id']);
    if ($resultado['error'] === null) {
        redirigir('usuario/canje.php?id=' . (int) $resultado['canje_id'] . '&nuevo=1');
    }
    $error = $resultado['error'];
    $saldo = puntos_saldo((int) $cuenta['id']);
}

$alcanza = $saldo >= (int) $recompensa['puntos'];
$_SESSION['canje_ficha'] = bin2hex(random_bytes(16));

vista_app_abrir(['titulo' => 'Canjear', 'activa' => 'puntos', 'flujo' => true]);
?>

<p class="migas"><a href="<?= e(url('usuario/puntos.php')) ?>"><?= icono('arrow-left') ?> Mis puntos</a></p>

<div class="titulo-pagina">
  <h1>Confirma tu canje</h1>
</div>

<?php if ($error): ?><?= vista_aviso('error', e($error)) ?><?php endif; ?>

<section class="tarjeta">
  <h2><?= e($recompensa['nombre']) ?></h2>
  <p><?= e($recompensa['descripcion']) ?></p>
  <dl class="ficha">
    <div><dt>Tu saldo</dt><dd><?= numero_cl($saldo) ?> puntos</dd></div>
    <div><dt>Esta recompensa</dt><dd>−<?= numero_cl($recompensa['puntos']) ?> puntos</dd></div>
    <div><dt>Te quedarán</dt><dd><?= $alcanza ? numero_cl($saldo - (int) $recompensa['puntos']) . ' puntos' : 'No alcanza' ?></dd></div>
  </dl>

  <?php if ($alcanza): ?>
  <p>Vale $<?= numero_cl(puntos_a_pesos((int) $recompensa['puntos'])) ?>, igual que tus puntos. Al confirmar recibirás un código para mostrar en el comercio. Sirve una sola vez; si la recompensa no se puede entregar, te devolvemos los puntos.</p>
  <form method="post" action="<?= e(url('usuario/canjear.php?recompensa=' . (int) $recompensa['id'])) ?>" class="fila-botones" data-una-vez>
    <?= csrf_campo() ?>
    <input type="hidden" name="ficha" value="<?= e($_SESSION['canje_ficha']) ?>">
    <button class="boton boton--grande" type="submit">Canjear <?= numero_cl($recompensa['puntos']) ?> puntos</button>
    <a class="boton boton--secundario boton--grande" href="<?= e(url('usuario/puntos.php')) ?>">Cancelar</a>
  </form>
  <?php else: ?>
  <?= vista_aviso('alerta', 'Te faltan ' . numero_cl((int) $recompensa['puntos'] - $saldo) . ' puntos para esta recompensa.') ?>
  <a class="boton boton--secundario" href="<?= e(url('usuario/puntos.php')) ?>">Volver a mis puntos</a>
  <?php endif; ?>
</section>

<?php vista_app_cerrar(['activa' => 'puntos', 'bot' => false]);
