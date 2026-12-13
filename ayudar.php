<?php
// -- Esto pasa cuando alguien presiona «Donar mi equipo» o «Donar puntos» en un pedido: recuerdo a quién quiere ayudar y lo llevo al paso que sigue.
/**
 * Botones «Donar mi equipo» y «Donar puntos» de un pedido. Recuerda a quién se quiere ayudar y lleva a donde
 * corresponde: si la persona todavía no entra a su cuenta, la elección la espera al ingresar.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$id = (int) ($_GET['pedido'] ?? 0);
$con_puntos = entrada('con') === 'puntos';
$p = pedido_publico($id);
if (!$p || $p['estado'] !== 'publicado') {
    aviso('alerta', 'Ese pedido ya no está abierto. Mira los que todavía necesitan equipos.');
    redirigir('comunidad.php');
}

$actor = actor();
if (($actor['tipo'] ?? '') === 'trabajador') {
    aviso('info', 'Para donar usa una cuenta de persona o de empresa.');
    redirigir('comunidad.php?pedido=' . $id);
}
$_SESSION['pedido_ayudar'] = $id;
if (!$actor) {
    aviso('info', 'Ingresa o crea tu cuenta para donar a ' . $p['organizacion'] . '. Al entrar te llevamos de vuelta.');
    redirigir('cuenta/ingresar.php');
}
if ($actor['rol'] === 'empresa') {
    if ($con_puntos) {
        aviso('info', 'Las empresas no tienen puntos: ayudan donando equipos.');
    }
    redirigir('usuario/entrega-empresa.php?pedido=' . $id);
}
redirigir($con_puntos ? 'usuario/aportar.php?pedido=' . $id : 'usuario/nueva-entrega.php?nueva=1&pedido=' . $id);
