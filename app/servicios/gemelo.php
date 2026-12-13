<?php
// -- Los datos reales con que parte el gemelo digital.
/**
 * Gemelo digital de los retiros: los datos reales con que parte la simulación.
 * La simulación (Monte Carlo) corre en el navegador: assets/js/gemelo-motor.js.
 */

/** Cuántos futuros se simulan y qué se puede mover. */
const GEMELO_SIMULACIONES = 300;

/**
 * Cuánto varía lo que entra por día en un punto: desviación dividida por la media de los
 * avances diarios del nivel. Sin datos suficientes se usa 0,5.
 */
function gemelo_variacion(array $lecturas): float
{
    $por_dia = [];
    foreach ($lecturas as $l) {
        $por_dia[substr($l['creado_en'], 0, 10)] = (int) $l['nivel'];   // la última lectura de cada día
    }
    $avances = [];
    $previo = null;
    foreach ($por_dia as $nivel) {
        if ($previo !== null && $nivel >= $previo) {
            $avances[] = $nivel - $previo;
        }
        $previo = $nivel;
    }
    $n = count($avances);
    if ($n < 4) {
        return 0.5;
    }
    $media = array_sum($avances) / $n;
    if ($media < 0.5) {
        return 0.5;
    }
    $varianza = array_sum(array_map(fn ($a) => ($a - $media) ** 2, $avances)) / ($n - 1);
    return round(max(0.1, min(1.5, sqrt($varianza) / $media)), 2);
}

/** Todo lo que necesita el motor: planta, puntos activos con su nivel y ritmo, y la regla de hoy. */
function gemelo_datos(): array
{
    $puntos = array_values(array_filter(puntos_con_estado(true), fn ($p) => $p['latitud'] !== null && $p['longitud'] !== null));
    $ids = array_map(fn ($p) => (int) $p['id'], $puntos);
    $predicciones = puntos_prediccion($ids);
    $ritmos = array_filter(array_map(fn ($id) => $predicciones[$id]['ritmo'] ?? null, $ids));
    $tipico = $ritmos ? estad_mediana(array_values($ritmos)) : 6.0;

    $datos = ['puntos' => []];
    foreach ($puntos as $p) {
        $id = (int) $p['id'];
        $lecturas = bd_filas('SELECT nivel, creado_en FROM lectura_nivel WHERE punto_id = ? AND creado_en >= ? ORDER BY creado_en', [$id, ahora(-30 * 86400)]);
        $ritmo = $predicciones[$id]['ritmo'] ?? null;
        $datos['puntos'][] = [
            'id' => $id, 'nombre' => $p['nombre'], 'comuna' => $p['comuna'],
            'lat' => (float) $p['latitud'], 'lng' => (float) $p['longitud'],
            'nivel' => (int) $p['nivel_pct'], 'ritmo' => (float) ($ritmo ?? $tipico), 'medido' => $ritmo !== null,
            'variacion' => gemelo_variacion($lecturas),
        ];
    }
    return $datos + [
        'planta' => ['nombre' => (string) config('planta.nombre', 'Planta'), 'lat' => (float) config('planta.latitud'), 'lng' => (float) config('planta.longitud')],
        'dia_semana' => (int) date('w'),
        'fecha' => date('Y-m-d'),
        'actual' => ['umbral' => (int) parametro('nivel_retiro', '80'), 'cada' => 1, 'anticipa' => RUTA_DIAS_ANTICIPO, 'paradas' => 8],
        'simulaciones' => GEMELO_SIMULACIONES,
        'kmh' => RUTA_KMH, 'minutos_parada' => RUTA_MINUTOS_PARADA,
    ];
}
