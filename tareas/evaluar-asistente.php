<?php
// -- Mide cuánto entiende el bot.
/**
 * RenuevaTI · Evaluación de RecyclenBot.
 *
 *     C:\xampp\php\php.exe tareas\evaluar-asistente.php            todo el detalle
 *     C:\xampp\php\php.exe tareas\evaluar-asistente.php ajuste2    el detalle de un solo grupo
 *
 * Pasa por el asistente cada pregunta de pruebas/asistente-bateria.php y
 * muestra qué intención entendió, con qué similitud y si acertó. Informa los
 * aciertos de cada grupo: «ajuste» (preguntas usadas para afinar el motor) y
 * «validación» (preguntas que nunca se usaron para afinarlo). Esta última es
 * la medida honesta de cómo responde el bot a preguntas nuevas. Hay dos rondas:
 * la primera y la de diciembre de 2026 (ajuste2 y validacion2).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Este archivo se ejecuta desde la consola.');
}

$bateria = require RAIZ . '/pruebas/asistente-bateria.php';
$grupos = ['ajuste' => 'Ajuste', 'validacion' => 'Validación', 'ajuste2' => 'Ajuste 2 (dic. 2026)', 'validacion2' => 'Validación 2 (dic. 2026)',
    'validacion3' => 'Validación final (dic. 2026)'];
$solo = $argv[1] ?? null;
$resumen = [];
foreach ($grupos as $grupo => $titulo) {
    $detalle = $solo === null || $solo === $grupo;
    if ($detalle) {
        echo "\n== {$titulo} ==\n";
    }
    $aciertos = 0;
    $inicio = microtime(true);
    foreach ($bateria[$grupo] ?? [] as [$pregunta, $esperada]) {
        $e = asistente_entender($pregunta);
        $ok = $e['intencion'] === $esperada;
        $aciertos += $ok ? 1 : 0;
        if ($detalle) {
            printf("%s %-58s %-15s %4.2f%s\n", $ok ? '[ok]' : '[XX]', mb_strimwidth($pregunta, 0, 58), $e['intencion'] ?? '(ninguna)',
                $e['similitud'], $ok ? '' : '   esperaba: ' . ($esperada ?? '(ninguna)'));
        }
    }
    $total = count($bateria[$grupo] ?? []);
    if ($total > 0) {
        $resumen[] = sprintf('%s: %d de %d (%.1f %%) · %.1f ms por pregunta', $titulo, $aciertos, $total, $aciertos / $total * 100,
            (microtime(true) - $inicio) * 1000 / $total);
    }
}
echo "\n" . implode("\n", $resumen) . "\n";
