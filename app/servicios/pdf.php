<?php
// -- Los PDF: certificados, stickers y etiquetas.
/**
 * Documentos PDF: hojas de stickers para los puntos de acopio (RF-32) y
 * etiquetas para los retiros de empresas (RF-37).
 *
 * Usa dos librerías que van dentro del proyecto (app/libs), sin instalar nada:
 * FPDF arma el PDF y phpqrcode calcula el código QR. El QR se dibuja como
 * cuadrados dentro del PDF, así que no hace falta la extensión gd de PHP y
 * queda nítido al imprimir.
 */

/** Carga las librerías una sola vez. phpqrcode es antigua y emite avisos de "obsoleto" que aquí se silencian. */
function pdf_cargar_librerias(): void
{
    static $cargadas = false;
    if ($cargadas) {
        return;
    }
    $nivel = error_reporting(E_ALL & ~E_DEPRECATED);
    require_once RAIZ . '/app/libs/fpdf/fpdf.php';
    require_once RAIZ . '/app/libs/phpqrcode/phpqrcode.php';
    error_reporting($nivel);
    $cargadas = true;

    // FPDF no trae líneas punteadas: se agrega aquí, heredando de su clase.
    if (!class_exists('PdfRenuevati', false)) {
        class PdfRenuevati extends FPDF
        {
            /** Activa una línea punteada (largo del trazo y del espacio, en mm). Sin argumentos vuelve a línea continua. */
            public function SetDash(?float $trazo = null, ?float $espacio = null): void
            {
                $this->_out($trazo === null ? '[] 0 d' : sprintf('[%.3F %.3F] 0 d', $trazo * $this->k, $espacio * $this->k));
            }
        }
    }
}

/** FPDF trabaja con la codificación antigua de Windows: se convierte el texto para que los tildes salgan bien. */
function pdf_texto(?string $texto): string
{
    return (string) mb_convert_encoding((string) $texto, 'Windows-1252', 'UTF-8');
}

/** Dibuja un código QR en la posición (x, y) con el lado indicado, en milímetros. */
function pdf_qr(FPDF $pdf, string $contenido, float $x, float $y, float $lado): void
{
    $nivel = error_reporting(E_ALL & ~E_DEPRECATED);
    $matriz = QRcode::text($contenido, false, QR_ECLEVEL_M, 1, 0);
    error_reporting($nivel);

    $modulo = $lado / count($matriz);
    $pdf->SetFillColor(0, 0, 0);
    foreach ($matriz as $fila => $puntos) {
        // Los cuadrados seguidos de una fila se dibujan de una vez: menos objetos en el PDF.
        $inicio = null;
        $largo = strlen($puntos);
        for ($col = 0; $col <= $largo; $col++) {
            $negro = $col < $largo && $puntos[$col] === '1';
            if ($negro && $inicio === null) {
                $inicio = $col;
            } elseif (!$negro && $inicio !== null) {
                $pdf->Rect($x + $inicio * $modulo, $y + $fila * $modulo, ($col - $inicio) * $modulo + 0.02, $modulo + 0.02, 'F');
                $inicio = null;
            }
        }
    }
}

/**
 * Hoja de etiquetas en tamaño carta o A4: 3 columnas por 8 filas (24 por hoja).
 * Cada etiqueta lleva el QR, el código y hasta tres líneas de texto. El QR lleva el código,
 * salvo que se indique otro contenido en 'qr' (por ejemplo, la dirección del pasaporte).
 *
 * @param array  $etiquetas [['codigo' => 'RTI-ST-…', 'lineas' => ['texto', …], 'qr' => opcional], …]
 * @param string $titulo    título del documento (se ve en el lector de PDF)
 */
