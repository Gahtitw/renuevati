<?php
// -- La cuenta de los puntos: que a la persona le convenga y que RenuevaTI no pierda.
/**
 * Economía de los puntos: que a la persona le convenga y que RenuevaTI no pierda.
 *
 * Las reglas son las mismas para todos:
 *  1. Un punto vale siempre lo mismo (valor_punto), en cualquier recompensa.
 *  2. Si el equipo se puede reutilizar, la persona recibe una parte fija (parte_persona) de lo que vale
 *     tal como lo entregó: su precio de venta menos lo que cuesta repararlo. Nunca menos que el mínimo
 *     de la tabla, y da lo mismo si RenuevaTI decide venderlo o donarlo.
 *  3. Si solo se puede reciclar, recibe los puntos de reciclaje de la tabla (los cables, por kilo).
 *  4. Lo que se ofreció al declarar el equipo se respeta, aunque la tabla cambie después.
 *  5. Si con esos puntos la empresa quedaría perdiendo, lo tiene que aprobar un supervisor.
 *
 * Los costos son supuestos que el administrador corrige en admin/economia.php.
 */

/** Las ventas de equipos usados de una empresa pagan IVA; viene incluido en el precio. */
const ECO_IVA = 0.19;

/** Valores con los que se calcula. Se pueden pasar otros para simular. */
function eco_parametros(): array
{
    return [
        'valor_punto'   => max(1, (int) parametro('valor_punto', '10')),
        'parte'         => max(0, min(100, (int) parametro('parte_persona', '25'))),
        'bono'          => max(0, (int) parametro('bono_primera', '100')),
        'costo_equipo'  => max(0, (int) parametro('costo_equipo', '2500')),
        'costo_borrado' => max(0, (int) parametro('costo_borrado', '5000')),
        'costo_venta'   => max(0, min(60, (int) parametro('costo_venta', '10'))),
    ];
}

/** Lo que vale una cantidad de puntos al canjearla, en pesos. */
function puntos_a_pesos(int $puntos): int
{
    return $puntos * eco_parametros()['valor_punto'];
}

// ---------------------------------------------------------------------------
// Puntos de un equipo
// ---------------------------------------------------------------------------

/** Mínimos vigentes de una categoría, para guardarlos al declarar un equipo: "1:1200/700/200". */
function puntos_ofrecer(int $categoria_id): string
{
    $valores = ['funciona' => 0, 'se_puede_reparar' => 0, 'solo_reciclaje' => 0];
    foreach (bd_filas('SELECT estado_equipo, puntos FROM tabla_puntos WHERE categoria_id = ?', [$categoria_id]) as $f) {
        $valores[$f['estado_equipo']] = (int) $f['puntos'];
    }
    return $categoria_id . ':' . implode('/', $valores);
}

/** Lo ofrecido al declarar, por estado. Vacío si no se guardó o si la categoría se corrigió después. */
function puntos_ofrecidos(array $q): array
{
    if (!preg_match('#^(\d+):(\d+)/(\d+)/(\d+)$#', (string) ($q['puntos_ofrecidos'] ?? ''), $m) || (int) $m[1] !== (int) $q['categoria_id']) {
        return [];
    }
    return ['funciona' => (int) $m[2], 'se_puede_reparar' => (int) $m[3], 'solo_reciclaje' => (int) $m[4]];
}

/** Mínimo garantizado de un equipo en un estado: el de la tabla o lo ofrecido, lo que sea mayor. Los cables van por kilo. */
function puntos_minimo(array $q, string $estado): int
{
    $fila = bd_fila('SELECT puntos, por_kg FROM tabla_puntos WHERE categoria_id = ? AND estado_equipo = ?', [$q['categoria_id'], $estado]);
    $minimo = max((int) ($fila['puntos'] ?? 0), puntos_ofrecidos($q)[$estado] ?? 0);
    return !empty($fila['por_kg']) ? (int) round($minimo * (float) ($q['peso_kg'] ?? 0)) : $minimo;
}

/**
 * ¿Este equipo solo se puede reciclar, sin que lo haya decidido RenuevaTI? Porque no sirve, porque su
 * dueño dejó la cuenta puesta o porque el disco falló y hubo que destruirlo.
 */
