<?php
// -- Piezas de la comunidad que se repiten: la tarjeta de un pedido y su avance.
/**
 * Piezas de la ayuda a la comunidad: el avance de un pedido, su tarjeta, el selector para quien dona y la tabla
 * del reparto. Las usan las páginas públicas, la zona de usuario, el taller y el administrador.
 */

/** "Computadores", "Equipos de audio": el nombre de una categoría en plural, como título. */
function categoria_plural(string $categoria): string
{
    $plural = CATEGORIA_CUENTA[$categoria][1] ?? $categoria;
    return mb_strtoupper(mb_substr($plural, 0, 1)) . mb_substr($plural, 1);
}

/** Barra de avance: lo entregado y lo que está en preparación. Es solo un dibujo: las cifras van escritas al lado. */
function avance_barra(int $pide, int $entregados, int $preparacion): string
{
    $total = max(1, $pide);
    $x1 = (int) round(min($total, $entregados) / $total * 1000);
    $x2 = (int) round(min($total, $entregados + $preparacion) / $total * 1000);
    $hueco = $x1 > 0 && $x2 > $x1 ? 8 : 0;   // separa las dos partes
    return '<svg class="pedido-avance__barra" viewBox="0 0 1000 10" preserveAspectRatio="none" aria-hidden="true">'
        . ($x1 > 0 ? '<rect class="pedido-avance__parte pedido-avance__parte--entregado" x="0" y="0" width="' . $x1 . '" height="10"/>' : '')
        . ($x2 > $x1 ? '<rect class="pedido-avance__parte pedido-avance__parte--preparacion" x="' . ($x1 + $hueco) . '" y="0" width="' . max(1, $x2 - $x1 - $hueco) . '" height="10"/>' : '')
        . '</svg>';
}

/** Avance de una categoría de un pedido: cuántos van de los que pidió y en qué están. */
function vista_avance(array $i): string
{
    $van = min(max(1, $i['cantidad']), $i['entregados'] + $i['preparacion']);
    $barra = avance_barra($i['cantidad'], $i['entregados'], $i['preparacion']);
    $en = [];
    if ($i['entregados'] > 0) {
        $en[] = '<li><span class="pedido-avance__muestra pedido-avance__muestra--entregado" aria-hidden="true"></span>' . numero_cl($i['entregados']) . ($i['entregados'] === 1 ? ' entregado' : ' entregados') . '</li>';
    }
    if ($i['preparacion'] > 0) {
        $en[] = '<li><span class="pedido-avance__muestra pedido-avance__muestra--preparacion" aria-hidden="true"></span>' . numero_cl($i['preparacion']) . ' en preparación</li>';
    }
    if ($i['ofrecidos'] > 0 && $i['faltan'] > 0) {
        $en[] = '<li><span class="pedido-avance__muestra pedido-avance__muestra--ofrecido" aria-hidden="true"></span>' . numero_cl($i['ofrecidos']) . ($i['ofrecidos'] === 1 ? ' ofrecido, en camino' : ' ofrecidos, en camino') . '</li>';
    }
    $en[] = $i['faltan'] > 0
        ? '<li><span class="pedido-avance__muestra" aria-hidden="true"></span>' . ($i['faltan'] === 1 ? 'falta 1' : 'faltan ' . numero_cl($i['faltan'])) . '</li>'
        : ($i['preparacion'] > 0 ? '' : '<li>' . icono('check-lg') . ' completo</li>');
    return '<div class="pedido-avance"><p class="pedido-avance__dato"><span>' . e(categoria_plural($i['categoria'])) . '</span> <strong>' . numero_cl($van) . ' de ' . numero_cl($i['cantidad']) . '</strong></p>'
        . '<div class="pedido-avance__caja">' . $barra . '</div><ul class="pedido-avance__en">' . implode('', $en) . '</ul></div>';
}

/** Etiqueta con el estado de un pedido. */
function vista_pedido_estado(string $estado): string
{
    [$texto, $tono] = PEDIDO_ESTADOS[$estado] ?? [$estado, 'neutro'];
    return '<span class="estado estado--' . e($tono) . '">' . e($texto) . '</span>';
}

/** Botones para ayudar a un pedido abierto. */
function vista_pedido_botones(array $p, bool $chicos = true): string
{
    $clase = $chicos ? ' boton--chico' : '';
    return '<a class="boton' . $clase . '" href="' . e(url('ayudar.php?pedido=' . (int) $p['id'])) . '">' . icono('box2-heart') . ' Donar mi equipo<span class="solo-lectores"> a ' . e($p['organizacion']) . '</span></a>'
        . '<a class="boton boton--secundario' . $clase . '" href="' . e(url('ayudar.php?pedido=' . (int) $p['id'] . '&con=puntos')) . '">' . icono('gift') . ' Donar puntos<span class="solo-lectores"> a ' . e($p['organizacion']) . '</span></a>';
}

/** Lo que le falta a un pedido, en palabras: "6 computadores y 2 pantallas". */
function pedido_faltan(array $p): string
{
    return texto_enumerar(array_map(fn ($i) => categoria_contar($i['categoria'], $i['faltan']), array_filter($p['items'], fn ($i) => $i['faltan'] > 0)));
}

/** Avance total de un pedido, en una sola barra. */
function vista_avance_total(array $p): string
{
    return '<div class="pedido-avance"><div class="pedido-avance__caja">' . avance_barra($p['pide'], $p['entregados'], $p['preparacion']) . '</div>'
        . '<p class="pedido-avance__en">' . numero_cl($p['pide'] - $p['faltan']) . ' de ' . ($p['pide'] === 1 ? '1 equipo' : numero_cl($p['pide']) . ' equipos') . '</p></div>';
}

