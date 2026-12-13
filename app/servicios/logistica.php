<?php
// -- Puntos de acopio, stickers y retiros del camión.
/**
 * Logística (RF-31 a RF-38): puntos de acopio, lotes de stickers y retiros
 * de puntos y de empresas.
 */

// ---------------------------------------------------------------------------
// Puntos de acopio (RF-31, RF-34, RF-35)
// ---------------------------------------------------------------------------

/**
 * Todos los puntos con lo necesario para decidir un retiro:
 * equipos esperando en el tacho, días desde el último retiro, si requiere
 * retiro y por qué, y el retiro ya programado (si existe).
 *
 * Un punto requiere retiro si su nivel llega al umbral, o si tiene equipos
 * esperando y pasaron los días configurados desde el último retiro.
 */
function puntos_con_estado(bool $solo_activos = false): array
{
    $nivel_umbral = (int) parametro('nivel_retiro', '80');
    $dias_umbral = (int) parametro('dias_sin_retiro', '14');

    $puntos = bd_filas(
        "SELECT p.*,
                (SELECT COUNT(*) FROM equipo q WHERE q.punto_id = p.id AND q.estado = 'en_punto_acopio') AS esperando,
                (SELECT MIN(h.creado_en) FROM equipo q JOIN historial_estado h ON h.equipo_id = q.id AND h.estado_nuevo = 'en_punto_acopio'
                  WHERE q.punto_id = p.id AND q.estado = 'en_punto_acopio') AS mas_antiguo,
                (SELECT COUNT(*) FROM sticker s JOIN lote_sticker l ON l.id = s.lote_id WHERE l.punto_id = p.id AND s.estado = 'libre') AS stickers_libres,
                r.id AS retiro_id, r.codigo AS retiro_codigo, r.fecha_programada
           FROM punto_acopio p
           LEFT JOIN retiro r ON r.punto_id = p.id AND r.tipo = 'punto' AND r.confirmado_en IS NULL
          " . ($solo_activos ? 'WHERE p.activo = 1' : '') . "
          ORDER BY p.activo DESC, p.comuna, p.nombre"
    );
    foreach ($puntos as &$p) {
        // Los días se cuentan desde el último retiro; si nunca hubo, desde el equipo que más lleva esperando.
        $referencia = $p['ultimo_retiro_en'] ?: $p['mas_antiguo'];
        $p['dias'] = $referencia ? (int) floor((time() - strtotime($referencia)) / 86400) : null;
        $por_nivel = (int) $p['nivel_pct'] >= $nivel_umbral;
        $por_dias = (int) $p['esperando'] > 0 && $p['dias'] !== null && $p['dias'] >= $dias_umbral;
        $p['requiere'] = (int) $p['activo'] === 1 && ($por_nivel || $por_dias);
        $p['motivo'] = $por_nivel ? 'Nivel ' . (int) $p['nivel_pct'] . ' %' : ($por_dias ? $p['dias'] . ' días sin retiro' : '');
    }
    return $puntos;
}

function punto_por_id(int $id): ?array
{
    return bd_fila('SELECT * FROM punto_acopio WHERE id = ?', [$id]);
}

