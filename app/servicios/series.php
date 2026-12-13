<?php
// -- Números de serie e IMEI: revisar que estén bien y compararlos.
/**
 * Números de serie e IMEI: validación y comparación aproximada.
 *
 * Una serie mal leída o mal escrita por un solo carácter esconde un equipo
 * reportado. Por eso, además de la comparación exacta, se mide qué tan parecidas
 * son dos series con la distancia de Damerau-Levenshtein, donde confundir dos
 * caracteres que se parecen (0 y O, 1 e I, 5 y S, 8 y B) cuesta la mitad.
 */

/** Pares de caracteres que se confunden al leer una etiqueta. */
const SERIE_PARECIDOS = ['0O', '0Q', '0D', 'OQ', 'OD', '1I', '1L', 'IL', '5S', '8B', '2Z', '6G', 'UV', 'VY', 'MN', '7T', '4A'];

/**
 * ¿Es un IMEI (15 dígitos) con el dígito verificador correcto? El último dígito sale de
 * los otros 14 con el algoritmo de Luhn: detecta cualquier dígito cambiado.
 */
function imei_valido(string $serie): bool
{
    if (!preg_match('/^\d{15}$/', $serie)) {
        return false;
    }
    $suma = 0;
    for ($i = 0; $i < 15; $i++) {
        $d = (int) $serie[$i];
        if ($i % 2 === 1) {
            $d *= 2;
            $d = $d > 9 ? $d - 9 : $d;
        }
        $suma += $d;
    }
    return $suma % 10 === 0;
}

/** Tiene forma de IMEI (15 dígitos), pero su dígito verificador no calza: hay un número mal escrito. */
function imei_mal_escrito(string $serie): bool
{
    return preg_match('/^\d{15}$/', $serie) === 1 && !imei_valido($serie);
}

/** Cuánto cuesta cambiar un carácter por otro: 0 si son iguales, 0,5 si se parecen, 1 si no. */
function serie_costo(string $a, string $b): float
{
    if ($a === $b) {
        return 0.0;
    }
    static $parecidos = null;
    if ($parecidos === null) {
        $parecidos = [];
        foreach (SERIE_PARECIDOS as $par) {
            $parecidos[$par] = true;
            $parecidos[strrev($par)] = true;
        }
    }
    return isset($parecidos[$a . $b]) ? 0.5 : 1.0;
}

/** Distancia de Damerau-Levenshtein entre dos series normalizadas (cambiar, faltar, sobrar o intercambiar). */
function serie_distancia(string $a, string $b): float
{
    $la = strlen($a);
    $lb = strlen($b);
    $d = [];
    for ($i = 0; $i <= $la; $i++) {
        $d[$i][0] = (float) $i;
    }
    for ($j = 0; $j <= $lb; $j++) {
        $d[0][$j] = (float) $j;
    }
    for ($i = 1; $i <= $la; $i++) {
        for ($j = 1; $j <= $lb; $j++) {
            $d[$i][$j] = min(
                $d[$i - 1][$j] + 1,
                $d[$i][$j - 1] + 1,
                $d[$i - 1][$j - 1] + serie_costo($a[$i - 1], $b[$j - 1])
            );
            if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
            }
        }
    }
    return $d[$la][$lb];
}

/**
 * ¿Estas dos series podrían ser la misma, mal leída por un carácter?
 * Devuelve la distancia (mayor que 0 y hasta 1) o null si son iguales o muy distintas.
 * Dos IMEI con el dígito verificador correcto nunca son el mismo con un error: son dos equipos.
 */
function serie_parecida(string $a, string $b): ?float
{
    $a = serie_normalizar($a);
    $b = serie_normalizar($b);
    if ($a === $b || min(strlen($a), strlen($b)) < 6 || abs(strlen($a) - strlen($b)) > 1) {
        return null;
    }
    if (imei_valido($a) && imei_valido($b)) {
        return null;
    }
    $distancia = serie_distancia($a, $b);
    return $distancia <= 1.0 ? $distancia : null;
}

/** Reporte vigente al que se parece una serie (no igual: esos se retienen solos), o null. */
function reporte_parecido(string $serie): ?array
{
    $serie = serie_normalizar($serie);
    if (strlen($serie) < 6) {
        return null;
    }
    $mejor = null;
    foreach (bd_filas("SELECT id, serie_imei, equipo_descrito FROM reporte WHERE estado = 'vigente'") as $r) {
        $distancia = serie_parecida($serie, (string) $r['serie_imei']);
        if ($distancia !== null && ($mejor === null || $distancia < $mejor['distancia'])) {
            $mejor = $r + ['distancia' => $distancia];
        }
    }
    return $mejor;
}
