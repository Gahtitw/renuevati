<?php
// -- Las actas firmadas de cada entrega a una organización.
/**
 * Actas: cada entrega de equipos a una organización de la comunidad.
 *
 * Al entregar, en una sola operación, salen los equipos (cada uno con su pasaporte digital firmado) y se emite
 * el acta. El acta se firma con la clave de los certificados (ECDSA P-256 + SHA-256) y su huella se ancla en el
 * registro encadenado. Lleva la huella de la firma de cada pasaporte, así queda atada a esos equipos y no a otros.
 *
 * Después la organización confirma con su código que los equipos llegaron y puede dejar un mensaje para
 * quienes los donaron. Cualquiera puede comprobar el acta; nunca muestra quién donó ni quién recibió.
 */

const ACTA_MENSAJE_MIN = 10;
const ACTA_MENSAJE_MAX = 400;

/** Deja el código de un acta como "RTI-D-XXXXXXXX" o devuelve '' si no tiene la forma correcta. */
function acta_codigo_normalizar(string $entrada): string
{
    $codigo = strtoupper(preg_replace('/[\s._]/', '', $entrada) ?? '');
    if (preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $codigo)) {
        $codigo = 'RTI-D-' . $codigo;
    }
    $codigo = preg_replace('/^RTID-?/', 'RTI-D-', $codigo) ?? $codigo;
    return preg_match('/^RTI-D-[A-HJ-NP-Z2-9]{8}$/', $codigo) ? $codigo : '';
}

function acta_url(string $codigo, bool $absoluta = false): string
{
    $ruta = 'acta.php?codigo=' . rawurlencode($codigo);
    return $absoluta ? url_absoluta($ruta) : url($ruta);
}

// ---------------------------------------------------------------------------
// Consultas
// ---------------------------------------------------------------------------

/** Equipos de las actas indicadas: [acta_id => [equipo, …]]. Nunca incluye al dueño. */
function actas_equipos(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $equipos = [];
    foreach (bd_filas(
        "SELECT d.acta_id, q.id, q.marca_modelo, q.categoria_id, c.nombre AS categoria, c.guarda_datos, pa.codigo AS pasaporte, pa.firma AS pasaporte_firma, ce.codigo AS certificado
           FROM destino d
           JOIN equipo q ON q.id = d.equipo_id
           JOIN categoria c ON c.id = q.categoria_id
           LEFT JOIN pasaporte pa ON pa.equipo_id = q.id
           LEFT JOIN certificado ce ON ce.equipo_id = q.id
          WHERE d.acta_id IN ({$marcas}) ORDER BY q.categoria_id, q.id",
        $ids
    ) as $f) {
        $equipos[(int) $f['acta_id']][] = $f;
    }
    return $equipos;
}

/** Entregas hechas a un pedido, la más reciente primero, con sus equipos. */
function actas_de_pedido(int $pedido_id): array
{
    $actas = bd_filas('SELECT * FROM acta WHERE pedido_id = ? ORDER BY entregada_en DESC, id DESC', [$pedido_id]);
    $equipos = actas_equipos(array_column($actas, 'id'));
    foreach ($actas as &$a) {
        $a['equipos'] = $equipos[(int) $a['id']] ?? [];
    }
    unset($a);
    return $actas;
}

/** "2 computadores y 1 pantalla" */
function acta_resumen(array $equipos): string
{
    $partes = [];
    foreach (array_count_values(array_column($equipos, 'categoria')) as $categoria => $n) {
        $partes[] = categoria_contar($categoria, $n);
    }
    return texto_enumerar($partes);
}