function equipo_solo_se_recicla(array $q, string $estado): bool
{
    return $estado === 'solo_reciclaje' || !empty($q['cuenta_bloqueada']) || (equipo_disco_destruido($q) && !empty($q['borrado_fallo']));
}

/** La parte de la persona sobre un valor en pesos, en puntos y redondeada a la decena. */
function puntos_por_valor(int $valor, ?array $p = null): int
{
    $p ??= eco_parametros();
    return (int) (round($valor * $p['parte'] / 100 / $p['valor_punto'] / 10) * 10);
}

/**
 * Puntos de un equipo y de dónde salen.
 * $precio: a cuánto se vendería (null si todavía no se sabe). $reparacion: lo que cuesta repararlo.
 * Devuelve ['puntos', 'minimo', 'valor', 'por_valor', 'regla'], con regla 'ninguna', 'reciclaje', 'minimo' o 'valor'.
 */
function puntos_calcular(array $q, string $estado, ?int $precio = null, int $reparacion = 0): array
{
    if (!equipo_da_puntos($q) || !isset(ESTADOS_EQUIPO[$estado])) {
        return ['puntos' => 0, 'minimo' => 0, 'valor' => null, 'por_valor' => null, 'regla' => 'ninguna'];
    }
    if (equipo_solo_se_recicla($q, $estado)) {
        $minimo = puntos_minimo($q, 'solo_reciclaje');
        return ['puntos' => $minimo, 'minimo' => $minimo, 'valor' => null, 'por_valor' => null, 'regla' => 'reciclaje'];
    }
    $minimo = puntos_minimo($q, $estado);
    if ($precio === null) {
        return ['puntos' => $minimo, 'minimo' => $minimo, 'valor' => null, 'por_valor' => null, 'regla' => 'minimo'];
    }
    $valor = max(0, $precio - $reparacion);
    $por_valor = puntos_por_valor($valor);
    return ['puntos' => max($minimo, $por_valor), 'minimo' => $minimo, 'valor' => $valor, 'por_valor' => $por_valor,
            'regla' => $por_valor >= $minimo ? 'valor' : 'minimo'];
}

/** De dónde salieron los puntos de un movimiento ya confirmado, en palabras de la persona. */
function puntos_explicacion(array $m): string
{
    $partes = [];
    if (!empty($m['precio_estimado']) && in_array($m['estado_equipo'] ?? '', ['funciona', 'se_puede_reparar'], true)) {
        $valor = max(0, (int) $m['precio_estimado'] - (int) ($m['costo_reparacion'] ?? 0));
        $calculo = puntos_por_valor($valor);
        if ($calculo === (int) $m['puntos_sugeridos']) {
            $partes[] = eco_parametros()['parte'] . ' % de los $' . numero_cl($valor) . ' que vale';
        } elseif ($calculo < (int) $m['puntos_sugeridos']) {
            $partes[] = 'mínimo garantizado';
        }
    } elseif (($m['estado_equipo'] ?? '') === 'solo_reciclaje') {
        $partes[] = 'puntos de reciclaje';
    }
    if (!empty($m['ajuste'])) {
        $partes[] = 'ajuste de ' . ((int) $m['ajuste'] > 0 ? '+' : '−') . numero_cl(abs((int) $m['ajuste']));
    }
    if (!empty($m['bono'])) {
        $partes[] = 'más ' . numero_cl((int) $m['bono']) . ' de bienvenida';
    }
    return implode(', ', $partes);
}

// ---------------------------------------------------------------------------
// La cuenta de RenuevaTI
// ---------------------------------------------------------------------------

/**
 * La cuenta de un equipo para RenuevaTI, en pesos: lo que entra, lo que cuesta y lo que queda.
 * $e: tipo (destino), precio, reparacion, puntos, guarda_datos, peso_kg, material_kg.
 */
