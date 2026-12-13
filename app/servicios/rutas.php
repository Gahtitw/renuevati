<?php
// -- La ruta más corta para el camión.
/**
 * Ruta sugerida para el camión de retiro.
 *
 * Toma los puntos que requieren retiro y los que, según la predicción de
 * llenado, lo requerirán en los próximos días, y ordena las paradas para
 * recorrer la menor distancia saliendo de la planta y volviendo a ella (el
 * problema del vendedor viajero).
 *
 * Hasta RUTA_EXACTA_MAX paradas se calcula la ruta óptima exacta con
 * programación dinámica (algoritmo de Held-Karp). Con más paradas se arma con
 * el vecino más cercano y se mejora con 2-opt, que invierte tramos mientras eso
 * acorte el recorrido: no garantiza el óptimo, pero queda muy cerca y es rápido.
 *
 * Las distancias se calculan en línea recta con la fórmula de Haversine y se
 * multiplican por un factor de calle (1,3), una aproximación habitual en ciudades.
 */

const RUTA_FACTOR_CALLE = 1.3;
const RUTA_DIAS_ANTICIPO = 2;        // también entran los puntos que se llenan en estos días
const RUTA_KMH = 25;                 // velocidad promedio del camión en la ciudad
const RUTA_MINUTOS_PARADA = 12;      // tiempo para vaciar un tacho
const RUTA_EXACTA_MAX = 11;          // hasta aquí, ruta exacta (Held-Karp); más allá, 2-opt

/** Distancia en línea recta entre dos coordenadas, en kilómetros (fórmula de Haversine). */
function distancia_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dlat = deg2rad($lat2 - $lat1);
    $dlng = deg2rad($lng2 - $lng1);
    $a = sin($dlat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dlng / 2) ** 2;
    return 2 * 6371.0 * asin(min(1.0, sqrt($a)));
}

/** Largo de una ruta (lista de índices) con la matriz de distancias dada. */
function ruta_largo(array $ruta, array $d): float
{
    $km = 0.0;
    for ($i = 1, $n = count($ruta); $i < $n; $i++) {
        $km += $d[$ruta[$i - 1]][$ruta[$i]];
    }
    return $km;
}

/** Matriz de distancias por calle entre todos los lugares (['lat', 'lng']). */
function ruta_matriz(array $lugares): array
{
    $d = [];
    foreach ($lugares as $i => $a) {
        foreach ($lugares as $j => $b) {
            $d[$i][$j] = $i === $j ? 0.0 : distancia_km($a['lat'], $a['lng'], $b['lat'], $b['lng']) * RUTA_FACTOR_CALLE;
        }
    }
    return $d;
}

/**
 * Ordena las paradas. $lugares[0] es la planta (salida y llegada).
 * Devuelve la ruta como lista de índices que empieza y termina en 0.
 */
function ruta_optima(array $lugares): array
{
    $n = count($lugares);
    if ($n <= 2) {
        return $n === 2 ? [0, 1, 0] : [0, 0];
    }
    $d = ruta_matriz($lugares);
    return $n - 1 <= RUTA_EXACTA_MAX ? ruta_exacta($d, $n) : ruta_heuristica($d, $n);
}

/**
 * Ruta óptima exacta por programación dinámica (Held-Karp, O(n² · 2ⁿ)).
 * $costo[conjunto][j] es lo menos que cuesta salir de la planta, visitar
 * exactamente las paradas del conjunto (bits) y terminar en la parada j.
 */
function ruta_exacta(array $d, int $n): array
{
    $m = $n - 1;   // paradas 1..m (la planta es la 0)
    $lleno = (1 << $m) - 1;
    $costo = [];
    $previa = [];
    for ($j = 0; $j < $m; $j++) {
        $costo[1 << $j][$j] = $d[0][$j + 1];
    }
    // Los conjuntos se recorren de menor a mayor: cada uno se completa antes de usarlo para armar uno más grande.
    for ($conjunto = 1; $conjunto <= $lleno; $conjunto++) {
        foreach ($costo[$conjunto] ?? [] as $j => $c) {
            for ($k = 0; $k < $m; $k++) {
                if ($conjunto & (1 << $k)) {
                    continue;
                }
                $nuevo = $conjunto | (1 << $k);
                $total = $c + $d[$j + 1][$k + 1];
                if (!isset($costo[$nuevo][$k]) || $total < $costo[$nuevo][$k]) {
                    $costo[$nuevo][$k] = $total;
                    $previa[$nuevo][$k] = $j;
                }
            }
        }
    }
    // Se cierra la vuelta a la planta y se reconstruye el orden hacia atrás.
    $mejor = INF;
    $ultima = 0;
    foreach ($costo[$lleno] as $j => $c) {
        if ($c + $d[$j + 1][0] < $mejor) {
            $mejor = $c + $d[$j + 1][0];
            $ultima = $j;
        }
    }
    $orden = [];
    $conjunto = $lleno;
    $j = $ultima;
    while ($j !== null) {
        $orden[] = $j + 1;
        $antes = $previa[$conjunto][$j] ?? null;
        $conjunto ^= 1 << $j;
        $j = $antes;
    }
    return array_merge([0], array_reverse($orden), [0]);
}

