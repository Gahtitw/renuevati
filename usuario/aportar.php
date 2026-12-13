<?php
// -- Donar puntos a un pedido de la comunidad.
/**
 * Donar puntos a un pedido de la comunidad. Pagan la reparación de los equipos que van a esa organización. El
 * saldo se vuelve a revisar en el servidor, dentro de una transacción, para que nunca quede negativo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['persona']);
$cuenta = cuenta_por_id($actor['id']);
$id = (int) ($_GET['pedido'] ?? 0);
$p = pedido_publico($id);

if (!$p || $p['estado'] !== 'publicado') {
    unset($_SESSION['pedido_ayudar']);
    aviso('alerta', 'Ese pedido ya no está abierto. Mira los que todavía necesitan ayuda.');
    redirigir('comunidad.php');
}

$saldo = puntos_saldo((int) $cuenta['id']);
$error = null;
$escrito = '';

if (es_post()) {
    csrf_verificar();
    if (limite_superado('aportar', 10, 3600)) {
        error_demasiados_intentos();
    }
    // Ficha de un solo uso: si la persona aprieta dos veces o reenvía el formulario, no se donan puntos otra vez.
    $ficha = (string) ($_SESSION['aporte_ficha'] ?? '');
    unset($_SESSION['aporte_ficha']);
    if ($ficha === '' || !hash_equals($ficha, entrada('ficha'))) {
        aviso('info', 'Esa donación ya se había enviado. Revisa tu historial antes de intentarlo otra vez.');
        redirigir('usuario/puntos.php');
    }
    $escrito = mb_substr(entrada('puntos'), 0, 10);
    $puntos = preg_match('/^\d{1,7}$/', str_replace('.', '', $escrito)) ? (int) str_replace('.', '', $escrito) : 0;
    if ($puntos === 0) {
        $error = 'Escribe cuántos puntos quieres donar.';
    } else {
        limite_anotar('aportar');
        $resultado = aporte_hacer($cuenta, $id, $puntos);
        if ($resultado['error'] === null) {
            unset($_SESSION['pedido_ayudar']);
            aviso('exito', 'Donaste ' . numero_cl($puntos) . ' puntos a ' . $p['organizacion'] . '. Gracias: ya están en su fondo de reparación.');
            redirigir('usuario/puntos.php');
        }
        $error = $resultado['error'];
        $saldo = puntos_saldo((int) $cuenta['id']);
    }
}

$_SESSION['aporte_ficha'] = bin2hex(random_bytes(16));
$fondo = fondo_pedido($id);
$valor = eco_parametros()['valor_punto'];
$sugeridos = array_values(array_unique(array_filter([50, 100, 200, 500, $saldo], fn ($n) => $n >= APORTE_MINIMO && $n <= $saldo)));
sort($sugeridos);

vista_app_abrir(['titulo' => 'Donar puntos', 'activa' => 'puntos', 'flujo' => true]);
?>

<p class="migas"><a href="<?= e(url('comunidad.php?pedido=' . $id)) ?>"><?= icono('arrow-left') ?> Ver el pedido</a></p>

<div class="titulo-pagina">
  <h1>Dona puntos a <?= e($p['organizacion']) ?></h1>
  <p>Pagan la reparación de los equipos que van a esta organización, en <?= e($p['comuna']) ?>.</p>
</div>

<?php if ($error): ?><?= vista_aviso('error', e($error)) ?><?php endif; ?>

<section class="tarjeta">
  <h2>Cómo va su pedido</h2>
  <div class="pedido__avances"><?= implode('', array_map('vista_avance', $p['items'])) ?></div>
  <dl class="ficha">
    <div><dt>Su fondo de reparación</dt><dd>$<?= numero_cl($fondo['saldo']) ?></dd></div>
    <div><dt>Tu saldo</dt><dd><?= numero_cl($saldo) ?> puntos ($<?= numero_cl(puntos_a_pesos($saldo)) ?>)</dd></div>
  </dl>
</section>

<?php if ($saldo < APORTE_MINIMO): ?>
<?= vista_aviso('info', '<strong>Todavía no tienes puntos para donar.</strong> También puedes ayudar donando un equipo.') ?>
<a class="boton boton--grande boton--ancho" href="<?= e(url('usuario/nueva-entrega.php?nueva=1&pedido=' . $id)) ?>"><?= icono('box2-heart') ?> Donar un equipo</a>
<?php else: ?>
<form class="formulario" method="post" action="<?= e(url('usuario/aportar.php?pedido=' . $id)) ?>" data-una-vez data-aportar data-valor="<?= (int) $valor ?>" novalidate>
  <?= csrf_campo() ?>
  <input type="hidden" name="ficha" value="<?= e($_SESSION['aporte_ficha']) ?>">
  <?= vista_campo(['nombre' => 'puntos', 'etiqueta' => '¿Cuántos puntos quieres donar?', 'tipo' => 'number', 'valor' => $escrito,
      'ayuda' => 'Desde ' . APORTE_MINIMO . ' puntos. Cada uno vale $' . numero_cl($valor) . '.',
      'atributos' => ['min' => APORTE_MINIMO, 'max' => $saldo, 'step' => 1, 'inputmode' => 'numeric', 'data-aportar-puntos' => true]]) ?>
  <div class="fila-botones" data-aportar-rapidos hidden>
    <?php foreach ($sugeridos as $n): ?><button class="boton boton--secundario boton--chico" type="button" data-aportar-poner="<?= (int) $n ?>"><?= $n === $saldo && $n !== 50 && $n !== 100 && $n !== 200 && $n !== 500 ? 'Todos (' . numero_cl($n) . ')' : numero_cl($n) ?></button><?php endforeach; ?>
  </div>
  <p class="caja-suave" role="status" data-aportar-cuenta>Se descuentan de tu saldo y no se pueden recuperar. Si sobra cuando el pedido se complete, ayuda a otro.</p>
  <div class="acciones-flujo">
    <button class="boton boton--grande boton--ancho" type="submit"><?= icono('gift') ?> Donar puntos</button>
    <a class="boton boton--texto enlace-centro" href="<?= e(url('comunidad.php?pedido=' . $id)) ?>">Cancelar</a>
  </div>
</form>
<?php endif; ?>

<?php vista_app_cerrar(['activa' => 'puntos', 'bot' => false, 'scripts' => ['cuenta.js']]);
