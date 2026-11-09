<?php
/**
 * Genera el PDF con los stickers de un lote — RF-32
 * Grilla A4 vertical, 4 columnas × 5 filas = 20 stickers por página
 * Solo administradores
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$lote_id = (int)($_GET['lote'] ?? 0);
if (!$lote_id) {
    redirigir(BASE_URL . '/logistica/lotes-stickers.php');
}

// Cargar lote
$st = $pdo->prepare("
    SELECT l.id, l.tipo, l.creado_en,
           p.nombre AS punto_nombre, p.direccion, p.comuna
      FROM lote_sticker l
      LEFT JOIN punto_acopio p ON p.id = l.punto_id
     WHERE l.id = ?
");
$st->execute([$lote_id]);
$lote = $st->fetch();

if (!$lote) {
    redirigir(BASE_URL . '/logistica/lotes-stickers.php');
}

// Cargar stickers del lote
$st2 = $pdo->prepare("SELECT id, codigo FROM sticker WHERE lote_id = ? ORDER BY id");
$st2->execute([$lote_id]);
$stickers = $st2->fetchAll();

if (empty($stickers)) {
    redirigir(BASE_URL . '/logistica/lotes-stickers.php?lote=' . $lote_id);
}

// Librerías
$lib_qr   = ROOT . '/libs/phpqrcode/phpqrcode.php';
$lib_fpdf = ROOT . '/libs/fpdf/fpdf.php';

if (!file_exists($lib_fpdf)) {
    die('Falta la librería FPDF en libs/fpdf/fpdf.php');
}
if (!file_exists($lib_qr)) {
    die('Falta la librería phpqrcode en libs/phpqrcode/phpqrcode.php');
}

require_once $lib_fpdf;
require_once $lib_qr;

// ---- Clase PDF extendida ----
class StickerPDF extends FPDF {
    public string $encabezado_lote  = '';
    public string $encabezado_punto = '';

    function Header() {
        $this->SetFont('Helvetica', 'B', 8);
        $this->SetTextColor(64, 77, 91);
        $this->Cell(0, 5, 'RenuevaTI · ' . $this->encabezado_lote, 0, 0, 'L');
        if ($this->encabezado_punto) {
            $this->SetFont('Helvetica', '', 7);
            $this->Cell(0, 5, $this->encabezado_punto, 0, 1, 'R');
        } else {
            $this->Ln(5);
        }
        $this->SetDrawColor(180, 200, 185);
        $this->SetLineWidth(0.3);
        $this->Line(10, $this->GetY(), 200, $this->GetY());
        $this->Ln(3);
    }

    function Footer() {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(150, 150, 150);
        $this->Cell(0, 5,
            'Página ' . $this->PageNo() . '/{nb}  ·  Generado el ' . date('d/m/Y H:i'),
            0, 0, 'C');
    }

    /**
     * Dibuja un rectángulo con esquinas redondeadas.
     * Adaptado de: http://www.fpdf.org/en/script/script6.php
     */
    function RoundedRect(float $x, float $y, float $w, float $h, float $r, string $style = ''): void {
        $k  = $this->k;
        $hp = $this->h;
        if ($style === 'F')             $op = 'f';
        elseif ($style === 'FD' || $style === 'DF') $op = 'B';
        else                             $op = 'S';

        $a = 4 / 3 * (sqrt(2) - 1);

        $this->_out(sprintf('%.2F %.2F m', ($x + $r) * $k, ($hp - $y) * $k));

        // Lado superior
        $xc = $x + $w - $r; $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - $y) * $k));
        $this->_Arc($xc + $r * $a, $yc - $r, $xc + $r, $yc - $r * $a, $xc + $r, $yc);

        // Lado derecho
        $xc = $x + $w - $r; $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - $yc) * $k));
        $this->_Arc($xc + $r, $yc + $r * $a, $xc + $r * $a, $yc + $r, $xc, $yc + $r);

        // Lado inferior
        $xc = $x + $r; $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - ($y + $h)) * $k));
        $this->_Arc($xc - $r * $a, $yc + $r, $xc - $r, $yc + $r * $a, $xc - $r, $yc);

        // Lado izquierdo
        $xc = $x + $r; $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $x * $k, ($hp - $yc) * $k));
        $this->_Arc($xc - $r, $yc - $r * $a, $xc - $r * $a, $yc - $r, $xc, $yc - $r);

        $this->_out($op);
    }

    private function _Arc(
        float $x1, float $y1, float $x2, float $y2, float $x3, float $y3
    ): void {
        $h = $this->h;
        $this->_out(sprintf(
            '%.2F %.2F %.2F %.2F %.2F %.2F c',
            $x1 * $this->k, ($h - $y1) * $this->k,
            $x2 * $this->k, ($h - $y2) * $this->k,
            $x3 * $this->k, ($h - $y3) * $this->k
        ));
    }
}

