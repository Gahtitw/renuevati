<?php
// -- PDF del certificado de borrado, para el personal.
/**
 * PDF del certificado de borrado de un equipo, para el personal interno (RF-52).
 * Lo ven el técnico, el supervisor y el administrador. Si el archivo todavía no
 * existe (por ejemplo, en los datos de demostración) se genera en el momento.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

exigir_sesion('trabajador', ['tecnico', 'supervisor', 'administrador']);
$codigo = bd_valor('SELECT codigo FROM certificado WHERE equipo_id = ?', [(int) ($_GET['equipo'] ?? 0)]);
$ruta = $codigo ? certificado_pdf_asegurar($codigo) : null;

if (!$ruta) {
    error_pagina(404, 'Ese equipo no tiene certificado', 'El certificado se emite cuando el borrado queda completo.');
}

pdf_enviar((string) file_get_contents($ruta), 'Certificado-' . $codigo . '.pdf');
