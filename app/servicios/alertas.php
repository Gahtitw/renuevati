<?php
// -- Alertas inteligentes: el sistema aprende qué es normal y avisa cuando algo se sale.
/**
 * Alertas inteligentes: el sistema aprende lo normal con sus propios datos y avisa
 * lo que se sale de eso, explicando por qué. Un supervisor decide: marca cada alerta
 * como normal o la confirma, y el sistema aprende de esa respuesta.
 *
 * Detectores:
 *  - peso            el peso no calza con los equipos de su categoría (t de Student predictiva)
 *  - peso_repetido   muchos equipos de un lote con exactamente el mismo peso
 *  - serie_repetida  la misma serie en dos equipos
 *  - serie_parecida  serie a un carácter de un equipo reportado (Damerau-Levenshtein)
 *  - rafaga          una persona declara muchos equipos en un día (beta-geométrica)
 *  - declara_mal     una cuenta declara una cosa y entrega otra (binomial)
 *  - borrado_rapido  un borrado registrado demasiado rápido (t de Student predictiva)
 *  - ajuste          puntos cambiados a mano en exceso, o siempre justo bajo el límite
 *
 * Nada se bloquea solo: una alerta es una sugerencia con su explicación. Se actualizan
 * apenas ocurre un movimiento que les importa (escuchan el registro de actividad) y en
 * la revisión diaria. No guardan nombres, solo a qué equipo o cuenta se refieren.
 */

const ALERTA_P = 0.01;         // más raro que 1 en 100: se avisa
const ALERTA_P_ALTA = 0.001;   // más raro que 1 en 1.000: alta (y no se usa para aprender)

const ALERTA_TIPOS = [
    'peso' => ['Peso fuera de lo normal', 'speedometer2', 'Que el peso calce con lo que pesan los equipos de su categoría.'],
    'peso_repetido' => ['Pesos idénticos en un lote', 'copy', 'Que en un lote no haya muchos equipos con exactamente el mismo peso.'],
    'serie_repetida' => ['Serie repetida', 'upc', 'Que una misma serie no aparezca en dos equipos.'],
    'serie_parecida' => ['Serie parecida a una reportada', 'shield-exclamation', 'Que ninguna serie esté a un carácter de un equipo reportado.'],
    'rafaga' => ['Muchas declaraciones seguidas', 'lightning-charge', 'Cuántos equipos declara una persona en un día.'],
    'declara_mal' => ['Declara una cosa y entrega otra', 'shuffle', 'Con qué frecuencia una cuenta declara una categoría equivocada.'],
    'borrado_rapido' => ['Borrado demasiado rápido', 'stopwatch', 'Cuánto demora cada método de borrado en quedar completo.'],
    'ajuste' => ['Ajuste de puntos llamativo', 'sliders2', 'Los puntos que se cambian a mano.'],
];

/** Conocimiento previo del peso de cada categoría: lo típico en kilos y por cuánto suele variar (factor). */
const ALERTA_PESO_PREVIO = [
    'Computador' => [3.5, 2.2], 'Celular o tablet' => [0.28, 1.6], 'Pantalla' => [4.0, 1.7], 'Audio' => [0.6, 2.5],
    'Periférico' => [0.6, 2.8], 'Cables' => [0.7, 3.0], 'Otro' => [1.0, 3.5],
];
/** Conocimiento previo del borrado: lo típico en minutos desde que entra a Por borrar, y su factor. */
const ALERTA_BORRADO_PREVIO = ['limpiar' => [180, 4.0], 'purgar' => [180, 4.0], 'destruir' => [120, 4.0]];

/** Movimientos que pueden crear o resolver una alerta. */
const ALERTA_ACCIONES = ['declaro_equipo', 'declaro_entrega', 'recibio_equipo', 'registro_sin_sticker', 'clasifico_equipo', 'corrigio_categoria',
    'diagnostico_equipo', 'emitio_certificado', 'confirmo_destino', 'aprobo_solicitud', 'agrego_reporte', 'cerro_reporte', 'elimino_equipo'];

// ---------------------------------------------------------------------------
// Lo que el sistema aprende
// ---------------------------------------------------------------------------

/** Suma, suma de cuadrados y cantidad de los logaritmos de una lista de medidas. */
function alertas_sumas(array $valores): array
{
    $n = count($valores);
    $suma = 0.0;
    $suma2 = 0.0;
    foreach ($valores as $v) {
        $suma += $v;
        $suma2 += $v * $v;
    }
    return [$n, $suma, $suma2];
}