function pdf_etiquetas(array $etiquetas, string $titulo): string
{
    pdf_cargar_librerias();
    $pdf = new PdfRenuevati('P', 'mm', 'A4');
    $pdf->SetTitle(pdf_texto($titulo));
    $pdf->SetAuthor('RenuevaTI');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins(0, 0, 0);

    $columnas = 3;
    $filas = 8;
    $ancho = 66;        // mm de cada etiqueta
    $alto = 34;
    $margen_x = (210 - $columnas * $ancho) / 2;
    $margen_y = (297 - $filas * $alto) / 2;

    foreach (array_values($etiquetas) as $i => $etiqueta) {
        $posicion = $i % ($columnas * $filas);
        if ($posicion === 0) {
            $pdf->AddPage();
        }
        $x = $margen_x + ($posicion % $columnas) * $ancho;
        $y = $margen_y + intdiv($posicion, $columnas) * $alto;

        // Línea de corte punteada alrededor de cada etiqueta
        $pdf->SetDrawColor(170, 170, 170);
        $pdf->SetLineWidth(0.1);
        $pdf->SetDash(1, 1);
        $pdf->Rect($x, $y, $ancho, $alto);
        $pdf->SetDash();

        pdf_qr($pdf, $etiqueta['qr'] ?? $etiqueta['codigo'], $x + 3, $y + 4.5, 25);

        $pdf->SetTextColor(47, 114, 82);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetXY($x + 30, $y + 4);
        $pdf->Cell($ancho - 32, 4, 'RenuevaTI', 0, 2);

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('Courier', 'B', 9.5);
        $pdf->Cell($ancho - 32, 5, $etiqueta['codigo'], 0, 2);

        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetTextColor(70, 70, 70);
        foreach (array_slice($etiqueta['lineas'], 0, 3) as $linea) {
            $pdf->SetX($x + 30);
            $pdf->Cell($ancho - 32, 3.4, pdf_texto(mb_strimwidth((string) $linea, 0, 34, '…')), 0, 2);
        }
    }
    return $pdf->Output('S');
}

/** Envía un PDF al navegador para verlo o descargarlo. */
function pdf_enviar(string $contenido, string $nombre_archivo): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $nombre_archivo . '"');
    header('Content-Length: ' . strlen($contenido));
    header('Cache-Control: private, no-store');
    echo $contenido;
    exit;
}

// ---------------------------------------------------------------------------
// Certificado de borrado en PDF (RF-52)
// ---------------------------------------------------------------------------

/** Ruta del archivo de un certificado. Se arma con el código ya validado, nunca con texto libre. */
function certificado_pdf_ruta(string $codigo): ?string
{
    return preg_match('/^RTI-C-[A-HJ-NP-Z2-9]{8}$/', $codigo) ? RAIZ . '/storage/certificados/' . $codigo . '.pdf' : null;
}

/**
 * Devuelve la ruta del PDF de un certificado y lo genera si todavía no existe
 * (por ejemplo, los certificados de los datos de demostración). Null si el certificado no existe.
 */
function certificado_pdf_asegurar(string $codigo): ?string
{
    $ruta = certificado_pdf_ruta($codigo);
    if ($ruta === null) {
        return null;
    }
    if (is_file($ruta)) {
        return $ruta;
    }
    $contenido = certificado_pdf_generar($codigo);
    if ($contenido === null) {
        return null;
    }
    if (!is_dir(dirname($ruta))) {
        mkdir(dirname($ruta), 0775, true);
    }
    // Se escribe en un archivo temporal y se renombra: nadie alcanza a leer un PDF a medias.
    $temporal = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($temporal, $contenido);
    rename($temporal, $ruta);
    return $ruta;
}

