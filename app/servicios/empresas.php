<?php
// -- Las entregas de empresas: la planilla CSV y el retiro en su dirección.
/**
 * Entregas de empresas (RF-19, RF-20, RF-30): lista de equipos en preparación,
 * lectura de la planilla CSV, guardado de la entrega y solicitudes de retiro.
 *
 * Mientras la empresa arma su entrega, los equipos viven en un "borrador"
 * dentro de la sesión. Nada se escribe en la base hasta que confirma.
 */

const BORRADOR_MAXIMO = 500;          // equipos por entrega
const CSV_MAXIMO_BYTES = 1048576;     // 1 MB

// ---------------------------------------------------------------------------
// Borrador
// ---------------------------------------------------------------------------

/** Equipos del borrador: cada uno es ['categoria_id', 'categoria', 'marca_modelo', 'serie']. */
function borrador_empresa(): array
{
    return $_SESSION['borrador_empresa'] ?? [];
}

function borrador_empresa_guardar(array $equipos): void
{
    $_SESSION['borrador_empresa'] = array_values($equipos);
}

/** Minúsculas y sin tildes, para comparar textos escritos de distintas formas. */
function texto_comparable(string $texto): string
{
    $texto = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''));
    return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
}

/**
 * Categorías indexadas por nombre comparable, más algunos nombres comunes
 * que la gente escribe en las planillas ("notebook", "monitor", "celular").
 */
function categorias_por_nombre(): array
{
    $mapa = [];
    foreach (categorias() as $c) {
        $mapa[texto_comparable($c['nombre'])] = $c;
    }
    $alias = [
        'computador' => ['notebook', 'laptop', 'pc', 'computadora', 'desktop', 'computador de escritorio'],
        'celular o tablet' => ['celular', 'tablet', 'telefono', 'smartphone', 'celular/tablet'],
        'pantalla' => ['monitor', 'pantallas'],
        'periferico' => ['perifericos', 'teclado', 'mouse', 'impresora'],
        'cables' => ['cable', 'cargador', 'cargadores'],
        'otro' => ['otros'],
    ];
    foreach ($alias as $nombre => $otros) {
        if (isset($mapa[$nombre])) {
            foreach ($otros as $otro) {
                $mapa[$otro] = $mapa[$nombre];
            }
        }
    }
    return $mapa;
}

/** Series de los equipos de la cuenta que siguen en proceso (para no declarar dos veces el mismo). */
function series_activas_de_usuario(int $usuario_id): array
{
    $series = bd_filas(
        "SELECT q.serie_declarada FROM equipo q JOIN entrega en ON en.id = q.entrega_id
          WHERE en.usuario_id = ? AND q.serie_declarada IS NOT NULL
            AND q.estado NOT IN ('finalizado', 'no_recibido', 'entregado_policia')",
        [$usuario_id]
    );
    return array_fill_keys(array_column($series, 'serie_declarada'), true);
}

/**
 * Valida un equipo (escrito a mano o leído de la planilla).
 * Devuelve [equipo limpio, null] o [null, mensaje de error].
 *
 * @param array $series_vistas serie => etiqueta de dónde apareció antes ("la fila 30", "esta entrega")
 */
function equipo_empresa_validar(array $fila, array $categorias, array $series_vistas, array $series_activas): array
{
    $nombre_categoria = trim((string) ($fila['categoria'] ?? ''));
    $marca_modelo = texto_limpio((string) ($fila['marca_modelo'] ?? ''));
    $serie = strtoupper(preg_replace('/\s+/', '', (string) ($fila['serie'] ?? '')) ?? '');

    if ($nombre_categoria === '') {
        return [null, 'Falta la categoría'];
    }
    $categoria = $categorias[texto_comparable($nombre_categoria)] ?? null;
    if (!$categoria) {
        return [null, 'No reconocemos la categoría "' . mb_substr($nombre_categoria, 0, 40) . '"'];
    }
    if (mb_strlen($marca_modelo) < 2) {
        return [null, 'Falta la marca y el modelo'];
    }
    if (mb_strlen($marca_modelo) > 120) {
        return [null, 'La marca y el modelo superan los 120 caracteres'];
    }
    if ($serie !== '') {
        if (!preg_match('/^[A-Z0-9\-\/]{4,40}$/', $serie)) {
            return [null, 'La serie solo lleva letras, números y guiones (entre 4 y 40)'];
        }
        if (isset($series_vistas[$serie])) {
            return [null, 'Serie repetida en ' . $series_vistas[$serie]];
        }
        if (isset($series_activas[$serie])) {
            return [null, 'Esa serie ya está declarada en tu cuenta'];
        }
    }
    return [[
        'categoria_id' => (int) $categoria['id'], 'categoria' => $categoria['nombre'],
        'marca_modelo' => $marca_modelo, 'serie' => $serie,
    ], null];
}

