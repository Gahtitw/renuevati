<?php
// -- Las cuentas estadísticas que usan las alertas.
/**
 * Estadística de las alertas inteligentes: funciones puras, sin base de datos.
 *
 * La idea central es la distribución predictiva: con un conocimiento previo que pesa
 * poco (por ejemplo, que un celular pesa cerca de 0,28 kg) y los datos que el sistema
 * ya tiene, se calcula qué tan probable es una medida nueva. Es el modelo normal con
 * media y varianza desconocidas (conjugada normal-gamma inversa), cuya predictiva es
 * una t de Student. Con pocos datos manda lo previo; con muchos, mandan los datos.
 */

/** Logaritmo natural de la función gamma (aproximación de Lanczos). */
function estad_ln_gamma(float $x): float
{
    $coeficientes = [76.18009172947146, -86.50532032941677, 24.01409824083091, -1.231739572450155, 0.1208650973866179e-2, -0.5395239384953e-5];
    $y = $x;
    $t = $x + 5.5;
    $t -= ($x + 0.5) * log($t);
    $serie = 1.000000000190015;
    foreach ($coeficientes as $c) {
        $serie += $c / ++$y;
    }
    return -$t + log(2.5066282746310005 * $serie / $x);
}

function estad_ln_beta(float $a, float $b): float
{
    return estad_ln_gamma($a) + estad_ln_gamma($b) - estad_ln_gamma($a + $b);
}

/** Fracción continua de la beta incompleta (método de Lentz). */
function estad_beta_fraccion(float $a, float $b, float $x): float
{
    $minimo = 1e-300;
    $c = 1.0;
    $d = 1.0 - ($a + $b) * $x / ($a + 1);
    $d = 1.0 / (abs($d) < $minimo ? $minimo : $d);
    $h = $d;
    for ($m = 1; $m <= 300; $m++) {
        $par = $m * ($b - $m) * $x / (($a + 2 * $m - 1) * ($a + 2 * $m));
        $d = 1.0 + $par * $d;
        $d = 1.0 / (abs($d) < $minimo ? $minimo : $d);
        $c = 1.0 + $par / $c;
        $c = abs($c) < $minimo ? $minimo : $c;
        $h *= $d * $c;
        $impar = -($a + $m) * ($a + $b + $m) * $x / (($a + 2 * $m) * ($a + 2 * $m + 1));
        $d = 1.0 + $impar * $d;
        $d = 1.0 / (abs($d) < $minimo ? $minimo : $d);
        $c = 1.0 + $impar / $c;
        $c = abs($c) < $minimo ? $minimo : $c;
        $paso = $d * $c;
        $h *= $paso;
        if (abs($paso - 1.0) < 1e-12) {
            break;
        }
    }
    return $h;
}

/** Beta incompleta regularizada I_x(a, b): de aquí salen las colas de la t y de la binomial. */
function estad_beta_incompleta(float $a, float $b, float $x): float
{
    if ($x <= 0.0) {
        return 0.0;
    }
    if ($x >= 1.0) {
        return 1.0;
    }
    $frente = exp($a * log($x) + $b * log(1 - $x) - estad_ln_beta($a, $b));
    return $x < ($a + 1) / ($a + $b + 2)
        ? $frente * estad_beta_fraccion($a, $b, $x) / $a
        : 1.0 - $frente * estad_beta_fraccion($b, $a, 1 - $x) / $b;
}

/** Cola de la t de Student: probabilidad de pasar de |t| hacia un lado, con ν grados de libertad. */
function estad_t_cola(float $t, float $nu): float
{
    return 0.5 * estad_beta_incompleta($nu / 2, 0.5, $nu / ($nu + $t * $t));
}

/** Valor de la t de Student que deja esa probabilidad en la cola (por bisección). */
function estad_t_cuantil(float $cola, float $nu): float
{
    $abajo = 0.0;
    $arriba = 1.0;
    while (estad_t_cola($arriba, $nu) > $cola && $arriba < 1e6) {
        $arriba *= 2;
    }
    for ($i = 0; $i < 80; $i++) {
        $medio = ($abajo + $arriba) / 2;
        if (estad_t_cola($medio, $nu) > $cola) {
            $abajo = $medio;
        } else {
            $arriba = $medio;
        }
    }
    return ($abajo + $arriba) / 2;
}