/**
 * Aprende una medida positiva (peso, minutos) en escala logarítmica.
 * $muestras: id => ['valor' => medida, 'ensena' => bool, 'fija' => bool]. Las que se salen
 * mucho no enseñan (para que un error no vuelva normal a otro error), salvo las que un
 * supervisor marcó como normales ('fija').
 * Devuelve la predictiva, el intervalo normal y, por id, la probabilidad de cada muestra
 * calculada sin usarla a ella misma.
 */
function alertas_aprender(array $muestras, float $tipico, float $factor, string $lado = 'dos'): array
{
    $media0 = log($tipico);
    $desv0 = log($factor);
    $probabilidad = fn (float $x, array $pred): float => $lado === 'bajo' ? estad_p_bajo($x, $pred) : estad_p_dos_lados($x, $pred);

    $ensenan = [];
    foreach ($muestras as $id => $m) {
        if ($m['ensena']) {
            $ensenan[$id] = log($m['valor']);
        }
    }
    // Filtro robusto: la mediana y la MAD no se mueven aunque haya varios errores juntos, que
    // con el promedio se taparían unos a otros. Lo que quede muy lejos no enseña.
    if (count($ensenan) >= 5) {
        $centro = estad_mediana(array_values($ensenan));
        $ancho = max(1.4826 * estad_mediana(array_map(fn ($x) => abs($x - $centro), array_values($ensenan))), 0.25 * $desv0);
        foreach ($ensenan as $id => $x) {
            if (abs($x - $centro) > 3.5 * $ancho && !$muestras[$id]['fija']) {
                unset($ensenan[$id]);
            }
        }
    }
    // Dos vueltas más con la predictiva: en la primera se detectan las muy raras; en la segunda ya no enseñan.
    for ($vuelta = 0; $vuelta < 2; $vuelta++) {
        [$n, $suma, $suma2] = alertas_sumas($ensenan);
        $p = [];
        foreach ($muestras as $id => $m) {
            $x = log($m['valor']);
            $pred = isset($ensenan[$id])
                ? estad_predictiva($n - 1, $suma - $x, $suma2 - $x * $x, $media0, $desv0)
                : estad_predictiva($n, $suma, $suma2, $media0, $desv0);
            $p[$id] = $probabilidad($x, $pred);
        }
        if ($vuelta === 0) {
            foreach ($muestras as $id => $m) {
                if ($p[$id] < ALERTA_P_ALTA && !$m['fija']) {
                    unset($ensenan[$id]);
                }
            }
        }
    }
    $pred = estad_predictiva($n, $suma, $suma2, $media0, $desv0);
    [$minimo, $maximo] = estad_intervalo($pred);
    return ['predictiva' => $pred, 'n' => $n, 'tipico' => exp($pred['mu']), 'minimo' => exp($minimo), 'maximo' => exp($maximo), 'p' => $p];
}

/** Lo que pesa cada categoría: intervalo normal, cuántos equipos enseñaron y la probabilidad de cada uno. */
function alertas_modelo_pesos(): array
{
    $revisadas = array_column(bd_filas("SELECT equipo_id, estado FROM alerta WHERE tipo = 'peso' AND estado <> 'nueva'"), 'estado', 'equipo_id');
    $por_categoria = [];
    $vistos = [];
    foreach (bd_filas(
        'SELECT q.id, q.peso_kg, q.retiro_id, cat.id AS categoria_id, cat.nombre AS categoria
           FROM equipo q JOIN categoria cat ON cat.id = q.categoria_id WHERE q.peso_kg > 0 ORDER BY q.id'
    ) as $q) {
        // Pesos idénticos en un mismo lote valen por uno solo: no son mediciones independientes.
        $clave = $q['retiro_id'] . '|' . $q['categoria_id'] . '|' . $q['peso_kg'];
        $repetido = $q['retiro_id'] !== null && isset($vistos[$clave]);
        $vistos[$clave] = true;
        $estado = $revisadas[$q['id']] ?? null;
        $por_categoria[$q['categoria']][(int) $q['id']] = [
            'valor' => (float) $q['peso_kg'],
            'ensena' => $estado !== 'confirmada' && !$repetido,
            'fija' => $estado === 'normal',
        ];
    }
    $modelo = [];
    foreach (categorias() as $c) {
        [$tipico, $factor] = ALERTA_PESO_PREVIO[$c['nombre']] ?? [1.0, 3.5];
        $muestras = $por_categoria[$c['nombre']] ?? [];
        $modelo[$c['nombre']] = alertas_aprender($muestras, $tipico, $factor)
            + ['categoria_id' => (int) $c['id'], 'muestras' => $muestras];
    }
    return $modelo;
}