// ---- Configuración del PDF ----
$pdf = new StickerPDF('P', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->SetTitle('Stickers Lote ' . $lote_id);
$pdf->SetAuthor('RenuevaTI');
$pdf->SetMargins(10, 20, 10);
$pdf->SetAutoPageBreak(false, 10);
$pdf->encabezado_lote  = 'Lote #' . str_pad($lote_id, 4, '0', STR_PAD_LEFT);
$pdf->encabezado_punto = $lote['punto_nombre']
    ? $lote['punto_nombre'] . ', ' . $lote['punto_comuna']
    : '';

// ---- Parámetros de grilla ----
$COLS        = 4;
$FILAS       = 5;
$POR_PAG     = $COLS * $FILAS;   // 20
$ANCHO_STK   = 43;               // mm
$ALTO_STK    = 43;               // mm
$GAP_COL     = 2;
$GAP_FILA    = 2;
$MARGEN_X    = 10;
$MARGEN_Y    = 24;               // bajo el header
$PAD         = 2;

// Directorio temporal para los QR en PNG
$tmp_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rtiQR' . $lote_id;
if (!is_dir($tmp_dir)) {
    mkdir($tmp_dir, 0700, true);
}

// ---- Generar stickers ----
foreach ($stickers as $idx => $stk) {
    // Nueva página al inicio y cada $POR_PAG stickers
    if ($idx % $POR_PAG === 0) {
        $pdf->AddPage();
    }

    $pos_en_pag = $idx % $POR_PAG;
    $fila = (int)floor($pos_en_pag / $COLS);
    $col  = $pos_en_pag % $COLS;

    $x = $MARGEN_X + $col * ($ANCHO_STK + $GAP_COL);
    $y = $MARGEN_Y + $fila * ($ALTO_STK + $GAP_FILA);

    // Recuadro del sticker
    $pdf->SetDrawColor(180, 210, 190);
    $pdf->SetFillColor(252, 254, 253);
    $pdf->SetLineWidth(0.25);
    $pdf->RoundedRect($x, $y, $ANCHO_STK, $ALTO_STK, 2.5, 'FD');

    // Banda superior verde
    $pdf->SetFillColor(58, 122, 86);
    $pdf->Rect($x, $y, $ANCHO_STK, 6, 'F');

    // "RenuevaTI" en la banda
    $pdf->SetFont('Helvetica', 'B', 5.5);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetXY($x, $y + 0.8);
    $pdf->Cell($ANCHO_STK, 5, 'RenuevaTI', 0, 0, 'C');

    // Generar PNG del QR
    $qr_file = $tmp_dir . DIRECTORY_SEPARATOR . 'q' . $stk['id'] . '.png';
    if (!file_exists($qr_file)) {
        QRcode::png($stk['codigo'], $qr_file, QR_ECLEVEL_M, 3, 1);
    }

    // QR centrado
    $qr_size = 24;
    $qr_x    = $x + ($ANCHO_STK - $qr_size) / 2;
    $qr_y    = $y + 7;
    if (file_exists($qr_file)) {
        $pdf->Image($qr_file, $qr_x, $qr_y, $qr_size, $qr_size);
    }

    // Código texto
    $pdf->SetFont('Courier', 'B', 5);
    $pdf->SetTextColor(26, 43, 34);
    $pdf->SetXY($x + $PAD, $y + 7 + $qr_size + 1);
    $pdf->Cell($ANCHO_STK - $PAD * 2, 4, $stk['codigo'], 0, 0, 'C');

    // Número del sticker (pequeño, en esquina)
    $pdf->SetFont('Helvetica', '', 4);
    $pdf->SetTextColor(150, 170, 160);
    $pdf->SetXY($x + $PAD, $y + $ALTO_STK - 5.5);
    $pdf->Cell($ANCHO_STK - $PAD * 2, 3,
        ($lote['punto_nombre'] ? mb_substr($lote['punto_nombre'], 0, 22) : 'Interno'),
        0, 0, 'C');
}

// Limpiar archivos QR temporales
foreach (glob($tmp_dir . DIRECTORY_SEPARATOR . 'q*.png') as $f) {
    @unlink($f);
}
@rmdir($tmp_dir);

// Enviar PDF al navegador (descarga directa)
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="stickers-lote-' . $lote_id . '.pdf"');
$pdf->Output('D', 'stickers-lote-' . $lote_id . '.pdf');
exit;
