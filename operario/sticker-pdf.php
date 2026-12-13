<?php
// -- Imprime el sticker de un equipo registrado en la planta.
/**
 * PDF con el sticker de un equipo que se registró en la planta (RF-41).
 * Sale una sola etiqueta, lista para imprimir y pegar. Sirve también para
 * reimprimir un sticker dañado de un equipo que ya está en la planta.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['operario']);
$equipo = equipo_recepcion((int) ($_GET['equipo'] ?? 0));

$en_planta = ['recibido', 'retenido', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'esperando_aprobacion', 'con_destino'];
if (!$equipo || !$equipo['sticker'] || !in_array($equipo['estado'], $en_planta, true)) {
    error_pagina(404, 'Ese equipo no tiene un sticker para imprimir', 'Solo se imprimen stickers de equipos que están en la planta.');
}

$etiqueta = [
    'codigo' => $equipo['sticker'],
    'lineas' => [
        equipo_nombre($equipo),
        $equipo['serie_leida'] ? 'Serie: ' . $equipo['serie_leida'] : 'Sin serie',
        'Entrega ' . $equipo['entrega'] . ' · ' . fecha_cl(ahora()),
    ],
];

actividad('imprimio_sticker', 'equipo', (int) $equipo['id'], null, $equipo['sticker']);
pdf_enviar(pdf_etiquetas([$etiqueta], 'Sticker ' . $equipo['sticker']), 'sticker-' . $equipo['sticker'] . '.pdf');