// ---------------------------------------------------------------------------
// Planilla CSV (RF-19)
// ---------------------------------------------------------------------------

/**
 * Lee la planilla y valida cada fila. No guarda nada.
 * Devuelve ['error' => mensaje] si el archivo no sirve, o
 * ['error' => null, 'leidas' => n, 'filas' => [equipos válidos], 'errores' => [['fila' => n, 'mensaje' => ...]]].
 *
 * Acepta lo que guarda Excel en Chile: separador punto y coma o coma, y texto
 * en UTF-8 o en la codificación antigua de Windows.
 */
function csv_equipos_leer(string $ruta, int $usuario_id, array $borrador): array
{
    $contenido = (string) file_get_contents($ruta);
    if ($contenido === '' || str_contains($contenido, "\0")) {
        return ['error' => 'El archivo está vacío o no es una planilla CSV. Guárdala desde Excel como "CSV (delimitado por comas)".'];
    }
    if (str_starts_with($contenido, "\xEF\xBB\xBF")) {
        $contenido = substr($contenido, 3);   // marca que Excel pone al inicio en UTF-8
    }
    if (!mb_check_encoding($contenido, 'UTF-8')) {
        $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
    }

    $primera = strtok($contenido, "\r\n");
    $separador = substr_count((string) $primera, ';') >= substr_count((string) $primera, ',') ? ';' : ',';

    $flujo = fopen('php://temp', 'r+');
    fwrite($flujo, $contenido);
    rewind($flujo);

    // Encabezado: decide qué columna es cada dato.
    $encabezado = fgetcsv($flujo, 0, $separador, '"', '');
    $columnas = [];
    $nombres = [
        'categoria' => ['categoria', 'tipo', 'tipo de equipo'],
        'marca_modelo' => ['marca_modelo', 'marca y modelo', 'marca modelo', 'modelo', 'equipo', 'descripcion'],
        'serie' => ['serie', 'n_serie', 'numero de serie', 'n° de serie', 'imei', 'serie o imei', 'n° de serie o imei', 'serie/imei'],
    ];
    foreach ((array) $encabezado as $i => $titulo) {
        $titulo = texto_comparable((string) $titulo);
        foreach ($nombres as $campo => $posibles) {
            if (!isset($columnas[$campo]) && in_array($titulo, $posibles, true)) {
                $columnas[$campo] = $i;
            }
        }
    }
    if (!isset($columnas['categoria'], $columnas['marca_modelo'])) {
        fclose($flujo);
        return ['error' => 'La primera fila debe tener los títulos "categoria", "marca_modelo" y "serie". Descarga la plantilla y úsala como base.'];
    }

    $categorias = categorias_por_nombre();
    $series_activas = series_activas_de_usuario($usuario_id);
    $series_vistas = [];
    foreach ($borrador as $equipo) {
        if ($equipo['serie'] !== '') {
            $series_vistas[$equipo['serie']] = 'un equipo que ya está en esta entrega';
        }
    }

    $filas = [];
    $errores = [];
    $numero = 1;   // la fila 1 es el encabezado
    $leidas = 0;
    while (($celdas = fgetcsv($flujo, 0, $separador, '"', '')) !== false) {
        $numero++;
        if ($celdas === [null] || trim(implode('', $celdas)) === '') {
            continue;   // línea en blanco
        }
        $leidas++;
        if ($leidas > BORRADOR_MAXIMO) {
            fclose($flujo);
            return ['error' => 'La planilla tiene más de ' . BORRADOR_MAXIMO . ' equipos. Divídela en dos entregas.'];
        }
        [$equipo, $error] = equipo_empresa_validar([
            'categoria' => $celdas[$columnas['categoria']] ?? '',
            'marca_modelo' => $celdas[$columnas['marca_modelo']] ?? '',
            'serie' => isset($columnas['serie']) ? ($celdas[$columnas['serie']] ?? '') : '',
        ], $categorias, $series_vistas, $series_activas);

        if ($error !== null) {
            $errores[] = ['fila' => $numero, 'mensaje' => $error];
            continue;
        }
        if ($equipo['serie'] !== '') {
            $series_vistas[$equipo['serie']] = 'la fila ' . $numero;
        }
        $filas[] = $equipo;
    }
    fclose($flujo);

    if ($leidas === 0) {
        return ['error' => 'La planilla solo tiene los títulos. Agrega un equipo por fila.'];
    }
    return ['error' => null, 'leidas' => $leidas, 'filas' => $filas, 'errores' => $errores];
}