/** Intervalo normal del peso por categoría, para avisar al operario mientras escribe. */
function alertas_rangos_peso(): array
{
    $rangos = [];
    foreach (alertas_modelo_pesos() as $categoria => $m) {
        $rangos[$m['categoria_id']] = ['categoria' => $categoria, 'minimo' => round($m['minimo'], 3), 'maximo' => round($m['maximo'], 2), 'n' => $m['n']];
    }
    return $rangos;
}

/** Cuánto demora cada método de borrado, en minutos desde que el equipo entra a Por borrar. */
function alertas_modelo_borrados(): array
{
    $revisadas = array_column(bd_filas("SELECT clave, estado FROM alerta WHERE tipo = 'borrado_rapido' AND estado <> 'nueva'"), 'estado', 'clave');
    $por_metodo = [];
    foreach (bd_filas(
        "SELECT b.id, b.equipo_id, b.tecnico_id, b.metodo, b.creado_en,
                (SELECT MAX(h.creado_en) FROM historial_estado h
                  WHERE h.equipo_id = b.equipo_id AND h.estado_nuevo = 'por_borrar' AND h.creado_en <= b.creado_en) AS desde
           FROM borrado b WHERE b.resultado = 'completo' ORDER BY b.id"
    ) as $b) {
        if (!$b['desde']) {
            continue;
        }
        $minutos = max(0.05, (strtotime($b['creado_en']) - strtotime($b['desde'])) / 60);
        $estado = $revisadas['borrado-' . $b['id']] ?? null;
        $por_metodo[$b['metodo']][(int) $b['id']] = ['valor' => $minutos, 'ensena' => $estado !== 'confirmada', 'fija' => $estado === 'normal'] + $b;
    }
    $modelo = [];
    foreach (ALERTA_BORRADO_PREVIO as $metodo => [$tipico, $factor]) {
        $muestras = $por_metodo[$metodo] ?? [];
        $modelo[$metodo] = alertas_aprender($muestras, $tipico, $factor, 'bajo') + ['muestras' => $muestras];
    }
    return $modelo;
}

/** Cuántos equipos declara una persona en un día que declara algo: parámetros de la beta que se aprendió. */
function alertas_modelo_rafagas(): array
{
    $dias = bd_filas(
        "SELECT en.usuario_id, DATE(q.creado_en) AS dia, COUNT(*) AS n
           FROM equipo q JOIN entrega en ON en.id = q.entrega_id JOIN usuario u ON u.id = en.usuario_id
          WHERE u.tipo = 'persona' GROUP BY en.usuario_id, DATE(q.creado_en)"
    );
    $a = 2 + count($dias);
    $b = 1 + array_sum(array_map(fn ($d) => (int) $d['n'] - 1, $dias));
    return ['a' => $a, 'b' => $b, 'dias' => $dias, 'promedio' => ($a + $b) / $a];
}

// ---------------------------------------------------------------------------
// Textos
// ---------------------------------------------------------------------------

function alertas_kilos(float $kg): string
{
    return numero_cl($kg, $kg < 10 ? 2 : 1) . ' kg';
}

/** "40 segundos", "12 minutos", "3,5 horas", "2 días". */
function alertas_duracion(float $minutos): string
{
    if ($minutos < 1) {
        $s = max(1, (int) round($minutos * 60));
        return $s . ($s === 1 ? ' segundo' : ' segundos');
    }
    if ($minutos < 90) {
        $m = (int) round($minutos);
        return $m . ($m === 1 ? ' minuto' : ' minutos');
    }
    if ($minutos < 60 * 48) {
        return numero_cl($minutos / 60, $minutos < 600 ? 1 : 0) . ' horas';
    }
    return numero_cl($minutos / 1440, 0) . ' días';
}

/** Si a un peso se le corrió la coma (por diez o por cien), cuál sería el normal; o null. */
function alertas_peso_corregido(float $peso, float $minimo, float $maximo): ?float
{
    foreach ([10, 100, 1000] as $veces) {
        foreach ([$peso / $veces, $peso * $veces] as $otro) {
            if ($otro >= $minimo && $otro <= $maximo) {
                return round($otro, 3);
            }
        }
    }
    return null;
}

// ---------------------------------------------------------------------------
// Detectores: cada uno devuelve sus alertas de ahora
// ---------------------------------------------------------------------------

