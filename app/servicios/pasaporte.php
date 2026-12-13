<?php
// -- El pasaporte digital: la historia firmada de cada equipo.
/**
 * Pasaporte digital del equipo.
 *
 * Es la idea del Pasaporte Digital de Producto que la Unión Europea crea con el
 * Reglamento (UE) 2024/1781 de Ecodiseño, aplicada a un equipo reutilizado: cada
 * equipo que RenuevaTI reacondiciona y dona, o vende, sale con una etiqueta QR.
 * Quien lo recibe (un estudiante, un colegio, un comprador) la escanea y ve su
 * historia verificada: cuándo llegó, qué estado tenía, cómo se borraron sus datos
 * (NIST SP 800-88) y a qué destino fue. Nunca muestra al dueño anterior ni la serie.
 *
 * Dos tiempos:
 *  1. Con el destino confirmado, el técnico imprime la etiqueta: se reserva el código RTI-P-.
 *  2. Al marcar la salida, el pasaporte se firma con la clave de los certificados
 *     (ECDSA P-256 + SHA-256) y la huella SHA-256 de su contenido se ancla en el
 *     registro de actividad encadenado. Desde ahí, cambiar un dato en la base rompe
 *     la firma, y borrar o cambiar el anclaje rompe la cadena: la página pública lo avisa.
 */

/** Destinos que dan una segunda vida al equipo: solo esos llevan pasaporte (lo reciclado se desarma). */
const PASAPORTE_DESTINOS = ['reacondicionar_donar', 'vender'];

/** Datos de la ficha técnica que se copian del diagnóstico, con su nombre en pantalla. */
const PASAPORTE_FICHA = ['modelo' => 'Modelo detectado', 'cpu' => 'Procesador', 'ram' => 'Memoria RAM', 'disco' => 'Almacenamiento', 'sistema' => 'Sistema'];

/**
 * Deja el código como "RTI-P-XXXXXXXX" o devuelve '' si no tiene la forma correcta.
 * Los códigos no usan 0, O, 1 ni I para que no se confundan al leerlos.
 */
function pasaporte_codigo_normalizar(string $entrada): string
{
    $codigo = strtoupper(preg_replace('/[\s._]/', '', $entrada) ?? '');
    if (preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $codigo)) {
        $codigo = 'RTI-P-' . $codigo;
    }
    $codigo = preg_replace('/^RTIP-?/', 'RTI-P-', $codigo) ?? $codigo;
    return preg_match('/^RTI-P-[A-HJ-NP-Z2-9]{8}$/', $codigo) ? $codigo : '';
}

/** ¿Este destino lleva pasaporte? */
function pasaporte_corresponde(?string $destino): bool
{
    return in_array($destino, PASAPORTE_DESTINOS, true);
}

/** Pasaporte de un equipo (reservado o ya emitido), o null si no tiene. */
function pasaporte_de_equipo(int $equipo_id): ?array
{
    return bd_fila('SELECT codigo, firma, creado_en, emitido_en FROM pasaporte WHERE equipo_id = ?', [$equipo_id]);
}

/** Dirección pública del pasaporte: es la que va en el QR. */
function pasaporte_url(string $codigo, bool $absoluta = false): string
{
    $ruta = 'pasaporte.php?codigo=' . rawurlencode($codigo);
    return $absoluta ? url_absoluta($ruta) : url($ruta);
}

/**
 * Reserva el código del pasaporte de un equipo y lo devuelve. Se llama al imprimir
 * la etiqueta; si el equipo ya tiene código, devuelve el mismo (la etiqueta se reimprime).
 */
function pasaporte_reservar(int $equipo_id): string
{
    for ($intento = 0; $intento < 5; $intento++) {
        $existente = bd_valor('SELECT codigo FROM pasaporte WHERE equipo_id = ?', [$equipo_id]);
        if ($existente) {
            return (string) $existente;
        }
        try {
            $codigo = 'RTI-P-' . codigo_aleatorio();
            bd_consulta('INSERT INTO pasaporte (codigo, equipo_id, creado_en) VALUES (?, ?, ?)', [$codigo, $equipo_id, ahora()]);
            return $codigo;
        } catch (PDOException $e) {
            // Código repetido, o dos pestañas reservando a la vez: se vuelve a mirar y a intentar.
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }
    }
    throw new RuntimeException('No se pudo reservar un código de pasaporte para el equipo ' . $equipo_id);
}

