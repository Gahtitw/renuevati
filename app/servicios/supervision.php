<?php
// -- Lo que decide el supervisor: aprobaciones y equipos retenidos.
/**
 * Supervisión (RF-59 a RF-61): aprobar o rechazar las solicitudes de los
 * técnicos y resolver los equipos retenidos.
 *
 * Dos reglas que no dependen de la pantalla:
 * - nadie aprueba ni rechaza una solicitud que pidió él mismo;
 * - al dueño nunca se le dice por qué se retuvo su equipo (RNF-08).
 */

const INSTITUCIONES = ['carabineros' => 'Carabineros de Chile', 'pdi' => 'Policía de Investigaciones (PDI)'];

// ---------------------------------------------------------------------------
// Solicitudes de aprobación (RF-61)
// ---------------------------------------------------------------------------

const SQL_SOLICITUD_APROBACION = "
    SELECT sa.id, sa.equipo_id, sa.motivo, sa.pedida_por, sa.pedida_en, sa.estado, sa.comentario, sa.decidida_en,
           t.nombre AS pedida_por_nombre, t.correo AS pedida_por_correo, t2.nombre AS decidida_por_nombre,
           q.marca_modelo, q.modalidad, q.peso_kg, cat.nombre AS categoria, cat.guarda_datos, cat.material_kg, s.codigo AS sticker,
           d.tipo, d.estado_equipo, d.precio_estimado, d.costo_reparacion, d.fondo_pedido + d.fondo_comun AS fondo, pe.organizacion AS pedido, d.motivo_pedido, d.puntos_sugeridos, d.ajuste, d.motivo_ajuste, d.puntos_finales
      FROM solicitud_aprobacion sa
      JOIN trabajador t ON t.id = sa.pedida_por
      LEFT JOIN trabajador t2 ON t2.id = sa.decidida_por
      JOIN equipo q ON q.id = sa.equipo_id
      JOIN categoria cat ON cat.id = q.categoria_id
      LEFT JOIN sticker s ON s.id = q.sticker_id
      LEFT JOIN destino d ON d.equipo_id = q.id
      LEFT JOIN pedido pe ON pe.id = d.pedido_id";

/** Solicitudes que esperan respuesta, las más antiguas primero. */
function aprobaciones_pendientes(): array
{
    return bd_filas(SQL_SOLICITUD_APROBACION . " WHERE sa.estado = 'pendiente' AND q.estado = 'esperando_aprobacion' ORDER BY sa.pedida_en, sa.id");
}

function aprobaciones_pendientes_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM solicitud_aprobacion sa JOIN equipo q ON q.id = sa.equipo_id
                            WHERE sa.estado = 'pendiente' AND q.estado = 'esperando_aprobacion'");
}

/** Últimas solicitudes ya respondidas o canceladas. */
function aprobaciones_resueltas(int $limite = 15): array
{
    $limite = max(1, min(100, $limite));
    return bd_filas(SQL_SOLICITUD_APROBACION . " WHERE sa.estado <> 'pendiente' ORDER BY sa.decidida_en DESC, sa.id DESC LIMIT {$limite}");
}

/** La cuenta que haría RenuevaTI con el destino que se propone. */
function aprobacion_cuenta(array $s): array
{
    return eco_cuenta(['tipo' => $s['tipo'], 'precio' => (int) $s['precio_estimado'], 'reparacion' => (int) $s['costo_reparacion'] - (int) $s['fondo'],
        'puntos' => (int) $s['puntos_finales'], 'guarda_datos' => $s['guarda_datos'], 'peso_kg' => $s['peso_kg'], 'material_kg' => $s['material_kg']]);
}

/** Resumen de lo que se pide: "Ajuste +40 % (3.000 → 4.200)", "Vender: precio $650.000 (alto valor)" o "Donar: RenuevaTI pierde $12.000". */
function aprobacion_resumen(array $s): string
{
    if ($s['motivo'] === 'alto_valor') {
        return DESTINOS[$s['tipo']][0] . ': precio estimado $' . numero_cl((int) $s['precio_estimado']) . ' (alto valor)';
    }
    if ($s['motivo'] === 'perdida') {
        return DESTINOS[$s['tipo']][0] . ': RenuevaTI quedaría perdiendo $' . numero_cl(abs(min(0, aprobacion_cuenta($s)['queda'])));
    }
    $sugeridos = (int) $s['puntos_sugeridos'];
    $ajuste = (int) $s['ajuste'];
    $cambio = $sugeridos > 0 ? ($ajuste > 0 ? '+' : '−') . (int) round(abs($ajuste) / $sugeridos * 100) . ' %' : ($ajuste > 0 ? '+' : '−') . numero_cl(abs($ajuste)) . ' puntos';
    return 'Ajuste ' . $cambio . ' (' . numero_cl($sugeridos) . ' → ' . numero_cl((int) $s['puntos_finales']) . ' puntos)';
}

