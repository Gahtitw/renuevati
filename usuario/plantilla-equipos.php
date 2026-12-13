<?php
// -- Descarga la planilla vacía para cargar los equipos de una empresa.
/**
 * Plantilla de la planilla de equipos (RF-19). Se descarga lista para abrir en Excel:
 * separada por punto y coma y con la marca UTF-8 para que los tildes se vean bien.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('usuario', ['empresa']);

$filas = [
    ['categoria', 'marca_modelo', 'serie'],
    ['Computador', 'Dell Latitude 5490', '8HX2Q53'],
    ['Celular o tablet', 'Samsung Galaxy A32', '356938035643809'],
    ['Pantalla', 'Monitor Samsung 24"', ''],
];

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="plantilla-equipos-renuevati.csv"');

$salida = fopen('php://output', 'w');
fwrite($salida, "\xEF\xBB\xBF");
foreach ($filas as $fila) {
    fputcsv($salida, $fila, ';', '"', '');
}
fclose($salida);