/** Todo lo que entra en el pasaporte, tal como está hoy en la base. Nunca incluye al dueño. */
function pasaporte_datos(string $codigo): ?array
{
    $p = bd_fila(
        "SELECT pa.codigo, pa.equipo_id, pa.firma, pa.creado_en, pa.emitido_en,
                cat.nombre AS categoria, cat.guarda_datos, q.marca_modelo, q.peso_kg,
                COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie,
                d.tipo AS destino, d.estado_equipo, d.confirmado_en AS destino_en, d.salida, d.salida_en,
                c.codigo AS certificado, c.firma AS certificado_firma, b.metodo AS borrado_metodo, b.creado_en AS borrado_en
           FROM pasaporte pa
           JOIN equipo q           ON q.id = pa.equipo_id
           JOIN categoria cat      ON cat.id = q.categoria_id
           LEFT JOIN destino d     ON d.equipo_id = q.id
           LEFT JOIN certificado c ON c.equipo_id = q.id
           LEFT JOIN borrado b     ON b.id = c.borrado_id
          WHERE pa.codigo = ?",
        [$codigo]
    );
    if (!$p) {
        return null;
    }
    $p['acta'] = acta_de_equipo((int) $p['equipo_id']);   // a qué organización llegó; el acta lleva su propia firma
    $p['recibido_en'] = bd_valor("SELECT MIN(creado_en) FROM historial_estado WHERE equipo_id = ? AND estado_nuevo = 'recibido'", [$p['equipo_id']]) ?: null;
    $diagnostico = bd_fila('SELECT modelo, cpu, ram, disco, sistema, tiene_datos, creado_en FROM diagnostico WHERE equipo_id = ? ORDER BY id DESC LIMIT 1', [$p['equipo_id']]);
    $p['diagnostico_en'] = $diagnostico['creado_en'] ?? null;
    $p['tiene_datos'] = $diagnostico ? (bool) $diagnostico['tiene_datos'] : null;
    $p['ficha'] = [];
    foreach (array_keys(PASAPORTE_FICHA) as $campo) {
        $valor = trim((string) ($diagnostico[$campo] ?? ''));
        if ($valor !== '') {
            $p['ficha'][$campo] = $valor;
        }
    }
    return $p;
}

/** Qué pasó con los datos del equipo: borrados (con certificado), sin datos o no guarda datos. */
function pasaporte_datos_estado(array $p): string
{
    if ($p['certificado']) {
        return 'borrados';
    }
    if (!$p['guarda_datos']) {
        return 'no_guarda';
    }
    return $p['tiene_datos'] === false ? 'sin_datos' : 'sin_certificado';
}

/**
 * Texto exacto que se firma: una línea por dato, siempre en el mismo orden.
 * Lleva la huella de la firma del certificado de borrado, así el pasaporte queda
 * atado a ese certificado y no a otro. La serie va como HMAC, igual que en el certificado.
 */
function pasaporte_contenido(array $p): string
{
    $linea = fn (?string $valor): string => trim(str_replace(["\r", "\n"], ' ', (string) $valor));
    $ficha = [];
    foreach ($p['ficha'] as $campo => $valor) {
        $ficha[] = $campo . '=' . $linea($valor);
    }
    $firma_certificado = $p['certificado_firma'] ? base64_decode((string) $p['certificado_firma'], true) : false;
    return implode("\n", [
        'RenuevaTI - Pasaporte digital del equipo',
        'formato: 1',
        'codigo: ' . $p['codigo'],
        'equipo: ' . $p['equipo_id'],
        'categoria: ' . $linea($p['categoria']),
        'marca_modelo: ' . $linea($p['marca_modelo']),
        'peso_kg: ' . ($p['peso_kg'] ?? '-'),
        'ficha: ' . ($ficha ? implode('; ', $ficha) : '-'),
        'serie_hmac: ' . certificado_serie_huella($p['codigo'], $p['serie']),
        'recibido_en: ' . ($p['recibido_en'] ?? '-'),
        'diagnostico_en: ' . ($p['diagnostico_en'] ?? '-'),
        'estado_equipo: ' . ($p['estado_equipo'] ?? '-'),
        'datos: ' . pasaporte_datos_estado($p),
        'certificado: ' . ($p['certificado'] ?? '-'),
        'certificado_firma_sha256: ' . ($firma_certificado !== false ? hash('sha256', $firma_certificado) : '-'),
        'borrado_metodo: ' . ($p['borrado_metodo'] ?? '-'),
        'borrado_en: ' . ($p['borrado_en'] ?? '-'),
        'destino: ' . ($p['destino'] ?? '-'),
        'destino_en: ' . ($p['destino_en'] ?? '-'),
        'salida: ' . ($p['salida'] ?? '-'),
        'salida_en: ' . ($p['salida_en'] ?? '-'),
        'emitido_en: ' . $p['emitido_en'],
    ]) . "\n";
}

