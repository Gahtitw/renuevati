<?php
// -- El trabajo del técnico: diagnóstico, borrado de datos y destino.
/**
 * Trabajo del técnico (RF-49 a RF-58): cola compartida, diagnóstico, borrado de
 * datos con certificado, destino con puntos, solicitud de aprobación y salida.
 *
 * Los cambios de estado pasan por equipo_cambiar_estado(). Aquí están las reglas
 * de negocio que los acompañan: qué destinos se permiten, cuántos puntos
 * corresponden y cuándo hace falta que apruebe un supervisor.
 */

const ESTADOS_EQUIPO = [
    'funciona' => 'Funciona', 'se_puede_reparar' => 'Se puede reparar', 'solo_reciclaje' => 'Solo reciclaje',
];
const DESTINOS = [
    'reacondicionar_donar' => ['Reacondicionar y donar', 'A una escuela, una junta de vecinos u otra organización', 'donado', 'Donado'],
    'vender'               => ['Vender reacondicionado', 'En la tienda de RenuevaTI', 'vendido', 'Vendido'],
    'reciclar'             => ['Reciclar', 'Se recuperan sus materiales', 'reciclado', 'Reciclado'],
];
/** Técnicas habituales de cada método, para sugerirlas al escribir. */
const TECNICAS_BORRADO = [
    'limpiar'  => ['Sobrescritura de una pasada', 'Restablecimiento de fábrica'],
    'purgar'   => ['Borrado criptográfico', 'ATA Secure Erase', 'NVMe Sanitize'],
    'destruir' => ['Trituración', 'Perforación del disco', 'Desmagnetización'],
];
const TECNICA_CUENTA_BLOQUEADA = 'Restablecimiento de fábrica';
const ESTADOS_TALLER = ['por_diagnosticar', 'por_borrar', 'por_definir_destino', 'esperando_aprobacion', 'con_destino'];
const SCRIPT_MAXIMO_BYTES = 262144;   // 256 KB

// ---------------------------------------------------------------------------
// Cola de trabajo (RF-49)
// ---------------------------------------------------------------------------

/** Cuántos equipos hay en cada paso de la cola. */
function cola_totales(): array
{
    $totales = array_fill_keys(ESTADOS_TALLER, 0);
    foreach (bd_filas("SELECT estado, COUNT(*) AS n FROM equipo WHERE estado IN ('" . implode("','", ESTADOS_TALLER) . "') GROUP BY estado") as $f) {
        $totales[$f['estado']] = (int) $f['n'];
    }
    return $totales;
}

/** Equipos de la cola, los que esperan hace más tiempo primero. $filtro es un estado de la cola o '' para todos. */
// -- La cola de trabajo: los equipos que esperan al técnico, primero los que llevan más tiempo.
function cola_tecnico(string $filtro = '', int $limite = 300): array
{
    $limite = max(1, min(500, $limite));
    $estados = in_array($filtro, ESTADOS_TALLER, true) ? [$filtro] : ESTADOS_TALLER;
    $marcas = implode(',', array_fill(0, count($estados), '?'));
    return bd_filas(
        "SELECT q.id, q.marca_modelo, q.estado, q.modalidad, cat.nombre AS categoria, s.codigo AS sticker,
                c.codigo AS certificado, d.tipo AS destino,
                COALESCE(h.creado_en, q.actualizado_en) AS desde,
                (SELECT b.resultado FROM borrado b WHERE b.equipo_id = q.id ORDER BY b.id DESC LIMIT 1) AS ultimo_borrado
           FROM equipo q
           JOIN categoria cat ON cat.id = q.categoria_id
           LEFT JOIN sticker s ON s.id = q.sticker_id
           LEFT JOIN certificado c ON c.equipo_id = q.id
           LEFT JOIN destino d ON d.equipo_id = q.id
           LEFT JOIN historial_estado h ON h.id = (SELECT MAX(h2.id) FROM historial_estado h2 WHERE h2.equipo_id = q.id AND h2.estado_nuevo = q.estado)
          WHERE q.estado IN ({$marcas})
          ORDER BY desde, q.id LIMIT {$limite}",
        $estados
    );
}

/** Texto del siguiente paso de un equipo de la cola. */
function cola_siguiente_paso(array $q): string
{
    return match ($q['estado']) {
        'por_diagnosticar'     => 'Diagnosticar',
        'por_borrar'           => ($q['ultimo_borrado'] ?? null) === 'fallo' ? 'Borrar (falló: solo Destruir)' : 'Borrar',
        'por_definir_destino'  => empty($q['certificado']) ? 'Definir destino (sin borrado)' : 'Definir destino',
        'esperando_aprobacion' => 'Esperando aprobación',
        'con_destino'          => 'Marcar salida',
        default                => '',
    };
}

// ---------------------------------------------------------------------------
// Ficha del equipo en el taller
// ---------------------------------------------------------------------------

/** Todo lo que el técnico necesita ver de un equipo, o null si no existe. */
function equipo_taller(int $id): ?array
{
    $q = equipo_recepcion($id);
    if (!$q) {
        return null;
    }
    $q['diagnostico'] = bd_fila('SELECT d.*, t.nombre AS tecnico FROM diagnostico d JOIN trabajador t ON t.id = d.tecnico_id WHERE d.equipo_id = ? ORDER BY d.id DESC LIMIT 1', [$id]);
    $q['borrados'] = bd_filas('SELECT b.*, t.nombre AS tecnico FROM borrado b JOIN trabajador t ON t.id = b.tecnico_id WHERE b.equipo_id = ? ORDER BY b.id', [$id]);
    $q['certificado'] = bd_fila('SELECT c.codigo, c.emitido_en, b.metodo, b.tecnica, b.herramienta FROM certificado c JOIN borrado b ON b.id = c.borrado_id WHERE c.equipo_id = ?', [$id]);
    $q['destino'] = bd_fila('SELECT d.*, t.nombre AS confirmado_por_nombre FROM destino d LEFT JOIN trabajador t ON t.id = d.confirmado_por WHERE d.equipo_id = ?', [$id]);
    $q['solicitud'] = bd_fila(
        'SELECT sa.*, t.nombre AS pedida_por_nombre, t2.nombre AS decidida_por_nombre
           FROM solicitud_aprobacion sa JOIN trabajador t ON t.id = sa.pedida_por LEFT JOIN trabajador t2 ON t2.id = sa.decidida_por
          WHERE sa.equipo_id = ? ORDER BY sa.id DESC LIMIT 1',
        [$id]
    );
    $q['borrado_fallo'] = (bool) array_filter($q['borrados'], fn ($b) => $b['resultado'] === 'fallo');
    return $q;
}

