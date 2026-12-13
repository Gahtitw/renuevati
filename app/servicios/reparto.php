<?php
// -- El reparto justo: a qué escuela va cada equipo donado.
/**
 * Reparto justo: a qué pedido de la comunidad va cada equipo que se dona.
 *
 *  1. Si quien lo donó eligió un pedido que todavía lo necesita, va a ese.
 *  2. Si no, va primero a quien aún no recibe ninguno de ese tipo: nadie se queda sin nada.
 *  3. Después, a donde más personas comparten cada equipo: personas ÷ (equipos que ya tiene + 1). Es el método
 *     D'Hondt, el mismo con que se reparten los escaños de diputados en Chile, con tope en lo que cada uno pidió.
 *  En un empate gana el pedido que se publicó antes.
 *
 * Es solo una división, así que cualquiera puede comprobarla a mano. El técnico puede elegir otro pedido, pero
 * tiene que escribir por qué y queda en el registro de actividad.
 */

// ---------------------------------------------------------------------------
// El cálculo (no usa la base de datos: se puede probar solo)
// ---------------------------------------------------------------------------

/**
 * Ordena los pedidos que necesitan un tipo de equipo: el primero lo recibe.
 * Cada candidato: id, organizacion, personas, tiene (equipos de ese tipo ya asignados), cantidad, desde.
 * Se le agrega 'cociente': cuántas personas compartirían cada equipo si recibe este.
 */
function reparto_ordenar(array $candidatos): array
{
    $candidatos = array_values(array_filter($candidatos, fn ($c) => $c['tiene'] < $c['cantidad']));
    foreach ($candidatos as &$c) {
        $c['cociente'] = $c['personas'] / ($c['tiene'] + 1);
    }
    unset($c);
    usort($candidatos, fn ($a, $b) => [$a['tiene'] > 0, -$a['cociente'], (string) $a['desde'], $a['id']]
                                  <=> [$b['tiene'] > 0, -$b['cociente'], (string) $b['desde'], $b['id']]);
    return $candidatos;
}

/**
 * Elige quién recibe un equipo. Devuelve null si nadie lo necesita, o ['id', 'organizacion', 'regla', 'texto',
 * 'orden' => candidatos ordenados]. Regla: 'donante', 'unico', 'primero' o 'personas'.
 */
function reparto_elegir(array $candidatos, ?int $preferido = null): ?array
{
    $orden = reparto_ordenar($candidatos);
    if (!$orden) {
        return null;
    }
    foreach ($orden as $c) {
        if ($preferido !== null && $c['id'] === $preferido) {
            return ['id' => $c['id'], 'organizacion' => $c['organizacion'], 'regla' => 'donante', 'texto' => 'Quien lo donó eligió este pedido.', 'orden' => $orden];
        }
    }
    $c = $orden[0];
    $segundo = $orden[1] ?? null;
    // Con quién se compara de verdad: alguien que está en su mismo caso (los dos sin nada, o los dos con algo).
    $rival = $segundo && ($segundo['tiene'] === 0) === ($c['tiene'] === 0) ? $segundo : null;
    $empate = $rival && $rival['cociente'] === $c['cociente'] ? ' Empata con ' . $rival['organizacion'] . ': va antes el pedido más antiguo.' : '';
    [$regla, $texto] = match (true) {
        count($orden) === 1 => ['unico', 'Es el único pedido abierto que necesita este tipo de equipo.'],
        $c['tiene'] === 0 && !$rival => ['primero', 'Todavía no recibe ninguno: va antes que los que ya tienen.'],
        $c['tiene'] === 0   => ['primero', 'Todavía no recibe ninguno' . ($empate !== '' ? '.' . $empate : ' y, de los que tampoco tienen, es el que usarían más personas (' . numero_cl($c['personas']) . ').')],
        $empate !== ''      => ['personas', numero_cl($c['personas']) . ' personas ÷ ' . ($c['tiene'] + 1) . ' equipos = ' . reparto_cociente($c['cociente']) . ' por equipo.' . $empate],
        default             => ['personas', numero_cl($c['personas']) . ' personas ÷ ' . ($c['tiene'] + 1) . ' equipos = ' . reparto_cociente($c['cociente']) . ' por equipo: es donde más gente lo comparte.'],
    };
    return ['id' => $c['id'], 'organizacion' => $c['organizacion'], 'regla' => $regla, 'texto' => $texto, 'orden' => $orden];
}

/** "40" o "33,3": personas por equipo, con un decimal solo si hace falta. */
function reparto_cociente(float $cociente): string
{
    return numero_cl($cociente, abs($cociente - round($cociente)) < 0.05 ? 0 : 1);
}

/**
 * Reparte varios equipos, uno por uno: primero los que su dueño destinó a un pedido y después el resto, del que
 * espera hace más tiempo al más nuevo. Cada equipo: id, categoria_id, preferido, desde.
 * $candidatos: [categoria_id => candidatos]. Devuelve [[equipo, elección o null], …] en el orden en que se reparte.
 */
function reparto_simular(array $equipos, array $candidatos): array
{
    usort($equipos, fn ($a, $b) => [$a['preferido'] === null, (string) $a['desde'], $a['id']] <=> [$b['preferido'] === null, (string) $b['desde'], $b['id']]);
    $resultado = [];
    foreach ($equipos as $q) {
        $cat = $q['categoria_id'];
        $eleccion = reparto_elegir($candidatos[$cat] ?? [], $q['preferido']);
        if ($eleccion) {
            foreach ($candidatos[$cat] as &$c) {
                if ($c['id'] === $eleccion['id']) {
                    $c['tiene']++;
                }
            }
            unset($c);
        }
        $resultado[] = [$q, $eleccion];
    }
    return $resultado;
}