// ---------------------------------------------------------------------------
// Retiro en la empresa (RF-20)
// ---------------------------------------------------------------------------

/** Equipos desde los que se retira en la dirección de la empresa (valor configurable, RNF-22). */
function umbral_retiro(): int
{
    return max(1, (int) parametro('umbral_empresa', '20'));
}

/** Primer y último día que se puede pedir para un retiro: de 2 a 60 días desde hoy. */
function retiro_rango_fechas(): array
{
    return [date('Y-m-d', strtotime('+2 days')), date('Y-m-d', strtotime('+60 days'))];
}

/** Revisa una fecha preferida. Devuelve el problema o null. */
function retiro_fecha_problema(string $fecha): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$d || $d->format('Y-m-d') !== $fecha) {
        return 'Elige una fecha válida.';
    }
    [$minimo, $maximo] = retiro_rango_fechas();
    if ($fecha < $minimo) {
        return 'Elige una fecha desde el ' . fecha_cl($minimo) . ': necesitamos al menos dos días para coordinar.';
    }
    if ($fecha > $maximo) {
        return 'Elige una fecha hasta el ' . fecha_cl($maximo) . '.';
    }
    if ($d->format('N') === '7') {
        return 'No retiramos los domingos. Elige otro día.';
    }
    return null;
}

/**
 * Guarda la entrega de una empresa con todos sus equipos, en una sola transacción.
 * Si $retiro viene, crea además la solicitud de retiro y avisa a los administradores.
 *
 * @param array      $equipos           equipos ya validados (los del borrador)
 * @param bool       $cuentas_quitadas  la empresa confirmó que celulares, tablets y Mac van sin cuentas
 * @param array|null $retiro            ['direccion', 'fecha_1', 'fecha_2' (o null)]
 * @param int|null   $pedido_id         pedido de la comunidad al que la empresa quiere ayudar
 * @return int id de la entrega creada
 */
