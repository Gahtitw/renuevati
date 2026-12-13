<?php
// -- Los sensores de los tachos y la predicción de cuándo se llenan.
/**
 * Sensores de llenado de los puntos de acopio y predicción del llenado.
 *
 * Cada punto puede tener un sensor (por ejemplo, un ESP32 con un sensor
 * ultrasónico sobre el tacho) que envía su nivel a api/sensor.php con una llave
 * propia. Del sensor solo se guarda el SHA-256 de su llave, nunca la llave.
 *
 * Cada lectura, venga del sensor o la anote el administrador, queda en
 * lectura_nivel. Con ese historial se estima, por regresión lineal, cuándo
 * llegará cada punto al nivel de retiro, y así el camión puede pasar antes.
 */

const SENSOR_PREFIJO = 'rti_s_';

const LECTURA_ORIGENES = [
    'sensor'   => 'Sensor',
    'manual'   => 'Anotado a mano',
    'retiro'   => 'Vaciado en el retiro',
    'simulado' => 'Sensor simulado',
];

// ---------------------------------------------------------------------------
// Llaves de los sensores
// ---------------------------------------------------------------------------

/** Crea una llave nueva para el sensor de un punto (la anterior deja de servir). Se muestra una sola vez. */
function sensor_llave_crear(int $punto_id): ?string
{
    if (!punto_por_id($punto_id)) {
        return null;
    }
    $llave = SENSOR_PREFIJO . bin2hex(random_bytes(20));
    bd_consulta('UPDATE punto_acopio SET sensor_llave = ? WHERE id = ?', [hash('sha256', $llave), $punto_id]);
    actividad('conecto_sensor', 'punto_acopio', $punto_id, null, 'Llave nueva');
    return $llave;
}

function sensor_desconectar(int $punto_id): void
{
    bd_consulta('UPDATE punto_acopio SET sensor_llave = NULL WHERE id = ?', [$punto_id]);
    actividad('desconecto_sensor', 'punto_acopio', $punto_id);
}

/** Punto activo al que pertenece una llave, o null. Se compara su SHA-256. */
function sensor_punto_de_llave(string $llave): ?array
{
    if (!preg_match('/^' . SENSOR_PREFIJO . '[a-f0-9]{40}$/', $llave)) {
        return null;
    }
    return bd_fila('SELECT * FROM punto_acopio WHERE sensor_llave = ? AND activo = 1', [hash('sha256', $llave)]);
}

// ---------------------------------------------------------------------------
// Lecturas
// ---------------------------------------------------------------------------

function lectura_anotar(int $punto_id, int $nivel, string $origen, ?string $cuando = null): void
{
    bd_consulta('INSERT INTO lectura_nivel (punto_id, nivel, origen, creado_en) VALUES (?, ?, ?, ?)',
        [$punto_id, max(0, min(100, $nivel)), $origen, $cuando ?? ahora()]);
}

/**
 * Guarda la lectura que envía un sensor, actualiza el nivel del punto y devuelve la respuesta de la API.
 * Con origen 'simulado' es una lectura de prueba: hace lo mismo, pero queda marcada.
 */
function sensor_recibir(array $punto, int $nivel, string $origen = 'sensor'): array
{
    $umbral = (int) parametro('nivel_retiro', '80');
    $anterior = (int) $punto['nivel_pct'];
    lectura_anotar((int) $punto['id'], $nivel, $origen);
    bd_consulta('UPDATE punto_acopio SET nivel_pct = ? WHERE id = ?', [$nivel, $punto['id']]);
    if ($nivel >= $umbral && $anterior < $umbral) {
        // Solo se registra el cruce del umbral: anotar cada lectura llenaría el registro.
        actividad('sensor_nivel_alto', 'punto_acopio', $punto['id'], $anterior . ' %', $nivel . ' %', ['tipo' => 'sistema']);
    }
    $prediccion = puntos_prediccion([(int) $punto['id']])[(int) $punto['id']] ?? null;
    return [
        'ok' => true,
        'punto' => $punto['nombre'],
        'nivel' => $nivel,
        'nivel_retiro' => $umbral,
        'requiere_retiro' => $nivel >= $umbral,
        'ritmo_por_dia' => $prediccion['ritmo'] ?? null,
        'llega_al_nivel_de_retiro' => $prediccion ? date('c', strtotime($prediccion['fecha'])) : null,
    ];
}