function alertas_de_peso(): array
{
    $alertas = [];
    foreach (alertas_modelo_pesos() as $categoria => $m) {
        foreach ($m['p'] as $equipo_id => $p) {
            if ($p >= ALERTA_P) {
                continue;
            }
            $peso = $m['muestras'][$equipo_id]['valor'];
            $corregido = alertas_peso_corregido($peso, $m['minimo'], $m['maximo']);
            $alertas[] = [
                'tipo' => 'peso', 'clave' => 'equipo-' . $equipo_id, 'puntaje' => estad_puntaje($p), 'equipo_id' => $equipo_id,
                'explicacion' => 'Pesa ' . alertas_kilos($peso) . '. Lo normal en ' . $categoria . ' es entre ' . alertas_kilos($m['minimo']) . ' y ' . alertas_kilos($m['maximo'])
                    . ' (aprendido de ' . $m['n'] . ($m['n'] === 1 ? ' equipo' : ' equipos') . '): un peso así aparece ' . estad_frecuencia($p) . '.'
                    . ($corregido !== null ? ' Si se corrió la coma, serían ' . alertas_kilos($corregido) . ', que sí es normal.' : ' Puede ser un error al escribirlo o no ser el equipo declarado.'),
                'datos' => ['categoria' => $categoria, 'valor' => $peso, 'minimo' => round($m['minimo'], 3), 'maximo' => round($m['maximo'], 2), 'tipico' => round($m['tipico'], 3)],
            ];
        }
    }
    return $alertas;
}

function alertas_de_peso_repetido(): array
{
    $alertas = [];
    foreach (bd_filas(
        "SELECT q.retiro_id, r.codigo AS lote, cat.nombre AS categoria, q.categoria_id, q.peso_kg, COUNT(*) AS iguales,
                GROUP_CONCAT(q.id ORDER BY q.id) AS equipos,
                (SELECT COUNT(*) FROM equipo o WHERE o.retiro_id = q.retiro_id AND o.categoria_id = q.categoria_id AND o.peso_kg IS NOT NULL) AS total
           FROM equipo q JOIN retiro r ON r.id = q.retiro_id JOIN categoria cat ON cat.id = q.categoria_id
          WHERE q.peso_kg IS NOT NULL GROUP BY q.retiro_id, q.categoria_id, q.peso_kg HAVING iguales >= 5"
    ) as $g) {
        if ($g['iguales'] < $g['total'] * 0.5) {
            continue;
        }
        $alertas[] = [
            'tipo' => 'peso_repetido', 'clave' => 'lote-' . $g['retiro_id'] . '-' . $g['categoria_id'] . '-' . $g['peso_kg'],
            'puntaje' => min(95, 60 + 2 * (int) $g['iguales']),
            'explicacion' => 'En el lote ' . $g['lote'] . ', ' . $g['iguales'] . ' de ' . $g['total'] . ' equipos de ' . $g['categoria'] . ' pesan exactamente ' . alertas_kilos((float) $g['peso_kg'])
                . '. Los pesos medidos casi nunca se repiten: parece que se escribió el mismo número para todos.',
            'datos' => ['lote' => $g['lote'], 'equipos' => array_map('intval', array_slice(explode(',', $g['equipos']), 0, 6)), 'iguales' => (int) $g['iguales'], 'total' => (int) $g['total']],
        ];
    }
    return $alertas;
}

function alertas_de_serie_repetida(): array
{
    $por_serie = [];
    foreach (bd_filas(
        "SELECT q.id, COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie, q.estado, en.usuario_id, d.salida
           FROM equipo q JOIN entrega en ON en.id = q.entrega_id LEFT JOIN destino d ON d.equipo_id = q.id
          WHERE COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) IS NOT NULL ORDER BY q.id"
    ) as $q) {
        $serie = serie_normalizar($q['serie']);
        if (strlen($serie) >= 5) {
            $por_serie[$serie][] = $q;
        }
    }
    $alertas = [];
    foreach ($por_serie as $serie => $equipos) {
        $entregados = array_filter($equipos, fn ($q) => $q['estado'] !== 'declarado');
        if (count($equipos) < 2 || !$entregados) {
            continue;
        }
        $ultimo = end($equipos);
        $anteriores = array_slice($equipos, 0, -1);
        $salio = array_filter($anteriores, fn ($q) => in_array($q['salida'], ['donado', 'vendido'], true));
        $misma_cuenta = count(array_unique(array_map(fn ($q) => (string) $q['usuario_id'], $equipos))) === 1 && $ultimo['usuario_id'] !== null;
        $alertas[] = [
            'tipo' => 'serie_repetida', 'clave' => 'serie-' . substr(hash('sha256', $serie), 0, 16),
            'puntaje' => $salio ? 45 : ($misma_cuenta ? 65 : 92), 'equipo_id' => (int) $ultimo['id'],
            'explicacion' => 'Su serie ya está en ' . (count($anteriores) === 1 ? 'otro equipo' : 'otros ' . count($anteriores) . ' equipos')
                . ($salio ? ', que salió ' . end($salio)['salida'] . ': puede ser su segunda vuelta. Compruébalo con su pasaporte digital.'
                    : ($misma_cuenta ? ' de la misma cuenta: puede ser una declaración repetida.' : ' de otra cuenta: alguien puede estar declarando un equipo que no es suyo, o la serie se leyó mal.')),
            'datos' => ['otros' => array_map(fn ($q) => (int) $q['id'], $anteriores)],
        ];
    }
    return $alertas;
}