function entrega_empresa_guardar(array $cuenta, array $equipos, bool $cuentas_quitadas, ?array $retiro, ?int $pedido_id = null): int
{
    if (!$equipos || count($equipos) > BORRADOR_MAXIMO) {
        throw new RuntimeException('La entrega debe tener entre 1 y ' . BORRADOR_MAXIMO . ' equipos.');
    }
    if (count($equipos) >= umbral_retiro() xor $retiro !== null) {
        throw new RuntimeException('La solicitud de retiro no corresponde a la cantidad de equipos.');
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $ultimo = (int) bd_valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo, 3) AS UNSIGNED)), 0) FROM entrega FOR UPDATE");
        $codigo = 'E-' . str_pad((string) ($ultimo + 1), 5, '0', STR_PAD_LEFT);
        bd_consulta('INSERT INTO entrega (codigo, usuario_id, canal, creada_en) VALUES (?, ?, ?, ?)',
            [$codigo, $cuenta['id'], $retiro ? 'retiro_empresa' : 'tacho', ahora()]);
        $entrega_id = (int) $pdo->lastInsertId();

        // Las consultas se preparan una vez y se ejecutan por cada equipo.
        $insertar = $pdo->prepare(
            "INSERT INTO equipo (entrega_id, categoria_id, marca_modelo, serie_declarada, modalidad, pedido_id, quito_cuenta, estado, creado_en, actualizado_en)
             VALUES (?, ?, ?, ?, 'donar', ?, ?, 'declarado', ?, ?)"
        );
        $historial = $pdo->prepare(
            "INSERT INTO historial_estado (equipo_id, estado_anterior, estado_nuevo, usuario_id, creado_en) VALUES (?, NULL, 'declarado', ?, ?)"
        );
        $ahora = ahora();
        // Solo los equipos del tipo que ese pedido necesita llevan la elección; el resto va a quien lo necesite.
        $acepta = [];
        foreach ($pedido_id ? array_unique(array_column($equipos, 'categoria_id')) : [] as $categoria_id) {
            $acepta[(int) $categoria_id] = pedido_acepta($pedido_id, (int) $categoria_id);
        }
        foreach ($equipos as $equipo) {
            $quito = equipo_pregunta_cuenta($equipo['categoria'], $equipo['marca_modelo'])
                ? ($cuentas_quitadas ? 'si' : 'no') : 'no_aplica';
            $insertar->execute([$entrega_id, $equipo['categoria_id'], $equipo['marca_modelo'],
                $equipo['serie'] === '' ? null : $equipo['serie'], !empty($acepta[(int) $equipo['categoria_id']]) ? $pedido_id : null, $quito, $ahora, $ahora]);
            $historial->execute([(int) $pdo->lastInsertId(), $cuenta['id'], $ahora]);
        }

        if ($retiro) {
            bd_consulta(
                'INSERT INTO solicitud_retiro (entrega_id, empresa_id, direccion, fecha_preferida_1, fecha_preferida_2, estado, creada_en)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$entrega_id, $cuenta['id'], $retiro['direccion'], $retiro['fecha_1'], $retiro['fecha_2'], 'pendiente', $ahora]
            );
        }
        actividad('declaro_entrega', 'entrega', $entrega_id, null, count($equipos) . ' equipos' . ($retiro ? ', con solicitud de retiro' : '') . (array_filter($acepta) ? ' · pedido ' . $pedido_id : ''));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    if ($retiro) {
        $datos = [
            'razon_social' => $cuenta['razon_social'], 'entrega' => $codigo, 'equipos' => count($equipos),
            'direccion' => $retiro['direccion'],
            'fechas' => fecha_cl($retiro['fecha_1']) . ($retiro['fecha_2'] ? ' o ' . fecha_cl($retiro['fecha_2']) : ''),
        ];
        correo_enviar($cuenta['correo'], 'Recibimos tu solicitud de retiro ' . $codigo, 'retiro-solicitado', $datos + ['nombre' => $cuenta['nombres']]);
        foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'administrador' AND activo = 1") as $admin) {
            correo_enviar($admin['correo'], 'Solicitud de retiro: ' . $cuenta['razon_social'] . ' (' . count($equipos) . ' equipos)', 'retiro-solicitado-admin', $datos);
        }
    }
    return $entrega_id;
}

/** Solicitudes de retiro de la empresa, con la cantidad de equipos y la fecha programada si ya la tiene. */
function solicitudes_retiro_de_empresa(int $empresa_id): array
{
    return bd_filas(
        'SELECT sr.id, sr.direccion, sr.fecha_preferida_1, sr.fecha_preferida_2, sr.estado, sr.creada_en,
                en.codigo AS entrega, r.fecha_programada,
                (SELECT COUNT(*) FROM equipo q WHERE q.entrega_id = sr.entrega_id) AS equipos
           FROM solicitud_retiro sr
           JOIN entrega en ON en.id = sr.entrega_id
           LEFT JOIN retiro r ON r.solicitud_id = sr.id
          WHERE sr.empresa_id = ?
          ORDER BY sr.creada_en DESC, sr.id DESC',
        [$empresa_id]
    );
}