/** Crea o edita un punto de acopio. Devuelve los errores por campo. */
function punto_guardar(?int $id, array $f): array
{
    $errores = [];
    $nombre = texto_limpio((string) ($f['nombre'] ?? ''));
    $comuna = texto_limpio((string) ($f['comuna'] ?? ''));
    $direccion = texto_limpio((string) ($f['direccion'] ?? ''));
    $horario = texto_limpio((string) ($f['horario'] ?? ''));
    $latitud = str_replace(',', '.', trim((string) ($f['latitud'] ?? '')));
    $longitud = str_replace(',', '.', trim((string) ($f['longitud'] ?? '')));

    if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) { $errores['nombre'] = 'Escribe un nombre de entre 3 y 100 caracteres.'; }
    if (mb_strlen($comuna) < 2 || mb_strlen($comuna) > 60) { $errores['comuna'] = 'Escribe la comuna.'; }
    if (mb_strlen($direccion) < 5 || mb_strlen($direccion) > 200) { $errores['direccion'] = 'Escribe la dirección: calle y número.'; }
    if (mb_strlen($horario) < 3 || mb_strlen($horario) > 120) { $errores['horario'] = 'Escribe el horario, por ejemplo "Lunes a viernes 9:00–18:00".'; }
    // Coordenadas dentro de Chile continental: así se detecta un punto mal puesto en el mapa.
    if (!is_numeric($latitud) || (float) $latitud < -56 || (float) $latitud > -17) { $errores['latitud'] = 'La latitud en Chile va entre -56 y -17, por ejemplo -33.4489.'; }
    if (!is_numeric($longitud) || (float) $longitud < -76 || (float) $longitud > -66) { $errores['longitud'] = 'La longitud en Chile va entre -76 y -66, por ejemplo -70.6693.'; }
    if ($errores) {
        return $errores;
    }

    $activo = empty($f['activo']) ? 0 : 1;
    if ($id) {
        $actual = punto_por_id($id);
        if (!$actual) {
            return ['nombre' => 'Ese punto no existe.'];
        }
        bd_consulta('UPDATE punto_acopio SET nombre = ?, comuna = ?, direccion = ?, latitud = ?, longitud = ?, horario = ?, activo = ? WHERE id = ?',
            [$nombre, $comuna, $direccion, round((float) $latitud, 6), round((float) $longitud, 6), $horario, $activo, $id]);
        actividad('edito_punto', 'punto_acopio', $id, $actual['nombre'] . ($actual['activo'] ? '' : ' (inactivo)'), $nombre . ($activo ? '' : ' (inactivo)'));
    } else {
        bd_consulta('INSERT INTO punto_acopio (nombre, comuna, direccion, latitud, longitud, horario, activo) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$nombre, $comuna, $direccion, round((float) $latitud, 6), round((float) $longitud, 6), $horario, $activo]);
        actividad('creo_punto', 'punto_acopio', (int) bd()->lastInsertId(), null, $nombre);
    }
    return [];
}

/** Anota el nivel de llenado del tacho (0 a 100 %). */
function punto_anotar_nivel(int $id, int $nivel): bool
{
    $punto = punto_por_id($id);
    if (!$punto || $nivel < 0 || $nivel > 100) {
        return false;
    }
    if ((int) $punto['nivel_pct'] !== $nivel) {
        bd_consulta('UPDATE punto_acopio SET nivel_pct = ? WHERE id = ?', [$nivel, $id]);
        lectura_anotar($id, $nivel, 'manual');   // también alimenta la predicción de llenado
        actividad('anoto_nivel', 'punto_acopio', $id, $punto['nivel_pct'] . ' %', $nivel . ' %');
    }
    return true;
}

// ---------------------------------------------------------------------------
// Stickers (RF-32, RF-33)
// ---------------------------------------------------------------------------

/** Inserta un sticker con un código único y devuelve [id, código]. Los internos (RTI-IN-) no tienen lote. */
function sticker_crear(?int $lote_id, string $estado = 'libre', string $prefijo = 'RTI-ST-'): array
{
    do {
        $codigo = $prefijo . codigo_aleatorio();
    } while (bd_valor('SELECT COUNT(*) FROM sticker WHERE codigo = ?', [$codigo]));
    bd_consulta('INSERT INTO sticker (codigo, lote_id, estado, creado_en) VALUES (?, ?, ?, ?)', [$codigo, $lote_id, $estado, ahora()]);
    return [(int) bd()->lastInsertId(), $codigo];
}