/** Vecino más cercano + 2-opt, para rutas con muchas paradas. */
function ruta_heuristica(array $d, int $n): array
{
    // 1) Vecino más cercano: desde donde está el camión, ir a la parada pendiente más cerca.
    $ruta = [0];
    $pendientes = range(1, $n - 1);
    while ($pendientes) {
        $actual = $ruta[count($ruta) - 1];
        usort($pendientes, fn ($x, $y) => $d[$actual][$x] <=> $d[$actual][$y]);
        $ruta[] = array_shift($pendientes);
    }
    $ruta[] = 0;

    // 2) 2-opt: si cruzar dos tramos al revés acorta la ruta, se invierte ese tramo. Se repite hasta que nada mejora.
    $largo = count($ruta);
    do {
        $mejoro = false;
        for ($i = 1; $i < $largo - 2; $i++) {
            for ($k = $i + 1; $k < $largo - 1; $k++) {
                [$a, $b, $c, $e] = [$ruta[$i - 1], $ruta[$i], $ruta[$k], $ruta[$k + 1]];
                if ($d[$a][$c] + $d[$b][$e] < $d[$a][$b] + $d[$c][$e] - 1e-9) {
                    array_splice($ruta, $i, $k - $i + 1, array_reverse(array_slice($ruta, $i, $k - $i + 1)));
                    $mejoro = true;
                }
            }
        }
    } while ($mejoro);
    return $ruta;
}

/**
 * Ruta sugerida para el próximo retiro, con los puntos activos sin retiro
 * programado que requieren retiro ahora o lo requerirán dentro de
 * RUTA_DIAS_ANTICIPO días. Devuelve null si no hay paradas.
 *
 * @param array $puntos       de puntos_con_estado()
 * @param array $predicciones de puntos_prediccion()
 */
function ruta_sugerida(array $puntos, array $predicciones): ?array
{
    $paradas = [];
    foreach ($puntos as $p) {
        if (!$p['activo'] || $p['retiro_id']) {
            continue;
        }
        $pred = $predicciones[(int) $p['id']] ?? null;
        $pronto = isset($pred['dias']) && $pred['dias'] <= RUTA_DIAS_ANTICIPO;
        if ($p['requiere'] || $pronto) {
            $paradas[] = [
                'id' => (int) $p['id'], 'nombre' => $p['nombre'], 'comuna' => $p['comuna'],
                'lat' => (float) $p['latitud'], 'lng' => (float) $p['longitud'],
                'nivel' => (int) $p['nivel_pct'], 'esperando' => (int) $p['esperando'],
                'anticipado' => !$p['requiere'],
                'motivo' => $p['requiere'] ? 'Requiere retiro: ' . $p['motivo'] : prediccion_texto($pred),
            ];
        }
    }
    if (!$paradas) {
        return null;
    }
    $planta = ['nombre' => (string) config('planta.nombre', 'Planta'), 'lat' => (float) config('planta.latitud'), 'lng' => (float) config('planta.longitud')];
    $lugares = array_merge([$planta], $paradas);
    $d = ruta_matriz($lugares);
    $orden = ruta_optima($lugares);
    $km = ruta_largo($orden, $d);
    // Para comparar: las mismas paradas en el orden en que aparecen en la lista.
    $km_lista = ruta_largo(array_merge(range(0, count($lugares) - 1), [0]), $d);

    $ordenadas = [];
    for ($i = 1, $n = count($orden); $i < $n - 1; $i++) {
        $ordenadas[] = $lugares[$orden[$i]] + ['tramo_km' => round($d[$orden[$i - 1]][$orden[$i]], 1)];
    }
    return [
        'planta' => $planta,
        'paradas' => $ordenadas,
        'km' => round($km, 1),
        'km_lista' => round($km_lista, 1),
        'ahorro_pct' => $km_lista > 0 ? (int) round((1 - $km / $km_lista) * 100) : 0,
        'minutos' => (int) round($km / RUTA_KMH * 60 + count($paradas) * RUTA_MINUTOS_PARADA),
    ];
}
