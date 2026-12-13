<?php
// -- Lo que pasa en la planta: lotes, lectura de stickers y clasificación.
/**
 * Recepción en planta (RF-39 a RF-48): lotes en traslado, lectura de stickers,
 * equipos que llegan sin sticker, retención, clasificación y cierre del lote.
 *
 * Todo cambio de estado pasa por equipo_cambiar_estado(): aquí solo se decide
 * qué acción corresponde y se guardan los datos que la acompañan.
 */

const PESO_MAXIMO_KG = 500;

// ---------------------------------------------------------------------------
// Utilidades
// ---------------------------------------------------------------------------

/** Deja una serie o IMEI en mayúsculas y sin espacios. */
function serie_normalizar(string $serie): string
{
    return strtoupper(preg_replace('/\s+/', '', $serie) ?? '');
}

function serie_valida(string $serie): bool
{
    return preg_match('/^[A-Z0-9\-\/]{4,40}$/', $serie) === 1;
}

/** Lee un peso escrito como "2,1" o "2.1". Devuelve null si no es un peso razonable. */
function peso_leer(string $texto): ?float
{
    $texto = str_replace(',', '.', trim($texto));
    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $texto)) {
        return null;
    }
    $peso = (float) $texto;
    return $peso >= 0.01 && $peso <= PESO_MAXIMO_KG ? $peso : null;
}

/** Cómo ve el operario al dueño: nombre corto, razón social o donación anónima. Nunca el correo ni el RUT. */
function dueno_corto(array $q): string
{
    if (empty($q['usuario_id'])) {
        return 'Donación anónima';
    }
    if (($q['dueno_tipo'] ?? '') === 'empresa') {
        return (string) $q['razon_social'];
    }
    return nombre_corto(trim(($q['nombres'] ?? '') . ' ' . ($q['apellidos'] ?? '')));
}

// ---------------------------------------------------------------------------
// Lotes en traslado (RF-39)
// ---------------------------------------------------------------------------

const SQL_LOTE = "
    SELECT r.id, r.codigo, r.tipo, r.confirmado_en, r.recepcion_cerrada_en, p.nombre AS punto, e.razon_social,
           (SELECT COUNT(*) FROM equipo q WHERE q.retiro_id = r.id) AS equipos,
           (SELECT COUNT(*) FROM equipo q WHERE q.retiro_id = r.id AND q.estado = 'en_traslado') AS faltan
      FROM retiro r
      LEFT JOIN punto_acopio p ON p.id = r.punto_id
      LEFT JOIN solicitud_retiro sr ON sr.id = r.solicitud_id
      LEFT JOIN empresa e ON e.usuario_id = sr.empresa_id";

/** Lotes confirmados cuya recepción todavía no se cierra, del más antiguo al más nuevo. */
function lotes_en_traslado(): array
{
    return bd_filas(SQL_LOTE . ' WHERE r.confirmado_en IS NOT NULL AND r.recepcion_cerrada_en IS NULL ORDER BY r.confirmado_en, r.id');
}

function lotes_en_traslado_total(): int
{
    return (int) bd_valor('SELECT COUNT(*) FROM retiro WHERE confirmado_en IS NOT NULL AND recepcion_cerrada_en IS NULL');
}

/** Un lote abierto (confirmado y sin cerrar) o null. */
function lote_abierto(int $id): ?array
{
    return bd_fila(SQL_LOTE . ' WHERE r.id = ? AND r.confirmado_en IS NOT NULL AND r.recepcion_cerrada_en IS NULL', [$id]);
}

function lote_origen(array $lote): string
{
    return $lote['tipo'] === 'empresa' ? 'Empresa: ' . $lote['razon_social'] : 'Punto: ' . $lote['punto'];
}