/**
 * Aprueba o rechaza una solicitud.
 * - Aprobar: el equipo pasa a Con destino y, si corresponde, se suman los puntos al dueño.
 * - Rechazar: vuelve a Por definir destino con el comentario, que es obligatorio.
 * Devuelve un mensaje de error o null.
 */
function aprobacion_decidir(int $solicitud_id, bool $aprobar, string $comentario, array $supervisor): ?string
{
    $comentario = texto_limpio($comentario);
    if (mb_strlen($comentario) > 255) {
        return 'El comentario va en menos de 255 caracteres.';
    }
    if (!$aprobar && mb_strlen($comentario) < 5) {
        return 'Para rechazar, escribe un comentario: el técnico lo verá en la ficha.';
    }

    $actor = ['tipo' => 'trabajador', 'id' => $supervisor['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $s = bd_fila("SELECT id, equipo_id, pedida_por FROM solicitud_aprobacion WHERE id = ? AND estado = 'pendiente' FOR UPDATE", [$solicitud_id]);
        if (!$s) {
            $pdo->rollBack();
            return 'Esa solicitud ya fue respondida o cancelada.';
        }
        if ((int) $s['pedida_por'] === (int) $supervisor['id']) {
            $pdo->rollBack();
            return 'No puedes responder una solicitud que pediste tú: tiene que hacerlo otro supervisor.';
        }
        try {
            equipo_cambiar_estado((int) $s['equipo_id'], $aprobar ? 'aprobar' : 'rechazar', 'supervisor', $actor);
        } catch (RuntimeException) {
            $pdo->rollBack();
            return 'Ese equipo ya no está Esperando aprobación.';
        }
        if ($aprobar) {
            destino_dejar_confirmado((int) $s['equipo_id'], (int) $supervisor['id']);
        } else {
            pedido_soltar_equipo((int) $s['equipo_id']);
        }
        bd_consulta('UPDATE solicitud_aprobacion SET estado = ?, comentario = ?, decidida_por = ?, decidida_en = ? WHERE id = ?',
            [$aprobar ? 'aprobada' : 'rechazada', $comentario === '' ? null : $comentario, $supervisor['id'], ahora(), $solicitud_id]);
        actividad($aprobar ? 'aprobo_solicitud' : 'rechazo_solicitud', 'equipo', (int) $s['equipo_id'], null, $comentario === '' ? null : recortar($comentario, 120), $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Correos después de guardar: al técnico que la pidió y, si se aprobó, al dueño.
    $fila = bd_fila(SQL_SOLICITUD_APROBACION . ' WHERE sa.id = ?', [$solicitud_id]);
    if ($fila) {
        correo_enviar($fila['pedida_por_correo'], $aprobar ? 'Aprobaron tu solicitud' : 'Rechazaron tu solicitud', 'aprobacion-respondida', [
            'nombre' => nombre_corto($fila['pedida_por_nombre']), 'equipo' => equipo_nombre($fila), 'sticker' => $fila['sticker'] ?? 'Sin sticker',
            'aprobada' => $aprobar, 'resumen' => aprobacion_resumen($fila), 'comentario' => $comentario,
            'quien' => nombre_corto($supervisor['nombre']), 'enlace' => url_absoluta('tecnico/equipo.php?id=' . $fila['equipo_id']),
        ]);
    }
    if ($aprobar) {
        destino_avisar_dueno((int) $s['equipo_id']);
    }
    return null;
}

// ---------------------------------------------------------------------------
// Equipos retenidos (RF-59, RF-60)
// ---------------------------------------------------------------------------

const SQL_CASO_RETENCION = "
    SELECT c.*, q.marca_modelo, q.estado AS estado_equipo, q.modalidad, q.serie_declarada, q.serie_leida, q.ubicacion_bodega,
           cat.nombre AS categoria, s.codigo AS sticker, en.codigo AS entrega, en.usuario_id,
           u.tipo AS dueno_tipo, u.nombres, u.apellidos, u.correo, e.razon_social,
           r.serie_imei, r.n_denuncia, r.origen AS reporte_origen, r.fecha AS reporte_fecha, r.estado AS reporte_estado,
           t.nombre AS retenido_por_nombre, t.rol AS retenido_por_rol, t2.nombre AS decidido_por_nombre
      FROM caso_retencion c
      JOIN equipo q ON q.id = c.equipo_id
      JOIN categoria cat ON cat.id = q.categoria_id
      JOIN entrega en ON en.id = q.entrega_id
      LEFT JOIN sticker s ON s.id = q.sticker_id
      LEFT JOIN usuario u ON u.id = en.usuario_id
      LEFT JOIN empresa e ON e.usuario_id = u.id
      LEFT JOIN reporte r ON r.id = c.reporte_id
      LEFT JOIN trabajador t ON t.id = c.retenido_por
      LEFT JOIN trabajador t2 ON t2.id = c.decidido_por";

/** Casos sin resolver, los más antiguos primero. */
function retenidos_abiertos(): array
{
    return bd_filas(SQL_CASO_RETENCION . " WHERE c.decision IS NULL AND q.estado = 'retenido' ORDER BY c.retenido_en, c.id");
}

function retenidos_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM caso_retencion c JOIN equipo q ON q.id = c.equipo_id WHERE c.decision IS NULL AND q.estado = 'retenido'");
}

/** Casos resueltos, los más recientes primero. */
function retenidos_resueltos(int $limite = 30): array
{
    $limite = max(1, min(200, $limite));
    return bd_filas(SQL_CASO_RETENCION . " WHERE c.decision IS NOT NULL ORDER BY c.decidido_en DESC, c.id DESC LIMIT {$limite}");
}

function caso_retencion(int $id): ?array
{
    return bd_fila(SQL_CASO_RETENCION . ' WHERE c.id = ?', [$id]);
}

/** Quién entregó el equipo, como lo ve el supervisor en el caso. */
function caso_entregado_por(array $c): string
{
    if (empty($c['usuario_id'])) {
        return 'Donación anónima (' . $c['entrega'] . ')';
    }
    $nombre = $c['dueno_tipo'] === 'empresa' ? (string) $c['razon_social'] : trim($c['nombres'] . ' ' . $c['apellidos']);
    return $nombre . ' · ' . ($c['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos') . ' (' . $c['entrega'] . ')';
}

/**
 * Resuelve un caso (RF-60).
 * - entregado_policia: institución y N° de parte obligatorios. Estado final; el dueño ve "Proceso cerrado".
 * - liberado: motivo obligatorio. El equipo vuelve a Recibido para clasificarse.
 * Devuelve los errores por campo (vacío si resultó).
 */
function caso_resolver(int $caso_id, array $f, array $supervisor): array
{
    $errores = [];
    $decision = (string) ($f['decision'] ?? '');
    $institucion = (string) ($f['institucion'] ?? '');
    $parte = strtoupper(texto_limpio((string) ($f['n_parte'] ?? '')));
    $notas = texto_limpio((string) ($f['notas'] ?? ''));

    if (!in_array($decision, ['entregado_policia', 'liberado'], true)) {
        $errores['decision'] = 'Elige qué se hace con el equipo.';
    }
    if ($decision === 'entregado_policia') {
        if (!isset(INSTITUCIONES[$institucion])) {
            $errores['institucion'] = 'Indica a qué institución se entregó.';
        }
        if (!preg_match('/^[A-Z0-9][A-Z0-9 .\-\/]{2,29}$/', $parte)) {
            $errores['n_parte'] = 'Escribe el N° de parte o acta (entre 3 y 30 caracteres: letras, números, guiones o barras).';
        }
    }
    if ($decision === 'liberado' && mb_strlen($notas) < 5) {
        $errores['notas'] = 'Explica por qué se libera, por ejemplo «El reporte corresponde a otro equipo».';
    }
    if (mb_strlen($notas) > 1000) {
        $errores['notas'] = 'Las notas van en menos de 1.000 caracteres.';
    }
    if ($errores) {
        return $errores;
    }

    $actor = ['tipo' => 'trabajador', 'id' => $supervisor['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $caso = bd_fila('SELECT id, equipo_id FROM caso_retencion WHERE id = ? AND decision IS NULL FOR UPDATE', [$caso_id]);
        if (!$caso) {
            $pdo->rollBack();
            return ['general' => 'Ese caso ya fue resuelto.'];
        }
        try {
            equipo_cambiar_estado((int) $caso['equipo_id'], $decision === 'liberado' ? 'liberar' : 'entregar_policia', 'supervisor', $actor);
        } catch (RuntimeException) {
            $pdo->rollBack();
            return ['general' => 'Ese equipo ya no está Retenido.'];
        }
        bd_consulta('UPDATE caso_retencion SET decision = ?, institucion = ?, n_parte = ?, notas = ?, decidido_por = ?, decidido_en = ? WHERE id = ?',
            [$decision, $decision === 'entregado_policia' ? $institucion : null, $decision === 'entregado_policia' ? $parte : null,
             $notas === '' ? null : $notas, $supervisor['id'], ahora(), $caso_id]);
        if ($decision === 'liberado') {
            bd_consulta('UPDATE equipo SET ubicacion_bodega = NULL WHERE id = ?', [$caso['equipo_id']]);
        }
        actividad($decision === 'liberado' ? 'libero_equipo' : 'entrego_policia', 'equipo', (int) $caso['equipo_id'], null,
            $decision === 'liberado' ? recortar($notas, 120) : INSTITUCIONES[$institucion] . ' · parte ' . $parte, $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Al dueño se le avisa que la revisión terminó, sin decir el motivo ni el resultado (RNF-08).
    $c = caso_retencion($caso_id);
    if ($c && $c['usuario_id'] && $c['correo']) {
        correo_enviar($c['correo'], 'Terminamos la revisión de tu equipo', 'revision-terminada', [
            'nombre' => $c['nombres'], 'equipo' => equipo_nombre($c), 'sigue' => $decision === 'liberado',
            'enlace' => url_absoluta('usuario/equipo.php?id=' . $c['equipo_id']),
        ]);
    }
    return [];
}