function alertas_de_serie_parecida(): array
{
    $reportes = bd_filas("SELECT id, serie_imei FROM reporte WHERE estado = 'vigente'");
    if (!$reportes) {
        return [];
    }
    $alertas = [];
    foreach (bd_filas(
        "SELECT q.id, COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie FROM equipo q
          WHERE COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) IS NOT NULL
            AND q.estado NOT IN ('finalizado', 'entregado_policia', 'no_recibido', 'retenido')"
    ) as $q) {
        foreach ($reportes as $r) {
            $distancia = serie_parecida($q['serie'], $r['serie_imei']);
            if ($distancia === null) {
                continue;
            }
            $mal_escrito = imei_mal_escrito(serie_normalizar($q['serie']));
            $alertas[] = [
                'tipo' => 'serie_parecida', 'clave' => 'equipo-' . $q['id'] . '-reporte-' . $r['id'],
                'puntaje' => $distancia < 1 || $mal_escrito ? 90 : 72, 'equipo_id' => (int) $q['id'],
                'explicacion' => 'Su serie se diferencia en un solo carácter de la de un equipo reportado' . ($distancia < 1 ? ', y son caracteres que se confunden al leer (como 0 y O)' : '') . '. '
                    . ($mal_escrito ? 'Además, el IMEI anotado no es válido: su dígito verificador no calza. ' : '') . 'Vuelve a leer la etiqueta del equipo antes de seguir.',
                'datos' => ['reporte' => (int) $r['id']],
            ];
        }
    }
    return $alertas;
}

function alertas_de_rafaga(): array
{
    $m = alertas_modelo_rafagas();
    $desde = date('Y-m-d', strtotime('-60 days'));
    $alertas = [];
    foreach ($m['dias'] as $d) {
        $n = (int) $d['n'];
        if ($n < 4 || $d['dia'] < $desde) {
            continue;
        }
        $p = estad_beta_geometrica_cola($n, $m['a'] - 1, max(0.5, $m['b'] - ($n - 1)));   // sin contar ese mismo día
        if ($p < ALERTA_P) {
            $alertas[] = [
                'tipo' => 'rafaga', 'clave' => 'usuario-' . $d['usuario_id'] . '-' . $d['dia'], 'puntaje' => estad_puntaje($p), 'usuario_id' => (int) $d['usuario_id'],
                'explicacion' => 'Declaró ' . $n . ' equipos el ' . fecha_cl($d['dia']) . '. Las personas declaran ' . numero_cl($m['promedio'], 1) . ' por día en promedio: '
                    . $n . ' o más en un día aparece ' . estad_frecuencia($p) . '.',
                'datos' => ['n' => $n, 'dia' => $d['dia']],
            ];
        }
    }
    return $alertas;
}

function alertas_de_declara_mal(): array
{
    $cuentas = [];
    $totales = [0, 0];
    foreach (bd_filas(
        "SELECT en.usuario_id, COUNT(DISTINCT q.id) AS clasificados,
                COUNT(DISTINCT IF(r.antes <> r.despues, q.id, NULL)) AS corregidos
           FROM registro_actividad r JOIN equipo q ON q.id = r.entidad_id JOIN entrega en ON en.id = q.entrega_id
          WHERE r.entidad = 'equipo' AND r.accion IN ('clasifico_equipo', 'corrigio_categoria') AND en.usuario_id IS NOT NULL
          GROUP BY en.usuario_id"
    ) as $c) {
        $cuentas[(int) $c['usuario_id']] = [(int) $c['clasificados'], (int) $c['corregidos']];
        $totales[0] += (int) $c['clasificados'];
        $totales[1] += (int) $c['corregidos'];
    }
    $alertas = [];
    foreach ($cuentas as $usuario_id => [$n, $mal]) {
        if ($mal < 2) {
            continue;
        }
        $tasa = (1 + $totales[1] - $mal) / (20 + $totales[0] - $n);   // lo normal, aprendido de las demás cuentas
        $p = estad_binomial_cola($mal, $n, $tasa);
        if ($p < 0.02) {
            $alertas[] = [
                'tipo' => 'declara_mal', 'clave' => 'usuario-' . $usuario_id . '-' . $mal, 'puntaje' => max(55, estad_puntaje($p)), 'usuario_id' => $usuario_id,
                'explicacion' => $mal . ' de sus ' . $n . ' equipos llegaron siendo otra cosa de la que declaró. En las demás cuentas pasa en ' . numero_cl($tasa * 100, 0) . ' de cada 100.',
                'datos' => ['mal' => $mal, 'n' => $n],
            ];
        }
    }
    return $alertas;
}