/**
 * Emite el pasaporte cuando el equipo sale: lo firma y ancla la huella de su contenido
 * en el registro encadenado. Se llama dentro de la transacción que marca la salida.
 * Si ya estaba emitido no hace nada. Devuelve el código.
 */
function pasaporte_emitir(int $equipo_id, array $actor): string
{
    $codigo = pasaporte_reservar($equipo_id);
    if (bd_valor('SELECT firma FROM pasaporte WHERE codigo = ?', [$codigo])) {
        return $codigo;
    }
    bd_consulta('UPDATE pasaporte SET emitido_en = ? WHERE codigo = ?', [ahora(), $codigo]);
    firma_clave_privada();   // la crea si es la primera vez: la huella de la serie depende de ella
    $contenido = pasaporte_contenido(pasaporte_datos($codigo));
    $firma = '';
    if (!openssl_sign($contenido, $firma, firma_clave_privada(), OPENSSL_ALGO_SHA256)) {
        firma_vaciar_errores();
        throw new RuntimeException('OpenSSL no pudo firmar el pasaporte ' . $codigo);
    }
    bd_consulta('UPDATE pasaporte SET firma = ? WHERE codigo = ?', [base64_encode($firma), $codigo]);
    // El anclaje: un movimiento del registro con la huella del contenido. Al sellarse queda
    // encadenado con todos los demás; alterarlo rompe la cadena desde ese punto.
    actividad('emitio_pasaporte', 'pasaporte', $codigo, null, 'sha256:' . hash('sha256', $contenido), $actor);
    return $codigo;
}

/**
 * Comprueba un pasaporte. estado: 'valido', 'alterado', 'en_preparacion' (el equipo aún no
 * sale) o 'no_existe'. Revisa tres cosas: la firma del contenido, su anclaje en el registro
 * encadenado (que el movimiento exista, calce con el anterior y tenga la misma huella) y la
 * firma del certificado de borrado, si el equipo lo tiene.
 */
function pasaporte_verificar(string $codigo): array
{
    $p = pasaporte_datos($codigo);
    if (!$p) {
        return ['estado' => 'no_existe'];
    }
    if (!$p['emitido_en'] || !$p['firma']) {
        return ['estado' => 'en_preparacion', 'datos' => $p];
    }
    if (!firma_lista()) {
        return ['estado' => 'alterado', 'datos' => $p, 'firma_valida' => false];
    }

    $contenido = pasaporte_contenido($p);
    $huella = hash('sha256', $contenido);
    $firma = base64_decode((string) $p['firma'], true);
    $firma_valida = $firma !== false && openssl_verify($contenido, $firma, firma_clave_publica(), OPENSSL_ALGO_SHA256) === 1;
    firma_vaciar_errores();

    $campos = implode(', ', REGISTRO_CAMPOS_SELLO);
    $movimiento = bd_fila(
        "SELECT {$campos}, secuencia, hash FROM registro_actividad
          WHERE entidad = 'pasaporte' AND entidad_id = ? AND accion = 'emitio_pasaporte' ORDER BY id LIMIT 1",
        [$codigo]
    );
    if (!$movimiento) {
        $anclaje = ['estado' => 'falta'];
    } elseif (!$movimiento['hash']) {
        $anclaje = ['estado' => 'pendiente', 'creado_en' => $movimiento['creado_en']];   // se sella al terminar la petición
    } else {
        $calza = registro_eslabon_integro($movimiento) && hash_equals('sha256:' . $huella, (string) $movimiento['despues']);
        $anclaje = ['estado' => $calza ? 'integro' : 'roto', 'secuencia' => (int) $movimiento['secuencia'],
                    'hash' => (string) $movimiento['hash'], 'creado_en' => $movimiento['creado_en']];
    }

    $certificado = $p['certificado'] ? certificado_firma_estado($p['certificado'])['estado'] : null;
    $todo_bien = $firma_valida && in_array($anclaje['estado'], ['integro', 'pendiente'], true) && in_array($certificado, [null, 'valida'], true);
    return [
        'estado' => $todo_bien ? 'valido' : 'alterado',
        'datos' => $p,
        'contenido' => $contenido,
        'firma' => $firma,
        'huella' => $huella,
        'firma_valida' => $firma_valida,
        'anclaje' => $anclaje,
        'certificado' => $certificado,
        'con_serie' => serie_normalizar((string) $p['serie']) !== '',
    ];
}