/** Arma el PDF del certificado: datos del equipo, del borrado y un QR a la verificación pública. */
function certificado_pdf_generar(string $codigo): ?string
{
    $c = bd_fila(
        "SELECT c.codigo, c.emitido_en, b.metodo, b.tecnica, b.herramienta, b.creado_en AS borrado_en, t.nombre AS tecnico,
                q.marca_modelo, cat.nombre AS categoria, COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie,
                s.codigo AS sticker, en.codigo AS entrega, en.usuario_id, u.tipo, u.nombres, u.apellidos, e.razon_social
           FROM certificado c
           JOIN borrado b ON b.id = c.borrado_id
           JOIN trabajador t ON t.id = b.tecnico_id
           JOIN equipo q ON q.id = c.equipo_id
           JOIN categoria cat ON cat.id = q.categoria_id
           JOIN entrega en ON en.id = q.entrega_id
           LEFT JOIN sticker s ON s.id = q.sticker_id
           LEFT JOIN usuario u ON u.id = en.usuario_id
           LEFT JOIN empresa e ON e.usuario_id = u.id
          WHERE c.codigo = ?",
        [$codigo]
    );
    if (!$c) {
        return null;
    }
    $metodo = metodos_borrado()[$c['metodo']] ?? [$c['metodo'], ''];
    $titular = !$c['usuario_id'] ? 'Donación anónima'
        : ($c['tipo'] === 'empresa' ? (string) $c['razon_social'] : trim($c['nombres'] . ' ' . $c['apellidos']));
    $verificar = url_absoluta('verificar.php?codigo=' . $c['codigo']);

    pdf_cargar_librerias();
    $pdf = new PdfRenuevati('P', 'mm', 'A4');
    $pdf->SetTitle(pdf_texto('Certificado de borrado ' . $c['codigo']));
    $pdf->SetAuthor('RenuevaTI');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins(22, 20, 22);
    $pdf->AddPage();

    // Franja superior y marco
    $pdf->SetFillColor(47, 114, 82);
    $pdf->Rect(0, 0, 210, 6, 'F');
    $pdf->SetDrawColor(213, 221, 216);
    $pdf->SetLineWidth(0.3);
    $pdf->Rect(12, 14, 186, 269);

    // Encabezado: logo y código
    $logo = RAIZ . '/assets/img/logo-completo.png';
    $con_logo = false;
    if (is_file($logo)) {
        try {
            $pdf->Image($logo, 22, 22, 46);
            $con_logo = true;
        } catch (Throwable) {
            $con_logo = false;
        }
    }
    if (!$con_logo) {
        $pdf->SetXY(22, 24);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->SetTextColor(47, 114, 82);
        $pdf->Cell(60, 10, 'RenuevaTI');
    }
    $pdf->SetXY(118, 22);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(91, 103, 112);
    $pdf->Cell(70, 5, pdf_texto('CERTIFICADO N°'), 0, 2, 'R');
    $pdf->SetFont('Courier', 'B', 15);
    $pdf->SetTextColor(21, 58, 43);
    $pdf->Cell(70, 8, $c['codigo'], 0, 2, 'R');

    // Título y declaración
    $pdf->SetXY(22, 50);
    $pdf->SetFont('Helvetica', 'B', 21);
    $pdf->SetTextColor(29, 38, 43);
    $pdf->Cell(166, 11, pdf_texto('Certificado de borrado de datos'), 0, 2);
    $pdf->SetFont('Helvetica', '', 10.5);
    $pdf->SetTextColor(60, 70, 76);
    $pdf->MultiCell(166, 5.4, pdf_texto('RenuevaTI certifica que los datos del equipo descrito a continuación fueron eliminados '
        . 'según el estándar NIST SP 800-88 Rev. 2 (Guidelines for Media Sanitization), con el método y la técnica indicados.'));

    // Tabla de datos
    $filas = [
        ['Titular', $titular],
        ['Equipo', trim($c['categoria'] . ' ' . ($c['marca_modelo'] ?? ''))],
        ['N° de serie o IMEI', $c['serie'] ?: 'No registrada'],
        ['Sticker', $c['sticker'] ?? 'Sin sticker'],
        ['Entrega', $c['entrega']],
        ['Fecha del borrado', fecha_hora_cl($c['borrado_en'])],
        ['Método (NIST SP 800-88)', $metodo[0]],
        ['Técnica', $c['tecnica']],
        ['Herramienta', $c['herramienta']],
        ['Técnico responsable', $c['tecnico']],
        ['Emitido el', fecha_hora_cl($c['emitido_en'])],
    ];
    $y = $pdf->GetY() + 7;
    foreach ($filas as $i => [$etiqueta, $valor]) {
        if ($i % 2 === 0) {
            $pdf->SetFillColor(244, 247, 245);
            $pdf->Rect(22, $y, 166, 8.6, 'F');
        }
        $pdf->SetXY(25, $y + 1.6);
        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->SetTextColor(91, 103, 112);
        $pdf->Cell(58, 5.4, pdf_texto($etiqueta));
        $es_codigo = in_array($etiqueta, ['N° de serie o IMEI', 'Sticker', 'Entrega'], true);
        $pdf->SetFont($es_codigo ? 'Courier' : 'Helvetica', 'B', $es_codigo ? 10.5 : 10);
        $pdf->SetTextColor(29, 38, 43);
        $pdf->Cell(102, 5.4, pdf_texto(mb_strimwidth((string) $valor, 0, 62, '…')));
        $y += 8.6;
    }

    // Qué significa el método
    $y += 6;
    $pdf->SetFillColor(232, 242, 236);
    $pdf->Rect(22, $y, 166, 21, 'F');
    $pdf->SetFillColor(47, 114, 82);
    $pdf->Rect(22, $y, 1.4, 21, 'F');
    $pdf->SetXY(27, $y + 3);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->SetTextColor(21, 58, 43);
    $pdf->Cell(158, 5, pdf_texto('Método ' . $metodo[0]), 0, 2);
    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetTextColor(40, 55, 48);
    $pdf->MultiCell(158, 4.8, pdf_texto($metodo[1]));

    // Verificación pública con QR
    $y += 31;
    pdf_qr($pdf, $verificar, 22, $y, 34);
    $pdf->SetXY(62, $y + 2);
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetTextColor(29, 38, 43);
    $pdf->Cell(126, 6, pdf_texto('Verifica este certificado'), 0, 2);
    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetTextColor(60, 70, 76);
    $pdf->MultiCell(126, 4.8, pdf_texto('Escanea el código o entra a la dirección de abajo. Cualquier persona puede comprobar que '
        . 'este certificado es auténtico, sin ver los datos del titular.'));
    $pdf->SetX(62);
    $pdf->SetFont('Courier', '', 8.5);
    $pdf->SetTextColor(21, 58, 43);
    $pdf->MultiCell(126, 4.4, $verificar);

    // Firma digital: algoritmo y huella de la clave pública con que se comprueba
    $firmado = certificado_firma_estado($c['codigo'])['estado'] === 'valida';
    if ($firmado) {
        $huella = firma_huella();   // 16 grupos de 4: van en dos líneas de 8
        $pdf->SetXY(62, $pdf->GetY() + 2.5);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetTextColor(29, 38, 43);
        $pdf->Cell(126, 4.2, pdf_texto('Firmado digitalmente por RenuevaTI · ' . FIRMA_ALGORITMO), 0, 2);
        $pdf->SetFont('Courier', '', 7);
        $pdf->SetTextColor(91, 103, 112);
        $pdf->Cell(126, 3.4, 'Huella de la clave: ' . substr($huella, 0, 39), 0, 2);
        $pdf->Cell(126, 3.4, str_repeat(' ', 20) . substr($huella, 40), 0, 2);
    }

    // Pie
    $pdf->SetDrawColor(213, 221, 216);
    $pdf->Line(22, 266, 188, 266);
    $pdf->SetXY(22, 268);
    $pdf->SetFont('Helvetica', '', 8);
    $pdf->SetTextColor(91, 103, 112);
    $pdf->MultiCell(166, 4, pdf_texto($firmado
        ? 'Documento emitido y firmado electrónicamente por RenuevaTI. Si se cambia cualquiera de sus datos, la firma deja de calzar: '
          . 'compruébalo con el código ' . $c['codigo'] . ' en la verificación pública.'
        : 'Documento emitido electrónicamente por RenuevaTI. Su validez se comprueba con el código ' . $c['codigo'] . ' en la verificación pública.'), 0, 'C');

    return $pdf->Output('S');
}
