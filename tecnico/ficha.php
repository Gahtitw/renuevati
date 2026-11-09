<?php
/**
 * Ficha del equipo para el técnico — TE02a, TE02b, TE02c
 * Una sola página que muestra el paso activo según el estado del equipo.
 * Pasos: Diagnóstico → Borrado → Destino y salida
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_TECNICO]);

$equipo_id = (int)($_GET['equipo'] ?? 0);
if (!$equipo_id) {
    redirigir(BASE_URL . '/tecnico/cola.php');
}

$errores = [];

// --- Cargar datos del equipo ---
function cargar_equipo(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare("
        SELECT e.*, cat.nombre AS categoria, cat.guarda_datos,
               s.codigo AS sticker,
               ent.codigo AS entrega,
               u.nombres AS usuario_nombre, u.apellidos AS usuario_apellido
          FROM equipo e
          JOIN categoria cat ON cat.id = e.categoria_id
          JOIN entrega ent ON ent.id = e.entrega_id
          JOIN sticker s ON s.id = e.sticker_id
          LEFT JOIN usuario u ON u.id = ent.usuario_id
         WHERE e.id = ?
    ");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

$eq = cargar_equipo($pdo, $equipo_id);
if (!$eq) {
    set_flash('error', 'Equipo no encontrado.');
    redirigir(BASE_URL . '/tecnico/cola.php');
}

$estados_tecnico = ['por_diagnosticar', 'por_borrar', 'por_definir_destino',
                    'esperando_aprobacion', 'con_destino', 'finalizado'];
if (!in_array($eq['estado'], $estados_tecnico)) {
    set_flash('aviso', 'Este equipo no está disponible en la cola técnica (estado: ' . texto_estado_usuario($eq['estado']) . ').');
    redirigir(BASE_URL . '/tecnico/cola.php');
}

// Cargar diagnóstico si existe
$diagnostico = $pdo->prepare("SELECT * FROM diagnostico WHERE equipo_id = ? ORDER BY id DESC LIMIT 1");
$diagnostico->execute([$equipo_id]);
$diag = $diagnostico->fetch();

// Cargar borrado y certificado si existen
$borrado = $pdo->prepare("SELECT b.*, t.nombre AS tecnico_nombre FROM borrado b JOIN trabajador t ON t.id = b.tecnico_id WHERE b.equipo_id = ? ORDER BY b.id DESC LIMIT 1");
$borrado->execute([$equipo_id]);
$bor = $borrado->fetch();

$cert = $pdo->prepare("SELECT * FROM certificado WHERE equipo_id = ?");
$cert->execute([$equipo_id]);
$certificado = $cert->fetch();

// Cargar destino si existe
$destino_st = $pdo->prepare("SELECT * FROM destino WHERE equipo_id = ?");
$destino_st->execute([$equipo_id]);
$destino = $destino_st->fetch();

// Cargar parámetros
$ajuste_maximo   = (int) obtener_parametro($pdo, 'ajuste_maximo',  '20');
$monto_alto_valor = (int) obtener_parametro($pdo, 'monto_alto_valor', '300000');

// ============================================================
// POST: Guardar diagnóstico
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_diagnostico') {
    validar_csrf();

    $tiene_datos      = (int)(bool)($_POST['tiene_datos'] ?? 0);
    $cuenta_bloqueada = (int)(bool)($_POST['cuenta_bloqueada'] ?? 0);
    $estado_equipo    = $_POST['estado_equipo'] ?? '';
    $modelo           = trim($_POST['modelo'] ?? '');
    $cpu              = trim($_POST['cpu'] ?? '');
    $ram              = trim($_POST['ram'] ?? '');
    $disco            = trim($_POST['disco'] ?? '');
    $sistema          = trim($_POST['sistema'] ?? '');
    $falla            = trim($_POST['falla'] ?? '');

    if (!in_array($estado_equipo, ['funciona', 'se_puede_reparar', 'solo_reciclaje'])) {
        $errores[] = 'Selecciona el estado del equipo.';
    }
    if ($eq['estado'] !== ESTADO_POR_DIAGNOSTICAR) {
        $errores[] = 'Este equipo ya fue diagnosticado.';
    }

    if (empty($errores)) {
        // Comprobar reportes (RF-44) al diagnosticar
        $serie = $eq['serie_leida'] ?: $eq['serie_declarada'];
        $reporte_coincide = false;
        if ($serie) {
            $st_rep = $pdo->prepare("SELECT id FROM reporte WHERE serie_imei = ? AND estado = 'vigente' LIMIT 1");
            $st_rep->execute([$serie]);
            $reporte_coincide = (bool)$st_rep->fetchColumn();
        }

        try {
            $pdo->beginTransaction();

            // Guardar diagnóstico
            $pdo->prepare("
                INSERT INTO diagnostico
                       (equipo_id, tecnico_id, origen, modelo, cpu, ram, disco, sistema,
                        estado_equipo, falla, tiene_datos)
                VALUES (?, ?, 'manual', ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $equipo_id, $_SESSION['trabajador_id'],
                $modelo ?: null, $cpu ?: null, $ram ?: null, $disco ?: null,
                $sistema ?: null, $estado_equipo, $falla ?: null, $tiene_datos,
            ]);

            // Actualizar cuenta_bloqueada en el equipo
            $pdo->prepare("UPDATE equipo SET cuenta_bloqueada = ? WHERE id = ?")
                ->execute([$cuenta_bloqueada, $equipo_id]);

            $pdo->commit();

            // Si coincide con reporte → retener
            if ($reporte_coincide) {
                $st_r = $pdo->prepare("SELECT id FROM reporte WHERE serie_imei = ? AND estado='vigente' LIMIT 1");
                $st_r->execute([$serie]);
                $reporte_id = (int)$st_r->fetchColumn();

                cambiar_estado($pdo, $equipo_id, 'retener', 'trabajador', $_SESSION['trabajador_id']);
                $pdo->prepare("
                    INSERT INTO caso_retencion (equipo_id, reporte_id, motivo, retenido_por)
                    VALUES (?, ?, 'Coincidencia con equipo reportado (diagnóstico)', ?)
                ")->execute([$equipo_id, $reporte_id ?: null, $_SESSION['trabajador_id']]);
                set_flash('aviso', 'Equipo retenido automáticamente: coincide con un reporte vigente.');
            } else {
                // Transición según tiene_datos
                $accion = $tiene_datos ? 'guardar_diagnostico_con_datos' : 'guardar_diagnostico_sin_datos';
                cambiar_estado($pdo, $equipo_id, $accion, 'trabajador', $_SESSION['trabajador_id']);
                set_flash('exito', 'Diagnóstico guardado correctamente.');
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = 'Error: ' . $e->getMessage();
        }
        if (empty($errores)) {
            redirigir(BASE_URL . '/tecnico/ficha.php?equipo=' . $equipo_id);
        }
    }
}

// ============================================================
// POST: Guardar borrado y generar certificado
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_borrado') {
    validar_csrf();

    $metodo      = $_POST['metodo'] ?? '';
    $tecnica     = trim($_POST['tecnica'] ?? '');
    $herramienta = trim($_POST['herramienta'] ?? '');
    $resultado   = $_POST['resultado'] ?? '';

    if (!in_array($metodo, ['limpiar', 'purgar', 'destruir'])) {
        $errores[] = 'Selecciona el método NIST.';
    }
    if (!$tecnica) {
        $errores[] = 'Ingresa la técnica utilizada.';
    }
    if (!$herramienta) {
        $errores[] = 'Ingresa la herramienta utilizada.';
    }
    if (!in_array($resultado, ['completo', 'fallo'])) {
        $errores[] = 'Selecciona el resultado.';
    }
    if ($eq['estado'] !== ESTADO_POR_BORRAR) {
        $errores[] = 'Este equipo no está en estado Por borrar.';
    }
    // Si ya hubo un intento fallido, solo se permite Destruir
    $hubo_fallo = $pdo->prepare("SELECT COUNT(*) FROM borrado WHERE equipo_id = ? AND resultado = 'fallo'");
    $hubo_fallo->execute([$equipo_id]);
    if ($hubo_fallo->fetchColumn() > 0 && $metodo !== 'destruir') {
        $errores[] = 'El borrado anterior falló. Solo se permite el método Destruir.';
    }

    if (empty($errores)) {
        try {
            $pdo->beginTransaction();

            // Registrar borrado
            $pdo->prepare("
                INSERT INTO borrado (equipo_id, tecnico_id, metodo, tecnica, herramienta, resultado)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([
                $equipo_id, $_SESSION['trabajador_id'],
                $metodo, $tecnica, $herramienta, $resultado,
            ]);
            $borrado_id = (int)$pdo->lastInsertId();
            $pdo->commit();

            if ($resultado === 'completo') {
                // Generar certificado PDF
                $cod_cert = codigo_unico_certificado($pdo);
                $pdf_ruta = generar_pdf_certificado($pdo, $equipo_id, $borrado_id, $cod_cert, $eq, $bor ?? [
                    'metodo' => $metodo, 'tecnica' => $tecnica, 'herramienta' => $herramienta,
                ]);

                $pdo->prepare("
                    INSERT INTO certificado (codigo, equipo_id, borrado_id, pdf_ruta)
                    VALUES (?, ?, ?, ?)
                ")->execute([$cod_cert, $equipo_id, $borrado_id, $pdf_ruta]);

                cambiar_estado($pdo, $equipo_id, 'borrado_completo', 'trabajador', $_SESSION['trabajador_id']);

                // Aviso al dueño (RF-52): si tiene usuario, guardar en log
                $usuario_correo = $pdo->prepare("
                    SELECT u.correo FROM equipo e
                    JOIN entrega ent ON ent.id = e.entrega_id
                    JOIN usuario u ON u.id = ent.usuario_id
                    WHERE e.id = ?
                ");
                $usuario_correo->execute([$equipo_id]);
                $correo = $usuario_correo->fetchColumn();
                if ($correo) {
                    correo_dev($correo, 'Certificado de borrado emitido',
                        "Certificado: {$cod_cert}\nEquipo: {$eq['marca_modelo']}\nFecha: " . date('d/m/Y'));
                }

                set_flash('exito', "Borrado completo. Certificado generado: {$cod_cert}");

            } else {
                // Borrado falló: queda en por_borrar (no hay transición), solo se registra
                registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
                    'borrado_fallido', 'equipo', (string)$equipo_id);
                set_flash('aviso', 'Borrado fallido registrado. Solo se puede usar Destruir en el próximo intento.');
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = 'Error: ' . $e->getMessage();
        }
        if (empty($errores)) {
            redirigir(BASE_URL . '/tecnico/ficha.php?equipo=' . $equipo_id);
        }
    }
}

// ============================================================
// POST: Confirmar destino
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'confirmar_destino') {
    validar_csrf();

    $tipo_destino    = $_POST['tipo_destino'] ?? '';
    $precio_estimado = (int)str_replace(['.', ',', ' '], '', $_POST['precio_estimado'] ?? '0');
    $ajuste          = (int)($_POST['ajuste'] ?? 0);
    $motivo_ajuste   = trim($_POST['motivo_ajuste'] ?? '');
    $puntos_sugeridos = (int)($_POST['puntos_sugeridos'] ?? 0);
    $puntos_finales  = (int)($_POST['puntos_finales'] ?? 0);

    $destinos_validos = ['reacondicionar_donar', 'vender', 'reciclar'];
    if (!in_array($tipo_destino, $destinos_validos)) {
        $errores[] = 'Selecciona un destino válido.';
    }
    // Cuenta bloqueada o método Destruir → solo Reciclar
    if ($eq['cuenta_bloqueada'] && $tipo_destino !== 'reciclar') {
        $errores[] = 'La cuenta bloqueada obliga a elegir Reciclar.';
    }
    if ($bor && $bor['metodo'] === 'destruir' && $tipo_destino !== 'reciclar') {
        $errores[] = 'El método Destruir obliga a elegir Reciclar.';
    }
    // Donar no se vende
    if ($eq['modalidad'] === 'donar' && $tipo_destino === 'vender') {
        $errores[] = 'Esta entrega es modalidad Donar, no se puede vender.';
    }
    if ($eq['estado'] !== ESTADO_POR_DEFINIR_DESTINO) {
        $errores[] = 'El equipo no está en estado Por definir destino.';
    }

    if (empty($errores)) {
        // Calcular si necesita aprobación
        $necesita_aprobacion = false;
        $motivo_aprobacion   = null;
        if ($tipo_destino === 'vender' && $precio_estimado > $monto_alto_valor) {
            $necesita_aprobacion = true;
            $motivo_aprobacion   = 'alto_valor';
        }
        $porcentaje_ajuste = $puntos_sugeridos > 0 ? abs($ajuste / $puntos_sugeridos * 100) : 0;
        if ($porcentaje_ajuste > $ajuste_maximo) {
            $necesita_aprobacion = true;
            $motivo_aprobacion   = $motivo_aprobacion ?? 'ajuste';
        }

        try {
            $pdo->beginTransaction();

            // Guardar o actualizar destino
            $pdo->prepare("
                INSERT INTO destino
                       (equipo_id, tipo, estado_equipo, precio_estimado,
                        puntos_sugeridos, ajuste, motivo_ajuste, puntos_finales)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    tipo = VALUES(tipo), estado_equipo = VALUES(estado_equipo),
                    precio_estimado = VALUES(precio_estimado),
                    puntos_sugeridos = VALUES(puntos_sugeridos),
                    ajuste = VALUES(ajuste),
                    motivo_ajuste = VALUES(motivo_ajuste),
                    puntos_finales = VALUES(puntos_finales),
                    confirmado_por = NULL, confirmado_en = NULL
            ")->execute([
                $equipo_id,
                $tipo_destino,
                $diag['estado_equipo'] ?? 'funciona',
                $tipo_destino === 'vender' ? $precio_estimado : null,
                $puntos_sugeridos,
                $ajuste,
                $motivo_ajuste ?: null,
                $puntos_finales,
            ]);

            if ($necesita_aprobacion) {
                // Crear solicitud de aprobación
                $pdo->prepare("
                    INSERT INTO solicitud_aprobacion (equipo_id, motivo, pedida_por)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        motivo = VALUES(motivo), pedida_por = VALUES(pedida_por),
                        estado = 'pendiente', decidida_por = NULL, decidida_en = NULL
                ")->execute([$equipo_id, $motivo_aprobacion, $_SESSION['trabajador_id']]);

                $pdo->commit();
                cambiar_estado($pdo, $equipo_id, 'confirmar_destino_aprobacion',
                    'trabajador', $_SESSION['trabajador_id']);
                set_flash('aviso', 'Destino enviado a aprobación del supervisor.');
            } else {
                $pdo->prepare("
                    UPDATE destino SET confirmado_por = ?, confirmado_en = NOW() WHERE equipo_id = ?
                ")->execute([$_SESSION['trabajador_id'], $equipo_id]);
                $pdo->commit();
                cambiar_estado($pdo, $equipo_id, 'confirmar_destino_directo',
                    'trabajador', $_SESSION['trabajador_id']);
                set_flash('exito', 'Destino confirmado correctamente.');
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = 'Error: ' . $e->getMessage();
        }
        if (empty($errores)) {
            redirigir(BASE_URL . '/tecnico/ficha.php?equipo=' . $equipo_id);
        }
    }
}

// ============================================================
// POST: Cancelar aprobación
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cancelar_aprobacion') {
    validar_csrf();
    if ($eq['estado'] === ESTADO_ESPERANDO_APROBACION) {
        try {
            $pdo->prepare("
                UPDATE solicitud_aprobacion SET estado = 'cancelada' WHERE equipo_id = ? AND estado = 'pendiente'
            ")->execute([$equipo_id]);
            cambiar_estado($pdo, $equipo_id, 'cancelar', 'trabajador', $_SESSION['trabajador_id']);
            set_flash('aviso', 'Solicitud de aprobación cancelada. El equipo vuelve a Por definir destino.');
        } catch (Throwable $e) {
            set_flash('error', 'Error: ' . $e->getMessage());
        }
    }
    redirigir(BASE_URL . '/tecnico/ficha.php?equipo=' . $equipo_id);
}

// ============================================================
// POST: Marcar salida
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'marcar_salida') {
    validar_csrf();
    $tipo_salida = $_POST['tipo_salida'] ?? '';
    if (!in_array($tipo_salida, ['donado', 'vendido', 'reciclado'])) {
        $errores[] = 'Selecciona el tipo de salida.';
    }
    if ($eq['estado'] !== ESTADO_CON_DESTINO) {
        $errores[] = 'El equipo no está en estado Con destino.';
    }
    if (empty($errores)) {
        try {
            $pdo->prepare("
                UPDATE destino SET salida = ?, salida_en = NOW() WHERE equipo_id = ?
            ")->execute([$tipo_salida, $equipo_id]);
            cambiar_estado($pdo, $equipo_id, 'marcar_salida', 'trabajador', $_SESSION['trabajador_id']);
            set_flash('exito', 'Equipo marcado como ' . $tipo_salida . '. Proceso finalizado.');
            redirigir(BASE_URL . '/tecnico/cola.php');
        } catch (Throwable $e) {
            $errores[] = 'Error: ' . $e->getMessage();
        }
    }
}

// ============================================================
// Función: generar PDF del certificado
// ============================================================
function generar_pdf_certificado(PDO $pdo, int $equipo_id, int $borrado_id, string $codigo, array $eq, array $bor_datos): string
{
    require_once ROOT . '/libs/fpdf/fpdf.php';
    require_once ROOT . '/libs/phpqrcode/qrlib.php';

    $dir_certs = ROOT . '/storage/certificados';
    if (!is_dir($dir_certs)) {
        mkdir($dir_certs, 0755, true);
    }

    // Generar QR temporal
    $url_verificar = BASE_URL . '/publico/verificar.php?codigo=' . urlencode($codigo);
    $qr_tmp = sys_get_temp_dir() . '/cert_qr_' . $equipo_id . '.png';
    QRcode::png($url_verificar, $qr_tmp, QR_ECLEVEL_M, 4, 2);

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 16);

    // Encabezado
    $pdf->SetFillColor(58, 122, 86); // --verde
    $pdf->Rect(0, 0, 210, 20, 'F');
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetXY(15, 5);
    $pdf->Cell(0, 10, 'RenuevaTI · Certificado de Borrado Seguro', 0, 1, 'L');

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetXY(15, 28);

    // Código del certificado
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->Cell(0, 8, 'Codigo: ' . $codigo, 0, 1, 'L');

    $pdf->SetFont('Arial', '', 11);
    $pdf->SetX(15);
    $pdf->Cell(0, 7, 'Fecha de borrado: ' . date('d/m/Y'), 0, 1, 'L');

    // Datos del equipo
    $pdf->Ln(4);
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->SetX(15);
    $pdf->Cell(0, 7, 'Datos del equipo', 0, 1, 'L');
    $pdf->SetFont('Arial', '', 10);

    $fields = [
        'Equipo'    => $eq['categoria'] . ($eq['marca_modelo'] ? ' · ' . $eq['marca_modelo'] : ''),
        'N de serie' => $eq['serie_leida'] ?: ($eq['serie_declarada'] ?: '—'),
        'Metodo (NIST SP 800-88 Rev. 2)' => ucfirst($bor_datos['metodo'] ?? ''),
        'Tecnica'   => $bor_datos['tecnica'] ?? '',
        'Herramienta' => $bor_datos['herramienta'] ?? '',
    ];
    foreach ($fields as $k => $v) {
        $pdf->SetX(15);
        $pdf->Cell(60, 6, $k . ':', 0, 0, 'L');
        $pdf->Cell(0, 6, $v, 0, 1, 'L');
    }

    // Técnico
    $t = $pdo->prepare("SELECT nombre FROM trabajador WHERE id = ?");
    $t->execute([$_SESSION['trabajador_id']]);
    $nombre_tec = $t->fetchColumn();
    $pdf->SetX(15);
    $pdf->Cell(60, 6, 'Tecnico:', 0, 0, 'L');
    $pdf->Cell(0, 6, $nombre_tec, 0, 1, 'L');

    // Nota de privacidad
    $pdf->Ln(4);
    $pdf->SetFont('Arial', 'I', 9);
    $pdf->SetX(15);
    $pdf->Cell(0, 5, 'No mostramos datos del dueno. Verificacion publica en: ' . BASE_URL . '/publico/verificar.php', 0, 1, 'L');

    // QR a la derecha
    if (file_exists($qr_tmp)) {
        $pdf->Image($qr_tmp, 155, 30, 40, 40);
        @unlink($qr_tmp);
    }

    $nombre_pdf = 'cert_' . $codigo . '.pdf';
    $ruta_completa = $dir_certs . '/' . $nombre_pdf;
    $pdf->Output('F', $ruta_completa);

    return 'storage/certificados/' . $nombre_pdf;
}

// Cargar tabla de puntos para el paso de destino
$tabla_pts = $pdo->query("
    SELECT tp.categoria_id, tp.estado_equipo, tp.puntos, cat.nombre AS cat_nombre
      FROM tabla_puntos tp
      JOIN categoria cat ON cat.id = tp.categoria_id
")->fetchAll();
$pts_map = [];
foreach ($tabla_pts as $row) {
    $pts_map[$row['categoria_id']][$row['estado_equipo']] = $row['puntos'];
}

// Puntos sugeridos para este equipo según su categoría y estado del equipo (del diagnóstico)
$estado_eq_diag = $diag['estado_equipo'] ?? 'funciona';
$puntos_sugeridos_calc = $pts_map[$eq['categoria_id']][$estado_eq_diag] ?? 0;

// Historial de este equipo
$historial = $pdo->prepare("
    SELECT h.estado_anterior, h.estado_nuevo, h.creado_en,
           COALESCE(t.nombre, u.nombres) AS actor
      FROM historial_estado h
      LEFT JOIN trabajador t ON t.id = h.trabajador_id
      LEFT JOIN usuario u ON u.id = h.usuario_id
     WHERE h.equipo_id = ?
     ORDER BY h.id ASC
");
$historial->execute([$equipo_id]);
$hist = $historial->fetchAll();

$titulo = 'Ficha equipo · ' . ($eq['marca_modelo'] ?: $eq['categoria']);
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header">
  <div>
    <a href="<?= BASE_URL ?>/tecnico/cola.php" class="breadcrumb-link">← Cola de trabajo</a>
    <h1><?= h($eq['marca_modelo'] ?: $eq['categoria']) ?></h1>
    <p class="texto-sm texto-suave" style="margin-top:4px">
      <?= h($eq['sticker']) ?> · <?= h($eq['entrega']) ?>
      <?= $eq['cuenta_bloqueada'] ? ' · <span class="badge badge-rojo">Cuenta bloqueada → solo Reciclar</span>' : '' ?>
    </p>
  </div>
  <span class="badge <?= in_array($eq['estado'], ['por_diagnosticar','por_borrar','por_definir_destino']) ? 'badge-verde' : 'badge-naranja' ?>">
    <?= h(texto_estado_usuario($eq['estado'])) ?>
  </span>
</div>

<!-- Indicador de pasos -->
<?php
$paso_actual = match($eq['estado']) {
    'por_diagnosticar'    => 1,
    'por_borrar'          => 2,
    'por_definir_destino',
    'esperando_aprobacion' => 3,
    'con_destino',
    'finalizado'           => 4,
    default => 0,
};
?>
<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:20px">
  <?php $pasos_nombres = ['1' => 'Diagnóstico', '2' => 'Borrado', '3' => 'Destino']; ?>
  <?php foreach ($pasos_nombres as $n => $nombre): ?>
    <?php $activo = $paso_actual == $n; $listo = $paso_actual > $n; ?>
    <div style="display:flex;align-items:center;gap:6px">
      <div style="width:28px;height:28px;border-radius:50%;border:2px solid var(--verde);
                  background:<?= $listo || $activo ? 'var(--verde)' : 'transparent' ?>;
                  color:<?= $listo || $activo ? '#fff' : 'var(--texto-suave)' ?>;
                  display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700">
        <?= $listo ? '✓' : $n ?>
      </div>
      <span class="<?= $activo ? '' : 'texto-suave' ?> texto-sm" style="font-weight:<?= $activo ? '600' : '400' ?>">
        <?= $nombre ?>
      </span>
    </div>
    <?php if ($n < 3): ?>
      <div style="width:32px;height:2px;background:var(--borde)"></div>
    <?php endif; ?>
  <?php endforeach; ?>
</div>

<div class="grid-2" style="gap:24px;align-items:start">

<!-- Panel izquierdo: pasos -->
<div class="col" style="gap:16px">

  <?php /* ===================== PASO 1: DIAGNÓSTICO ===================== */ ?>
  <div class="card <?= $eq['estado'] !== ESTADO_POR_DIAGNOSTICAR && $paso_actual >= 1 ? '' : '' ?>">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <h2>1. Diagnóstico</h2>
      <?php if ($diag): ?>
        <span class="badge badge-verde">✓ Guardado</span>
      <?php endif; ?>
    </div>

    <?php if ($diag): ?>
      <!-- Resumen del diagnóstico -->
      <dl class="dl-lista" style="margin-bottom:0">
        <dt>Modelo</dt><dd><?= h($diag['modelo'] ?? $eq['marca_modelo'] ?? '—') ?></dd>
        <dt>Estado</dt><dd><?= h(str_replace('_', ' ', ucfirst($diag['estado_equipo']))) ?></dd>
        <?php if ($diag['ram']): ?><dt>RAM</dt><dd><?= h($diag['ram']) ?></dd><?php endif; ?>
        <?php if ($diag['disco']): ?><dt>Disco</dt><dd><?= h($diag['disco']) ?></dd><?php endif; ?>
        <dt>Tiene datos</dt><dd><?= $diag['tiene_datos'] ? 'Sí' : 'No' ?></dd>
        <dt>Cuenta bloqueada</dt><dd><?= $eq['cuenta_bloqueada'] ? 'Sí' : 'No' ?></dd>
      </dl>
    <?php elseif ($eq['estado'] === ESTADO_POR_DIAGNOSTICAR): ?>
      <!-- Formulario de diagnóstico -->
      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="guardar_diagnostico">

        <div class="grid-2" style="gap:12px">
          <div class="form-grupo">
            <label for="modelo">Modelo</label>
            <input type="text" id="modelo" name="modelo" class="campo"
                   value="<?= h($eq['marca_modelo'] ?? '') ?>" placeholder="Ej. HP Pavilion 14">
          </div>
          <div class="form-grupo">
            <label for="cpu">Procesador</label>
            <input type="text" id="cpu" name="cpu" class="campo" placeholder="Ej. Intel i5">
          </div>
          <div class="form-grupo">
            <label for="ram">RAM</label>
            <input type="text" id="ram" name="ram" class="campo" placeholder="Ej. 8 GB">
          </div>
          <div class="form-grupo">
            <label for="disco">Disco</label>
            <input type="text" id="disco" name="disco" class="campo" placeholder="Ej. SSD 256 GB">
          </div>
        </div>

        <div class="form-grupo">
          <label>Estado del equipo</label>
          <div class="col" style="gap:8px">
            <?php $estados_eq = ['funciona' => 'Funciona', 'se_puede_reparar' => 'Se puede reparar', 'solo_reciclaje' => 'Solo reciclaje']; ?>
            <?php foreach ($estados_eq as $val => $lbl): ?>
              <label class="opt">
                <input type="radio" name="estado_equipo" value="<?= $val ?>" required>
                <span><?= $lbl ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-grupo">
          <label for="falla">Falla observada <span class="form-ayuda">(opcional)</span></label>
          <input type="text" id="falla" name="falla" class="campo" placeholder="Describe si hay alguna falla">
        </div>

        <div class="form-grupo">
          <label>¿Tiene disco o memoria con datos?</label>
          <div class="col" style="gap:8px">
            <label class="opt">
              <input type="radio" name="tiene_datos" value="1" required id="td_si">
              <span><strong>Sí</strong> <span class="texto-sm texto-suave">— pasa a borrado</span></span>
            </label>
            <label class="opt">
              <input type="radio" name="tiene_datos" value="0" id="td_no">
              <span><strong>No</strong> <span class="texto-sm texto-suave">— se salta el borrado</span></span>
            </label>
          </div>
        </div>

        <div class="form-grupo">
          <label>¿Cuenta bloqueada (iCloud o Google)?</label>
          <div style="display:flex;gap:12px;flex-wrap:wrap">
            <label class="opt" style="flex:1">
              <input type="radio" name="cuenta_bloqueada" value="0" required checked>
              <span>No</span>
            </label>
            <label class="opt" style="flex:1">
              <input type="radio" name="cuenta_bloqueada" value="1">
              <span>Sí <span class="texto-sm texto-suave">— destino solo Reciclar</span></span>
            </label>
          </div>
        </div>

        <p class="texto-sm texto-suave" style="margin-bottom:8px">Al guardar, la serie se compara de nuevo con los reportes vigentes.</p>
        <button type="submit" class="btn btn-verde">Guardar diagnóstico</button>
      </form>
    <?php else: ?>
      <p class="texto-suave texto-sm">Se habilita al recibir el equipo con categoría que guarda datos.</p>
    <?php endif; ?>
  </div>

  <?php /* ===================== PASO 2: BORRADO ===================== */ ?>
  <?php $paso2_activo = $eq['estado'] === ESTADO_POR_BORRAR; ?>
  <?php $paso2_listo  = in_array($eq['estado'], ['por_definir_destino','esperando_aprobacion','con_destino','finalizado']) && $bor; ?>
  <?php $hubo_fallo_borrado = $bor && $bor['resultado'] === 'fallo'; ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <h2>2. Borrado de datos</h2>
      <?php if ($certificado): ?>
        <span class="badge badge-verde">✓ Certificado <?= h($certificado['codigo']) ?></span>
      <?php elseif ($bor && $bor['resultado'] === 'fallo'): ?>
        <span class="badge badge-rojo">Falló · solo Destruir</span>
      <?php endif; ?>
    </div>

    <?php if (!$diag && !$paso2_activo): ?>
      <p class="texto-suave texto-sm">Se habilita al guardar el diagnóstico.</p>
    <?php elseif (!$eq['guarda_datos'] && !$paso2_activo): ?>
      <p class="texto-suave texto-sm">Esta categoría no guarda datos, se salta el borrado.</p>
    <?php elseif ($certificado): ?>
      <dl class="dl-lista" style="margin-bottom:8px">
        <dt>Método</dt><dd><?= h(ucfirst($bor['metodo'])) ?></dd>
        <dt>Técnica</dt><dd><?= h($bor['tecnica']) ?></dd>
        <dt>Herramienta</dt><dd><?= h($bor['herramienta']) ?></dd>
        <dt>Resultado</dt><dd><span class="badge badge-verde">Completo</span></dd>
      </dl>
      <a href="<?= BASE_URL ?>/tecnico/descargar-certificado.php?equipo=<?= $equipo_id ?>"
         class="btn btn-borde btn-sm" target="_blank">Descargar PDF</a>
    <?php elseif ($paso2_activo): ?>
      <?php if ($hubo_fallo_borrado): ?>
        <div class="alerta alerta-aviso" style="margin-bottom:12px">
          <span class="alerta-icono">⚠</span>
          <span>El intento anterior falló. Solo se permite el método <strong>Destruir</strong>.</span>
        </div>
      <?php endif; ?>
      <p class="texto-sm texto-suave" style="margin-bottom:12px">NIST SP 800-88 Rev. 2</p>
      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="guardar_borrado">

        <div class="form-grupo">
          <label>Método</label>
          <div class="col" style="gap:8px">
            <?php $metodos = ['limpiar' => ['Limpiar', 'Sobrescribe lo que el usuario puede ver.'], 'purgar' => ['Purgar', 'Recuperar los datos no es posible ni en laboratorio.'], 'destruir' => ['Destruir', 'Destrucción física. Destino: solo Reciclar.']]; ?>
            <?php foreach ($metodos as $mv => [$ml, $mdesc]): ?>
              <label class="opt <?= $hubo_fallo_borrado && $mv !== 'destruir' ? 'disabled' : '' ?>">
                <input type="radio" name="metodo" value="<?= $mv ?>" required
                       <?= $hubo_fallo_borrado && $mv !== 'destruir' ? 'disabled' : '' ?>
                       <?= $mv === 'destruir' && $hubo_fallo_borrado ? 'checked' : '' ?>>
                <span>
                  <strong><?= $ml ?></strong><br>
                  <span class="texto-sm texto-suave"><?= $mdesc ?></span>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="grid-2" style="gap:12px">
          <div class="form-grupo">
            <label for="tecnica">Técnica</label>
            <input type="text" id="tecnica" name="tecnica" class="campo" required
                   placeholder="Ej. sobrescritura, borrado criptográfico">
          </div>
          <div class="form-grupo">
            <label for="herramienta">Herramienta</label>
            <input type="text" id="herramienta" name="herramienta" class="campo" required
                   placeholder="Ej. Eraser 6.2, shred">
          </div>
        </div>

        <div class="form-grupo">
          <label>Resultado</label>
          <div style="display:flex;gap:12px;flex-wrap:wrap">
            <label class="opt" style="flex:1">
              <input type="radio" name="resultado" value="completo" required>
              <span><strong>Completo</strong> <span class="texto-sm texto-suave">— genera certificado</span></span>
            </label>
            <label class="opt" style="flex:1">
              <input type="radio" name="resultado" value="fallo">
              <span><strong>Falló</strong> <span class="texto-sm texto-suave">— solo queda Destruir</span></span>
            </label>
          </div>
        </div>

        <button type="submit" class="btn btn-verde">Guardar y generar certificado</button>
      </form>
    <?php else: ?>
      <p class="texto-suave texto-sm">Se habilita al guardar el diagnóstico.</p>
    <?php endif; ?>
  </div>

  <?php /* ===================== PASO 3: DESTINO ===================== */ ?>
  <?php $paso3_activo = $eq['estado'] === ESTADO_POR_DEFINIR_DESTINO; ?>
  <?php $solo_reciclar = $eq['cuenta_bloqueada'] || ($bor && $bor['metodo'] === 'destruir'); ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <h2>3. Destino</h2>
      <?php if ($destino && in_array($eq['estado'], ['con_destino','esperando_aprobacion','finalizado'])): ?>
        <span class="badge badge-verde">
          <?= h(str_replace('_', ' ', ucfirst($destino['tipo']))) ?>
          <?= $destino['salida'] ? '· ✓ ' . h(ucfirst($destino['salida'])) : '' ?>
        </span>
      <?php endif; ?>
    </div>

    <?php if ($eq['estado'] === ESTADO_ESPERANDO_APROBACION): ?>
      <div class="alerta alerta-aviso" style="margin-bottom:12px">
        <span class="alerta-icono">⏳</span>
        <span>Solicitud enviada al supervisor. Esperando aprobación.</span>
      </div>
      <dl class="dl-lista" style="margin-bottom:12px">
        <dt>Destino propuesto</dt><dd><?= h(str_replace('_', ' ', ucfirst($destino['tipo'] ?? ''))) ?></dd>
        <?php if ($destino['precio_estimado']): ?>
          <dt>Precio estimado</dt><dd>$<?= h(number_format($destino['precio_estimado'], 0, ',', '.')) ?></dd>
        <?php endif; ?>
        <dt>Puntos finales</dt><dd><?= $destino['puntos_finales'] ?? 0 ?></dd>
      </dl>
      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="cancelar_aprobacion">
        <button type="submit" class="btn btn-borde btn-sm"
                onclick="return confirm('¿Cancelar la solicitud?')">Cancelar solicitud</button>
      </form>

    <?php elseif ($eq['estado'] === ESTADO_CON_DESTINO): ?>
      <dl class="dl-lista" style="margin-bottom:12px">
        <dt>Destino</dt><dd><?= h(str_replace('_', ' ', ucfirst($destino['tipo'] ?? ''))) ?></dd>
        <?php if ($destino['precio_estimado']): ?>
          <dt>Precio estimado</dt><dd>$<?= h(number_format($destino['precio_estimado'], 0, ',', '.')) ?></dd>
        <?php endif; ?>
      </dl>
      <p class="texto-sm texto-suave" style="margin-bottom:12px">Cuando el equipo salga físicamente del local:</p>
      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="marcar_salida">
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <?php $salidas = ['donado' => 'Donado', 'vendido' => 'Vendido', 'reciclado' => 'Reciclado']; ?>
          <?php foreach ($salidas as $sv => $sl): ?>
            <label class="opt" style="flex:1">
              <input type="radio" name="tipo_salida" value="<?= $sv ?>" required>
              <span><?= $sl ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-verde" style="margin-top:12px">Marcar salida → Finalizado</button>
      </form>

    <?php elseif ($eq['estado'] === ESTADO_FINALIZADO): ?>
      <dl class="dl-lista">
        <dt>Destino</dt><dd><?= h(str_replace('_', ' ', ucfirst($destino['tipo'] ?? ''))) ?></dd>
        <dt>Salida</dt><dd><?= h(ucfirst($destino['salida'] ?? '—')) ?></dd>
        <dt>Fecha salida</dt><dd><?= $destino['salida_en'] ? h(date('d/m/Y', strtotime($destino['salida_en']))) : '—' ?></dd>
      </dl>

    <?php elseif ($paso3_activo): ?>
      <?php if ($solo_reciclar): ?>
        <div class="alerta alerta-aviso" style="margin-bottom:12px">
          <span class="alerta-icono">⚠</span>
          <span>Cuenta bloqueada o disco destruido: solo se puede elegir Reciclar.</span>
        </div>
      <?php endif; ?>

      <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="accion" value="confirmar_destino">
        <input type="hidden" name="puntos_sugeridos" value="<?= $puntos_sugeridos_calc ?>">

        <div class="form-grupo">
          <label>Destino</label>
          <div class="col" style="gap:8px">
            <?php
            $destinos_opts = [
                'reacondicionar_donar' => ['Reacondicionar y donar', 'A quien más lo necesite'],
                'vender'               => ['Vender reacondicionado', 'No disponible si la entrega es Donar'],
                'reciclar'             => ['Reciclar', 'Materiales'],
            ];
            foreach ($destinos_opts as $dv => [$dl, $ddesc]):
                $disabled = ($dv === 'vender' && $eq['modalidad'] === 'donar')
                         || ($solo_reciclar && $dv !== 'reciclar');
            ?>
              <label class="opt <?= $disabled ? '' : '' ?>" style="<?= $disabled ? 'opacity:.5' : '' ?>">
                <input type="radio" name="tipo_destino" value="<?= $dv ?>"
                       <?= $destino && $destino['tipo'] === $dv ? 'checked' : '' ?>
                       <?= $disabled ? 'disabled' : '' ?>
                       <?= $solo_reciclar && $dv === 'reciclar' ? 'checked' : '' ?>>
                <span>
                  <strong><?= $dl ?></strong><br>
                  <span class="texto-sm texto-suave"><?= $ddesc ?></span>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div id="campo-precio" style="display:none">
          <div class="form-grupo">
            <label for="precio_estimado">Precio estimado (CLP)</label>
            <input type="text" id="precio_estimado" name="precio_estimado" class="campo"
                   placeholder="Ej. 150000" value="<?= $destino['precio_estimado'] ?? '' ?>">
            <span class="form-ayuda">Sobre $<?= number_format($monto_alto_valor, 0, ',', '.') ?> requiere aprobación del supervisor.</span>
          </div>
        </div>

        <?php if ($puntos_sugeridos_calc > 0): ?>
          <div class="form-grupo">
            <label>Puntos <span class="form-ayuda">(sugeridos según categoría y estado)</span></label>
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
              <div style="background:var(--fondo);padding:8px 16px;border-radius:8px;text-align:center">
                <div class="texto-sm texto-suave">Sugeridos</div>
                <div style="font-size:1.3rem;font-weight:700"><?= number_format($puntos_sugeridos_calc, 0, ',', '.') ?></div>
              </div>
              <div class="form-grupo" style="max-width:120px;margin:0">
                <label for="ajuste">Ajuste</label>
                <input type="number" id="ajuste" name="ajuste" class="campo"
                       value="<?= $destino['ajuste'] ?? 0 ?>" placeholder="0">
              </div>
              <div>
                <div class="texto-sm texto-suave">Finales</div>
                <div style="font-size:1.1rem;font-weight:700" id="puntos-finales">
                  <?= number_format($puntos_sugeridos_calc + ($destino['ajuste'] ?? 0), 0, ',', '.') ?>
                </div>
                <input type="hidden" name="puntos_finales" id="pts-fin-hidden"
                       value="<?= $puntos_sugeridos_calc + ($destino['ajuste'] ?? 0) ?>">
              </div>
            </div>
            <span class="form-ayuda">Ajuste de más de ±<?= $ajuste_maximo ?>% requiere aprobación del supervisor.</span>
          </div>

          <div class="form-grupo" id="campo-motivo-ajuste" style="display:none">
            <label for="motivo_ajuste">Motivo del ajuste</label>
            <input type="text" id="motivo_ajuste" name="motivo_ajuste" class="campo"
                   placeholder="Ej. incluye SSD nuevo, falta cargador">
          </div>
        <?php else: ?>
          <input type="hidden" name="puntos_finales" value="0">
          <input type="hidden" name="ajuste" value="0">
        <?php endif; ?>

        <p class="texto-sm texto-suave" style="margin-top:4px;margin-bottom:12px">
          Sobre ±<?= $ajuste_maximo ?>% del sugerido o precio alto valor, lo aprueba el supervisor.
        </p>
        <button type="submit" class="btn btn-verde">Confirmar destino</button>
      </form>

    <?php else: ?>
      <p class="texto-suave texto-sm">
        <?= $eq['guarda_datos'] ? 'Se habilita después del borrado.' : 'Se habilita al guardar el diagnóstico.' ?>
      </p>
    <?php endif; ?>
  </div>