/** Equipos del lote que todavía no se leen. */
function lote_faltantes(int $retiro_id): array
{
    return bd_filas(
        "SELECT q.id, q.marca_modelo, cat.nombre AS categoria, s.codigo AS sticker
           FROM equipo q JOIN categoria cat ON cat.id = q.categoria_id LEFT JOIN sticker s ON s.id = q.sticker_id
          WHERE q.retiro_id = ? AND q.estado = 'en_traslado' ORDER BY q.id",
        [$retiro_id]
    );
}

/** Equipos del lote que ya llegaron, los más recientes primero. */
function lote_recibidos(int $retiro_id, int $limite = 12): array
{
    $limite = max(1, min(100, $limite));
    return bd_filas(
        "SELECT q.id, q.marca_modelo, q.estado, q.peso_kg, cat.nombre AS categoria, s.codigo AS sticker
           FROM equipo q JOIN categoria cat ON cat.id = q.categoria_id LEFT JOIN sticker s ON s.id = q.sticker_id
          WHERE q.retiro_id = ? AND q.estado <> 'en_traslado' ORDER BY q.actualizado_en DESC, q.id DESC LIMIT {$limite}",
        [$retiro_id]
    );
}

// ---------------------------------------------------------------------------
// Ficha del equipo para recepción
// ---------------------------------------------------------------------------

const SQL_EQUIPO_RECEPCION = "
    SELECT q.*, cat.nombre AS categoria, cat.guarda_datos, cat.material_kg, s.codigo AS sticker, en.codigo AS entrega, en.canal, en.usuario_id,
           u.tipo AS dueno_tipo, u.nombres, u.apellidos, e.razon_social, r.codigo AS lote, r.recepcion_cerrada_en
      FROM equipo q
      JOIN entrega en ON en.id = q.entrega_id
      JOIN categoria cat ON cat.id = q.categoria_id
      LEFT JOIN sticker s ON s.id = q.sticker_id
      LEFT JOIN usuario u ON u.id = en.usuario_id
      LEFT JOIN empresa e ON e.usuario_id = u.id
      LEFT JOIN retiro r ON r.id = q.retiro_id";

function equipo_recepcion(int $id): ?array
{
    return bd_fila(SQL_EQUIPO_RECEPCION . ' WHERE q.id = ?', [$id]);
}

// ---------------------------------------------------------------------------
// Leer un sticker (RF-40)
// ---------------------------------------------------------------------------

/**
 * Busca el equipo de un sticker leído con el lector o escrito a mano.
 * Devuelve ['error' => mensaje] o ['error' => null, 'equipo' => fila].
 * El equipo puede venir en cualquier estado: la página decide a dónde llevar al operario.
 */
function recepcion_buscar(string $entrada): array
{
    $codigo = sticker_codigo_normalizar($entrada);
    if ($codigo === '') {
        return ['error' => 'Ese código no tiene la forma de un sticker (RTI-ST-XXXXXXXX). Vuelve a leerlo.'];
    }
    $sticker = bd_fila('SELECT id, estado FROM sticker WHERE codigo = ?', [$codigo]);
    if (!$sticker) {
        return ['error' => "No existe un sticker con el código {$codigo}."];
    }
    if ($sticker['estado'] === 'anulado') {
        return ['error' => "El sticker {$codigo} está anulado. Registra el equipo con «Llegó sin sticker»."];
    }
    $equipo = bd_fila(SQL_EQUIPO_RECEPCION . ' WHERE q.sticker_id = ?', [$sticker['id']]);
    if (!$equipo) {
        return ['error' => "El sticker {$codigo} no está vinculado a ningún equipo. Si el equipo lo trae pegado, regístralo con «Llegó sin sticker» y usa ese código."];
    }
    return ['error' => null, 'equipo' => $equipo];
}

/**
 * Reporte vigente que coincide con alguna de las series, o null (RF-44).
 * Si se indica el equipo, no cuentan los reportes por los que un supervisor ya
 * lo liberó: de otro modo volvería a quedar retenido en el paso siguiente.
 */