/** Últimas lecturas de un punto, de la más nueva a la más antigua. */
function lecturas_recientes(int $punto_id, int $cantidad = 6): array
{
    return bd_filas('SELECT nivel, origen, creado_en FROM lectura_nivel WHERE punto_id = ? ORDER BY creado_en DESC, id DESC LIMIT ' . max(1, min(50, $cantidad)), [$punto_id]);
}

// ---------------------------------------------------------------------------
// Predicción del llenado
// ---------------------------------------------------------------------------

/**
 * Estima cuándo llegará un punto al nivel de retiro con una regresión lineal
 * (mínimos cuadrados) sobre las lecturas desde el último vaciado. Recibe las
 * lecturas de la más antigua a la más nueva: [['nivel', 'origen', 'creado_en'], …].
 *
 * Devuelve null si hay menos de 3 lecturas o si el nivel no sube. Si no:
 * ritmo (% por día), fecha (cuándo llega), dias (cuántos faltan desde $ahora; 0 si ya llegó),
 * r2 (qué tan bien calza la recta, de 0 a 1) y lecturas (cuántas se usaron).
 */
function prediccion_llenado(array $lecturas, int $umbral, ?int $ahora = null): ?array
{
    // Un vaciado (retiro o caída brusca del nivel) reinicia la serie.
    $tramo = [];
    $previo = null;
    foreach ($lecturas as $l) {
        $nivel = (int) $l['nivel'];
        if ($l['origen'] === 'retiro' || ($previo !== null && $nivel <= $previo - 25)) {
            $tramo = [];
        }
        $tramo[] = [strtotime($l['creado_en']), $nivel];
        $previo = $nivel;
    }
    $n = count($tramo);
    if ($n < 3) {
        return null;
    }
    $t0 = $tramo[0][0];
    $suma_x = $suma_y = 0.0;
    foreach ($tramo as [$t, $y]) {
        $suma_x += ($t - $t0) / 86400;
        $suma_y += $y;
    }
    $media_x = $suma_x / $n;
    $media_y = $suma_y / $n;
    $sxx = $sxy = $syy = 0.0;
    foreach ($tramo as [$t, $y]) {
        $dx = ($t - $t0) / 86400 - $media_x;
        $dy = $y - $media_y;
        $sxx += $dx * $dx;
        $sxy += $dx * $dy;
        $syy += $dy * $dy;
    }
    if ($sxx < 0.01) {
        return null;   // lecturas casi del mismo momento: no hay tendencia que medir
    }
    $ritmo = $sxy / $sxx;   // pendiente de la recta: % por día
    if ($ritmo < 0.5) {
        return null;   // el nivel no sube: no hay fecha que estimar
    }
    [$ultima_t, $ultimo_nivel] = $tramo[$n - 1];
    $llega = $ultimo_nivel >= $umbral ? $ultima_t : (int) round($ultima_t + ($umbral - $ultimo_nivel) / $ritmo * 86400);
    $ahora = $ahora ?? time();
    return [
        'ritmo' => round($ritmo, 1),
        'nivel' => $ultimo_nivel,
        'umbral' => $umbral,
        'fecha' => date('Y-m-d H:i:s', $llega),
        'dias' => max(0.0, round(($llega - $ahora) / 86400, 1)),
        'r2' => $syy > 0 ? round(($sxy * $sxy) / ($sxx * $syy), 2) : 1.0,
        'lecturas' => $n,
    ];
}

/**
 * Predicción y última lectura de varios puntos de una vez (con una sola consulta).
 * Devuelve [punto_id => predicción (o null) + 'ultima' => última lectura (o null)].
 */