/**
 * Predictiva de una medida nueva a partir de las sumas de los datos: n, Σx y Σx².
 * $media0 y $desv0 son el conocimiento previo; $k0, cuántos datos vale ese conocimiento.
 * Devuelve la t de Student: ['mu', 'escala', 'nu', 'n'].
 */
function estad_predictiva(int $n, float $suma, float $suma2, float $media0, float $desv0, float $k0 = 2.0, float $a0 = 3.0): array
{
    $media = $n > 0 ? $suma / $n : $media0;
    $dispersion = $n > 0 ? max(0.0, $suma2 - $n * $media * $media) : 0.0;
    $kn = $k0 + $n;
    $an = $a0 + $n / 2;
    $bn = ($a0 - 1) * $desv0 * $desv0 + $dispersion / 2 + $k0 * $n * ($media - $media0) ** 2 / (2 * $kn);
    return [
        'mu' => ($k0 * $media0 + $n * $media) / $kn,
        'escala' => sqrt($bn * ($kn + 1) / ($an * $kn)),
        'nu' => 2 * $an,
        'n' => $n,
    ];
}

/** Mediana: el valor del medio, que no se mueve por unos pocos datos errados. */
function estad_mediana(array $valores): float
{
    sort($valores);
    $n = count($valores);
    if ($n === 0) {
        return 0.0;
    }
    $medio = intdiv($n, 2);
    return $n % 2 ? (float) $valores[$medio] : ($valores[$medio - 1] + $valores[$medio]) / 2;
}

/** Probabilidad de ver algo tan alejado como x, hacia los dos lados. */
function estad_p_dos_lados(float $x, array $predictiva): float
{
    return 2 * estad_t_cola(($x - $predictiva['mu']) / $predictiva['escala'], $predictiva['nu']);
}

/** Probabilidad de ver algo tan bajo como x (solo importa el lado de abajo). */
function estad_p_bajo(float $x, array $predictiva): float
{
    $t = ($x - $predictiva['mu']) / $predictiva['escala'];
    $cola = estad_t_cola($t, $predictiva['nu']);
    return $t <= 0 ? $cola : 1 - $cola;
}

/** Intervalo que contiene lo normal: deja fuera $fuera (por ejemplo 0.02) entre las dos colas. */
function estad_intervalo(array $predictiva, float $fuera = 0.02): array
{
    $t = estad_t_cuantil($fuera / 2, $predictiva['nu']);
    return [$predictiva['mu'] - $t * $predictiva['escala'], $predictiva['mu'] + $t * $predictiva['escala']];
}

/** Probabilidad de k o más aciertos en n intentos independientes de probabilidad p (binomial). */
function estad_binomial_cola(int $k, int $n, float $p): float
{
    if ($k <= 0) {
        return 1.0;
    }
    return $k > $n ? 0.0 : estad_beta_incompleta($k, $n - $k + 1, $p);
}

/**
 * Probabilidad de que un conteo (1, 2, 3…) llegue a k o más, cuando los conteos siguen
 * una geométrica cuyo parámetro se aprendió como una Beta(a, b).
 */
function estad_beta_geometrica_cola(int $k, float $a, float $b): float
{
    return $k <= 1 ? 1.0 : exp(estad_ln_beta($a, $b + $k - 1) - estad_ln_beta($a, $b));
}

/** Puntaje de 0 a 99 según la probabilidad: 0,01 → 50; 0,001 → 75; 0,0001 o menos → 99. */
function estad_puntaje(float $p): int
{
    return $p <= 0 ? 99 : (int) max(0, min(99, round(25 * -log10($p))));
}

/** "1 vez en 250", "menos de 1 vez en 10.000": para explicar una probabilidad sin números raros. */
function estad_frecuencia(float $p): string
{
    if ($p < 0.0001) {
        return 'menos de 1 vez en 10.000';
    }
    $cada = (int) round(1 / $p);
    $paso = $cada >= 1000 ? 100 : ($cada >= 100 ? 10 : 1);
    return '1 vez en ' . number_format((int) (round($cada / $paso) * $paso), 0, ',', '.');
}
