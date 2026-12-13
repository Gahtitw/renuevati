<?php
// -- Genera lecturas de sensores de prueba.
/**
 * RenuevaTI · Simulador de los sensores de llenado (datos de prueba).
 *
 * Uso (desde la carpeta del proyecto):
 *     C:\xampp\php\php.exe tareas\simular-sensores.php
 *
 * Sin sensores físicos no hay historial con que predecir el llenado. Este archivo
 * genera lecturas cada 3 horas desde el último retiro de cada punto, cada uno con
 * su propio ritmo, y deja el nivel actual en la última lectura. Las lecturas
 * quedan marcadas como «simuladas» y se reemplazan cada vez que se ejecuta.
 * Las lecturas reales (de un sensor o anotadas a mano) no se tocan.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Este archivo se ejecuta desde la consola.');
}

$creadas = lecturas_simular();
actividad('simulo_lecturas', 'sistema', null, null, $creadas . ' lecturas de prueba');

$puntos = puntos_con_estado(true);
$predicciones = puntos_prediccion(array_column($puntos, 'id'));
echo "Lecturas simuladas creadas: {$creadas}.\n\n";
foreach ($puntos as $p) {
    $pred = $predicciones[(int) $p['id']] ?? null;
    printf("  %-34s %3d %%  %s\n", mb_strimwidth($p['nombre'], 0, 34), $p['nivel_pct'],
        isset($pred['ritmo']) ? '+' . str_replace('.', ',', (string) $pred['ritmo']) . ' %/día · ' . prediccion_texto($pred) : 'sin tendencia');
}
$ruta = ruta_sugerida($puntos, $predicciones);
echo "\n" . ($ruta
    ? 'Ruta sugerida: ' . implode(' → ', array_merge(['Planta'], array_column($ruta['paradas'], 'comuna'), ['Planta']))
      . " · {$ruta['km']} km ({$ruta['ahorro_pct']} % menos que en el orden de la lista)\n"
    : "Ningún punto requiere retiro por ahora.\n");