function puntos_prediccion(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $umbral = (int) parametro('nivel_retiro', '80');
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $por_punto = array_fill_keys($ids, []);
    foreach (bd_filas("SELECT punto_id, nivel, origen, creado_en FROM lectura_nivel
                        WHERE punto_id IN ({$marcas}) AND creado_en >= ? ORDER BY creado_en, id", [...$ids, ahora(-30 * 86400)]) as $l) {
        $por_punto[(int) $l['punto_id']][] = $l;
    }
    $resultado = [];
    foreach ($por_punto as $id => $lecturas) {
        $resultado[$id] = $lecturas ? (prediccion_llenado($lecturas, $umbral) ?? []) + ['ultima' => end($lecturas)] : null;
    }
    return $resultado;
}

/** "hace 5 min", "hace 3 h", "hace 2 días" (o la fecha, si pasó más de una semana). */
function hace_texto(string $fecha): string
{
    $segundos = max(0, time() - strtotime($fecha));
    return match (true) {
        $segundos < 90 => 'hace un momento',
        $segundos < 3600 => 'hace ' . (int) round($segundos / 60) . ' min',
        $segundos < 86400 => 'hace ' . (int) round($segundos / 3600) . ' h',
        $segundos < 7 * 86400 => 'hace ' . ($d = (int) round($segundos / 86400)) . ($d === 1 ? ' día' : ' días'),
        default => 'el ' . fecha_cl($fecha),
    };
}

/** "Llega al nivel de retiro mañana", "… el jue 26", "… el 13 dic". */
function prediccion_texto(array $p): string
{
    if (!isset($p['fecha'])) {
        return '';
    }
    if ($p['nivel'] >= $p['umbral']) {
        return 'Sobre el nivel de retiro';
    }
    $llega = strtotime(date('Y-m-d', strtotime($p['fecha'])));
    $hoy = strtotime(date('Y-m-d'));
    $dias = (int) round(($llega - $hoy) / 86400);
    return 'Llega al nivel de retiro ' . match (true) {
        $dias <= 0 => 'hoy',
        $dias === 1 => 'mañana',
        $dias <= 6 => 'el ' . ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'][(int) date('w', $llega)] . ' ' . date('j', $llega),
        default => 'el ' . date('j', $llega) . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'][(int) date('n', $llega) - 1],
    };
}

// ---------------------------------------------------------------------------
// Simulador (datos de prueba, sin sensores físicos)
// ---------------------------------------------------------------------------

/**
 * Genera lecturas de prueba (origen 'simulado') cada 3 horas desde el último
 * retiro de cada punto: cada uno se llena a su propio ritmo, más de día que de
 * noche y con el ruido típico de un sensor ultrasónico. Reemplaza las lecturas
 * simuladas anteriores y deja el nivel de cada punto en su última lectura.
 * Devuelve cuántas lecturas creó.
 */
function lecturas_simular(int $dias_maximos = 10): int
{
    $ritmos = [13.5, 9, 8.6, 4, 11.5, 6, 12.5, 3, 10];   // % por día, en el orden de los puntos
    mt_srand(2026);
    $ahora = time();
    $creadas = 0;
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        bd_consulta("DELETE FROM lectura_nivel WHERE origen = 'simulado'");
        foreach (bd_filas('SELECT id, ultimo_retiro_en FROM punto_acopio WHERE activo = 1 ORDER BY id') as $i => $p) {
            $ritmo = $ritmos[$i % count($ritmos)];
            $desde = max($p['ultimo_retiro_en'] ? strtotime($p['ultimo_retiro_en']) : 0, $ahora - $dias_maximos * 86400);
            $real = mt_rand(0, 30) / 10;
            $leido = (int) round($real);
            for ($t = $desde + 3600; $t <= $ahora; $t += 3 * 3600) {
                $hora = (int) date('G', $t);
                $real = min(100.0, $real + $ritmo / 8 * ($hora >= 9 && $hora < 21 ? 1.75 : 0.25));
                $leido = (int) round(min(100, max(0, $real + mt_rand(-20, 20) / 10)));
                lectura_anotar((int) $p['id'], $leido, 'simulado', date('Y-m-d H:i:s', $t));
                $creadas++;
            }
            bd_consulta('UPDATE punto_acopio SET nivel_pct = ? WHERE id = ?', [$leido, $p['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $creadas;
}