</div><!-- /col izquierdo -->

<!-- Panel derecho: datos + historial -->
<div class="col" style="gap:16px">
  <div class="card" style="background:var(--fondo)">
    <h3 style="margin-bottom:12px">Datos del equipo</h3>
    <dl class="dl-lista">
      <dt>Categoría</dt><dd><?= h($eq['categoria']) ?></dd>
      <dt>Sticker</dt><dd><code><?= h($eq['sticker']) ?></code></dd>
      <dt>Entrega</dt><dd><?= h($eq['entrega']) ?></dd>
      <dt>Dueño</dt><dd><?= $eq['usuario_nombre'] ? h($eq['usuario_nombre'] . ' ' . $eq['usuario_apellido']) : 'Anónimo' ?></dd>
      <dt>Serie declarada</dt><dd><code><?= h($eq['serie_declarada'] ?: '—') ?></code></dd>
      <dt>Serie leída</dt><dd><code><?= h($eq['serie_leida'] ?: '—') ?></code></dd>
      <?php if ($eq['peso_kg']): ?>
        <dt>Peso</dt><dd><?= h(number_format((float)$eq['peso_kg'], 2, ',', '.')) ?> kg</dd>
      <?php endif; ?>
    </dl>
  </div>

  <?php if ($certificado): ?>
  <div class="card" style="border:1px solid var(--verde)">
    <h3 style="margin-bottom:8px">Certificado de borrado</h3>
    <p class="texto-sm"><strong><?= h($certificado['codigo']) ?></strong></p>
    <p class="texto-sm texto-suave"><?= h(date('d/m/Y H:i', strtotime($certificado['emitido_en']))) ?></p>
    <div style="margin-top:8px">
      <a href="<?= BASE_URL ?>/tecnico/descargar-certificado.php?equipo=<?= $equipo_id ?>"
         class="btn btn-borde btn-sm" target="_blank">Descargar PDF</a>
      <a href="<?= BASE_URL ?>/publico/verificar.php?codigo=<?= urlencode($certificado['codigo']) ?>"
         class="btn btn-borde btn-sm" target="_blank">Verificar</a>
    </div>
  </div>
  <?php endif; ?>

  <div class="card" style="background:var(--fondo)">
    <h3 style="margin-bottom:12px">Registro de este equipo</h3>
    <?php if (empty($hist)): ?>
      <p class="texto-suave texto-sm">Sin historial.</p>
    <?php else: ?>
      <div class="col" style="gap:0">
        <?php foreach ($hist as $h_row): ?>
          <div class="texto-sm" style="padding:6px 0;border-bottom:1px solid var(--borde)">
            <span style="font-weight:600">
              <?= h(texto_estado_usuario($h_row['estado_nuevo'])) ?>
            </span>
            <?= $h_row['actor'] ? '· ' . h($h_row['actor']) : '' ?>
            <br>
            <span class="texto-suave"><?= h(date('d/m/Y H:i', strtotime($h_row['creado_en']))) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