function alertas_de_borrado_rapido(): array
{
    $metodos = metodos_borrado();
    $alertas = [];
    foreach (alertas_modelo_borrados() as $metodo => $m) {
        foreach ($m['p'] as $borrado_id => $p) {
            $b = $m['muestras'][$borrado_id];
            if ($p >= ALERTA_P || $b['valor'] >= 30) {
                continue;
            }
            $alertas[] = [
                'tipo' => 'borrado_rapido', 'clave' => 'borrado-' . $borrado_id, 'puntaje' => estad_puntaje($p),
                'equipo_id' => (int) $b['equipo_id'], 'trabajador_id' => (int) $b['tecnico_id'],
                'explicacion' => 'El borrado «' . $metodos[$metodo][0] . '» quedó completo ' . alertas_duracion($b['valor']) . ' después de entrar a Por borrar. Lo normal es sobre ' . alertas_duracion($m['minimo'])
                    . ' (aprendido de ' . $m['n'] . ' borrados): tan rápido aparece ' . estad_frecuencia($p) . '. Conviene confirmar que se hizo de verdad.',
                'datos' => ['metodo' => $metodo, 'minutos' => round($b['valor'], 2), 'minimo' => round($m['minimo'], 1)],
            ];
        }
    }
    return $alertas;
}

function alertas_de_ajuste(): array
{
    $limite = max(1, (int) parametro('ajuste_maximo', '20')) / 100;
    $alertas = [];
    $por_trabajador = [];
    foreach (bd_filas(
        'SELECT d.equipo_id, d.puntos_sugeridos, d.ajuste, d.confirmado_por, d.confirmado_en FROM destino d
          WHERE d.ajuste <> 0 AND d.puntos_sugeridos > 0 AND d.confirmado_por IS NOT NULL ORDER BY d.id'
    ) as $d) {
        $razon = abs((int) $d['ajuste']) / (int) $d['puntos_sugeridos'];
        if ($razon >= 1) {
            $alertas[] = [
                'tipo' => 'ajuste', 'clave' => 'equipo-' . $d['equipo_id'], 'puntaje' => (int) min(95, 60 + 15 * $razon),
                'equipo_id' => (int) $d['equipo_id'], 'trabajador_id' => (int) $d['confirmado_por'],
                'explicacion' => 'Se ' . ($d['ajuste'] > 0 ? 'sumaron ' : 'restaron ') . numero_cl(abs((int) $d['ajuste'])) . ' puntos a mano sobre ' . numero_cl($d['puntos_sugeridos']) . ' sugeridos ('
                    . ($d['ajuste'] > 0 ? '+' : '−') . numero_cl($razon * 100, 0) . ' %). Fue aprobado, pero es un cambio más grande que el puntaje del equipo.',
                'datos' => ['razon' => round($razon, 2)],
            ];
        } elseif ($razon <= $limite && strtotime((string) $d['confirmado_en']) > strtotime('-90 days')) {
            $por_trabajador[(int) $d['confirmado_por']][] = $razon;
        }
    }
    // Quien ajusta siempre justo bajo el límite evita pedir aprobación: se compara con ajustes al azar.
    foreach ($por_trabajador as $trabajador_id => $razones) {
        $n = count($razones);
        $k = count(array_filter($razones, fn ($r) => $r >= 0.8 * $limite));
        $p = estad_binomial_cola($k, $n, 0.2);
        if ($n >= 4 && $p < 0.02) {
            $alertas[] = [
                'tipo' => 'ajuste', 'clave' => 'trabajador-' . $trabajador_id . '-' . $k, 'puntaje' => max(60, estad_puntaje($p)), 'trabajador_id' => $trabajador_id,
                'explicacion' => $k . ' de sus ' . $n . ' ajustes de los últimos 90 días quedaron justo bajo el ' . numero_cl($limite * 100, 0) . ' % que pide aprobación. Por azar eso pasa ' . estad_frecuencia($p) . '.',
                'datos' => ['k' => $k, 'n' => $n],
            ];
        }
    }
    return $alertas;
}

