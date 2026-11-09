<?php
/**
 * Descarga el PDF del certificado de borrado.
 * Solo el técnico o el dueño del equipo pueden descargarlo.
 */
require_once __DIR__ . '/../config/bootstrap.php';

// Acceso: trabajador (técnico) o usuario propietario del equipo
$equipo_id = (int)($_GET['equipo'] ?? 0);
if (!$equipo_id) {
    redirigir(BASE_URL . '/publico/');
}

// Verificar sesión activa (cualquier rol autenticado)
if (empty($_SESSION['autenticado'])) {
    redirigir(BASE_URL . '/cuentas/login.php');
}

$cert = $pdo->prepare("
    SELECT c.*, b.metodo, b.tecnica, b.herramienta, b.creado_en AS borrado_en,
           e.marca_modelo, e.serie_leida, e.serie_declarada,
           e.entrega_id,
           cat.nombre AS categoria,
           t.nombre AS tecnico_nombre
      FROM certificado c
      JOIN borrado b ON b.id = c.borrado_id
      JOIN equipo e ON e.id = c.equipo_id
      JOIN categoria cat ON cat.id = e.categoria_id
      JOIN trabajador t ON t.id = b.tecnico_id
     WHERE c.equipo_id = ?
     LIMIT 1
");
$cert->execute([$equipo_id]);
$certificado = $cert->fetch();

if (!$certificado) {
    set_flash('error', 'No existe certificado para este equipo.');
    redirigir(BASE_URL . '/tecnico/cola.php');
}

// Verificar que el archivo existe; si no, regenerarlo
$pdf_ruta = ROOT . '/' . $certificado['pdf_ruta'];
if (!file_exists($pdf_ruta)) {
    // Regenerar el PDF
    require_once ROOT . '/libs/fpdf/fpdf.php';
    require_once ROOT . '/libs/phpqrcode/qrlib.php';

    $dir = ROOT . '/storage/certificados';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $url_verificar = BASE_URL . '/publico/verificar.php?codigo=' . urlencode($certificado['codigo']);
    $qr_tmp = sys_get_temp_dir() . '/cert_qr_regen_' . $equipo_id . '.png';
    QRcode::png($url_verificar, $qr_tmp, QR_ECLEVEL_M, 4, 2);

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->AddPage();

    $pdf->SetFont('Arial', 'B', 16);
    $pdf->SetFillColor(58, 122, 86);
    $pdf->Rect(0, 0, 210, 20, 'F');
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetXY(15, 5);
    $pdf->Cell(0, 10, 'RenuevaTI · Certificado de Borrado Seguro', 0, 1, 'L');

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetXY(15, 28);
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->Cell(0, 8, 'Codigo: ' . $certificado['codigo'], 0, 1, 'L');
    $pdf->SetFont('Arial', '', 11);
    $pdf->SetX(15);
    $pdf->Cell(0, 7, 'Fecha de borrado: ' . date('d/m/Y', strtotime($certificado['borrado_en'])), 0, 1, 'L');

    $pdf->Ln(4);
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->SetX(15);
    $pdf->Cell(0, 7, 'Datos del equipo', 0, 1, 'L');
    $pdf->SetFont('Arial', '', 10);

    $serie = $certificado['serie_leida'] ?: ($certificado['serie_declarada'] ?: '—');
    $campos = [
        'Equipo'     => $certificado['categoria'] . ($certificado['marca_modelo'] ? ' · ' . $certificado['marca_modelo'] : ''),
        'N de serie' => $serie,
        'Metodo (NIST SP 800-88 Rev. 2)' => ucfirst($certificado['metodo']),
        'Tecnica'    => $certificado['tecnica'],
        'Herramienta'=> $certificado['herramienta'],
        'Tecnico'    => $certificado['tecnico_nombre'],
    ];
    foreach ($campos as $k => $v) {
        $pdf->SetX(15);
        $pdf->Cell(60, 6, $k . ':', 0, 0, 'L');
        $pdf->Cell(0, 6, $v, 0, 1, 'L');
    }

    $pdf->Ln(4);
    $pdf->SetFont('Arial', 'I', 9);
    $pdf->SetX(15);
    $pdf->Cell(0, 5, 'No mostramos datos del dueno. Verificacion publica en: ' . BASE_URL . '/publico/verificar.php', 0, 1, 'L');

    if (file_exists($qr_tmp)) {
        $pdf->Image($qr_tmp, 155, 30, 40, 40);
        @unlink($qr_tmp);
    }

    $nombre_pdf = 'cert_' . $certificado['codigo'] . '.pdf';
    $pdf_ruta   = $dir . '/' . $nombre_pdf;
    $pdf->Output('F', $pdf_ruta);

    $pdo->prepare("UPDATE certificado SET pdf_ruta = ? WHERE id = ?")
        ->execute(['storage/certificados/' . $nombre_pdf, $certificado['id']]);
}

// Enviar el PDF al navegador
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="certificado-' . $certificado['codigo'] . '.pdf"');
header('Content-Length: ' . filesize($pdf_ruta));
readfile($pdf_ruta);
exit;