</div><!-- /grid -->

<script>
(function() {
    // Mostrar campo precio cuando destino = vender
    const radios = document.querySelectorAll('[name="tipo_destino"]');
    const campoPrecio = document.getElementById('campo-precio');
    if (campoPrecio) {
        radios.forEach(r => r.addEventListener('change', () => {
            campoPrecio.style.display = r.value === 'vender' ? '' : 'none';
        }));
    }

    // Calcular puntos finales en tiempo real
    const ajusteInput = document.getElementById('ajuste');
    const ptsFinales  = document.getElementById('puntos-finales');
    const ptsFin      = document.getElementById('pts-fin-hidden');
    const sugeridos   = <?= $puntos_sugeridos_calc ?>;
    const ajusteMax   = <?= $ajuste_maximo ?>;
    const motCampo    = document.getElementById('campo-motivo-ajuste');

    if (ajusteInput && ptsFinales) {
        ajusteInput.addEventListener('input', () => {
            const aj = parseInt(ajusteInput.value) || 0;
            const fin = sugeridos + aj;
            ptsFinales.textContent = fin.toLocaleString('es-CL');
            if (ptsFin) ptsFin.value = fin;
            const pct = sugeridos > 0 ? Math.abs(aj / sugeridos * 100) : 0;
            if (motCampo) motCampo.style.display = pct > ajusteMax ? '' : 'none';
        });
    }
})();
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