/** ¿La serie que escribe quien tiene el equipo es la de este pasaporte? Nunca se muestra la serie. */
function pasaporte_serie_coincide(string $codigo, string $serie_escrita): bool
{
    $p = pasaporte_datos($codigo);
    if (!$p || !$p['firma'] || serie_normalizar((string) $p['serie']) === '' || serie_normalizar($serie_escrita) === '') {
        return false;
    }
    return hash_equals(certificado_serie_huella($codigo, $p['serie']), certificado_serie_huella($codigo, $serie_escrita));
}

/** Los hitos de la historia del equipo, en orden, para mostrarlos (y para la versión JSON). */
function pasaporte_hitos(array $p): array
{
    $metodos = metodos_borrado();
    $hitos = [];
    if ($p['recibido_en']) {
        $hitos[] = ['clave' => 'recibido', 'icono' => 'box-arrow-in-down', 'titulo' => 'Llegó a la planta de RenuevaTI', 'fecha' => $p['recibido_en'],
                    'texto' => 'Se pesó y se revisó que fuera el equipo declarado.'];
    }
    if ($p['diagnostico_en']) {
        $hitos[] = ['clave' => 'diagnostico', 'icono' => 'clipboard2-pulse', 'titulo' => 'Diagnóstico técnico', 'fecha' => $p['diagnostico_en'],
                    'texto' => 'Estado al recibirlo: ' . mb_strtolower(ESTADOS_EQUIPO[$p['estado_equipo']] ?? 'sin indicar') . '.'];
    }
    $datos = pasaporte_datos_estado($p);
    if ($datos === 'borrados') {
        $metodo = $metodos[$p['borrado_metodo']] ?? [$p['borrado_metodo'], ''];
        $hitos[] = ['clave' => 'borrado', 'icono' => 'shield-lock', 'titulo' => 'Datos borrados · NIST SP 800-88', 'fecha' => $p['borrado_en'],
                    'texto' => 'Método «' . $metodo[0] . '»: ' . mb_strtolower(mb_substr($metodo[1], 0, 1)) . mb_substr($metodo[1], 1), 'certificado' => $p['certificado']];
    } elseif ($datos === 'sin_datos') {
        $hitos[] = ['clave' => 'borrado', 'icono' => 'shield-check', 'titulo' => 'Revisado: no tenía datos', 'fecha' => $p['diagnostico_en'],
                    'texto' => 'El técnico comprobó que su memoria no guardaba información de nadie.'];
    } elseif ($datos === 'no_guarda') {
        $hitos[] = ['clave' => 'borrado', 'icono' => 'shield-check', 'titulo' => 'No guarda datos', 'fecha' => null,
                    'texto' => 'Por su tipo (' . mb_strtolower($p['categoria']) . '), no guarda información: no necesita borrado.'];
    }
    if ($p['destino'] && $p['destino_en']) {
        $hitos[] = ['clave' => 'destino', 'icono' => 'signpost-split', 'titulo' => 'Destino definido: ' . mb_strtolower(DESTINOS[$p['destino']][0] ?? $p['destino']), 'fecha' => $p['destino_en'],
                    'texto' => (DESTINOS[$p['destino']][1] ?? '') . '.'];
    }
    if ($p['salida'] && $p['salida_en']) {
        $hitos[] = ['clave' => 'salida', 'icono' => 'stars', 'titulo' => 'Salió de RenuevaTI: ' . $p['salida'], 'fecha' => $p['salida_en'],
                    'texto' => 'Empieza su segunda vida.'];
    }
    if (!empty($p['acta'])) {
        $hitos[] = ['clave' => 'comunidad', 'icono' => 'box2-heart', 'titulo' => 'Entregado a ' . $p['acta']['organizacion'], 'fecha' => $p['acta']['entregada_en'],
                    'texto' => 'En ' . $p['acta']['comuna'] . ($p['acta']['recibida_en'] ? '. La organización confirmó que llegó.' : '.'), 'acta' => $p['acta']['codigo']];
    }
    if ($p['emitido_en'] && $p['firma']) {
        $hitos[] = ['clave' => 'pasaporte', 'icono' => 'qr-code', 'titulo' => 'Pasaporte firmado y anclado', 'fecha' => $p['emitido_en'],
                    'texto' => 'Desde aquí su historia no se puede cambiar sin que esta página lo note.'];
    }
    return $hitos;
}

