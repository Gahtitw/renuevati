<?php
// -- PDF con las etiquetas de los equipos de una empresa.
/**
 * PDF de etiquetas para el retiro de una empresa (RF-37): una por equipo, con
 * su sticker, la marca y el modelo, y la serie. El camión las lleva impresas
 * y se pegan en cada equipo al retirarlo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador', ['administrador']);
$solicitud_id = (int) ($_GET['solicitud'] ?? 0);

$solicitud = bd_fila(
    'SELECT sr.entrega_id, en.codigo AS entrega, e.razon_social
       FROM solicitud_retiro sr JOIN entrega en ON en.id = sr.entrega_id JOIN empresa e ON e.usuario_id = sr.empresa_id
      WHERE sr.id = ?',
    [$solicitud_id]
);
$equipos = $solicitud ? bd_filas(
    'SELECT s.codigo, q.marca_modelo, q.serie_declarada, cat.nombre AS categoria
       FROM equipo q JOIN sticker s ON s.id = q.sticker_id JOIN categoria cat ON cat.id = q.categoria_id
      WHERE q.entrega_id = ? ORDER BY q.id',
    [$solicitud['entrega_id']]
) : [];

if (!$solicitud || !$equipos) {
    error_pagina(404, 'Esa solicitud todavía no tiene etiquetas', 'Las etiquetas se crean al programar el retiro.');
}

$etiquetas = array_map(fn ($q) => [
    'codigo' => $q['codigo'],
    'lineas' => [
        $q['marca_modelo'] ?: $q['categoria'],
        $q['serie_declarada'] ? 'Serie: ' . $q['serie_declarada'] : 'Sin serie declarada',
        $solicitud['razon_social'] . ' · ' . $solicitud['entrega'],
    ],
], $equipos);

actividad('descargo_etiquetas', 'solicitud_retiro', $solicitud_id, null, count($equipos) . ' etiquetas');
pdf_enviar(pdf_etiquetas($etiquetas, 'Etiquetas de retiro · ' . $solicitud['entrega']), 'etiquetas-' . $solicitud['entrega'] . '.pdf');