/** Genera un lote de stickers para un punto. Devuelve [id del lote, error]. */
function lote_stickers_crear(int $punto_id, int $cantidad, array $admin): array
{
    $punto = punto_por_id($punto_id);
    if (!$punto || !$punto['activo']) {
        return [null, 'Elige un punto de acopio activo.'];
    }
    if ($cantidad < 1 || $cantidad > 500) {
        return [null, 'La cantidad debe estar entre 1 y 500 stickers.'];
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        bd_consulta('INSERT INTO lote_sticker (tipo, punto_id, cantidad, creado_por, creado_en) VALUES (?, ?, ?, ?, ?)',
            ['punto', $punto_id, $cantidad, $admin['id'], ahora()]);
        $lote_id = (int) $pdo->lastInsertId();
        for ($i = 0; $i < $cantidad; $i++) {
            sticker_crear($lote_id);
        }
        actividad('genero_stickers', 'lote_sticker', $lote_id, null, $cantidad . ' para ' . $punto['nombre']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [$lote_id, null];
}

function lotes_stickers(int $limite = 30): array
{
    $limite = max(1, min(200, $limite));
    return bd_filas(
        "SELECT l.id, l.tipo, l.cantidad, l.creado_en, p.nombre AS punto,
                SUM(s.estado = 'libre') AS libres, SUM(s.estado = 'vinculado') AS vinculados, SUM(s.estado = 'anulado') AS anulados
           FROM lote_sticker l
           LEFT JOIN punto_acopio p ON p.id = l.punto_id
           LEFT JOIN sticker s ON s.lote_id = l.id
          WHERE l.tipo = 'punto'
          GROUP BY l.id, l.tipo, l.cantidad, l.creado_en, p.nombre
          ORDER BY l.id DESC LIMIT {$limite}"
    );
}

/**
 * Anula un sticker (por código) o los stickers libres de un lote (por número de lote).
 * Devuelve [mensaje de éxito, error]: uno de los dos es null.
 */
function stickers_anular(string $entrada): array
{
    $entrada = trim($entrada);
    $codigo = sticker_codigo_normalizar($entrada);

    if ($codigo !== '') {
        $sticker = bd_fila('SELECT id, estado FROM sticker WHERE codigo = ?', [$codigo]);
        if (!$sticker) {
            return [null, 'No existe un sticker con el código ' . $codigo . '.'];
        }
        if ($sticker['estado'] === 'vinculado') {
            return [null, 'Ese sticker ya está vinculado a un equipo y no se puede anular.'];
        }
        if ($sticker['estado'] === 'anulado') {
            return [null, 'Ese sticker ya estaba anulado.'];
        }
        bd_consulta("UPDATE sticker SET estado = 'anulado' WHERE id = ?", [$sticker['id']]);
        actividad('anulo_stickers', 'sticker', $codigo, 'libre', 'anulado');
        return ['Sticker ' . $codigo . ' anulado.', null];
    }

    if (preg_match('/^(?:lote\s*)?#?(\d{1,9})$/i', $entrada, $m)) {
        $lote_id = (int) $m[1];
        if (!bd_valor('SELECT COUNT(*) FROM lote_sticker WHERE id = ?', [$lote_id])) {
            return [null, 'No existe el lote ' . $lote_id . '.'];
        }
        // Anular un lote solo anula sus stickers libres: los ya pegados en equipos siguen valiendo.
        $anulados = bd_consulta("UPDATE sticker SET estado = 'anulado' WHERE lote_id = ? AND estado = 'libre'", [$lote_id])->rowCount();
        if ($anulados === 0) {
            return [null, 'El lote ' . $lote_id . ' no tiene stickers libres que anular.'];
        }
        actividad('anulo_stickers', 'lote_sticker', $lote_id, null, $anulados . ' stickers libres');
        return ['Se anularon ' . $anulados . ' stickers libres del lote ' . $lote_id . '.', null];
    }
    return [null, 'Escribe un código de sticker (RTI-ST-XXXXXXXX) o el número de un lote.'];
}

// ---------------------------------------------------------------------------
// Retiros (RF-36, RF-37, RF-38)
// ---------------------------------------------------------------------------

/** Revisa la fecha de un retiro: desde hoy y hasta 90 días. Devuelve el problema o null. */
function retiro_fecha_admin_problema(string $fecha): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$d || $d->format('Y-m-d') !== $fecha) {
        return 'Elige una fecha válida.';
    }
    if ($fecha < date('Y-m-d')) {
        return 'La fecha del retiro no puede ser anterior a hoy.';
    }
    if ($fecha > date('Y-m-d', strtotime('+90 days'))) {
        return 'Elige una fecha dentro de los próximos 90 días.';
    }
    return null;
}