function eco_cuenta(array $e, ?array $p = null): array
{
    $p ??= eco_parametros();
    $vende = $e['tipo'] === 'vender';
    $entra = match ($e['tipo']) {
        'vender'   => (int) ($e['precio'] ?? 0),
        'reciclar' => (int) round((float) ($e['peso_kg'] ?? 0) * (int) ($e['material_kg'] ?? 0)),
        default    => 0,
    };
    $c = [
        'entra'      => $entra,
        'iva'        => $vende ? (int) round($entra - $entra / (1 + ECO_IVA)) : 0,
        'venta'      => $vende ? (int) round($entra * $p['costo_venta'] / 100) : 0,
        'equipo'     => $p['costo_equipo'],
        'borrado'    => !empty($e['guarda_datos']) ? $p['costo_borrado'] : 0,
        'reparacion' => $e['tipo'] === 'reciclar' ? 0 : (int) ($e['reparacion'] ?? 0),
        'puntos'     => (int) $e['puntos'] * $p['valor_punto'],
    ];
    $c['costos'] = $c['venta'] + $c['equipo'] + $c['borrado'] + $c['reparacion'];
    $c['queda'] = $c['entra'] - $c['iva'] - $c['costos'] - $c['puntos'];
    return $c;
}

/** Precio desde el que conviene vender: bajo ese monto, RenuevaTI pierde. Redondeado hacia arriba a $1.000. */
function eco_precio_minimo(int $minimo_puntos, bool $guarda_datos, int $reparacion = 0, ?array $p = null): int
{
    $p ??= eco_parametros();
    $neto = 1 / (1 + ECO_IVA) - $p['costo_venta'] / 100;         // lo que queda de cada peso vendido
    $costos = $p['costo_equipo'] + ($guarda_datos ? $p['costo_borrado'] : 0) + $reparacion;
    $con_minimo = ($costos + $minimo_puntos * $p['valor_punto']) / max(0.01, $neto);
    $parte = $p['parte'] / 100;
    $con_parte = $neto > $parte ? ($costos - $parte * $reparacion) / ($neto - $parte) : INF;
    $precio = max($con_minimo, $con_parte);                       // manda la regla que paga más
    return is_finite($precio) ? (int) (ceil($precio / 1000) * 1000) : 0;
}

/** Equipos de personas que ya dieron puntos, con lo necesario para hacer la cuenta. */
function eco_equipos(): array
{
    return bd_filas(
        "SELECT q.id, q.categoria_id, q.peso_kg, q.marca_modelo, c.nombre AS categoria, c.guarda_datos, c.material_kg,
                d.tipo, d.estado_equipo, d.precio_estimado AS precio, COALESCE(d.costo_reparacion, 0) AS reparacion, d.costo_reparacion AS reparacion_anotada,
                m.puntos, m.bono, tp.puntos AS minimo, tp.por_kg
           FROM movimiento_puntos m
           JOIN equipo q ON q.id = m.equipo_id
           JOIN categoria c ON c.id = q.categoria_id
           JOIN destino d ON d.equipo_id = q.id
           LEFT JOIN tabla_puntos tp ON tp.categoria_id = q.categoria_id AND tp.estado_equipo = d.estado_equipo
          WHERE m.estado = 'confirmado' ORDER BY m.id"
    );
}

/** Resultado del programa de puntos con los equipos reales: qué entró, qué costó, qué recibieron las personas y qué quedó. */
function eco_resumen(): array
{
    $r = ['equipos' => 0, 'vendidos' => 0, 'sin_reparacion' => 0, 'entra' => 0, 'iva' => 0, 'costos' => 0, 'puntos' => 0, 'queda' => 0, 'queda_vendidos' => 0, 'queda_resto' => 0];
    foreach (eco_equipos() as $q) {
        $c = eco_cuenta(['puntos' => (int) $q['puntos'] + (int) $q['bono']] + $q);
        $r['equipos']++;
        foreach (['entra', 'iva', 'costos', 'puntos', 'queda'] as $k) { $r[$k] += $c[$k]; }
        $r['sin_reparacion'] += $q['tipo'] !== 'reciclar' && $q['estado_equipo'] === 'se_puede_reparar' && $q['reparacion_anotada'] === null ? 1 : 0;
        if ($q['tipo'] === 'vender') {
            $r['vendidos']++;
            $r['queda_vendidos'] += $c['queda'];
        } else {
            $r['queda_resto'] += $c['queda'];
        }
    }
    $otros = $r['equipos'] - $r['vendidos'];
    $por_vendido = $r['vendidos'] ? $r['queda_vendidos'] / $r['vendidos'] : 0;
    $por_otro = $otros ? $r['queda_resto'] / $otros : 0;
    // De cada 100 equipos, cuántos hay que vender para pagar también los que no se venden.
    $r['equilibrio'] = $por_vendido - $por_otro > 0 ? max(0, min(100, (int) ceil(-$por_otro / ($por_vendido - $por_otro) * 100))) : null;
    $r['ganados'] = (int) bd_valor("SELECT COALESCE(SUM(puntos + bono), 0) FROM movimiento_puntos WHERE estado = 'confirmado'");
    $r['canjeados'] = (int) bd_valor("SELECT COALESCE(SUM(puntos), 0) FROM canje WHERE estado <> 'anulado'");
    $r['donados'] = aportes_puntos_total();   // los que se donaron a pedidos de la comunidad también ya se usaron
    $r['por_canjear'] = max(0, $r['ganados'] - $r['canjeados'] - $r['donados']);
    return $r;
}