/**
 * Cancela una solicitud que todavía no se programa. Los equipos quedan
 * declarados: la empresa puede llevarlos a un punto de acopio o eliminarlos.
 */
function solicitud_retiro_cancelar(array $cuenta, int $solicitud_id): bool
{
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $solicitud = bd_fila(
            "SELECT sr.id, sr.entrega_id, en.codigo FROM solicitud_retiro sr JOIN entrega en ON en.id = sr.entrega_id
              WHERE sr.id = ? AND sr.empresa_id = ? AND sr.estado = 'pendiente' FOR UPDATE",
            [$solicitud_id, $cuenta['id']]
        );
        if (!$solicitud) {
            $pdo->rollBack();
            return false;
        }
        bd_consulta("UPDATE solicitud_retiro SET estado = 'cancelada' WHERE id = ?", [$solicitud_id]);
        bd_consulta("UPDATE entrega SET canal = 'tacho' WHERE id = ?", [$solicitud['entrega_id']]);
        actividad('cancelo_solicitud_retiro', 'solicitud_retiro', $solicitud_id, 'pendiente', 'cancelada');
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'administrador' AND activo = 1") as $admin) {
        correo_enviar($admin['correo'], 'Solicitud de retiro cancelada: ' . $cuenta['razon_social'], 'retiro-cancelado-admin', [
            'razon_social' => $cuenta['razon_social'], 'entrega' => $solicitud['codigo'],
        ]);
    }
    return true;
}

// ---------------------------------------------------------------------------
// Sello "Empresa donante RenuevaTI" (RF-30)
// ---------------------------------------------------------------------------

/** El sello es para empresas aprobadas que ya tienen al menos un equipo recibido en la planta. */
function empresa_tiene_sello(array $cuenta): bool
{
    if ($cuenta['tipo'] !== 'empresa' || $cuenta['estado'] !== 'activa') {
        return false;
    }
    return (bool) bd_valor(
        "SELECT COUNT(*) FROM equipo q JOIN entrega en ON en.id = q.entrega_id
          WHERE en.usuario_id = ? AND q.estado NOT IN ('declarado', 'en_punto_acopio', 'en_traslado', 'no_recibido')",
        [$cuenta['id']]
    );
}

/** Dibujo del sello en SVG. El año es el de la primera donación recibida. */
function sello_svg(int $anio): string
{
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 300" width="300" height="300" role="img" aria-label="Empresa donante RenuevaTI">'
        . '<title>Empresa donante RenuevaTI</title>'
        . '<circle cx="150" cy="150" r="146" fill="#2f7252"/>'
        . '<circle cx="150" cy="150" r="136" fill="none" stroke="#ffffff" stroke-width="2"/>'
        . '<circle cx="150" cy="150" r="92" fill="#ffffff"/>'
        . '<path id="arco-arriba" d="M 38 150 A 112 112 0 0 1 262 150" fill="none"/>'
        . '<path id="arco-abajo" d="M 30 150 A 120 120 0 0 0 270 150" fill="none"/>'
        . '<text font-family="Arial, Helvetica, sans-serif" font-size="25" font-weight="700" fill="#ffffff" letter-spacing="3">'
        . '<textPath href="#arco-arriba" startOffset="50%" text-anchor="middle">EMPRESA DONANTE</textPath></text>'
        . '<text font-family="Arial, Helvetica, sans-serif" font-size="19" font-weight="700" fill="#ffffff" letter-spacing="3">'
        . '<textPath href="#arco-abajo" startOffset="50%" text-anchor="middle">DESDE ' . $anio . '</textPath></text>'
        . '<path d="M112 148 l26 26 l52 -56" fill="none" stroke="#2f7252" stroke-width="16" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<text x="150" y="212" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="24" font-weight="700" fill="#2f7252">Renueva<tspan fill="#2f3a42">TI</tspan></text>'
        . '</svg>';
}