/**
 * Registro del equipo para la ficha: cambios de estado, diagnóstico, intentos
 * de borrado, certificado y solicitudes, del más antiguo al más nuevo.
 * Cada fila: ['fecha' => ..., 'texto' => ..., 'quien' => ...].
 */
function equipo_registro(array $q): array
{
    $filas = [];
    $nombres = [
        'declarado' => 'Declarado', 'en_punto_acopio' => 'En punto de acopio', 'en_traslado' => 'En traslado', 'recibido' => 'Recibido',
        'no_recibido' => 'No recibido', 'retenido' => 'Retenido', 'entregado_policia' => 'Entregado a la policía',
        'por_diagnosticar' => 'Clasificado: pasa a diagnóstico', 'por_borrar' => 'Por borrar', 'por_definir_destino' => 'Por definir destino',
        'esperando_aprobacion' => 'Pidió aprobación', 'con_destino' => 'Destino confirmado', 'finalizado' => 'Salió del local',
    ];
    $historial = bd_filas(
        'SELECT h.estado_nuevo, h.creado_en, h.usuario_id, t.nombre, t.rol FROM historial_estado h LEFT JOIN trabajador t ON t.id = h.trabajador_id
          WHERE h.equipo_id = ? ORDER BY h.id',
        [$q['id']]
    );
    foreach ($historial as $h) {
        $quien = $h['nombre'] ? nombre_corto($h['nombre']) . ' (' . mb_strtolower(ROLES_INTERNOS[$h['rol']] ?? '') . ')' : ($h['usuario_id'] ? dueno_corto($q) : 'Sistema');
        $filas[] = ['fecha' => $h['creado_en'], 'texto' => $nombres[$h['estado_nuevo']] ?? $h['estado_nuevo'], 'quien' => $quien];
    }
    if ($q['diagnostico']) {
        $filas[] = ['fecha' => $q['diagnostico']['creado_en'], 'texto' => 'Diagnóstico: ' . ESTADOS_EQUIPO[$q['diagnostico']['estado_equipo']],
                    'quien' => nombre_corto($q['diagnostico']['tecnico'])];
    }
    foreach ($q['borrados'] as $b) {
        $filas[] = ['fecha' => $b['creado_en'], 'texto' => 'Borrado (' . metodos_borrado()[$b['metodo']][0] . '): ' . ($b['resultado'] === 'completo' ? 'completo' : 'falló'),
                    'quien' => nombre_corto($b['tecnico'])];
    }
    if ($q['certificado']) {
        $filas[] = ['fecha' => $q['certificado']['emitido_en'], 'texto' => 'Certificado ' . $q['certificado']['codigo'], 'quien' => 'Sistema'];
    }
    $pasaporte = pasaporte_de_equipo((int) $q['id']);
    if ($pasaporte && $pasaporte['emitido_en']) {
        $filas[] = ['fecha' => $pasaporte['emitido_en'], 'texto' => 'Pasaporte digital ' . $pasaporte['codigo'], 'quien' => 'Sistema'];
    }
    usort($filas, fn ($a, $b) => strcmp($a['fecha'], $b['fecha']));
    return $filas;
}

// ---------------------------------------------------------------------------
// Diagnóstico (RF-50)
// ---------------------------------------------------------------------------

/**
 * Lee el archivo JSON que genera el script de diagnóstico.
 * Devuelve ['error' => mensaje] o ['error' => null, 'campos' => [...], 'json' => texto].
 */
function diagnostico_leer_script(array $archivo): array
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return ['error' => 'Elige el archivo .json que dejó el script.'];
    }
    if ($archivo['size'] > SCRIPT_MAXIMO_BYTES) {
        return ['error' => 'El archivo pesa demasiado para ser del script (máximo 256 KB).'];
    }
    $texto = (string) file_get_contents($archivo['tmp_name']);
    $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto) ?? $texto;   // Windows suele agregar una marca al inicio
    if (!mb_check_encoding($texto, 'UTF-8')) {
        $texto = mb_convert_encoding($texto, 'UTF-8', 'UTF-16LE, Windows-1252');
    }
    $datos = json_decode($texto, true);
    if (!is_array($datos) || array_is_list($datos)) {
        return ['error' => 'Ese archivo no es un JSON del script de diagnóstico.'];
    }

    $tomar = function (array $claves) use ($datos): string {
        foreach ($claves as $clave) {
            if (isset($datos[$clave]) && is_scalar($datos[$clave]) && trim((string) $datos[$clave]) !== '') {
                return texto_limpio((string) $datos[$clave]);
            }
        }
        return '';
    };
    // "HP" + "HP Pavilion 14" no debe quedar como "HP HP Pavilion 14".
    $fabricante = $tomar(['fabricante', 'manufacturer']);
    $modelo = $tomar(['modelo', 'model']);
    if ($fabricante !== '' && stripos($modelo, $fabricante) !== 0) {
        $modelo = trim($fabricante . ' ' . $modelo);
    }
    $ram = $tomar(['ram', 'memoria']);
    if ($ram === '' && isset($datos['ram_gb']) && is_numeric($datos['ram_gb'])) {
        $ram = (int) round((float) $datos['ram_gb']) . ' GB';
    }
    $disco = $tomar(['disco', 'disk']);
    if ($disco === '' && isset($datos['discos']) && is_array($datos['discos'])) {
        $partes = [];
        foreach (array_slice($datos['discos'], 0, 3) as $d) {
            if (is_array($d) && isset($d['capacidad_gb']) && is_numeric($d['capacidad_gb'])) {
                $tipo = isset($d['tipo']) && is_string($d['tipo']) && preg_match('/ssd|nvme|hdd/i', $d['tipo'], $m) ? strtoupper($m[0]) . ' ' : '';
                $partes[] = $tipo . (int) round((float) $d['capacidad_gb']) . ' GB';
            }
        }
        $disco = implode(' + ', $partes);
    }

    $campos = [
        'modelo'  => mb_substr($modelo, 0, 120),
        'serie'   => mb_substr(serie_normalizar($tomar(['serie', 'numero_serie', 'serial'])), 0, 40),
        'cpu'     => mb_substr($tomar(['procesador', 'cpu']), 0, 80),
        'ram'     => mb_substr($ram, 0, 20),
        'disco'   => mb_substr($disco, 0, 40),
        'sistema' => mb_substr($tomar(['sistema', 'so', 'os']), 0, 40),
    ];
    if (!array_filter($campos)) {
        return ['error' => 'El archivo no trae ninguno de los datos esperados (modelo, serie, procesador, RAM, disco o sistema).'];
    }
    if ($campos['serie'] !== '' && !serie_valida($campos['serie'])) {
        $campos['serie'] = '';   // series de relleno como "To be filled by O.E.M." no sirven
    }
    return ['error' => null, 'campos' => $campos, 'json' => json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
}