/** Todas las alertas que corresponden a los datos de este momento. */
function alertas_detectar(): array
{
    return array_merge(
        alertas_de_peso(), alertas_de_peso_repetido(), alertas_de_serie_repetida(), alertas_de_serie_parecida(),
        alertas_de_rafaga(), alertas_de_declara_mal(), alertas_de_borrado_rapido(), alertas_de_ajuste()
    );
}

// ---------------------------------------------------------------------------
// Guardar, revisar y listar
// ---------------------------------------------------------------------------

/**
 * Compara lo detectado con lo guardado: agrega las nuevas, actualiza las que cambiaron y
 * quita las que ya no corresponden (por ejemplo, porque se corrigió el peso). Las que un
 * supervisor ya revisó no se tocan. Devuelve cuántas agregó y cuántas quitó.
 */
function alertas_actualizar(): array
{
    if (bd()->inTransaction() || (int) bd_valor("SELECT GET_LOCK('rti_alertas', 3)") !== 1) {
        return ['nuevas' => 0, 'resueltas' => 0];
    }
    $nuevas = 0;
    $resueltas = 0;
    try {
        $guardadas = [];
        foreach (bd_filas('SELECT id, tipo, clave, estado, puntaje, explicacion FROM alerta') as $a) {
            $guardadas[$a['tipo'] . '|' . $a['clave']] = $a;
        }
        foreach (alertas_detectar() as $a) {
            $llave = $a['tipo'] . '|' . $a['clave'];
            $datos = json_encode($a['datos'] ?? [], JSON_UNESCAPED_UNICODE);
            if (!isset($guardadas[$llave])) {
                bd_consulta(
                    'INSERT IGNORE INTO alerta (tipo, clave, puntaje, equipo_id, usuario_id, trabajador_id, explicacion, datos, creado_en) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$a['tipo'], $a['clave'], $a['puntaje'], $a['equipo_id'] ?? null, $a['usuario_id'] ?? null, $a['trabajador_id'] ?? null,
                     mb_substr($a['explicacion'], 0, 500), $datos, ahora()]
                );
                $id = (int) bd()->lastInsertId();
                if ($id > 0) {
                    $nuevas++;
                    isset($a['equipo_id'])
                        ? actividad('detecto_alerta', 'equipo', $a['equipo_id'], null, ALERTA_TIPOS[$a['tipo']][0], ['tipo' => 'sistema', 'id' => null])
                        : actividad('detecto_alerta', 'alerta', $id, null, ALERTA_TIPOS[$a['tipo']][0], ['tipo' => 'sistema', 'id' => null]);
                }
                continue;
            }
            $g = $guardadas[$llave];
            if ($g['estado'] === 'nueva' && ((int) $g['puntaje'] !== $a['puntaje'] || $g['explicacion'] !== $a['explicacion'])) {
                bd_consulta('UPDATE alerta SET puntaje = ?, explicacion = ?, datos = ? WHERE id = ?', [$a['puntaje'], mb_substr($a['explicacion'], 0, 500), $datos, $g['id']]);
            }
            unset($guardadas[$llave]);
        }
        foreach ($guardadas as $g) {
            if ($g['estado'] === 'nueva') {
                bd_consulta("DELETE FROM alerta WHERE id = ? AND estado = 'nueva'", [$g['id']]);
                $resueltas++;
            }
        }
    } finally {
        bd_valor("SELECT RELEASE_LOCK('rti_alertas')");
    }
    return ['nuevas' => $nuevas, 'resueltas' => $resueltas];
}

/** Igual que alertas_actualizar(), pero un problema al detectar nunca interrumpe lo que se estaba haciendo. */
function alertas_actualizar_seguro(): void
{
    try {
        alertas_actualizar();
    } catch (Throwable $e) {
        error_log('[RenuevaTI] No se pudieron actualizar las alertas: ' . $e->getMessage());
    }
}

// El detector escucha el registro de actividad: apenas termina una petición que anotó algo
// que le importa, vuelve a mirar los datos.
registro_escuchar(function (string $accion): void {
    static $pendiente = false;
    if ($pendiente || defined('RTI_SIN_ALERTAS') || !in_array($accion, ALERTA_ACCIONES, true)) {
        return;
    }
    $pendiente = true;
    register_shutdown_function(function () use (&$pendiente): void {
        $pendiente = false;
        alertas_actualizar_seguro();
    });
});

