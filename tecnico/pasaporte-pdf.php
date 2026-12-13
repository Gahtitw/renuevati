<?php
// -- Imprime la etiqueta QR del pasaporte del equipo.
/**
 * Etiqueta del pasaporte digital de un equipo, para pegarla antes de que salga.
 * Corresponde a los equipos con destino confirmado que se donan o se venden. Al
 * imprimirla se reserva el código RTI-P-; el pasaporte se firma al marcar la salida.
 * Se puede reimprimir: el código no cambia. Con ?pedido=ID imprime las de todos los equipos listos para una entrega.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador', ['tecnico']);

$pedido_id = (int) ($_GET['pedido'] ?? 0);
if ($pedido_id > 0) {
    $entrega = entregas_listas()[$pedido_id] ?? null;
    if (!$entrega) {
        error_pagina(404, 'Ese pedido no tiene equipos esperando', 'Las etiquetas se imprimen antes de entregar los equipos.');
    }
    $etiquetas = [];
    foreach ($entrega['equipos'] as $q) {
        $codigo = pasaporte_reservar((int) $q['id']);
        $etiquetas[] = ['codigo' => $codigo, 'qr' => pasaporte_url($codigo, true), 'lineas' => ['Pasaporte digital del equipo', equipo_nombre($q), 'Escanéalo: historia verificada']];
    }
    actividad('imprimio_pasaporte', 'pedido', $pedido_id, null, count($etiquetas) . ' etiquetas');
    pdf_enviar(pdf_etiquetas($etiquetas, 'Pasaportes para ' . $entrega['pedido']['organizacion']), 'pasaportes-pedido-' . $pedido_id . '.pdf');
}

$id = (int) ($_GET['equipo'] ?? 0);
$q = equipo_taller($id);
$destino = $q['destino'] ?? null;

if (!$q || !$destino || empty($destino['confirmado_en']) || !pasaporte_corresponde($destino['tipo'])
    || !in_array($q['estado'], ['con_destino', 'finalizado'], true)) {
    error_pagina(404, 'Ese equipo no lleva pasaporte digital', 'El pasaporte es para los equipos con destino confirmado que se donan o se venden.');
}

$codigo = pasaporte_reservar($id);
$etiqueta = [
    'codigo' => $codigo,
    'qr' => pasaporte_url($codigo, true),
    'lineas' => ['Pasaporte digital del equipo', equipo_nombre($q), 'Escanéalo: historia verificada'],
];

actividad('imprimio_pasaporte', 'equipo', $id, null, $codigo);
pdf_enviar(pdf_etiquetas([$etiqueta], 'Pasaporte ' . $codigo), 'pasaporte-' . $codigo . '.pdf');
