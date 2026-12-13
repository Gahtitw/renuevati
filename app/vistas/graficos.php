<?php
// -- Los gráficos del panel.
/**
 * Gráficos dibujados en el servidor como SVG (sin estilos en línea: los colores vienen de las clases).
 */

/**
 * Tira de puntos del peso: cada punto es un equipo de la categoría, en escala logarítmica
 * (la distancia entre 0,1 y 1 kg es la misma que entre 1 y 10). La banda es lo normal y el
 * punto destacado, el equipo de la alerta. Cada punto dice su peso al pasar el mouse.
 *
 * @param float   $valor    peso del equipo de la alerta
 * @param float[] $otros    pesos de los demás equipos de la categoría
 */
function grafico_tira_peso(float $valor, array $otros, float $minimo, float $maximo, string $categoria): string
{
    $otros = array_slice(array_values(array_filter($otros, fn ($w) => $w > 0)), -120);
    $ancho = 440;
    $margen = 18;
    $bajo = log(min(array_merge($otros, [$valor, $minimo])) * 0.8);
    $alto = log(max(array_merge($otros, [$valor, $maximo])) * 1.25);
    $x = fn (float $kg): float => round($margen + (log($kg) - $bajo) / max(1e-9, $alto - $bajo) * ($ancho - 2 * $margen), 1);
    $kilos = fn (float $kg): string => rtrim(rtrim(numero_cl($kg, $kg < 1 ? 2 : 1), '0'), ',') . ' kg';

    $svg = '<svg class="tira" viewBox="0 0 ' . $ancho . ' 96" role="img" aria-label="' . e('Pesos de ' . (count($otros) + 1) . ' equipos de ' . $categoria . ' en escala logarítmica. Lo normal va de '
        . alertas_kilos($minimo) . ' a ' . alertas_kilos($maximo) . '; este equipo pesa ' . alertas_kilos($valor) . '.') . '">';
    // Banda de lo normal, con su nombre arriba
    $x1 = $x($minimo);
    $x2 = $x($maximo);
    $svg .= '<rect class="tira__banda" x="' . $x1 . '" y="20" width="' . max(2, $x2 - $x1) . '" height="46" rx="4"/>';
    $svg .= '<text class="tira__texto" x="' . round(($x1 + $x2) / 2, 1) . '" y="14" text-anchor="middle">lo normal</text>';
    // Eje con marcas redondas (1, 2 y 5 de cada década), sin amontonarse
    $svg .= '<line class="tira__eje" x1="' . $margen . '" y1="70" x2="' . ($ancho - $margen) . '" y2="70"/>';
    $marcas = [];
    for ($d = -2; $d <= 3; $d++) {
        foreach ([1, 2, 5] as $m) {
            $kg = $m * 10 ** $d;
            if (log($kg) >= $bajo && log($kg) <= $alto) {
                $marcas[] = $kg;
            }
        }
    }
    if (count($marcas) > 7) {
        $marcas = array_values(array_filter($marcas, fn ($kg) => abs(log10($kg) - round(log10($kg))) < 0.01));
    }
    $ultima = -100;
    foreach ($marcas as $kg) {
        $xm = $x($kg);
        $svg .= '<line class="tira__eje" x1="' . $xm . '" y1="70" x2="' . $xm . '" y2="75"/>';
        if ($xm - $ultima >= 46) {
            $svg .= '<text class="tira__texto" x="' . $xm . '" y="90" text-anchor="middle">' . e($kilos($kg)) . '</text>';
            $ultima = $xm;
        }
    }
    // Los demás equipos: puntos grises, separados en alto para que no se tapen
    foreach ($otros as $i => $kg) {
        $y = 43 + (($i * 2) % 5 - 2) * 7;
        $svg .= '<circle class="tira__punto" cx="' . $x($kg) . '" cy="' . $y . '" r="4"><title>' . e($kilos($kg)) . '</title></circle>';
    }
    // El de la alerta: al final, encima de todos, con su peso escrito
    $xv = $x($valor);
    $ancla = $xv < 70 ? 'start' : ($xv > $ancho - 70 ? 'end' : 'middle');
    $svg .= '<circle class="tira__punto tira__punto--raro" cx="' . $xv . '" cy="43" r="7"><title>' . e('Este equipo: ' . $kilos($valor)) . '</title></circle>';
    $svg .= '<text class="tira__valor" x="' . ($ancla === 'start' ? $xv - 7 : ($ancla === 'end' ? $xv + 7 : $xv)) . '" y="' . (abs($xv - ($x1 + $x2) / 2) < 60 ? 64 : 30) . '" text-anchor="' . $ancla . '">' . e($kilos($valor)) . '</text>';
    return $svg . '</svg>';
}

/**
 * Cómo se reparte un monto: una barra con sus partes y la leyenda debajo.
 * Si lo que se reparte pasa de lo que entró, la última parte es negativa y se avisa.
 *
 * @param array<array{0:string,1:string,2:int}> $partes [clase del color, nombre, monto en pesos]
 */
function grafico_reparto(array $partes, int $total): string
{
    $positivas = array_values(array_filter($partes, fn ($p) => $p[2] > 0));
    $suma = max(1, array_sum(array_column($positivas, 2)));
    $ancho = 1000;
    $hueco = 4;
    $util = $ancho - $hueco * max(0, count($positivas) - 1);
    $en_cien = fn (int $monto): string => numero_cl($monto / max(1, $total) * 100);
    $texto = implode(', ', array_map(fn ($p) => $p[1] . ' $' . $en_cien($p[2]), $partes));

    $html = '<svg class="reparto" viewBox="0 0 ' . $ancho . ' 64" preserveAspectRatio="none" role="img" aria-label="' . e('De cada $100: ' . $texto) . '">';
    $x = 0.0;
    foreach ($positivas as [$clase, $nombre, $monto]) {
        $w = $monto / $suma * $util;
        $html .= '<rect class="reparto__parte reparto__parte--' . e($clase) . '" x="' . round($x, 1) . '" y="0" width="' . round($w, 1) . '" height="64"><title>' . e($nombre . ': $' . numero_cl($monto)) . '</title></rect>';
        $x += $w + $hueco;
    }
    $html .= '</svg><ul class="reparto-leyenda">';
    foreach ($partes as [$clase, $nombre, $monto]) {
        $html .= '<li><span class="reparto-muestra reparto-muestra--' . e($clase) . '" aria-hidden="true"></span><strong>' . ($monto < 0 ? '−' : '') . '$' . e(numero_cl(abs($monto / max(1, $total) * 100))) . '</strong> ' . e($nombre)
            . '<small>' . ($monto < 0 ? '−' : '') . '$' . e(numero_cl(abs($monto))) . ' en total</small></li>';
    }
    return $html . '</ul>';
}
