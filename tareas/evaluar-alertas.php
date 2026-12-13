<?php
// -- Mide cuánto aciertan las alertas.
/**
 * RenuevaTI · Mide las alertas inteligentes con los datos que hay en la base (solo lee).
 *
 * Uso (desde la carpeta del proyecto):
 *     C:\xampp\php\php.exe tareas\evaluar-alertas.php
 *
 * Para cada equipo real que no es raro, se calcula qué habría pasado si alguien se
 * equivoca: si se corre la coma del peso o si el equipo es de otra categoría. El modelo
 * se aprende cada vez sin ese equipo, así no se evalúa con lo que ya vio. También mide
 * las falsas alarmas (equipos reales sin error que se marcan), los borrados registrados
 * en segundos y las series mal leídas por un carácter.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Este archivo se ejecuta desde la consola.');
}

$tasa = fn (int $si, int $de): string => $de ? sprintf('%3d de %3d (%5.1f %%)', $si, $de, $si / $de * 100) : 'sin datos';

// --- Peso -------------------------------------------------------------------
$modelo = alertas_modelo_pesos();
$total = ['falsas' => [0, 0], 'por10' => [0, 0], 'entre10' => [0, 0], 'otra' => [0, 0]];
echo "== Peso fuera de lo normal (se avisa si p < " . ALERTA_P . ") ==\n";
foreach ($modelo as $categoria => $m) {
    if (count($m['muestras']) < 5) {
        continue;
    }
    [$tipico, $factor] = ALERTA_PESO_PREVIO[$categoria];
    $otras = [];
    foreach ($modelo as $otra => $x) {
        if ($otra !== $categoria) {
            foreach ($x['muestras'] as $id => $w) {
                if ($w['ensena'] && $x['p'][$id] >= ALERTA_P) {
                    $otras[] = $w['valor'];
                }
            }
        }
    }
    mt_srand(7);
    $c = ['falsas' => [0, 0], 'por10' => [0, 0], 'entre10' => [0, 0], 'otra' => [0, 0]];
    foreach ($m['muestras'] as $id => $w) {
        if (!$w['ensena'] || $m['p'][$id] < ALERTA_P_ALTA) {
            continue;   // un peso copiado en un lote, o uno que ya es una alerta real
        }
        $peso = $w['valor'];
        $resto = $m['muestras'];
        unset($resto[$id]);
        $pred = alertas_aprender($resto, $tipico, $factor)['predictiva'];
        $avisa = fn (float $w): bool => estad_p_dos_lados(log($w), $pred) < ALERTA_P;
        $c['falsas'] = [$c['falsas'][0] + (int) $avisa($peso), $c['falsas'][1] + 1];
        $c['por10'] = [$c['por10'][0] + (int) $avisa($peso * 10), $c['por10'][1] + 1];
        $c['entre10'] = [$c['entre10'][0] + (int) $avisa($peso / 10), $c['entre10'][1] + 1];
        $c['otra'] = [$c['otra'][0] + (int) $avisa($otras[mt_rand(0, count($otras) - 1)]), $c['otra'][1] + 1];
    }
    foreach ($c as $k => [$si, $de]) {
        $total[$k][0] += $si;
        $total[$k][1] += $de;
    }
    printf("%-17s coma x10: %s · coma ÷10: %s · equipo cambiado: %s · falsas alarmas: %s\n", $categoria,
        $tasa(...$c['por10']), $tasa(...$c['entre10']), $tasa(...$c['otra']), $tasa(...$c['falsas']));
}
printf("%-17s coma x10: %s · coma ÷10: %s · equipo cambiado: %s · falsas alarmas: %s\n\n", 'TOTAL',
    $tasa(...$total['por10']), $tasa(...$total['entre10']), $tasa(...$total['otra']), $tasa(...$total['falsas']));

// --- Borrados ---------------------------------------------------------------
echo "== Borrado demasiado rápido ==\n";
foreach (alertas_modelo_borrados() as $metodo => $m) {
    if (count($m['muestras']) < 5) {
        continue;
    }
    [$tipico, $factor] = ALERTA_BORRADO_PREVIO[$metodo];
    $falsas = [0, 0];
    $atrapa = [0, 0];
    foreach ($m['muestras'] as $id => $b) {
        if ($m['p'][$id] < ALERTA_P_ALTA) {
            continue;
        }
        $resto = $m['muestras'];
        unset($resto[$id]);
        $pred = alertas_aprender($resto, $tipico, $factor, 'bajo')['predictiva'];
        $avisa = fn (float $min): bool => $min < 30 && estad_p_bajo(log($min), $pred) < ALERTA_P;
        $falsas = [$falsas[0] + (int) $avisa($b['valor']), $falsas[1] + 1];
        foreach ([0.2, 1, 5] as $minutos) {
            $atrapa = [$atrapa[0] + (int) $avisa($minutos), $atrapa[1] + 1];
        }
    }
    printf("%-10s en 12 s, 1 min o 5 min: %s · falsas alarmas: %s\n", $metodo, $tasa(...$atrapa), $tasa(...$falsas));
}

// --- Series parecidas -------------------------------------------------------
echo "\n== Serie parecida a una reportada (series al azar) ==\n";
mt_srand(7);
$letras = 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789';
$al_azar = function (int $largo) use ($letras): string {
    $s = '';
    for ($i = 0; $i < $largo; $i++) {
        $s .= $letras[mt_rand(0, strlen($letras) - 1)];
    }
    return $s;
};
$reportadas = [];
for ($i = 0; $i < 200; $i++) {
    $reportadas[] = $al_azar(mt_rand(8, 12));
}
$errores = ['un carácter cambiado' => [0, 0], 'dos intercambiados' => [0, 0], 'falta uno' => [0, 0], '0 por O, 1 por I…' => [0, 0]];
foreach ($reportadas as $s) {
    $i = mt_rand(0, strlen($s) - 2);
    $cambiada = $s;
    do {
        $cambiada[$i] = $letras[mt_rand(0, strlen($letras) - 1)];
    } while ($cambiada === $s);
    $cruzada = $s;
    [$cruzada[$i], $cruzada[$i + 1]] = [$s[$i + 1], $s[$i]];
    $sin_una = substr($s, 0, $i) . substr($s, $i + 1);
    $confundida = strtr($s, ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B']);
    foreach (['un carácter cambiado' => $cambiada, 'dos intercambiados' => $cruzada, 'falta uno' => $sin_una] as $que => $mala) {
        if ($mala !== $s) {
            $errores[$que] = [$errores[$que][0] + (int) (serie_parecida($mala, $s) !== null), $errores[$que][1] + 1];
        }
    }
    if ($confundida !== $s && serie_distancia($confundida, $s) <= 1) {
        $errores['0 por O, 1 por I…'] = [$errores['0 por O, 1 por I…'][0] + (int) (serie_parecida($confundida, $s) !== null), $errores['0 por O, 1 por I…'][1] + 1];
    }
}
foreach ($errores as $que => $r) {
    printf("%-22s %s\n", $que, $tasa(...$r));
}
$falsas = [0, 0];
for ($i = 0; $i < 2000; $i++) {
    $s = $al_azar(mt_rand(8, 12));
    $parecida = false;
    foreach ($reportadas as $r) {
        if (serie_parecida($s, $r) !== null) {
            $parecida = true;
            break;
        }
    }
    $falsas = [$falsas[0] + (int) $parecida, $falsas[1] + 1];
}
printf("%-22s %s\n", 'falsas alarmas', $tasa(...$falsas));