/** El pasaporte legible por máquina (JSON), como los datos de un pasaporte digital de producto. */
function pasaporte_json(array $v): array
{
    $p = $v['datos'];
    $iso = fn (?string $fecha): ?string => $fecha ? date(DATE_ATOM, (int) strtotime($fecha)) : null;
    $ficha = [];
    foreach ($p['ficha'] as $campo => $valor) {
        $ficha[$campo] = $valor;
    }
    return [
        'tipo' => 'RenuevaTI · Pasaporte digital del equipo',
        'formato' => 1,
        'codigo' => $p['codigo'],
        'url' => pasaporte_url($p['codigo'], true),
        'estado' => $v['estado'],
        'equipo' => [
            'categoria' => $p['categoria'],
            'marca_modelo' => $p['marca_modelo'],
            'peso_kg' => $p['peso_kg'] !== null ? (float) $p['peso_kg'] : null,
            'estado_al_recibirlo' => $p['estado_equipo'],
            'ficha' => (object) $ficha,
        ],
        'datos' => [
            'resultado' => pasaporte_datos_estado($p),
            'norma' => 'NIST SP 800-88',
            'metodo' => $p['borrado_metodo'],
            'borrado_en' => $iso($p['borrado_en']),
            'certificado' => $p['certificado'],
            'certificado_firma' => $v['certificado'] ?? null,
        ],
        'destino' => ['tipo' => $p['destino'], 'salida' => $p['salida'], 'salida_en' => $iso($p['salida_en'])],
        'entrega' => !empty($p['acta']) ? ['organizacion' => $p['acta']['organizacion'], 'comuna' => $p['acta']['comuna'], 'acta' => $p['acta']['codigo'], 'entregada_en' => $iso($p['acta']['entregada_en']), 'confirmada_en' => $iso($p['acta']['recibida_en'])] : null,
        'historia' => array_map(fn ($h) => ['hito' => $h['clave'], 'titulo' => $h['titulo'], 'fecha' => $iso($h['fecha'])], pasaporte_hitos($p)),
        'verificacion' => [
            'firma' => [
                'algoritmo' => FIRMA_ALGORITMO,
                'valida' => (bool) ($v['firma_valida'] ?? false),
                'valor_base64' => $p['firma'],
                'clave_publica' => url_absoluta('verificar.php?descargar=clave'),
                'huella_clave_sha256' => firma_lista() ? firma_huella() : null,
            ],
            'contenido_sha256' => $v['huella'] ?? null,
            'registro_encadenado' => [
                'estado' => $v['anclaje']['estado'] ?? null,
                'movimiento' => $v['anclaje']['secuencia'] ?? null,
                'sello_sha256' => $v['anclaje']['hash'] ?? null,
            ],
        ],
        'privacidad' => 'No incluye datos del dueño anterior. La serie no se muestra: solo se puede comprobar.',
        'emitido_en' => $iso($p['emitido_en']),
    ];
}

/**
 * Emite los pasaportes de los equipos que ya salieron (donados o vendidos) y no lo
 * tienen: los que salieron antes de que existiera el pasaporte o los de demostración.
 * Se ejecuta desde la consola (tareas/emitir-pasaportes.php) o al cargar la demo.
 */
function pasaportes_emitir_pendientes(): int
{
    $equipos = bd_filas(
        "SELECT d.equipo_id FROM destino d
           LEFT JOIN pasaporte pa ON pa.equipo_id = d.equipo_id
          WHERE d.tipo IN ('reacondicionar_donar', 'vender') AND d.salida IS NOT NULL AND pa.firma IS NULL
          ORDER BY d.salida_en, d.equipo_id"
    );
    $pdo = bd();
    $emitidos = 0;
    foreach ($equipos as $fila) {
        $pdo->beginTransaction();
        try {
            pasaporte_emitir((int) $fila['equipo_id'], ['tipo' => 'sistema', 'id' => null]);
            $pdo->commit();
            $emitidos++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
    registro_sellar_seguro();
    return $emitidos;
}