/** Tarjeta de un pedido abierto: quién pide, qué le falta, cuánto lleva y un botón para ayudar. El detalle está en su página. */
function vista_pedido_tarjeta(array $p, bool $motivo = false): string
{
    [$tipo, $icono] = PEDIDO_TIPOS[$p['tipo']] ?? PEDIDO_TIPOS['otra'];
    $faltan = pedido_faltan($p);
    $personas = $p['personas'] == 1 ? '1 persona' : numero_cl($p['personas']) . ' personas';
    return '<article class="pedido" data-pedido-comuna="' . e($p['comuna']) . '">'
        . '<header class="pedido__cabeza"><span class="pedido__icono">' . icono($icono) . '</span><div>'
        . '<h3><a href="' . e(url('comunidad.php?pedido=' . (int) $p['id'])) . '">' . e($p['organizacion']) . '</a></h3>'
        . '<p>' . e($tipo) . ' · ' . e($p['comuna']) . '</p></div></header>'
        . ($motivo ? '<p class="pedido__motivo">' . e(recortar($p['motivo'], 150)) . '</p>' : '')
        . '<p class="pedido__pide">' . ($faltan !== '' ? 'Le faltan <strong>' . e($faltan) . '</strong> para ' . $personas . '.' : 'Todo está en preparación para ' . $personas . '.') . '</p>'
        . vista_avance_total($p)
        . '<div class="pedido__acciones"><a class="boton boton--chico" href="' . e(url('ayudar.php?pedido=' . (int) $p['id'])) . '">' . icono('box2-heart') . ' Donar mi equipo<span class="solo-lectores"> a ' . e($p['organizacion']) . '</span></a>'
        . '<a class="pedido__ver" href="' . e(url('comunidad.php?pedido=' . (int) $p['id'])) . '">Ver el pedido<span class="solo-lectores"> de ' . e($p['organizacion']) . '</span></a></div>'
        . '</article>';
}

/**
 * Selector «¿A quién quieres ayudar?» para quien dona. $pedidos viene de pedidos_para_elegir(); cada opción lleva
 * las categorías que necesita, para que cuenta.js muestre solo las que calzan con el equipo.
 */
function vista_elegir_pedido(array $pedidos, int $elegido, ?string $error = null): string
{
    $html = '<div class="campo' . ($error ? ' campo--error' : '') . '"><label for="campo-pedido_id">¿A quién quieres ayudar?</label>'
        . '<select id="campo-pedido_id" name="pedido_id" data-elegir-pedido aria-describedby="campo-pedido_id-ayuda' . ($error ? ' campo-pedido_id-error' : '') . '"' . ($error ? ' aria-invalid="true"' : '') . '>'
        . '<option value="">A quien más lo necesite (lo decide el reparto)</option>';
    foreach ($pedidos as $p) {
        $faltan = texto_enumerar(array_map(fn ($i) => categoria_contar($i['categoria'], $i['faltan']), array_values($p['faltan'])));
        $html .= '<option value="' . (int) $p['id'] . '" data-categorias="' . e(implode(' ', array_keys($p['faltan']))) . '"' . ($elegido === (int) $p['id'] ? ' selected' : '') . '>'
            . e($p['organizacion'] . ', ' . $p['comuna'] . ': le faltan ' . $faltan) . '</option>';
    }
    $html .= '</select><p class="campo__ayuda" id="campo-pedido_id-ayuda">Si el técnico ve que sirve, va a ese pedido. Si para entonces ya se completó, va al que más lo necesite. '
        . '<a href="' . e(url('comunidad.php')) . '" target="_blank" rel="noopener">Ver los pedidos</a></p>';
    if ($error) {
        $html .= '<p class="campo__error" id="campo-pedido_id-error">' . icono('exclamation-circle-fill') . ' ' . e($error) . '</p>';
    }
    return $html . '</div>';
}

/** Tabla del reparto: quién recibe el próximo equipo de un tipo y la división que lo decide. */
function vista_reparto_tabla(array $orden, ?int $ganador = null): string
{
    $html = '<div class="tabla-caja"><table class="tabla tabla--densa reparto-tabla"><thead><tr><th scope="col">Pedido</th><th scope="col">Personas</th><th scope="col">Ya tiene</th>'
        . '<th scope="col">Personas por equipo si recibe este</th></tr></thead><tbody>';
    foreach ($orden as $c) {
        $gana = $ganador !== null && $c['id'] === $ganador;
        $html .= '<tr' . ($gana ? ' class="reparto-tabla__gana"' : '') . '><td class="tabla__principal">' . e($c['organizacion']) . ($gana ? ' <span class="estado estado--ok">Le toca</span>' : '') . '<small>' . e($c['comuna'] ?? '') . '</small></td>'
            . '<td>' . numero_cl($c['personas']) . '</td><td>' . numero_cl($c['tiene']) . ' de ' . numero_cl($c['cantidad']) . '</td>'
            . '<td>' . numero_cl($c['personas']) . ' ÷ ' . ($c['tiene'] + 1) . ' = <strong>' . e(reparto_cociente($c['cociente'])) . '</strong>' . ($c['tiene'] === 0 ? ' <small>aún no recibe: va antes</small>' : '') . '</td></tr>';
    }
    return $html . '</tbody></table></div>';
}

/** Las tres reglas del reparto, en palabras. */
function vista_reparto_reglas(): string
{
    return '<ol class="reglas"><li><strong>Manda quien dona.</strong> Si eligió un pedido y todavía lo necesita, va a ese.</li>'
        . '<li><strong>Nadie se queda sin nada.</strong> Después, va primero quien aún no recibe ninguno de ese tipo.</li>'
        . '<li><strong>Donde más personas lo comparten.</strong> Se divide: personas ÷ (equipos que ya tiene + 1). Gana el número más alto.</li></ol>';
}