/** Últimas entregas, para mostrar en el sitio qué ya llegó. */
function actas_recientes(int $limite = 6): array
{
    $limite = max(1, min(30, $limite));
    $actas = bd_filas(
        "SELECT a.id, a.codigo, a.pedido_id, a.organizacion, a.comuna, a.entregada_en, a.recibida_en, a.mensaje, a.mensaje_oculto, p.tipo, p.personas, p.estado
           FROM acta a JOIN pedido p ON p.id = a.pedido_id ORDER BY a.entregada_en DESC, a.id DESC LIMIT {$limite}"
    );
    $equipos = actas_equipos(array_column($actas, 'id'));
    foreach ($actas as &$a) {
        $a['equipos'] = $equipos[(int) $a['id']] ?? [];
    }
    unset($a);
    return $actas;
}

/** Acta con que se entregó un equipo, o null. La ven quien lo donó y quien escanea su pasaporte. */
function acta_de_equipo(int $equipo_id): ?array
{
    return bd_fila(
        'SELECT a.id, a.codigo, a.pedido_id, a.organizacion, a.comuna, a.entregada_en, a.recibida_en, CASE WHEN a.mensaje_oculto = 0 THEN a.mensaje END AS mensaje
           FROM destino d JOIN acta a ON a.id = d.acta_id WHERE d.equipo_id = ?',
        [$equipo_id]
    );
}

/** Pedidos con equipos asignados que esperan en la planta: [pedido_id => ['pedido' => fila, 'equipos' => [...]]]. */
function entregas_listas(): array
{
    $entregas = [];
    foreach (bd_filas(
        "SELECT p.id AS pedido_id, p.organizacion, p.tipo, p.comuna, p.direccion, p.contacto, p.correo, p.personas,
                q.id, q.marca_modelo, q.estado, c.nombre AS categoria, s.codigo AS sticker, pa.codigo AS pasaporte, d.motivo_pedido, d.confirmado_en
           FROM destino d
           JOIN pedido p ON p.id = d.pedido_id
           JOIN equipo q ON q.id = d.equipo_id
           JOIN categoria c ON c.id = q.categoria_id
           LEFT JOIN sticker s ON s.id = q.sticker_id
           LEFT JOIN pasaporte pa ON pa.equipo_id = q.id
          WHERE d.acta_id IS NULL AND p.estado = 'publicado' AND q.estado = 'con_destino'
          ORDER BY p.decidido_en, p.id, q.categoria_id, q.id"
    ) as $f) {
        $entregas[(int) $f['pedido_id']]['pedido'] ??= array_intersect_key($f, array_flip(['pedido_id', 'organizacion', 'tipo', 'comuna', 'direccion', 'contacto', 'correo', 'personas']));
        $entregas[(int) $f['pedido_id']]['equipos'][] = $f;
    }
    return $entregas;
}

/** Equipos que esperan salir hacia una organización o que se pueden repartir hoy, para el menú del técnico. */
function entregas_listas_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM destino d JOIN pedido p ON p.id = d.pedido_id JOIN equipo q ON q.id = d.equipo_id
                            WHERE d.acta_id IS NULL AND p.estado = 'publicado' AND q.estado = 'con_destino'")
         + count(array_filter(reparto_proponer(), fn ($r) => $r[1] !== null));
}

// ---------------------------------------------------------------------------
// Entregar
// ---------------------------------------------------------------------------

/**
 * Entrega a una organización los equipos elegidos y emite el acta firmada. Todo o nada: si un equipo ya no se
 * puede entregar, no sale ninguno. Devuelve ['error' => mensaje] o ['error' => null, 'codigo', 'equipos', 'completo'].
 */
