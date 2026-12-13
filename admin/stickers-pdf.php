<?php
// -- PDF con los stickers de un lote, para imprimir.
/**
 * PDF con los stickers de un lote, para imprimir y dejar en la cinta del punto (RF-32).
 * Cada sticker lleva su código QR y el código escrito. Los anulados no se imprimen.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador', ['administrador']);
$lote_id = (int) ($_GET['lote'] ?? 0);

$lote = bd_fila(
    "SELECT l.id, p.nombre AS punto, p.comuna FROM lote_sticker l LEFT JOIN punto_acopio p ON p.id = l.punto_id
      WHERE l.id = ? AND l.tipo = 'punto'",
    [$lote_id]
);
$stickers = $lote ? bd_filas("SELECT codigo FROM sticker WHERE lote_id = ? AND estado <> 'anulado' ORDER BY id", [$lote_id]) : [];

if (!$lote || !$stickers) {
    error_pagina(404, 'Ese lote no tiene stickers para imprimir', 'Puede que no exista o que todos sus stickers estén anulados.');
}

$etiquetas = array_map(fn ($s) => [
    'codigo' => $s['codigo'],
    'lineas' => ['Pega este sticker en tu equipo', 'y escanéalo en renuevati.cl', $lote['punto'] . ' · lote ' . $lote['id']],
], $stickers);

actividad('descargo_stickers', 'lote_sticker', $lote_id, null, count($stickers) . ' stickers');
pdf_enviar(pdf_etiquetas($etiquetas, 'Stickers RenuevaTI · lote ' . $lote_id), 'stickers-lote-' . $lote_id . '.pdf');