/** Precio típico de cada categoría y estado según lo que los técnicos han estimado: [categoria_id][estado] => ['precio', 'cantidad']. */
function eco_precios_tipicos(): array
{
    $grupos = [];
    foreach (bd_filas("SELECT q.categoria_id, d.estado_equipo, d.precio_estimado FROM destino d JOIN equipo q ON q.id = d.equipo_id
                        WHERE d.precio_estimado IS NOT NULL AND d.confirmado_en IS NOT NULL") as $f) {
        $grupos[(int) $f['categoria_id']][$f['estado_equipo']][] = (int) $f['precio_estimado'];
    }
    foreach ($grupos as $c => $estados) {
        foreach ($estados as $e => $precios) {
            sort($precios);
            $n = count($precios);
            $grupos[$c][$e] = ['precio' => (int) (($precios[intdiv($n - 1, 2)] + $precios[intdiv($n, 2)]) / 2), 'cantidad' => $n,
                               'menor' => $precios[0], 'mayor' => $precios[$n - 1]];
        }
    }
    return $grupos;
}

/** Casos de la tabla con su cuenta: qué recibe la persona, qué le queda a RenuevaTI y desde qué precio conviene vender. */
function eco_casos(): array
{
    $tipicos = eco_precios_tipicos();
    $casos = [];
    foreach (bd_filas("SELECT c.id, c.nombre, c.guarda_datos, tp.estado_equipo, tp.puntos FROM tabla_puntos tp JOIN categoria c ON c.id = tp.categoria_id
                        WHERE tp.por_kg = 0 AND tp.estado_equipo <> 'solo_reciclaje' ORDER BY c.id, tp.estado_equipo") as $f) {
        $t = $tipicos[(int) $f['id']][$f['estado_equipo']] ?? null;
        $desde = eco_precio_minimo((int) $f['puntos'], (bool) $f['guarda_datos']);
        $precio = $t['precio'] ?? null;
        $caso = ['categoria' => $f['nombre'], 'estado' => $f['estado_equipo'], 'minimo' => (int) $f['puntos'], 'desde' => $desde, 'precio' => $precio, 'casos' => $t['cantidad'] ?? 0];
        if ($precio !== null) {
            $puntos = max((int) $f['puntos'], puntos_por_valor($precio));
            $c = eco_cuenta(['tipo' => 'vender', 'precio' => $precio, 'puntos' => $puntos, 'guarda_datos' => $f['guarda_datos']]);
            $caso += ['puntos' => $puntos, 'persona' => $c['puntos'], 'persona_pct' => (int) round($c['puntos'] / $precio * 100), 'queda' => $c['queda'], 'queda_pct' => (int) round($c['queda'] / $precio * 100)];
        }
        $casos[] = $caso;
    }
    return $casos;
}

/** ¿Una recompensa cuesta en puntos lo que vale? 'justa', 'pierde_empresa' o 'pierde_persona' (con 5 % de holgura por redondeo). */
function recompensa_justicia(int $costo, int $puntos): string
{
    $pesos = puntos_a_pesos($puntos);
    if ($pesos < $costo * 0.95) { return 'pierde_empresa'; }
    if ($pesos > $costo * 1.05 + eco_parametros()['valor_punto']) { return 'pierde_persona'; }
    return 'justa';
}

/** Puntos que cuesta una recompensa según lo que vale. */
function recompensa_puntos(int $costo): int
{
    return max(1, (int) ceil($costo / eco_parametros()['valor_punto']));
}