/** Cuántas alertas esperan revisión (para el menú). */
function alertas_nuevas_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM alerta WHERE estado = 'nueva'");
}

/** 'alta', 'media' o 'baja' según el puntaje. */
function alerta_nivel(int $puntaje): string
{
    return $puntaje >= 75 ? 'alta' : ($puntaje >= 50 ? 'media' : 'baja');
}

/** Alertas con el equipo, la cuenta y el trabajador a los que se refieren. $estado: 'nueva' o 'revisadas'. */
function alertas_lista(string $estado, int $limite = 60): array
{
    $filas = bd_filas(
        "SELECT a.*, q.marca_modelo, q.estado AS equipo_estado, cat.nombre AS categoria, s.codigo AS sticker,
                u.tipo AS usuario_tipo, u.nombres, u.apellidos, e.razon_social, t.nombre AS trabajador, t.rol AS trabajador_rol, rv.nombre AS revisor
           FROM alerta a
           LEFT JOIN equipo q      ON q.id = a.equipo_id
           LEFT JOIN categoria cat ON cat.id = q.categoria_id
           LEFT JOIN sticker s     ON s.id = q.sticker_id
           LEFT JOIN usuario u     ON u.id = a.usuario_id
           LEFT JOIN empresa e     ON e.usuario_id = u.id
           LEFT JOIN trabajador t  ON t.id = a.trabajador_id
           LEFT JOIN trabajador rv ON rv.id = a.revisada_por
          WHERE " . ($estado === 'nueva' ? "a.estado = 'nueva' ORDER BY a.puntaje DESC, a.id DESC" : "a.estado <> 'nueva' ORDER BY a.revisada_en DESC, a.id DESC")
        . ' LIMIT ' . max(1, $limite)
    );
    foreach ($filas as &$f) {
        $f['datos'] = json_decode((string) $f['datos'], true) ?: [];
    }
    return $filas;
}

/** Alertas sin revisar de un equipo, para avisar en su ficha. */
function alertas_de_equipo(int $equipo_id): array
{
    return bd_filas("SELECT id, tipo, puntaje, explicacion FROM alerta WHERE equipo_id = ? AND estado = 'nueva' ORDER BY puntaje DESC", [$equipo_id]);
}

/** Qué tan seguido acierta cada detector según las revisiones: [confirmadas, revisadas]. */
function alertas_aciertos(): array
{
    $aciertos = [];
    foreach (bd_filas("SELECT tipo, SUM(estado = 'confirmada') AS confirmadas, SUM(estado <> 'nueva') AS revisadas FROM alerta GROUP BY tipo") as $f) {
        $aciertos[$f['tipo']] = [(int) $f['confirmadas'], (int) $f['revisadas']];
    }
    return $aciertos;
}

/** El supervisor decide: 'normal' o 'confirmada'. Nadie revisa una alerta sobre algo que hizo él mismo. Devuelve un error o null. */
function alerta_revisar(int $id, string $decision, string $nota, array $actor): ?string
{
    if (!in_array($decision, ['normal', 'confirmada'], true)) {
        return 'Elige si es normal o si la confirmas.';
    }
    $a = bd_fila("SELECT id, tipo, equipo_id, trabajador_id FROM alerta WHERE id = ? AND estado = 'nueva'", [$id]);
    if (!$a) {
        return 'Esa alerta ya fue revisada o ya no corresponde.';
    }
    if ((int) $a['trabajador_id'] === (int) $actor['id']) {
        return 'Esa alerta es sobre algo que hiciste tú: tiene que revisarla otra persona.';
    }
    bd_consulta(
        "UPDATE alerta SET estado = ?, revisada_por = ?, revisada_en = ?, nota = ? WHERE id = ? AND estado = 'nueva'",
        [$decision, $actor['id'], ahora(), $nota === '' ? null : mb_substr($nota, 0, 255), $id]
    );
    $quien = ['tipo' => 'trabajador', 'id' => $actor['id']];
    $a['equipo_id']
        ? actividad('reviso_alerta', 'equipo', $a['equipo_id'], ALERTA_TIPOS[$a['tipo']][0], $decision, $quien)
        : actividad('reviso_alerta', 'alerta', $id, ALERTA_TIPOS[$a['tipo']][0], $decision, $quien);
    alertas_actualizar_seguro();   // lo que se decidió cambia lo que el sistema considera normal
    return null;
}