function reporte_vigente_de(array $series, ?int $equipo_id = null): ?array
{
    $series = array_values(array_unique(array_filter($series, fn ($s) => $s !== null && $s !== '')));
    if (!$series) {
        return null;
    }
    $marcas = implode(',', array_fill(0, count($series), '?'));
    $sql = "SELECT r.id, r.serie_imei, r.n_denuncia, r.fecha FROM reporte r WHERE r.estado = 'vigente' AND r.serie_imei IN ({$marcas})";
    if ($equipo_id !== null) {
        $sql .= " AND NOT EXISTS (SELECT 1 FROM caso_retencion c WHERE c.equipo_id = ? AND c.reporte_id = r.id AND c.decision = 'liberado')";
        $series[] = $equipo_id;
    }
    return bd_fila($sql . ' ORDER BY r.id LIMIT 1', $series);
}

/** Retiene un equipo Recibido porque coincide con un reporte. Debe llamarse dentro de una transacción. */
function equipo_retener_por_reporte(int $equipo_id, array $reporte): void
{
    equipo_cambiar_estado($equipo_id, 'retener', 'sistema', null);
    bd_consulta('INSERT INTO caso_retencion (equipo_id, reporte_id, motivo, retenido_en) VALUES (?, ?, ?, ?)',
        [$equipo_id, $reporte['id'], 'Coincide con el reporte de la denuncia N° ' . $reporte['n_denuncia'], ahora()]);
}

/** Avisa a los supervisores activos que hay un equipo retenido en la planta. */
function retencion_avisar(int $equipo_id, string $motivo, string $quien): void
{
    $q = equipo_recepcion($equipo_id);
    if (!$q) {
        return;
    }
    foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'supervisor' AND activo = 1") as $supervisor) {
        correo_enviar($supervisor['correo'], 'Equipo retenido en recepción', 'equipo-retenido-planta', [
            'equipo' => equipo_nombre($q), 'sticker' => $q['sticker'] ?? 'Sin sticker', 'entrega' => $q['entrega'],
            'motivo' => $motivo, 'quien' => $quien, 'ubicacion' => $q['ubicacion_bodega'],
        ]);
    }
}

/**
 * Recibe un equipo En traslado: guarda la serie leída y el peso, y lo deja Recibido.
 * Si la serie coincide con un reporte vigente, queda Retenido y se avisa al supervisor.
 * Devuelve ['errores' => [...]] o ['errores' => [], 'reporte' => fila|null].
 */