// ---------------------------------------------------------------------------
// Con los pedidos y los equipos de hoy
// ---------------------------------------------------------------------------

/** Pedidos publicados que todavía necesitan equipos, por categoría: [categoria_id => candidatos]. */
function reparto_candidatos(?int $solo_categoria = null): array
{
    $candidatos = [];
    foreach (bd_filas(
        "SELECT p.id, p.organizacion, p.comuna, p.personas, p.decidido_en AS desde, pi.categoria_id, pi.cantidad,
                (SELECT COUNT(*) FROM destino d JOIN equipo q ON q.id = d.equipo_id WHERE d.pedido_id = p.id AND q.categoria_id = pi.categoria_id) AS tiene
           FROM pedido p JOIN pedido_item pi ON pi.pedido_id = p.id
          WHERE p.estado = 'publicado'" . ($solo_categoria !== null ? ' AND pi.categoria_id = ' . $solo_categoria : '') . '
          ORDER BY p.id'
    ) as $f) {
        if ((int) $f['tiene'] < (int) $f['cantidad']) {
            $candidatos[(int) $f['categoria_id']][] = ['id' => (int) $f['id'], 'organizacion' => $f['organizacion'], 'comuna' => $f['comuna'], 'personas' => (int) $f['personas'],
                'tiene' => (int) $f['tiene'], 'cantidad' => (int) $f['cantidad'], 'desde' => $f['desde']];
        }
    }
    return $candidatos;
}

/** A quién le toca un equipo concreto, o null si ningún pedido abierto lo necesita. */
function reparto_para_equipo(array $q): ?array
{
    $categoria = (int) $q['categoria_id'];
    return reparto_elegir(reparto_candidatos($categoria)[$categoria] ?? [], !empty($q['pedido_id']) ? (int) $q['pedido_id'] : null);
}

/** Equipos con destino Donar ya confirmado que siguen en la planta y no tienen pedido. */
function equipos_sin_pedido(): array
{
    return array_map(
        fn ($f) => ['id' => (int) $f['id'], 'categoria_id' => (int) $f['categoria_id'], 'preferido' => $f['preferido'] === null ? null : (int) $f['preferido']] + $f,
        bd_filas(
            "SELECT q.id, q.categoria_id, q.marca_modelo, c.nombre AS categoria, q.pedido_id AS preferido, d.confirmado_en AS desde, s.codigo AS sticker
               FROM equipo q
               JOIN destino d ON d.equipo_id = q.id
               JOIN categoria c ON c.id = q.categoria_id
               LEFT JOIN sticker s ON s.id = q.sticker_id
              WHERE q.estado = 'con_destino' AND d.tipo = 'reacondicionar_donar' AND d.confirmado_en IS NOT NULL AND d.salida IS NULL AND d.pedido_id IS NULL
              ORDER BY d.confirmado_en, q.id"
        )
    );
}

/** Cómo quedarían repartidos hoy los equipos sin pedido: [[equipo, elección o null], …]. */
function reparto_proponer(): array
{
    return reparto_simular(equipos_sin_pedido(), reparto_candidatos());
}

/** Reparte de verdad los equipos sin pedido. Devuelve cuántos quedaron asignados. */
function reparto_aplicar(array $trabajador): int
{
    $actor = ['tipo' => 'trabajador', 'id' => $trabajador['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        // Con los pedidos bloqueados, nadie los cierra ni les asigna otro equipo mientras se reparte.
        bd_filas("SELECT id FROM pedido WHERE estado = 'publicado' ORDER BY id FOR UPDATE");
        $asignados = 0;
        foreach (reparto_proponer() as [$q, $eleccion]) {
            if (!$eleccion) {
                continue;
            }
            $hecho = bd_consulta('UPDATE destino SET pedido_id = ?, motivo_pedido = NULL WHERE equipo_id = ? AND pedido_id IS NULL AND salida IS NULL', [$eleccion['id'], $q['id']])->rowCount();
            if ($hecho) {
                actividad('asigno_a_pedido', 'equipo', $q['id'], null, $eleccion['organizacion'] . ' · ' . $eleccion['texto'], $actor);
                $asignados++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $asignados;
}

/**
 * Revisa el pedido que eligió el técnico para un equipo que se dona. $elegido: el id, '0' para dejarlo sin pedido
 * o null si no se indicó (queda el que propone el reparto). Elegir otro exige un motivo.
 * Devuelve ['pedido_id' => n o null, 'motivo' => texto o null, 'texto' => por qué, 'error' => mensaje o null, 'campo' => campo del error].
 */
function reparto_eleccion(array $q, ?string $elegido, string $motivo): array
{
    $propuesto = reparto_para_equipo($q);
    $r = ['pedido_id' => null, 'motivo' => null, 'texto' => '', 'error' => null, 'campo' => 'pedido'];
    if (!$propuesto) {
        return $r;
    }
    if ($elegido === null || $elegido === '' || (int) $elegido === $propuesto['id']) {
        return ['pedido_id' => $propuesto['id'], 'texto' => $propuesto['texto']] + $r;
    }
    $opciones = array_column($propuesto['orden'], null, 'id');
    if ((int) $elegido !== 0 && !isset($opciones[(int) $elegido])) {
        return ['error' => 'Ese pedido ya no necesita este tipo de equipo. Elige otro.'] + $r;
    }
    $motivo = texto_una_linea($motivo);
    if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255) {
        return ['error' => 'Explica por qué no va a ' . $propuesto['organizacion'] . ' (entre 5 y 255 caracteres). Queda en el registro.', 'campo' => 'motivo_pedido'] + $r;
    }
    return ['pedido_id' => (int) $elegido ?: null, 'motivo' => $motivo, 'texto' => 'Elegido por el técnico: ' . $motivo] + $r;
}