/** Código del siguiente retiro: L-0001, L-0002… Debe llamarse dentro de una transacción. */
function retiro_codigo_nuevo(): string
{
    $ultimo = (int) bd_valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo, 3) AS UNSIGNED)), 0) FROM retiro FOR UPDATE");
    return 'L-' . str_pad((string) ($ultimo + 1), 4, '0', STR_PAD_LEFT);
}

/** Programa el retiro de un punto de acopio. Devuelve un error o null. */
function retiro_programar_punto(int $punto_id, string $fecha, array $admin): ?string
{
    $punto = punto_por_id($punto_id);
    if (!$punto || !$punto['activo']) {
        return 'Ese punto de acopio no está activo.';
    }
    if ($problema = retiro_fecha_admin_problema($fecha)) {
        return $problema;
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        if (bd_valor("SELECT COUNT(*) FROM retiro WHERE punto_id = ? AND tipo = 'punto' AND confirmado_en IS NULL", [$punto_id])) {
            $pdo->rollBack();
            return 'Ese punto ya tiene un retiro programado. Confírmalo o cancélalo antes de programar otro.';
        }
        $codigo = retiro_codigo_nuevo();
        bd_consulta('INSERT INTO retiro (codigo, tipo, punto_id, fecha_programada, programado_por) VALUES (?, ?, ?, ?, ?)',
            [$codigo, 'punto', $punto_id, $fecha, $admin['id']]);
        actividad('programo_retiro', 'retiro', $codigo, null, $punto['nombre'] . ' · ' . fecha_cl($fecha));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return null;
}

/**
 * Cambia la fecha de un retiro programado que todavía no se confirma: el camión no pudo
 * pasar o la empresa pidió otro día. A la empresa se le avisa por correo.
 * Devuelve un error o null.
 */
function retiro_reprogramar(int $retiro_id, string $fecha): ?string
{
    if ($problema = retiro_fecha_admin_problema($fecha)) {
        return $problema;
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $r = bd_fila('SELECT codigo, solicitud_id, fecha_programada FROM retiro WHERE id = ? AND confirmado_en IS NULL FOR UPDATE', [$retiro_id]);
        if (!$r) {
            $pdo->rollBack();
            return 'Ese retiro ya se confirmó o se canceló.';
        }
        if ($r['fecha_programada'] === $fecha) {
            $pdo->rollBack();
            return 'Ese retiro ya está programado para el ' . fecha_cl($fecha) . '.';
        }
        bd_consulta('UPDATE retiro SET fecha_programada = ? WHERE id = ?', [$fecha, $retiro_id]);
        actividad('reprogramo_retiro', 'retiro', $r['codigo'], fecha_cl($r['fecha_programada']), fecha_cl($fecha));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $s = $r['solicitud_id'] === null ? null : bd_fila(
        "SELECT sr.direccion, en.codigo AS entrega, e.razon_social, u.correo, u.nombres AS contacto,
                (SELECT COUNT(*) FROM equipo q WHERE q.entrega_id = sr.entrega_id AND q.estado = 'declarado') AS equipos
           FROM solicitud_retiro sr JOIN entrega en ON en.id = sr.entrega_id
           JOIN empresa e ON e.usuario_id = sr.empresa_id JOIN usuario u ON u.id = sr.empresa_id
          WHERE sr.id = ?",
        [$r['solicitud_id']]
    );
    if ($s) {
        correo_enviar($s['correo'], 'Tu retiro cambió de fecha: ahora es el ' . fecha_cl($fecha), 'retiro-programado', [
            'nombre' => $s['contacto'], 'razon_social' => $s['razon_social'], 'entrega' => $s['entrega'],
            'fecha' => fecha_larga($fecha), 'direccion' => $s['direccion'], 'equipos' => (int) $s['equipos'],
            'fecha_anterior' => fecha_larga($r['fecha_programada']),
        ]);
    }
    return null;
}

/** Solicitudes de empresas que el administrador debe atender (pendientes y programadas). */
function solicitudes_retiro_abiertas(): array
{
    return bd_filas(
        "SELECT sr.id, sr.direccion, sr.fecha_preferida_1, sr.fecha_preferida_2, sr.estado, sr.creada_en, sr.entrega_id,
                en.codigo AS entrega, e.razon_social, u.correo, u.nombres AS contacto, r.id AS retiro_id, r.fecha_programada,
                (SELECT COUNT(*) FROM equipo q WHERE q.entrega_id = sr.entrega_id) AS equipos
           FROM solicitud_retiro sr
           JOIN entrega en ON en.id = sr.entrega_id
           JOIN empresa e ON e.usuario_id = sr.empresa_id
           JOIN usuario u ON u.id = sr.empresa_id
           LEFT JOIN retiro r ON r.solicitud_id = sr.id
          WHERE sr.estado IN ('pendiente', 'programada')
          ORDER BY sr.estado = 'pendiente' DESC, sr.fecha_preferida_1"
    );
}

/**
 * Programa el retiro de una empresa (RF-37): crea el retiro, asigna un sticker
 * a cada equipo declarado de la entrega y avisa a la empresa.
 * Devuelve un error o null.
 */
function retiro_programar_empresa(int $solicitud_id, string $fecha, array $admin): ?string
{
    if ($problema = retiro_fecha_admin_problema($fecha)) {
        return $problema;
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $s = bd_fila(
            "SELECT sr.*, en.codigo AS entrega, e.razon_social, u.correo, u.nombres AS contacto
               FROM solicitud_retiro sr JOIN entrega en ON en.id = sr.entrega_id
               JOIN empresa e ON e.usuario_id = sr.empresa_id JOIN usuario u ON u.id = sr.empresa_id
              WHERE sr.id = ? AND sr.estado = 'pendiente' FOR UPDATE",
            [$solicitud_id]
        );
        if (!$s) {
            $pdo->rollBack();
            return 'Esa solicitud ya no está pendiente.';
        }
        $equipos = bd_filas("SELECT id FROM equipo WHERE entrega_id = ? AND estado = 'declarado' AND sticker_id IS NULL", [$s['entrega_id']]);
        if (!$equipos) {
            $pdo->rollBack();
            return 'Esa entrega no tiene equipos declarados para retirar.';
        }

        $codigo = retiro_codigo_nuevo();
        bd_consulta('INSERT INTO retiro (codigo, tipo, solicitud_id, fecha_programada, programado_por) VALUES (?, ?, ?, ?, ?)',
            [$codigo, 'empresa', $solicitud_id, $fecha, $admin['id']]);

        // Un sticker por equipo: van en las etiquetas que el camión lleva a la empresa.
        bd_consulta('INSERT INTO lote_sticker (tipo, solicitud_id, cantidad, creado_por, creado_en) VALUES (?, ?, ?, ?, ?)',
            ['empresa', $solicitud_id, count($equipos), $admin['id'], ahora()]);
        $lote_id = (int) $pdo->lastInsertId();
        foreach ($equipos as $q) {
            [$sticker_id] = sticker_crear($lote_id, 'vinculado');
            bd_consulta('UPDATE equipo SET sticker_id = ? WHERE id = ?', [$sticker_id, $q['id']]);
        }
        bd_consulta("UPDATE solicitud_retiro SET estado = 'programada' WHERE id = ?", [$solicitud_id]);
        actividad('programo_retiro', 'retiro', $codigo, null, $s['razon_social'] . ' · ' . fecha_cl($fecha) . ' · ' . count($equipos) . ' equipos');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    correo_enviar($s['correo'], 'Tu retiro quedó programado para el ' . fecha_cl($fecha), 'retiro-programado', [
        'nombre' => $s['contacto'], 'razon_social' => $s['razon_social'], 'entrega' => $s['entrega'],
        'fecha' => fecha_larga($fecha), 'direccion' => $s['direccion'], 'equipos' => count($equipos),
    ]);
    return null;
}

/**
 * Cancela una solicitud de empresa (pendiente o programada sin confirmar).
 * Si ya tenía stickers asignados, se anulan. Los equipos quedan declarados.
 */
function solicitud_retiro_cancelar_admin(int $solicitud_id, string $motivo): ?string
{
    $motivo = texto_limpio($motivo);
    if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255) {
        return 'Escribe el motivo de la cancelación (entre 5 y 255 caracteres). Se envía a la empresa.';
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $s = bd_fila(
            "SELECT sr.*, en.codigo AS entrega, e.razon_social, u.correo, u.nombres AS contacto
               FROM solicitud_retiro sr JOIN entrega en ON en.id = sr.entrega_id
               JOIN empresa e ON e.usuario_id = sr.empresa_id JOIN usuario u ON u.id = sr.empresa_id
              WHERE sr.id = ? AND sr.estado IN ('pendiente', 'programada') FOR UPDATE",
            [$solicitud_id]
        );
        if (!$s) {
            $pdo->rollBack();
            return 'Esa solicitud ya no se puede cancelar.';
        }
        if (bd_valor('SELECT COUNT(*) FROM retiro WHERE solicitud_id = ? AND confirmado_en IS NOT NULL', [$solicitud_id])) {
            $pdo->rollBack();
            return 'Ese retiro ya fue confirmado.';
        }
        // Se sueltan los stickers asignados y se anulan, para que nadie más los use.
        $stickers = array_column(bd_filas("SELECT sticker_id FROM equipo WHERE entrega_id = ? AND estado = 'declarado' AND sticker_id IS NOT NULL", [$s['entrega_id']]), 'sticker_id');
        if ($stickers) {
            bd_consulta("UPDATE equipo SET sticker_id = NULL WHERE entrega_id = ? AND estado = 'declarado'", [$s['entrega_id']]);
            bd_consulta("UPDATE sticker SET estado = 'anulado' WHERE id IN (" . implode(',', array_map('intval', $stickers)) . ')');
        }
        bd_consulta('DELETE FROM retiro WHERE solicitud_id = ? AND confirmado_en IS NULL', [$solicitud_id]);
        bd_consulta("UPDATE solicitud_retiro SET estado = 'cancelada' WHERE id = ?", [$solicitud_id]);
        bd_consulta("UPDATE entrega SET canal = 'tacho' WHERE id = ?", [$s['entrega_id']]);
        actividad('cancelo_solicitud_retiro', 'solicitud_retiro', $solicitud_id, $s['estado'], 'cancelada');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    correo_enviar($s['correo'], 'Cancelamos el retiro de la entrega ' . $s['entrega'], 'retiro-cancelado', [
        'nombre' => $s['contacto'], 'razon_social' => $s['razon_social'], 'entrega' => $s['entrega'], 'motivo' => $motivo,
    ]);
    return null;
}

/** Retiros programados que todavía no se confirman. */
function retiros_programados(): array
{
    return bd_filas(
        "SELECT r.id, r.codigo, r.tipo, r.fecha_programada, r.solicitud_id, p.nombre AS punto, p.comuna, e.razon_social,
                CASE WHEN r.tipo = 'punto'
                     THEN (SELECT COUNT(*) FROM equipo q WHERE q.punto_id = r.punto_id AND q.estado = 'en_punto_acopio')
                     ELSE (SELECT COUNT(*) FROM equipo q WHERE q.entrega_id = sr.entrega_id AND q.estado = 'declarado') END AS equipos
           FROM retiro r
           LEFT JOIN punto_acopio p ON p.id = r.punto_id
           LEFT JOIN solicitud_retiro sr ON sr.id = r.solicitud_id
           LEFT JOIN empresa e ON e.usuario_id = sr.empresa_id
          WHERE r.confirmado_en IS NULL
          ORDER BY r.fecha_programada, r.id"
    );
}

/** Últimos retiros confirmados, con cuántos equipos llevaron y si la recepción ya se cerró. */
function retiros_confirmados(int $limite = 10): array
{
    $limite = max(1, min(100, $limite));
    return bd_filas(
        "SELECT r.codigo, r.tipo, r.confirmado_en, r.recepcion_cerrada_en, p.nombre AS punto, e.razon_social,
                (SELECT COUNT(*) FROM equipo q WHERE q.retiro_id = r.id) AS equipos
           FROM retiro r
           LEFT JOIN punto_acopio p ON p.id = r.punto_id
           LEFT JOIN solicitud_retiro sr ON sr.id = r.solicitud_id
           LEFT JOIN empresa e ON e.usuario_id = sr.empresa_id
          WHERE r.confirmado_en IS NOT NULL
          ORDER BY r.confirmado_en DESC LIMIT {$limite}"
    );
}

/**
 * Confirma un retiro (RF-38): el camión ya pasó. Los equipos quedan En traslado
 * dentro de ese lote. Devuelve [cantidad de equipos, error].
 */
function retiro_confirmar(int $retiro_id, array $admin): array
{
    $actor = ['tipo' => 'trabajador', 'id' => $admin['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $r = bd_fila('SELECT r.*, sr.entrega_id FROM retiro r LEFT JOIN solicitud_retiro sr ON sr.id = r.solicitud_id
                       WHERE r.id = ? AND r.confirmado_en IS NULL FOR UPDATE', [$retiro_id]);
        if (!$r) {
            $pdo->rollBack();
            return [0, 'Ese retiro ya fue confirmado o no existe.'];
        }
        if ($r['fecha_programada'] > date('Y-m-d')) {
            $pdo->rollBack();
            return [0, 'Ese retiro está programado para el ' . fecha_cl($r['fecha_programada']) . '. Se confirma el día en que el camión pasa.'];
        }

        $equipos = $r['tipo'] === 'punto'
            ? bd_filas("SELECT id FROM equipo WHERE punto_id = ? AND estado = 'en_punto_acopio'", [$r['punto_id']])
            : bd_filas("SELECT id FROM equipo WHERE entrega_id = ? AND estado = 'declarado'", [$r['entrega_id']]);

        foreach ($equipos as $q) {
            equipo_cambiar_estado((int) $q['id'], 'confirmar_retiro', 'administrador', $actor);
            bd_consulta('UPDATE equipo SET retiro_id = ? WHERE id = ?', [$retiro_id, $q['id']]);
        }
        bd_consulta('UPDATE retiro SET confirmado_por = ?, confirmado_en = ? WHERE id = ?', [$admin['id'], ahora(), $retiro_id]);

        if ($r['tipo'] === 'punto') {
            // El tacho quedó vacío: se anota el retiro y el nivel vuelve a cero.
            bd_consulta('UPDATE punto_acopio SET ultimo_retiro_en = ?, nivel_pct = 0, requiere_retiro = 0 WHERE id = ?', [ahora(), $r['punto_id']]);
            lectura_anotar((int) $r['punto_id'], 0, 'retiro');   // la predicción empieza de nuevo desde aquí
        } else {
            bd_consulta("UPDATE solicitud_retiro SET estado = 'retirada' WHERE id = ?", [$r['solicitud_id']]);
        }
        actividad('confirmo_retiro', 'retiro', $r['codigo'], null, count($equipos) . ' equipos en traslado');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [count($equipos), null];
}

/** Cancela el retiro programado de un punto (los de empresa se cancelan desde su solicitud). */
function retiro_cancelar_punto(int $retiro_id): bool
{
    $r = bd_fila("SELECT codigo FROM retiro WHERE id = ? AND tipo = 'punto' AND confirmado_en IS NULL", [$retiro_id]);
    if (!$r) {
        return false;
    }
    bd_consulta('DELETE FROM retiro WHERE id = ? AND confirmado_en IS NULL', [$retiro_id]);
    actividad('cancelo_retiro', 'retiro', $r['codigo']);
    return true;
}