function acta_emitir(int $pedido_id, array $equipos, array $tecnico): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $equipos))));
    if (!$ids) {
        return ['error' => 'Marca los equipos que salen en esta entrega.'];
    }
    $actor = ['tipo' => 'trabajador', 'id' => $tecnico['id']];
    $avisos = [];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $p = bd_fila("SELECT * FROM pedido WHERE id = ? AND estado = 'publicado' FOR UPDATE", [$pedido_id]);
        if (!$p) {
            $pdo->rollBack();
            return ['error' => 'Ese pedido ya no está abierto.'];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $listos = bd_filas(
            "SELECT d.equipo_id, d.tipo FROM destino d JOIN equipo q ON q.id = d.equipo_id
              WHERE d.equipo_id IN ({$marcas}) AND d.pedido_id = ? AND d.acta_id IS NULL AND d.confirmado_en IS NOT NULL AND q.estado = 'con_destino' FOR UPDATE",
            [...$ids, $pedido_id]
        );
        if (count($listos) !== count($ids)) {
            $pdo->rollBack();
            return ['error' => 'Alguno de esos equipos ya salió o cambió de pedido. Revisa la lista y vuelve a intentarlo.'];
        }
        do {
            $codigo = 'RTI-D-' . codigo_aleatorio();
        } while (bd_valor('SELECT COUNT(*) FROM acta WHERE codigo = ?', [$codigo]));
        bd_consulta('INSERT INTO acta (codigo, pedido_id, organizacion, comuna, entregada_por, entregada_en) VALUES (?, ?, ?, ?, ?, ?)',
            [$codigo, $pedido_id, $p['organizacion'], $p['comuna'], $tecnico['id'], ahora()]);
        $acta_id = (int) $pdo->lastInsertId();
        foreach ($listos as $q) {
            $avisos[(int) $q['equipo_id']] = equipo_salir((int) $q['equipo_id'], $q['tipo'], 'tecnico', $actor, $acta_id);
        }
        acta_firmar($codigo, $actor);

        // ¿Con esta entrega el pedido queda completo?
        $avance = pedidos_avance([$pedido_id])[$pedido_id];
        $completo = $avance['entregados'] >= $avance['pide'];
        if ($completo) {
            bd_consulta("UPDATE pedido SET estado = 'completo', terminado_en = ? WHERE id = ?", [ahora(), $pedido_id]);
            actividad('completo_pedido', 'pedido', $pedido_id, 'publicado', 'completo', $actor);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $entregados = actas_equipos([$acta_id])[$acta_id];
    correo_enviar($p['correo'], 'Salieron equipos para ' . $p['organizacion'], 'pedido-entrega', [
        'nombre' => $p['contacto'], 'organizacion' => $p['organizacion'], 'codigo' => $codigo, 'resumen' => acta_resumen($entregados),
        'equipos' => array_map('equipo_nombre', $entregados), 'completo' => $completo, 'faltan' => $avance['faltan'],
        'enlace' => pedido_seguimiento($p['codigo']),
    ]);
    foreach ($avisos as $equipo_id => [$salida, $pasaporte]) {
        equipo_avisar_salida($equipo_id, $salida, $pasaporte);
    }
    return ['error' => null, 'codigo' => $codigo, 'equipos' => count($ids), 'completo' => $completo];
}

// ---------------------------------------------------------------------------
// Firma
// ---------------------------------------------------------------------------

/** Texto exacto que se firma: una línea por dato y una por equipo, siempre en el mismo orden. Null si el acta no existe. */
function acta_contenido(string $codigo): ?string
{
    $a = bd_fila('SELECT * FROM acta WHERE codigo = ?', [$codigo]);
    if (!$a) {
        return null;
    }
    $linea = fn (?string $valor): string => trim(str_replace(["\r", "\n", ';'], ' ', (string) $valor));
    $equipos = actas_equipos([$a['id']])[(int) $a['id']] ?? [];
    $lineas = [
        'RenuevaTI - Acta de entrega a la comunidad',
        'formato: 1',
        'codigo: ' . $a['codigo'],
        'pedido: ' . $a['pedido_id'],
        'organizacion: ' . $linea($a['organizacion']),
        'comuna: ' . $linea($a['comuna']),
        'entregada_en: ' . $a['entregada_en'],
        'entregada_por: ' . $a['entregada_por'],
        'equipos: ' . count($equipos),
    ];
    foreach ($equipos as $q) {
        $firma = $q['pasaporte_firma'] ? base64_decode((string) $q['pasaporte_firma'], true) : false;
        $lineas[] = 'equipo ' . $q['id'] . ': ' . $linea($q['categoria']) . '; ' . $linea($q['marca_modelo']) . '; certificado ' . ($q['certificado'] ?? '-')
            . '; pasaporte ' . ($q['pasaporte'] ?? '-') . '; pasaporte_firma_sha256 ' . ($firma !== false ? hash('sha256', $firma) : '-');
    }
    return implode("\n", $lineas) . "\n";
}

/** Firma un acta y ancla su huella en el registro encadenado. Se llama dentro de la transacción que la emite. */
function acta_firmar(string $codigo, array $actor): void
{
    $clave = firma_clave_privada();   // la primera vez la crea
    $contenido = acta_contenido($codigo);
    $firma = '';
    if ($contenido === null || !openssl_sign($contenido, $firma, $clave, OPENSSL_ALGO_SHA256)) {
        firma_vaciar_errores();
        throw new RuntimeException('OpenSSL no pudo firmar el acta ' . $codigo);
    }
    bd_consulta('UPDATE acta SET firma = ? WHERE codigo = ?', [base64_encode($firma), $codigo]);
    actividad('emitio_acta', 'acta', $codigo, null, 'sha256:' . hash('sha256', $contenido), $actor);
}

/**
 * Comprueba un acta: su firma contra los datos que hay hoy y su anclaje en el registro encadenado.
 * estado: 'valida', 'alterada' o 'no_existe'.
 */
function acta_verificar(string $codigo): array
{
    $a = bd_fila('SELECT * FROM acta WHERE codigo = ?', [$codigo]);
    if (!$a) {
        return ['estado' => 'no_existe'];
    }
    $contenido = (string) acta_contenido($codigo);
    $firma = $a['firma'] ? base64_decode((string) $a['firma'], true) : false;
    $firma_valida = $firma !== false && firma_lista() && openssl_verify($contenido, $firma, firma_clave_publica(), OPENSSL_ALGO_SHA256) === 1;
    firma_vaciar_errores();

    $campos = implode(', ', REGISTRO_CAMPOS_SELLO);
    $movimiento = bd_fila("SELECT {$campos}, secuencia, hash FROM registro_actividad WHERE entidad = 'acta' AND entidad_id = ? AND accion = 'emitio_acta' ORDER BY id LIMIT 1", [$codigo]);
    $huella = hash('sha256', $contenido);
    $anclaje = match (true) {
        !$movimiento         => ['estado' => 'falta'],
        !$movimiento['hash'] => ['estado' => 'pendiente'],   // se sella al terminar la petición
        default              => ['estado' => registro_eslabon_integro($movimiento) && hash_equals('sha256:' . $huella, (string) $movimiento['despues']) ? 'integro' : 'roto',
                                 'secuencia' => (int) $movimiento['secuencia'], 'hash' => (string) $movimiento['hash']],
    };
    return [
        'estado' => $firma_valida && in_array($anclaje['estado'], ['integro', 'pendiente'], true) ? 'valida' : 'alterada',
        'acta' => $a, 'equipos' => actas_equipos([$a['id']])[(int) $a['id']] ?? [],
        'contenido' => $contenido, 'firma' => $firma === false ? '' : $firma, 'huella' => $huella, 'firma_valida' => $firma_valida, 'anclaje' => $anclaje,
    ];
}

// ---------------------------------------------------------------------------
// La organización confirma que llegaron
// ---------------------------------------------------------------------------

/** Revisa el mensaje para quienes donaron, que es público. Devuelve el problema o null. */
function acta_mensaje_problema(string $mensaje): ?string
{
    if ($mensaje === '') {
        return null;   // es opcional
    }
    if (mb_strlen($mensaje) < ACTA_MENSAJE_MIN || mb_strlen($mensaje) > ACTA_MENSAJE_MAX) {
        return 'El mensaje va entre ' . ACTA_MENSAJE_MIN . ' y ' . ACTA_MENSAJE_MAX . ' caracteres.';
    }
    return texto_con_datos_personales($mensaje) ? 'El mensaje será público: quita los correos, teléfonos y RUT.' : null;
}

/** Confirma una entrega de un pedido. Devuelve los errores por campo (vacío si resultó). */
function acta_confirmar(array $pedido, int $acta_id, string $nombre, string $mensaje): array
{
    $nombre = texto_una_linea($nombre);
    $mensaje = texto_una_linea($mensaje);
    $errores = [];
    if (!nombre_valido($nombre, 3)) {
        $errores['nombre'] = 'Escribe el nombre de quien recibió los equipos (solo letras).';
    }
    if ($problema = acta_mensaje_problema($mensaje)) {
        $errores['mensaje'] = $problema;
    }
    if ($errores) {
        return $errores;
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $a = bd_fila('SELECT * FROM acta WHERE id = ? AND pedido_id = ? FOR UPDATE', [$acta_id, $pedido['id']]);
        if (!$a || $a['recibida_en']) {
            $pdo->rollBack();
            return ['general' => $a ? 'Esa entrega ya estaba confirmada.' : 'Esa entrega no es de tu pedido.'];
        }
        bd_consulta('UPDATE acta SET recibida_por = ?, recibida_en = ?, mensaje = ? WHERE id = ?', [$nombre, ahora(), $mensaje === '' ? null : $mensaje, $acta_id]);
        // El nombre de quien recibe no va al registro: ahí nada se puede borrar.
        actividad('confirmo_recepcion', 'acta', $a['codigo'], null, 'Confirmada por la organización', ['tipo' => 'sistema', 'id' => null]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    // A cada persona o empresa le llega un solo correo, aunque haya donado varios equipos de esta entrega.
    $avisados = [];
    foreach (bd_filas(
        'SELECT u.id, u.correo, u.tipo, u.nombres, e.razon_social, COUNT(*) AS equipos, MIN(q.id) AS equipo_id
           FROM destino d JOIN equipo q ON q.id = d.equipo_id JOIN entrega en ON en.id = q.entrega_id
           JOIN usuario u ON u.id = en.usuario_id AND u.eliminado_en IS NULL
           LEFT JOIN empresa e ON e.usuario_id = u.id
          WHERE d.acta_id = ? GROUP BY u.id, u.correo, u.tipo, u.nombres, e.razon_social',
        [$acta_id]
    ) as $u) {
        $avisados[(int) $u['id']] = true;
        correo_enviar($u['correo'], $a['organizacion'] . ' recibió lo que donaste', 'donacion-recibida', [
            'nombre' => cuenta_nombre($u), 'organizacion' => $a['organizacion'], 'comuna' => $a['comuna'], 'equipos' => (int) $u['equipos'], 'puntos' => 0,
            'mensaje' => $mensaje, 'enlace' => url_absoluta('usuario/equipo.php?id=' . (int) $u['equipo_id']),
        ]);
    }
    // También a quienes donaron puntos a este pedido antes de que salieran los equipos.
    foreach (bd_filas(
        'SELECT u.id, u.correo, u.tipo, u.nombres, SUM(ap.puntos) AS puntos
           FROM aporte ap JOIN usuario u ON u.id = ap.usuario_id AND u.eliminado_en IS NULL
          WHERE ap.pedido_id = ? AND ap.creado_en <= ? GROUP BY u.id, u.correo, u.tipo, u.nombres',
        [$pedido['id'], $a['entregada_en']]
    ) as $u) {
        if (isset($avisados[(int) $u['id']])) {
            continue;
        }
        correo_enviar($u['correo'], 'Llegaron equipos a ' . $a['organizacion'], 'donacion-recibida', [
            'nombre' => cuenta_nombre($u), 'organizacion' => $a['organizacion'], 'comuna' => $a['comuna'],
            'equipos' => count(actas_equipos([$acta_id])[$acta_id] ?? []), 'puntos' => (int) $u['puntos'],
            'mensaje' => $mensaje, 'enlace' => url_absoluta('comunidad.php?pedido=' . (int) $pedido['id']),
        ]);
    }
    return [];
}

/** El administrador quita de la vista (o vuelve a mostrar) el mensaje de una entrega. */
function acta_mensaje_mostrar(int $acta_id, bool $mostrar, array $admin): bool
{
    $a = bd_fila('SELECT codigo, mensaje, mensaje_oculto FROM acta WHERE id = ?', [$acta_id]);
    if (!$a || $a['mensaje'] === null || (bool) $a['mensaje_oculto'] !== $mostrar) {
        return false;
    }
    bd_consulta('UPDATE acta SET mensaje_oculto = ? WHERE id = ?', [$mostrar ? 0 : 1, $acta_id]);
    actividad($mostrar ? 'mostro_mensaje' : 'oculto_mensaje', 'acta', $a['codigo'], null, null, ['tipo' => 'trabajador', 'id' => $admin['id']]);
    return true;
}

// ---------------------------------------------------------------------------
// Acta en PDF, para imprimir y firmar a mano al entregar
// ---------------------------------------------------------------------------

/** Arma el PDF de un acta ya verificada (resultado de acta_verificar). */
function acta_pdf(array $v): string
{
    $a = $v['acta'];
    $equipos = $v['equipos'];
    pdf_cargar_librerias();
    $pdf = new PdfRenuevati('P', 'mm', 'A4');
    $pdf->SetTitle(pdf_texto('Acta de entrega ' . $a['codigo']));
    $pdf->SetAuthor('RenuevaTI');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins(22, 20, 22);

    $por_pagina = 14;
    $paginas = max(1, (int) ceil(count($equipos) / $por_pagina));
    for ($pagina = 0; $pagina < $paginas; $pagina++) {
        $pdf->AddPage();
        $pdf->SetFillColor(47, 114, 82);
        $pdf->Rect(0, 0, 210, 6, 'F');
        $logo = RAIZ . '/assets/img/logo-completo.png';
        try {
            $pdf->Image($logo, 22, 16, 42);
        } catch (Throwable) {
            $pdf->SetXY(22, 18);
            $pdf->SetFont('Helvetica', 'B', 20);
            $pdf->SetTextColor(47, 114, 82);
            $pdf->Cell(60, 10, 'RenuevaTI');
        }
        $pdf->SetXY(118, 16);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(91, 103, 112);
        $pdf->Cell(70, 5, pdf_texto('ACTA N°' . ($paginas > 1 ? ' · hoja ' . ($pagina + 1) . ' de ' . $paginas : '')), 0, 2, 'R');
        $pdf->SetFont('Courier', 'B', 15);
        $pdf->SetTextColor(21, 58, 43);
        $pdf->Cell(70, 8, $a['codigo'], 0, 2, 'R');

        $pdf->SetXY(22, 40);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->SetTextColor(29, 38, 43);
        $pdf->Cell(166, 10, pdf_texto('Acta de entrega'), 0, 2);
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->SetTextColor(60, 70, 76);
        $pdf->MultiCell(166, 5.4, pdf_texto('RenuevaTI entrega sin costo a ' . $a['organizacion'] . ' (' . $a['comuna'] . ') los equipos de esta lista: '
            . acta_resumen($equipos) . '. Cada uno lleva una etiqueta QR con su historia verificada, incluido el borrado de sus datos. Entrega del ' . fecha_hora_cl($a['entregada_en']) . '.'), 0, 'L');

        // Tabla de equipos
        $y = $pdf->GetY() + 5;
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(91, 103, 112);
        foreach ([[22, 10, 'N°'], [32, 74, 'Equipo'], [108, 40, 'Pasaporte digital'], [150, 38, 'Borrado de datos']] as [$x, $ancho, $titulo]) {
            $pdf->SetXY($x, $y);
            $pdf->Cell($ancho, 6, pdf_texto($titulo));
        }
        $y += 7;
        foreach (array_slice($equipos, $pagina * $por_pagina, $por_pagina, true) as $i => $q) {
            if (($i - $pagina * $por_pagina) % 2 === 0) {
                $pdf->SetFillColor(244, 247, 245);
                $pdf->Rect(22, $y, 166, 8, 'F');
            }
            $pdf->SetTextColor(29, 38, 43);
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->SetXY(24, $y + 1.4);
            $pdf->Cell(8, 5.2, (string) ($i + 1));
            $pdf->SetXY(32, $y + 1.4);
            $pdf->Cell(74, 5.2, pdf_texto(mb_strimwidth(equipo_nombre($q), 0, 44, '…')));
            $pdf->SetFont('Courier', '', 9.5);
            $pdf->SetXY(108, $y + 1.4);
            $pdf->Cell(40, 5.2, (string) ($q['pasaporte'] ?? '-'));
            $pdf->SetXY(150, $y + 1.4);
            $pdf->Cell(38, 5.2, $q['certificado'] ?? pdf_texto($q['guarda_datos'] ? 'No tenía datos' : 'No guarda datos'));
            $y += 8;
        }
        if ($pagina < $paginas - 1) {
            continue;
        }

        // Firmas a mano
        $y = max($y + 18, 190);
        $pdf->SetDrawColor(120, 130, 136);
        $pdf->SetLineWidth(0.3);
        foreach ([[22, 'Entrega por RenuevaTI'], [112, 'Recibe por la organización']] as [$x, $titulo]) {
            $pdf->Line($x, $y, $x + 76, $y);
            $pdf->SetXY($x, $y + 1.5);
            $pdf->SetFont('Helvetica', 'B', 9.5);
            $pdf->SetTextColor(29, 38, 43);
            $pdf->Cell(76, 5, pdf_texto($titulo), 0, 2);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(91, 103, 112);
            $pdf->Cell(76, 4.6, pdf_texto('Nombre, RUT y firma'), 0, 2);
        }

        // Comprobación
        $y += 24;
        pdf_qr($pdf, acta_url($a['codigo'], true), 22, $y, 30);
        $pdf->SetXY(58, $y + 1);
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->SetTextColor(29, 38, 43);
        $pdf->Cell(130, 5.4, pdf_texto('Comprueba esta acta'), 0, 2);
        $pdf->SetFont('Helvetica', '', 9.2);
        $pdf->SetTextColor(60, 70, 76);
        $pdf->MultiCell(130, 4.6, pdf_texto('Escanea el código o entra a la dirección de abajo. La organización confirma que los equipos llegaron con su código de seguimiento, el que recibió por correo.'), 0, 'L');
        $pdf->SetX(58);
        $pdf->SetFont('Courier', '', 8.5);
        $pdf->SetTextColor(21, 58, 43);
        $pdf->MultiCell(130, 4.4, acta_url($a['codigo'], true), 0, 'L');
        if ($v['firma_valida']) {
            $huella = firma_huella();
            $pdf->SetXY(58, $pdf->GetY() + 1.5);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetTextColor(29, 38, 43);
            $pdf->Cell(130, 4.2, pdf_texto('Firmada digitalmente por RenuevaTI · ' . FIRMA_ALGORITMO), 0, 2);
            $pdf->SetFont('Courier', '', 7);
            $pdf->SetTextColor(91, 103, 112);
            $pdf->Cell(130, 3.4, 'Huella de la clave: ' . substr($huella, 0, 39), 0, 2);
            $pdf->Cell(130, 3.4, str_repeat(' ', 20) . substr($huella, 40), 0, 2);
        }
        $pdf->SetXY(22, 272);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(91, 103, 112);
        $pdf->MultiCell(166, 4, pdf_texto('Esta acta no muestra quién donó los equipos ni los datos de contacto de la organización.'), 0, 'C');
    }
    return $pdf->Output('S');
}
