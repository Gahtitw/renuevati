<?php
// -- Dibuja el sello «Empresa donante» de una empresa.
/**
 * Sello "Empresa donante RenuevaTI" (CU-18, RF-30), como imagen SVG.
 * Solo para empresas aprobadas que ya tienen un equipo recibido en la planta.
 * Con ?descargar=1 el navegador lo guarda como archivo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['empresa']);
$cuenta = cuenta_por_id($actor['id']);

if (!empresa_tiene_sello($cuenta)) {
    error_pagina(404, 'El sello todavía no está disponible', 'Aparece cuando recibimos en la planta el primer equipo donado por tu empresa.');
}

// El año del sello es el de la primera donación recibida.
$primera = bd_valor(
    "SELECT MIN(h.creado_en) FROM historial_estado h
       JOIN equipo q ON q.id = h.equipo_id JOIN entrega en ON en.id = q.entrega_id
      WHERE en.usuario_id = ? AND h.estado_nuevo = 'recibido'",
    [$cuenta['id']]
);
$anio = (int) date('Y', $primera ? strtotime($primera) : time());

if (isset($_GET['descargar'])) {
    actividad('descargo_sello', 'usuario', $cuenta['id']);
    header('Content-Disposition: attachment; filename="sello-empresa-donante-renuevati.svg"');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: private, max-age=600');
echo sello_svg($anio);