function recepcion_recibir(int $equipo_id, array $f, array $operario): array
{
    $errores = [];
    $serie = serie_normalizar((string) ($f['serie'] ?? ''));
    $peso = peso_leer((string) ($f['peso'] ?? ''));

    if ($serie !== '' && !serie_valida($serie)) {
        $errores['serie'] = 'La serie o IMEI solo lleva letras, números y guiones (entre 4 y 40).';
    }
    if ($peso === null) {
        $errores['peso'] = 'Escribe el peso en kilos, por ejemplo 2,1 (entre 0,01 y ' . PESO_MAXIMO_KG . ').';
    }
    if ($errores) {
        return ['errores' => $errores];
    }

    $actor = ['tipo' => 'trabajador', 'id' => $operario['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        try {
            equipo_cambiar_estado($equipo_id, 'escanear_sticker', 'operario', $actor);
        } catch (RuntimeException) {
            $pdo->rollBack();
            return ['errores' => ['general' => 'Ese equipo ya no está En traslado: puede que otro operario lo haya recibido recién.']];
        }
        $declarada = bd_valor('SELECT serie_declarada FROM equipo WHERE id = ?', [$equipo_id]);
        bd_consulta('UPDATE equipo SET serie_leida = ?, peso_kg = ? WHERE id = ?', [$serie === '' ? null : $serie, $peso, $equipo_id]);

        $nota = numero_cl($peso, 2) . ' kg';
        if ($serie !== '' && $declarada && $serie !== $declarada) {
            $nota .= ' · serie leída distinta de la declarada';
        }
        actividad('recibio_equipo', 'equipo', $equipo_id, null, $nota, $actor);

        $reporte = reporte_vigente_de([$serie, $declarada], $equipo_id);
        if ($reporte) {
            equipo_retener_por_reporte($equipo_id, $reporte);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($reporte) {
        retencion_avisar($equipo_id, 'Coincide con el reporte de la denuncia N° ' . $reporte['n_denuncia'], 'El sistema, al recibirlo');
    }
    return ['errores' => [], 'reporte' => $reporte];
}

// ---------------------------------------------------------------------------
// Retener a mano y ubicar en bodega (RF-45, RF-48)
// ---------------------------------------------------------------------------

/** Caso de retención sin resolver de un equipo, con los datos del reporte si lo hay. */
function retencion_abierta(int $equipo_id): ?array
{
    return bd_fila(
        'SELECT c.*, r.serie_imei, r.n_denuncia, r.fecha AS reporte_fecha, t.nombre AS retenido_por_nombre
           FROM caso_retencion c LEFT JOIN reporte r ON r.id = c.reporte_id LEFT JOIN trabajador t ON t.id = c.retenido_por
          WHERE c.equipo_id = ? AND c.decision IS NULL ORDER BY c.id DESC LIMIT 1',
        [$equipo_id]
    );
}

function ubicacion_problema(string $ubicacion, bool $obligatoria): ?string
{
    if ($ubicacion === '') {
        return $obligatoria ? 'Indica dónde quedó guardado, por ejemplo «Estante R-2».' : null;
    }
    return mb_strlen($ubicacion) < 2 || mb_strlen($ubicacion) > 40 ? 'La ubicación lleva entre 2 y 40 caracteres.' : null;
}

/**
 * El operario retiene un equipo Recibido, o el técnico uno Por diagnosticar. Devuelve los errores por campo (vacío si resultó).
 * El motivo es obligatorio: queda en el caso que revisa el supervisor.
 */
function equipo_retener_manual(int $equipo_id, array $f, array $operario, string $rol = 'operario'): array
{
    $errores = [];
    $motivo = texto_limpio((string) ($f['motivo'] ?? ''));
    $ubicacion = texto_limpio((string) ($f['ubicacion'] ?? ''));

    if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255) {
        $errores['motivo'] = 'Explica el motivo en una frase (entre 5 y 255 caracteres).';
    }
    if ($problema = ubicacion_problema($ubicacion, true)) {
        $errores['ubicacion'] = $problema;
    }
    if ($errores) {
        return $errores;
    }

    $actor = ['tipo' => 'trabajador', 'id' => $operario['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        try {
            equipo_cambiar_estado($equipo_id, 'retener', $rol, $actor);
        } catch (RuntimeException) {
            $pdo->rollBack();
            return ['general' => $rol === 'tecnico' ? 'Solo se puede retener un equipo que está Por diagnosticar.' : 'Solo se puede retener un equipo que está Recibido.'];
        }
        bd_consulta('INSERT INTO caso_retencion (equipo_id, motivo, retenido_por, retenido_en) VALUES (?, ?, ?, ?)',
            [$equipo_id, $motivo, $operario['id'], ahora()]);
        bd_consulta('UPDATE equipo SET ubicacion_bodega = ? WHERE id = ?', [$ubicacion, $equipo_id]);
        actividad('retuvo_equipo', 'equipo', $equipo_id, null, recortar($motivo, 120), $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    retencion_avisar($equipo_id, $motivo, nombre_corto($operario['nombre']) . ' (' . ($rol === 'tecnico' ? 'técnico' : 'operario') . ')');
    return [];
}

/** Anota en qué estante quedó un equipo Retenido. Devuelve un error o null. */
function equipo_ubicar(int $equipo_id, string $ubicacion, array $operario): ?string
{
    $ubicacion = texto_limpio($ubicacion);
    if ($problema = ubicacion_problema($ubicacion, true)) {
        return $problema;
    }
    $anterior = bd_fila("SELECT ubicacion_bodega FROM equipo WHERE id = ? AND estado = 'retenido'", [$equipo_id]);
    if (!$anterior) {
        return 'Ese equipo ya no está Retenido.';
    }
    bd_consulta('UPDATE equipo SET ubicacion_bodega = ? WHERE id = ?', [$ubicacion, $equipo_id]);
    actividad('ubico_equipo', 'equipo', $equipo_id, $anterior['ubicacion_bodega'], $ubicacion, ['tipo' => 'trabajador', 'id' => $operario['id']]);
    return null;
}

// ---------------------------------------------------------------------------
// Clasificar (RF-46, RF-47)
// ---------------------------------------------------------------------------

const SQL_PENDIENTES_CLASIFICAR = "
      FROM equipo q
      JOIN categoria cat ON cat.id = q.categoria_id
      JOIN entrega en ON en.id = q.entrega_id
      LEFT JOIN sticker s ON s.id = q.sticker_id
      LEFT JOIN historial_estado h ON h.id = (SELECT MAX(h2.id) FROM historial_estado h2 WHERE h2.equipo_id = q.id AND h2.estado_nuevo = 'recibido')
      LEFT JOIN trabajador t ON t.id = h.trabajador_id
     WHERE q.estado = 'recibido'";

/** Equipos Recibidos que todavía no se clasifican, los que llevan más tiempo primero. */
function pendientes_clasificar(int $limite = 300): array
{
    $limite = max(1, min(500, $limite));
    return bd_filas(
        'SELECT q.id, q.marca_modelo, cat.nombre AS categoria, s.codigo AS sticker, en.canal,
                h.creado_en AS recibido_en, t.nombre AS recibido_por'
        . SQL_PENDIENTES_CLASIFICAR . " ORDER BY COALESCE(h.creado_en, q.actualizado_en), q.id LIMIT {$limite}"
    );
}

function pendientes_clasificar_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM equipo WHERE estado = 'recibido'");
}

/**
 * Clasifica un equipo Recibido. Si la categoría guarda datos pasa a Por diagnosticar;
 * si no, directo a Por definir destino. Devuelve ['error' => mensaje] o ['error' => null, 'estado' => nuevo].
 */
function equipo_clasificar(int $equipo_id, int $categoria_id, array $operario): array
{
    $categoria = bd_fila('SELECT id, nombre, guarda_datos FROM categoria WHERE id = ?', [$categoria_id]);
    if (!$categoria) {
        return ['error' => 'Elige la categoría del equipo.'];
    }

    $actor = ['tipo' => 'trabajador', 'id' => $operario['id']];
    $accion = $categoria['guarda_datos'] ? 'clasificar_con_datos' : 'clasificar_sin_datos';
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $anterior = bd_valor('SELECT cat.nombre FROM equipo q JOIN categoria cat ON cat.id = q.categoria_id WHERE q.id = ?', [$equipo_id]);
        try {
            $nuevo = equipo_cambiar_estado($equipo_id, $accion, 'operario', $actor);
        } catch (RuntimeException) {
            $pdo->rollBack();
            return ['error' => 'Ese equipo ya no está Recibido: puede estar retenido o ya clasificado.'];
        }
        bd_consulta('UPDATE equipo SET categoria_id = ? WHERE id = ?', [$categoria['id'], $equipo_id]);
        // Si el equipo no es lo que se declaró, queda registrado como corrección: el técnico y el dueño lo ven.
        actividad($anterior === $categoria['nombre'] ? 'clasifico_equipo' : 'corrigio_categoria', 'equipo', $equipo_id, $anterior, $categoria['nombre'], $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return ['error' => null, 'estado' => $nuevo, 'corregida' => $anterior !== $categoria['nombre'], 'anterior' => $anterior, 'categoria' => $categoria['nombre']];
}

// ---------------------------------------------------------------------------
// Equipo que llegó sin sticker (RF-41, RF-42)
// ---------------------------------------------------------------------------

/**
 * Registra un equipo sin sticker.
 * - Si trae un sticker libre (nunca vinculado) se usa ese código; si no, se genera uno interno RTI-IN-.
 * - Si la serie calza con un equipo declarado que aún no llega, se asocia a esa entrega
 *   y su sticker anterior se anula.
 * - Si no calza, queda como donación anónima: sin dueño, puntos ni correos.
 *
 * Devuelve ['errores' => [...]] o ['errores' => [], 'equipo_id' => n, 'sticker' => código,
 * 'interno' => bool, 'asociado' => texto|null, 'reporte' => fila|null].
 */
function equipo_sin_sticker_registrar(array $f, ?array $foto, array $operario): array
{
    $errores = [];
    $categoria = bd_fila('SELECT id, nombre FROM categoria WHERE id = ?', [(int) ($f['categoria_id'] ?? 0)]);
    $marca_modelo = texto_limpio((string) ($f['marca_modelo'] ?? ''));
    $serie = serie_normalizar((string) ($f['serie'] ?? ''));
    $peso = peso_leer((string) ($f['peso'] ?? ''));
    $codigo_libre = trim((string) ($f['sticker_libre'] ?? ''));

    if (!$categoria) {
        $errores['categoria_id'] = 'Elige qué tipo de equipo es.';
    }
    if (mb_strlen($marca_modelo) > 120) {
        $errores['marca_modelo'] = 'La marca y el modelo van en menos de 120 caracteres.';
    }
    if ($serie !== '' && !serie_valida($serie)) {
        $errores['serie'] = 'La serie o IMEI solo lleva letras, números y guiones (entre 4 y 40).';
    }
    if ($peso === null) {
        $errores['peso'] = 'Escribe el peso en kilos, por ejemplo 2,1 (entre 0,01 y ' . PESO_MAXIMO_KG . ').';
    }
    if ($codigo_libre !== '') {
        $codigo_libre = sticker_codigo_normalizar($codigo_libre);
        $sticker = $codigo_libre === '' ? null : bd_fila('SELECT id, estado FROM sticker WHERE codigo = ?', [$codigo_libre]);
        if ($codigo_libre === '') {
            $errores['sticker_libre'] = 'Ese código no tiene la forma de un sticker (RTI-ST-XXXXXXXX).';
        } elseif (!$sticker) {
            $errores['sticker_libre'] = 'No existe un sticker con ese código.';
        } elseif ($sticker['estado'] !== 'libre') {
            $errores['sticker_libre'] = $sticker['estado'] === 'anulado'
                ? 'Ese sticker está anulado: deja el campo vacío para generar uno interno.'
                : 'Ese sticker ya está vinculado a otro equipo: léelo en Recepción.';
        }
    }
    if ($errores) {
        return ['errores' => $errores];
    }

    // La foto se guarda antes: si después algo falla, se borra.
    [$nombre_foto, $error_foto] = $foto ? foto_archivo_guardar($foto) : [null, null];
    if ($error_foto) {
        return ['errores' => ['foto' => $error_foto]];
    }

    $actor = ['tipo' => 'trabajador', 'id' => $operario['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        // 1. El sticker que llevará: el libre que trae o uno interno nuevo.
        if ($codigo_libre !== '') {
            $libre = bd_fila("SELECT id FROM sticker WHERE codigo = ? AND estado = 'libre' FOR UPDATE", [$codigo_libre]);
            if (!$libre) {
                $pdo->rollBack();
                foto_borrar($nombre_foto);
                return ['errores' => ['sticker_libre' => 'Ese sticker acaba de usarse en otro equipo.']];
            }
            bd_consulta("UPDATE sticker SET estado = 'vinculado' WHERE id = ?", [$libre['id']]);
            $sticker_id = (int) $libre['id'];
            $codigo = $codigo_libre;
        } else {
            [$sticker_id, $codigo] = sticker_crear(null, 'vinculado', 'RTI-IN-');
        }

        // 2. ¿La serie calza con un equipo declarado que aún no llega?
        $declarado = $serie === '' ? null : bd_fila(
            "SELECT q.id, q.sticker_id, q.marca_modelo, cat.nombre AS categoria, en.codigo AS entrega, en.usuario_id,
                    u.tipo AS dueno_tipo, u.nombres, u.apellidos, e.razon_social
               FROM equipo q JOIN categoria cat ON cat.id = q.categoria_id JOIN entrega en ON en.id = q.entrega_id
               LEFT JOIN usuario u ON u.id = en.usuario_id LEFT JOIN empresa e ON e.usuario_id = u.id
              WHERE q.serie_declarada = ? AND q.estado IN ('declarado', 'en_punto_acopio', 'en_traslado')
              ORDER BY FIELD(q.estado, 'en_traslado', 'en_punto_acopio', 'declarado'), q.id LIMIT 1 FOR UPDATE",
            [$serie]
        );

        $asociado = null;
        if ($declarado) {
            $equipo_id = (int) $declarado['id'];
            equipo_cambiar_estado($equipo_id, 'recibir_sin_sticker', 'operario', $actor);
            // Primero se suelta el sticker anterior: el código de sticker es único por equipo.
            bd_consulta('UPDATE equipo SET sticker_id = ?, serie_leida = ?, peso_kg = ?, foto_recepcion = ? WHERE id = ?',
                [$sticker_id, $serie, $peso, $nombre_foto, $equipo_id]);
            if ($declarado['sticker_id']) {
                bd_consulta("UPDATE sticker SET estado = 'anulado' WHERE id = ?", [$declarado['sticker_id']]);
            }
            $asociado = equipo_nombre($declarado) . ' de ' . dueno_corto($declarado) . ' (entrega ' . $declarado['entrega'] . ')';
            actividad('registro_sin_sticker', 'equipo', $equipo_id, null, 'Asociado a la entrega ' . $declarado['entrega'] . ' · ' . $codigo, $actor);
        } else {
            $ultimo = (int) bd_valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo, 3) AS UNSIGNED)), 0) FROM entrega FOR UPDATE");
            bd_consulta('INSERT INTO entrega (codigo, usuario_id, canal, creada_en) VALUES (?, NULL, ?, ?)',
                ['E-' . str_pad((string) ($ultimo + 1), 5, '0', STR_PAD_LEFT), 'anonima', ahora()]);
            $entrega_id = (int) $pdo->lastInsertId();
            bd_consulta(
                'INSERT INTO equipo (entrega_id, sticker_id, categoria_id, marca_modelo, serie_leida, modalidad, quito_cuenta, peso_kg, foto_recepcion, estado, creado_en, actualizado_en)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$entrega_id, $sticker_id, $categoria['id'], $marca_modelo === '' ? null : $marca_modelo, $serie === '' ? null : $serie,
                 'donar', 'no_aplica', $peso, $nombre_foto, 'recibido', ahora(), ahora()]
            );
            $equipo_id = (int) $pdo->lastInsertId();
            bd_consulta('INSERT INTO historial_estado (equipo_id, estado_anterior, estado_nuevo, trabajador_id, creado_en) VALUES (?, NULL, ?, ?, ?)',
                [$equipo_id, 'recibido', $operario['id'], ahora()]);
            actividad('registro_sin_sticker', 'equipo', $equipo_id, null, 'Donación anónima · ' . $codigo, $actor);
        }

        // 3. ¿Coincide con un equipo reportado?
        $reporte = reporte_vigente_de([$serie], $equipo_id);
        if ($reporte) {
            equipo_retener_por_reporte($equipo_id, $reporte);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foto_borrar($nombre_foto);
        throw $e;
    }

    if ($reporte) {
        retencion_avisar($equipo_id, 'Coincide con el reporte de la denuncia N° ' . $reporte['n_denuncia'], 'El sistema, al registrarlo sin sticker');
    }
    return ['errores' => [], 'equipo_id' => $equipo_id, 'sticker' => $codigo, 'interno' => $codigo_libre === '',
            'asociado' => $asociado, 'reporte' => $reporte];
}