/**
 * Guarda el diagnóstico de un equipo Por diagnosticar.
 * - Con datos: pasa a Por borrar. Sin datos: pasa a Por definir destino.
 * - Si la serie coincide con un reporte vigente, queda Retenido y el diagnóstico no se guarda.
 * Devuelve ['errores' => [...]] o ['errores' => [], 'estado' => nuevo, 'reporte' => fila|null].
 */
// -- Aquí se guarda el diagnóstico y el equipo pasa a «Por borrar» (o se salta el borrado si no tiene datos).
function diagnostico_guardar(int $equipo_id, array $f, ?string $json_script, array $tecnico): array
{
    $errores = [];
    $v = [];
    foreach (['modelo' => 120, 'cpu' => 80, 'ram' => 20, 'disco' => 40, 'sistema' => 40, 'falla' => 255] as $campo => $maximo) {
        $v[$campo] = texto_limpio((string) ($f[$campo] ?? ''));
        if (mb_strlen($v[$campo]) > $maximo) {
            $errores[$campo] = "Usa como máximo {$maximo} caracteres.";
        }
    }
    $serie = serie_normalizar((string) ($f['serie'] ?? ''));
    $estado_equipo = (string) ($f['estado_equipo'] ?? '');
    $tiene_datos = (string) ($f['tiene_datos'] ?? '');
    $bloqueada = (string) ($f['cuenta_bloqueada'] ?? 'no');

    if ($serie !== '' && !serie_valida($serie)) {
        $errores['serie'] = 'La serie o IMEI solo lleva letras, números y guiones (entre 4 y 40).';
    }
    if (!isset(ESTADOS_EQUIPO[$estado_equipo])) {
        $errores['estado_equipo'] = 'Indica en qué estado está el equipo.';
    } elseif ($estado_equipo !== 'funciona' && mb_strlen($v['falla']) < 3) {
        $errores['falla'] = 'Describe la falla que observaste.';
    }
    if (!in_array($tiene_datos, ['si', 'no'], true)) {
        $errores['tiene_datos'] = 'Indica si tiene un disco o una memoria con datos.';
    }
    if (!in_array($bloqueada, ['si', 'no'], true)) {
        $errores['cuenta_bloqueada'] = 'Indica si la cuenta está bloqueada.';
    } elseif ($bloqueada === 'si' && $tiene_datos === 'no') {
        $errores['tiene_datos'] = 'Un equipo con la cuenta bloqueada guarda datos: marca «Sí» para que pase a borrado.';
    }
    if ($errores) {
        return ['errores' => $errores];
    }

    $actor = ['tipo' => 'trabajador', 'id' => $tecnico['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $q = bd_fila('SELECT estado, serie_declarada, serie_leida FROM equipo WHERE id = ? FOR UPDATE', [$equipo_id]);
        if (!$q || $q['estado'] !== 'por_diagnosticar') {
            $pdo->rollBack();
            return ['errores' => ['general' => 'Ese equipo ya no está Por diagnosticar: puede que otro técnico lo haya tomado.']];
        }
        $serie_final = $serie !== '' ? $serie : $q['serie_leida'];

        // La serie se vuelve a comparar con los reportes vigentes (RF-44).
        $reporte = reporte_vigente_de([$serie_final, $q['serie_declarada']], $equipo_id);
        if ($reporte) {
            equipo_cambiar_estado($equipo_id, 'retener', 'sistema', null);
            bd_consulta('INSERT INTO caso_retencion (equipo_id, reporte_id, motivo, retenido_en) VALUES (?, ?, ?, ?)',
                [$equipo_id, $reporte['id'], 'Coincide con el reporte de la denuncia N° ' . $reporte['n_denuncia'], ahora()]);
            bd_consulta('UPDATE equipo SET serie_leida = ? WHERE id = ?', [$serie_final, $equipo_id]);
            $pdo->commit();
            retencion_avisar($equipo_id, 'Coincide con el reporte de la denuncia N° ' . $reporte['n_denuncia'], 'El sistema, al diagnosticarlo');
            return ['errores' => [], 'estado' => 'retenido', 'reporte' => $reporte];
        }

        bd_consulta(
            'INSERT INTO diagnostico (equipo_id, tecnico_id, origen, datos_script, modelo, cpu, ram, disco, sistema, estado_equipo, falla, tiene_datos, creado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$equipo_id, $tecnico['id'], $json_script ? 'script' : 'manual', $json_script,
             $v['modelo'] ?: null, $v['cpu'] ?: null, $v['ram'] ?: null, $v['disco'] ?: null, $v['sistema'] ?: null,
             $estado_equipo, $v['falla'] ?: null, $tiene_datos === 'si' ? 1 : 0, ahora()]
        );
        bd_consulta('UPDATE equipo SET serie_leida = ?, cuenta_bloqueada = ? WHERE id = ?', [$serie_final, $bloqueada === 'si' ? 1 : 0, $equipo_id]);
        $nuevo = equipo_cambiar_estado($equipo_id, $tiene_datos === 'si' ? 'diagnosticar_con_datos' : 'diagnosticar_sin_datos', 'tecnico', $actor);
        actividad('diagnostico_equipo', 'equipo', $equipo_id, null,
            ESTADOS_EQUIPO[$estado_equipo] . ($tiene_datos === 'si' ? ' · con datos' : ' · sin datos') . ($bloqueada === 'si' ? ' · cuenta bloqueada' : ''), $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return ['errores' => [], 'estado' => $nuevo, 'reporte' => null];
}

// ---------------------------------------------------------------------------
// Borrado y certificado (RF-51, RF-52)
// ---------------------------------------------------------------------------

/** Métodos de borrado que se permiten para este equipo, según lo ocurrido antes. */
function borrado_metodos_permitidos(array $q): array
{
    if ($q['borrado_fallo']) {
        return ['destruir'];                 // un intento falló: solo queda destruir el soporte
    }
    if ($q['cuenta_bloqueada']) {
        return ['limpiar', 'destruir'];      // con la cuenta bloqueada solo sirve el restablecimiento de fábrica
    }
    return ['limpiar', 'purgar', 'destruir'];
}

/**
 * Registra un intento de borrado de un equipo Por borrar.
 * - Completo: genera el certificado, pasa a Por definir destino y avisa al dueño.
 * - Falló: el equipo sigue Por borrar y desde ahí solo se permite Destruir.
 * Devuelve ['errores' => [...]] o ['errores' => [], 'resultado' => 'completo'|'fallo', 'certificado' => código|null].
 */
// -- Aquí se guarda el borrado: si salió completo, se emite el certificado firmado y se avisa al dueño.
function borrado_guardar(int $equipo_id, array $f, array $tecnico): array
{
    $q = equipo_taller($equipo_id);
    if (!$q || $q['estado'] !== 'por_borrar') {
        return ['errores' => ['general' => 'Ese equipo ya no está Por borrar.']];
    }

    $errores = [];
    $metodo = (string) ($f['metodo'] ?? '');
    $tecnica = texto_limpio((string) ($f['tecnica'] ?? ''));
    $herramienta = texto_limpio((string) ($f['herramienta'] ?? ''));
    $resultado = (string) ($f['resultado'] ?? '');
    $permitidos = borrado_metodos_permitidos($q);

    if (!isset(metodos_borrado()[$metodo])) {
        $errores['metodo'] = 'Elige el método de borrado.';
    } elseif (!in_array($metodo, $permitidos, true)) {
        $errores['metodo'] = $q['borrado_fallo']
            ? 'Un intento anterior falló: solo se permite Destruir.'
            : 'Con la cuenta bloqueada solo se permite Limpiar (restablecimiento de fábrica) o Destruir.';
    }
    if ($q['cuenta_bloqueada'] && $metodo === 'limpiar') {
        $tecnica = TECNICA_CUENTA_BLOQUEADA;
    }
    if (mb_strlen($tecnica) < 3 || mb_strlen($tecnica) > 80) {
        $errores['tecnica'] = 'Escribe la técnica usada (entre 3 y 80 caracteres).';
    }
    if (mb_strlen($herramienta) < 2 || mb_strlen($herramienta) > 80) {
        $errores['herramienta'] = 'Escribe la herramienta o el programa usado (entre 2 y 80 caracteres).';
    }
    if (!in_array($resultado, ['completo', 'fallo'], true)) {
        $errores['resultado'] = 'Indica si el borrado se completó o falló.';
    }
    if ($errores) {
        return ['errores' => $errores];
    }

    $actor = ['tipo' => 'trabajador', 'id' => $tecnico['id']];
    $codigo = null;
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $estado = bd_valor('SELECT estado FROM equipo WHERE id = ? FOR UPDATE', [$equipo_id]);
        if ($estado !== 'por_borrar') {
            $pdo->rollBack();
            return ['errores' => ['general' => 'Ese equipo ya no está Por borrar: puede que otro técnico lo haya tomado.']];
        }
        bd_consulta('INSERT INTO borrado (equipo_id, tecnico_id, metodo, tecnica, herramienta, resultado, creado_en) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$equipo_id, $tecnico['id'], $metodo, $tecnica, $herramienta, $resultado, ahora()]);
        $borrado_id = (int) $pdo->lastInsertId();

        if ($resultado === 'completo') {
            do {
                $codigo = 'RTI-C-' . codigo_aleatorio();
            } while (bd_valor('SELECT COUNT(*) FROM certificado WHERE codigo = ?', [$codigo]));
            bd_consulta('INSERT INTO certificado (codigo, equipo_id, borrado_id, pdf_ruta, emitido_en) VALUES (?, ?, ?, ?, ?)',
                [$codigo, $equipo_id, $borrado_id, 'storage/certificados/' . $codigo . '.pdf', ahora()]);
            // Firma digital en la misma transacción: no existe un certificado sin firma.
            certificado_firmar($codigo);
            equipo_cambiar_estado($equipo_id, 'borrado_completo', 'tecnico', $actor);
            actividad('emitio_certificado', 'certificado', $codigo, null, metodos_borrado()[$metodo][0] . ' · ' . $tecnica, $actor);
        } else {
            actividad('borrado_fallido', 'equipo', $equipo_id, null, metodos_borrado()[$metodo][0] . ' · ' . $tecnica, $actor);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($codigo) {
        // El PDF y el correo van después de guardar: si fallan, el certificado igual existe y se puede regenerar.
        try {
            certificado_pdf_asegurar($codigo);
        } catch (Throwable $e) {
            error_log('No se pudo generar el PDF del certificado ' . $codigo . ': ' . $e->getMessage());
        }
        if ($dueno = equipo_dueno_contacto($equipo_id)) {
            correo_enviar($dueno['correo'], 'Borramos los datos de tu equipo: certificado ' . $codigo, 'certificado-emitido', [
                'nombre' => $dueno['nombres'], 'equipo' => equipo_nombre($q), 'codigo' => $codigo,
                'metodo' => metodos_borrado()[$metodo][0],
                'enlace' => url_absoluta('usuario/certificado.php?equipo=' . $equipo_id),
                'verificar' => url_absoluta('verificar.php?codigo=' . $codigo),
            ]);
        }
    }
    return ['errores' => [], 'resultado' => $resultado, 'certificado' => $codigo];
}

/** Correo y nombre del dueño de un equipo, o null si es una donación anónima. */
function equipo_dueno_contacto(int $equipo_id): ?array
{
    return bd_fila(
        'SELECT u.id, u.tipo, u.correo, u.nombres FROM equipo q JOIN entrega en ON en.id = q.entrega_id JOIN usuario u ON u.id = en.usuario_id
          WHERE q.id = ? AND u.eliminado_en IS NULL',
        [$equipo_id]
    );
}

// ---------------------------------------------------------------------------
// Destino y puntos (RF-53 a RF-57)
// ---------------------------------------------------------------------------

/** Estado del equipo que se usa para el destino: el del diagnóstico o, si no pasó por él, el que se indique. */
function destino_estado_equipo(array $q, string $indicado = ''): string
{
    if ($q['diagnostico']) {
        return $q['diagnostico']['estado_equipo'];
    }
    return isset(ESTADOS_EQUIPO[$indicado]) ? $indicado : '';
}

/** ¿El disco o la memoria se destruyó físicamente? */
function equipo_disco_destruido(array $q): bool
{
    return $q['certificado'] && $q['certificado']['metodo'] === 'destruir';
}

/**
 * Destinos permitidos (RF-54): tipo => motivo por el que NO se permite (o null si se permite).
 * Donar no se vende; con la cuenta bloqueada, el disco destruido o en estado
 * "solo reciclaje", el único destino es Reciclar.
 */
function destinos_permitidos(array $q, string $estado_equipo): array
{
    $solo_reciclar = null;
    if ($q['cuenta_bloqueada']) {
        $solo_reciclar = 'La cuenta está bloqueada';
    } elseif (equipo_disco_destruido($q)) {
        $solo_reciclar = 'El disco se destruyó';
    } elseif ($estado_equipo === 'solo_reciclaje') {
        $solo_reciclar = 'El estado es Solo reciclaje';
    }
    return [
        'reacondicionar_donar' => $solo_reciclar,
        'vender'               => $solo_reciclar ?? ($q['modalidad'] === 'donar' ? 'Se entregó para donar y una donación nunca se vende' : null),
        'reciclar'             => null,
    ];
}

/** Destino recomendado y el porqué: [tipo, explicación]. */
function destino_recomendado(array $q, string $estado_equipo): array
{
    $permitidos = destinos_permitidos($q, $estado_equipo);
    if ($permitidos['reacondicionar_donar'] !== null) {
        return ['reciclar', $permitidos['reacondicionar_donar'] . '.'];
    }
    if ($estado_equipo === 'funciona' && $permitidos['vender'] === null) {
        return ['vender', 'Funciona y la modalidad es Ganar puntos.'];
    }
    if ($estado_equipo === 'funciona') {
        return ['reacondicionar_donar', 'Funciona y se entregó para donar.'];
    }
    // Lo que da puntos se vende: con esa venta se pagan. Donarlo le cuesta a RenuevaTI y lo aprueba un supervisor.
    return $permitidos['vender'] === null
        ? ['vender', 'Se puede reparar y la modalidad es Ganar puntos: con la venta se pagan la reparación y los puntos.']
        : ['reacondicionar_donar', 'Se puede reparar antes de entregarlo.'];
}

/** ¿Este equipo da puntos? Solo los de personas en modalidad Ganar puntos. */
function equipo_da_puntos(array $q): bool
{
    return $q['modalidad'] === 'ganar_puntos' && !empty($q['usuario_id']) && ($q['dueno_tipo'] ?? '') === 'persona';
}

/** Puntos que corresponden a un equipo; 0 para las donaciones (RF-55). El cálculo está en economia.php. */
function puntos_sugeridos(array $q, string $estado_equipo, ?int $precio = null, int $reparacion = 0): int
{
    return puntos_calcular($q, $estado_equipo, $precio, $reparacion)['puntos'];
}

/**
 * ¿Hace falta que apruebe un supervisor? (RF-56) Devuelve 'ajuste', 'alto_valor', 'perdida' o null.
 * Ajuste mayor que ±X % de lo sugerido, precio estimado sobre el monto de alto valor, o un equipo
 * reutilizable con el que RenuevaTI quedaría perdiendo ($queda: lo que le queda, o null si no aplica).
 */
function destino_requiere_aprobacion(int $sugeridos, int $ajuste, string $tipo, ?int $precio, ?int $queda = null): ?string
{
    $maximo = (int) parametro('ajuste_maximo', '20');
    if ($ajuste !== 0 && abs($ajuste) * 100 > $maximo * $sugeridos) {
        return 'ajuste';
    }
    if ($tipo === 'vender' && $precio !== null && $precio > (int) parametro('monto_alto_valor', '300000')) {
        return 'alto_valor';
    }
    return $queda !== null && $queda < 0 ? 'perdida' : null;
}

/**
 * Deja confirmado el destino de un equipo que acaba de pasar a Con destino:
 * anota quién lo confirmó y suma los puntos al dueño si corresponde (RF-57), con el bono
 * de bienvenida si es su primer equipo que da puntos.
 * Debe llamarse dentro de una transacción. La usan el técnico y, al aprobar, el supervisor.
 */
function destino_dejar_confirmado(int $equipo_id, int $trabajador_id): void
{
    bd_consulta('UPDATE destino SET confirmado_por = ?, confirmado_en = ? WHERE equipo_id = ?', [$trabajador_id, ahora(), $equipo_id]);
    $q = bd_fila(
        "SELECT q.modalidad, en.usuario_id, u.tipo, d.puntos_finales
           FROM equipo q JOIN entrega en ON en.id = q.entrega_id LEFT JOIN usuario u ON u.id = en.usuario_id JOIN destino d ON d.equipo_id = q.id
          WHERE q.id = ?",
        [$equipo_id]
    );
    if ($q && $q['modalidad'] === 'ganar_puntos' && $q['usuario_id'] && $q['tipo'] === 'persona') {
        bd_valor('SELECT id FROM usuario WHERE id = ? FOR UPDATE', [$q['usuario_id']]);   // dos equipos a la vez no dan dos bonos
        $primero = !bd_valor("SELECT COUNT(*) FROM movimiento_puntos WHERE usuario_id = ? AND equipo_id <> ? AND estado = 'confirmado'", [$q['usuario_id'], $equipo_id]);
        bd_consulta(
            "INSERT INTO movimiento_puntos (usuario_id, equipo_id, puntos, bono, estado, creado_en) VALUES (?, ?, ?, ?, 'confirmado', ?)
             ON DUPLICATE KEY UPDATE puntos = VALUES(puntos), estado = 'confirmado'",
            [$q['usuario_id'], $equipo_id, (int) $q['puntos_finales'], $primero ? eco_parametros()['bono'] : 0, ahora()]
        );
    }
}

/** Avisa al dueño que su equipo ya tiene destino y cuántos puntos sumó. */
function destino_avisar_dueno(int $equipo_id): void
{
    $dueno = equipo_dueno_contacto($equipo_id);
    $q = $dueno ? equipo_taller($equipo_id) : null;
    if (!$q || !$q['destino']) {
        return;
    }
    $m = equipo_da_puntos($q) ? bd_fila("SELECT puntos, bono FROM movimiento_puntos WHERE equipo_id = ? AND estado = 'confirmado'", [$equipo_id]) : null;
    $puntos = $m ? (int) $m['puntos'] + (int) $m['bono'] : null;
    correo_enviar($dueno['correo'], 'Tu equipo ya tiene destino', 'destino-confirmado', [
        'nombre' => $dueno['nombres'], 'equipo' => equipo_nombre($q), 'destino' => DESTINOS[$q['destino']['tipo']][0],
        'puntos' => $puntos, 'pesos' => $puntos !== null ? puntos_a_pesos($puntos) : null,
        'porque' => $m ? puntos_explicacion(['bono' => $m['bono']] + $q['destino']) : '',
        'organizacion' => $q['destino']['pedido_id'] ? pedido_por_id((int) $q['destino']['pedido_id'])['organizacion'] : null,
        'enlace' => url_absoluta('usuario/equipo.php?id=' . $equipo_id),
    ]);
}

/**
 * Confirma el destino de un equipo Por definir destino, o pide aprobación si hace falta.
 * Devuelve ['errores' => [...]] o ['errores' => [], 'estado' => 'con_destino'|'esperando_aprobacion', 'motivo' => ...].
 */
// -- Aquí se confirma el destino y se suman los puntos (o se pide aprobación al supervisor si hace falta).
function destino_confirmar(int $equipo_id, array $f, array $tecnico): array
{
    $q = equipo_taller($equipo_id);
    if (!$q || $q['estado'] !== 'por_definir_destino') {
        return ['errores' => ['general' => 'Ese equipo ya no está Por definir destino.']];
    }

    $errores = [];
    $estado_equipo = destino_estado_equipo($q, (string) ($f['estado_equipo'] ?? ''));
    $tipo = (string) ($f['tipo'] ?? '');
    $precio_texto = preg_replace('/[\s.$]/', '', (string) ($f['precio_estimado'] ?? '')) ?? '';
    $reparacion_texto = preg_replace('/[\s.$]/', '', (string) ($f['costo_reparacion'] ?? '')) ?? '';
    $da_puntos = equipo_da_puntos($q);
    $ajuste_texto = preg_replace('/[\s.]/', '', (string) ($f['ajuste'] ?? '')) ?? '';
    $motivo = texto_limpio((string) ($f['motivo_ajuste'] ?? ''));
    $precio = null;
    $ajuste = 0;

    if ($estado_equipo === '') {
        $errores['estado_equipo'] = 'Indica en qué estado está el equipo: no pasó por diagnóstico.';
    }
    if (!isset(DESTINOS[$tipo])) {
        $errores['tipo'] = 'Elige el destino del equipo.';
    } elseif ($estado_equipo !== '' && ($impide = destinos_permitidos($q, $estado_equipo)[$tipo]) !== null) {
        $errores['tipo'] = $impide . ': ese destino no se permite.';
    }
    $reparacion = 0;
    $repara = null;   // lo que costó repararlo, si se anotó
    if ($tipo === 'vender' || ($tipo === 'reacondicionar_donar' && $da_puntos)) {
        if (!preg_match('/^\d{1,8}$/', $precio_texto) || (int) $precio_texto < 1000) {
            $errores['precio_estimado'] = $tipo === 'vender'
                ? 'Escribe el precio estimado en pesos, sin puntos ni signos (mínimo $1.000).'
                : 'Escribe a cuánto se vendería, aunque se done: de ahí salen los puntos de su dueño (mínimo $1.000).';
        } else {
            $precio = (int) $precio_texto;
        }
        if ($reparacion_texto !== '') {
            if (!preg_match('/^\d{1,8}$/', $reparacion_texto)) {
                $errores['costo_reparacion'] = 'Escribe el costo de repararlo en pesos, o 0 si no hay que repararlo.';
            } else {
                $reparacion = (int) $reparacion_texto;
                if ($precio !== null && $reparacion > $precio) {
                    $errores['costo_reparacion'] = 'Repararlo cuesta más que su precio: conviene reciclarlo.';
                }
            }
        }
        $repara = $precio !== null ? $reparacion : null;
    } elseif ($tipo === 'reacondicionar_donar' && $reparacion_texto !== '') {
        // Lo donado no lleva precio, pero sí lo que cuesta repararlo: lo pueden pagar los puntos que donó la gente.
        if (!preg_match('/^\d{1,7}$/', $reparacion_texto)) {
            $errores['costo_reparacion'] = 'Escribe el costo de repararlo en pesos, o 0 si no hay que repararlo.';
        } else {
            $reparacion = $repara = (int) $reparacion_texto;
        }
    }

    // A qué pedido de la comunidad va, si se dona: el que propone el reparto u otro, con su motivo.
    $eleccion = ['pedido_id' => null, 'motivo' => null, 'texto' => ''];
    if ($tipo === 'reacondicionar_donar' && !isset($errores['tipo'])) {
        $eleccion = reparto_eleccion($q, isset($f['pedido']) ? (string) $f['pedido'] : null, (string) ($f['motivo_pedido'] ?? ''));
        if ($eleccion['error']) {
            $errores[$eleccion['campo']] = $eleccion['error'];
        }
    }

    $sugeridos = $estado_equipo === '' ? 0 : puntos_sugeridos($q, $estado_equipo, $precio, $reparacion);
    if ($ajuste_texto !== '' && $ajuste_texto !== '0') {
        if (!$da_puntos) {
            $errores['ajuste'] = 'Este equipo no da puntos: no lleva ajuste.';
        } elseif (!preg_match('/^[+-]?\d{1,6}$/', $ajuste_texto)) {
            $errores['ajuste'] = 'El ajuste es un número de puntos, por ejemplo 200 o -150.';
        } else {
            $ajuste = (int) $ajuste_texto;
            if ($sugeridos + $ajuste < 0) {
                $errores['ajuste'] = 'El ajuste no puede dejar los puntos bajo cero.';
            }
        }
    }
    if ($ajuste !== 0 && (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255)) {
        $errores['motivo_ajuste'] = 'Explica el motivo del ajuste (entre 5 y 255 caracteres).';
    }
    if ($errores) {
        return ['errores' => $errores];
    }

    $finales = $sugeridos + $ajuste;
    // Si el equipo da puntos y se podía reutilizar, RenuevaTI no debería quedar perdiendo sin que alguien lo apruebe.
    // Lo que va por kilo (cables) se recicla siempre: no hay nada que aprobar.
    $por_kilo = $tipo === 'reciclar' && bd_valor('SELECT MAX(por_kg) FROM tabla_puntos WHERE categoria_id = ?', [$q['categoria_id']]);
    $cubre = $eleccion['pedido_id'] && $reparacion > 0 ? fondo_cubre($eleccion['pedido_id'], $reparacion) : ['pedido' => 0, 'comun' => 0];
    $queda = $da_puntos && !$por_kilo && !equipo_solo_se_recicla($q, $estado_equipo)
        ? eco_cuenta(['tipo' => $tipo, 'precio' => $precio, 'reparacion' => $reparacion - $cubre['pedido'] - $cubre['comun'], 'puntos' => $finales] + $q)['queda']
        : null;
    $requiere = destino_requiere_aprobacion($sugeridos, $ajuste, $tipo, $precio, $queda);
    $actor = ['tipo' => 'trabajador', 'id' => $tecnico['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $estado = bd_valor('SELECT estado FROM equipo WHERE id = ? FOR UPDATE', [$equipo_id]);
        if ($estado !== 'por_definir_destino') {
            $pdo->rollBack();
            return ['errores' => ['general' => 'Ese equipo ya no está Por definir destino: puede que otro técnico lo haya tomado.']];
        }
        if ($eleccion['pedido_id']) {
            // Con el pedido bloqueado se vuelve a mirar si todavía lo necesita: dos técnicos no llenan el mismo cupo.
            bd_valor('SELECT id FROM pedido WHERE id = ? FOR UPDATE', [$eleccion['pedido_id']]);
            if (!pedido_acepta($eleccion['pedido_id'], (int) $q['categoria_id'])) {
                $pdo->rollBack();
                return ['errores' => ['pedido' => 'Ese pedido se acaba de completar. Elige de nuevo a quién va.']];
            }
            $cubre = $reparacion > 0 ? fondo_cubre($eleccion['pedido_id'], $reparacion) : $cubre;
        }
        bd_consulta(
            'INSERT INTO destino (equipo_id, tipo, estado_equipo, precio_estimado, costo_reparacion, puntos_sugeridos, ajuste, motivo_ajuste, puntos_finales, pedido_id, motivo_pedido, fondo_pedido, fondo_comun)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE tipo = VALUES(tipo), estado_equipo = VALUES(estado_equipo), precio_estimado = VALUES(precio_estimado), costo_reparacion = VALUES(costo_reparacion),
                 puntos_sugeridos = VALUES(puntos_sugeridos), ajuste = VALUES(ajuste), motivo_ajuste = VALUES(motivo_ajuste),
                 puntos_finales = VALUES(puntos_finales), pedido_id = VALUES(pedido_id), motivo_pedido = VALUES(motivo_pedido),
                 fondo_pedido = VALUES(fondo_pedido), fondo_comun = VALUES(fondo_comun), confirmado_por = NULL, confirmado_en = NULL',
            [$equipo_id, $tipo, $estado_equipo, $precio, $repara, $sugeridos, $ajuste, $ajuste !== 0 ? $motivo : null, $finales,
             $eleccion['pedido_id'], $eleccion['motivo'], $cubre['pedido'], $cubre['comun']]
        );
        if ($eleccion['pedido_id']) {
            actividad('asigno_a_pedido', 'equipo', $equipo_id, null, pedido_por_id($eleccion['pedido_id'])['organizacion'] . ' · ' . $eleccion['texto'], $actor);
        }

        if ($requiere) {
            bd_consulta("INSERT INTO solicitud_aprobacion (equipo_id, motivo, pedida_por, pedida_en, estado) VALUES (?, ?, ?, ?, 'pendiente')",
                [$equipo_id, $requiere, $tecnico['id'], ahora()]);
            $nuevo = equipo_cambiar_estado($equipo_id, 'pedir_aprobacion', 'tecnico', $actor);
            actividad('pidio_aprobacion', 'equipo', $equipo_id, null,
                match ($requiere) {
                    'ajuste'     => "Ajuste de {$ajuste} sobre {$sugeridos} puntos",
                    'alto_valor' => 'Precio estimado $' . numero_cl($precio),
                    default      => 'RenuevaTI quedaría perdiendo $' . numero_cl(abs((int) $queda)),
                }, $actor);
        } else {
            $nuevo = equipo_cambiar_estado($equipo_id, 'confirmar_destino', 'tecnico', $actor);
            destino_dejar_confirmado($equipo_id, (int) $tecnico['id']);
            actividad('confirmo_destino', 'equipo', $equipo_id, null, DESTINOS[$tipo][0] . ' · ' . $finales . ' puntos', $actor);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($requiere) {
        foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'supervisor' AND activo = 1") as $supervisor) {
            correo_enviar($supervisor['correo'], 'Solicitud de aprobación de un destino', 'aprobacion-pedida', [
                'equipo' => equipo_nombre($q), 'sticker' => $q['sticker'] ?? 'Sin sticker', 'destino' => DESTINOS[$tipo][0],
                'motivo' => $requiere, 'sugeridos' => $sugeridos, 'ajuste' => $ajuste, 'finales' => $finales, 'precio' => $precio, 'queda' => $queda,
                'motivo_ajuste' => $motivo, 'quien' => nombre_corto($tecnico['nombre']),
            ]);
        }
    } else {
        destino_avisar_dueno($equipo_id);
    }
    return ['errores' => [], 'estado' => $nuevo, 'motivo' => $requiere, 'pedido_id' => $eleccion['pedido_id']];
}

/** El técnico cancela la solicitud de aprobación: el equipo vuelve a Por definir destino. Devuelve un error o null. */
function aprobacion_cancelar(int $equipo_id, array $tecnico): ?string
{
    $actor = ['tipo' => 'trabajador', 'id' => $tecnico['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $solicitud = bd_fila("SELECT id FROM solicitud_aprobacion WHERE equipo_id = ? AND estado = 'pendiente' ORDER BY id DESC LIMIT 1 FOR UPDATE", [$equipo_id]);
        try {
            equipo_cambiar_estado($equipo_id, 'cancelar', 'tecnico', $actor);
        } catch (RuntimeException) {
            $pdo->rollBack();
            return 'Ese equipo ya no está Esperando aprobación: puede que el supervisor ya haya respondido.';
        }
        pedido_soltar_equipo($equipo_id);
        if ($solicitud) {
            bd_consulta("UPDATE solicitud_aprobacion SET estado = 'cancelada', decidida_en = ? WHERE id = ?", [ahora(), $solicitud['id']]);
        }
        actividad('cancelo_aprobacion', 'equipo', $equipo_id, null, null, $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return null;
}

// ---------------------------------------------------------------------------
// Salida (RF-58)
// ---------------------------------------------------------------------------

/**
 * Saca un equipo del local: queda Finalizado, con su salida anotada y, si sigue en uso, con su pasaporte firmado.
 * Debe llamarse dentro de una transacción. La usan la salida de un solo equipo y las actas de la comunidad.
 * Devuelve [salida, código del pasaporte o null].
 */
function equipo_salir(int $equipo_id, string $tipo, string $rol, array $actor, ?int $acta_id = null): array
{
    equipo_cambiar_estado($equipo_id, 'marcar_salida', $rol, $actor);
    $salida = DESTINOS[$tipo][2];
    bd_consulta('UPDATE destino SET salida = ?, salida_en = ?, acta_id = ? WHERE equipo_id = ?', [$salida, ahora(), $acta_id, $equipo_id]);
    actividad('marco_salida', 'equipo', $equipo_id, null, DESTINOS[$tipo][3], $actor);
    // Si sigue en uso (donado o vendido), su historia ya no cambia: se firma su pasaporte digital.
    return [$salida, pasaporte_corresponde($tipo) ? pasaporte_emitir($equipo_id, $actor) : null];
}

/** Avisa al dueño que su equipo terminó su recorrido y, si fue a una organización, a cuál. */
function equipo_avisar_salida(int $equipo_id, string $salida, ?string $pasaporte): void
{
    $dueno = equipo_dueno_contacto($equipo_id);
    if (!$dueno) {
        return;
    }
    $acta = acta_de_equipo($equipo_id);
    correo_enviar($dueno['correo'], $acta ? 'Tu equipo va a ' . $acta['organizacion'] : 'Tu equipo terminó su recorrido', 'equipo-finalizado', [
        'nombre' => $dueno['nombres'], 'equipo' => equipo_nombre(equipo_recepcion($equipo_id)), 'salida' => $salida,
        'enlace' => url_absoluta('usuario/equipo.php?id=' . $equipo_id),
        'pasaporte' => $pasaporte ? pasaporte_url($pasaporte, true) : null,
        'organizacion' => $acta ? $acta['organizacion'] . ' (' . $acta['comuna'] . ')' : null,
    ]);
}

/**
 * Marca que el equipo salió del local. La salida corresponde al destino confirmado:
 * donado, vendido o reciclado. Queda Finalizado y se avisa al dueño. Devuelve un error o null.
 * Lo que va a un pedido de la comunidad no sale por aquí: sale con su acta (acta_emitir).
 */
// -- La salida: el equipo queda Finalizado y se firma su pasaporte digital.
function equipo_marcar_salida(int $equipo_id, array $trabajador, string $rol): ?string
{
    $actor = ['tipo' => 'trabajador', 'id' => $trabajador['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $destino = bd_fila('SELECT tipo, pedido_id FROM destino WHERE equipo_id = ? AND confirmado_en IS NOT NULL FOR UPDATE', [$equipo_id]);
        if (!$destino) {
            $pdo->rollBack();
            return 'Ese equipo todavía no tiene un destino confirmado.';
        }
        if ($destino['pedido_id']) {
            $pdo->rollBack();
            return 'Ese equipo va a un pedido de la comunidad: sale con su acta, desde «Entregas a la comunidad».';
        }
        try {
            [$salida, $pasaporte] = equipo_salir($equipo_id, $destino['tipo'], $rol, $actor);
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            if (bd_valor('SELECT estado FROM equipo WHERE id = ?', [$equipo_id]) === 'con_destino') {
                throw $e;   // no es el estado: falló otra cosa, como la firma del pasaporte
            }
            return 'Ese equipo ya no está Con destino: puede que su salida ya esté marcada.';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    equipo_avisar_salida($equipo_id, $salida, $pasaporte);
    return null;
}