// ---------------------------------------------------------------------------
// Cerrar la recepción de un lote (RF-43)
// ---------------------------------------------------------------------------

/**
 * Cierra la recepción: los equipos que no se leyeron pasan a No recibido y se
 * avisa por correo a sus dueños. No se puede deshacer.
 * Devuelve [cantidad de no recibidos, error].
 */
function recepcion_cerrar(int $retiro_id, array $operario): array
{
    $actor = ['tipo' => 'trabajador', 'id' => $operario['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $lote = bd_fila('SELECT id, codigo FROM retiro WHERE id = ? AND confirmado_en IS NOT NULL AND recepcion_cerrada_en IS NULL FOR UPDATE', [$retiro_id]);
        if (!$lote) {
            $pdo->rollBack();
            return [0, 'Ese lote ya está cerrado o no existe.'];
        }
        $faltantes = bd_filas("SELECT id FROM equipo WHERE retiro_id = ? AND estado = 'en_traslado'", [$retiro_id]);
        foreach ($faltantes as $q) {
            equipo_cambiar_estado((int) $q['id'], 'cerrar_recepcion', 'operario', $actor);
        }
        bd_consulta('UPDATE retiro SET recepcion_cerrada_por = ?, recepcion_cerrada_en = ? WHERE id = ?', [$operario['id'], ahora(), $retiro_id]);
        $recibidos = (int) bd_valor('SELECT COUNT(*) FROM equipo WHERE retiro_id = ?', [$retiro_id]) - count($faltantes);
        actividad('cerro_recepcion', 'retiro', $lote['codigo'], null, $recibidos . ' recibidos, ' . count($faltantes) . ' no recibidos', $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Un correo por dueño, con todos sus equipos que no llegaron.
    if ($faltantes) {
        $marcas = implode(',', array_fill(0, count($faltantes), '?'));
        $filas = bd_filas(
            "SELECT q.marca_modelo, cat.nombre AS categoria, s.codigo AS sticker, en.codigo AS entrega,
                    u.id AS usuario_id, u.correo, u.nombres
               FROM equipo q JOIN categoria cat ON cat.id = q.categoria_id JOIN entrega en ON en.id = q.entrega_id
               JOIN usuario u ON u.id = en.usuario_id
               LEFT JOIN sticker s ON s.id = q.sticker_id
              WHERE q.id IN ({$marcas}) ORDER BY u.id, q.id",
            array_column($faltantes, 'id')
        );
        $por_dueno = [];
        foreach ($filas as $fila) {
            $por_dueno[$fila['usuario_id']]['dueno'] = $fila;
            $por_dueno[$fila['usuario_id']]['equipos'][] = [
                'nombre' => equipo_nombre($fila), 'sticker' => $fila['sticker'], 'entrega' => $fila['entrega'],
            ];
        }
        foreach ($por_dueno as $grupo) {
            $dueno = $grupo['dueno'];
            correo_enviar($dueno['correo'], count($grupo['equipos']) === 1 ? 'No recibimos tu equipo' : 'No recibimos algunos de tus equipos', 'equipo-no-recibido', [
                'nombre' => $dueno['nombres'],   // en las empresas es el nombre del contacto
                'equipos' => $grupo['equipos'],
                'enlace' => url_absoluta('usuario/entregas.php'),
            ]);
        }
    }
    return [count($faltantes), null];
}

/**
 * Si en la planta se corrigió la categoría de un equipo, devuelve la que se
 * había declarado (por ejemplo, se declaró "Computador" y era "Audio").
 * Sale del registro de actividad, que guarda el antes y el después.
 */
function equipo_categoria_declarada(int $equipo_id): ?string
{
    $antes = bd_valor(
        "SELECT antes FROM registro_actividad
          WHERE entidad = 'equipo' AND entidad_id = ? AND accion IN ('corrigio_categoria', 'clasifico_equipo') AND antes <> despues
          ORDER BY id LIMIT 1",
        [(string) $equipo_id]
    );
    return $antes === null ? null : (string) $antes;
}
