<?php
// -- Los pedidos de equipos de la comunidad.
/**
 * Ayuda a la comunidad: los pedidos de equipos.
 *
 * Una organización (escuela, junta de vecinos, biblioteca…) pide los equipos que necesita sin crear una cuenta:
 * llena un formulario, confirma su correo y el administrador revisa el pedido antes de publicarlo. Publicado,
 * cualquiera puede donar su equipo o sus puntos para ese pedido. Quién recibe cada equipo lo propone reparto.php
 * y cada entrega queda en un acta firmada (actas.php).
 *
 * Nunca son públicos el contacto, el correo, el RUT ni la dirección de la organización, y la organización
 * nunca sabe quién donó cada equipo.
 */

/** Tipos de organización: clave => [nombre, ícono]. */
const PEDIDO_TIPOS = [
    'escuela'       => ['Escuela o colegio', 'mortarboard'],
    'jardin'        => ['Jardín infantil', 'balloon'],
    'junta_vecinos' => ['Junta de vecinos', 'houses'],
    'biblioteca'    => ['Biblioteca o centro comunitario', 'book'],
    'adulto_mayor'  => ['Club de personas mayores', 'people'],
    'fundacion'     => ['Fundación u ONG', 'heart'],
    'otra'          => ['Otra organización sin fines de lucro', 'buildings'],
];

/** Lo que significa cada estado, con el color de su etiqueta. */
const PEDIDO_ESTADOS = [
    'sin_confirmar' => ['Falta confirmar el correo', 'neutro'],
    'pendiente'     => ['En revisión', 'alerta'],
    'publicado'     => ['Publicado', 'proceso'],
    'completo'      => ['Completo', 'ok'],
    'rechazado'     => ['No aprobado', 'error'],
    'cerrado'       => ['Cerrado', 'neutro'],
];

/** Estados en que un pedido sigue en curso: cada organización tiene uno a la vez. */
const PEDIDO_EN_CURSO = ['pendiente', 'publicado'];

/** Lo que no se pide: se reciben para reciclar o no se sabe qué son. */
const PEDIDO_NO_SE_PIDE = ['Cables', 'Otro'];

/** Cómo se nombra cada categoría al contarla: [uno, varios]. */
const CATEGORIA_CUENTA = [
    'Computador' => ['computador', 'computadores'], 'Celular o tablet' => ['celular o tablet', 'celulares o tablets'],
    'Pantalla' => ['pantalla', 'pantallas'], 'Audio' => ['equipo de audio', 'equipos de audio'],
    'Periférico' => ['periférico', 'periféricos'], 'Cables' => ['cable', 'cables'], 'Otro' => ['otro equipo', 'otros equipos'],
];

const PEDIDO_MOTIVO_MIN = 40;
const PEDIDO_MOTIVO_MAX = 600;
const APORTE_MINIMO = 10;

/** "1 computador", "4 pantallas". */
function categoria_contar(string $categoria, int $cantidad): string
{
    $nombres = CATEGORIA_CUENTA[$categoria] ?? [mb_strtolower($categoria), mb_strtolower($categoria)];
    return numero_cl($cantidad) . ' ' . $nombres[$cantidad === 1 ? 0 : 1];
}

/** Categorías que una organización puede pedir. */
function pedido_categorias(): array
{
    return array_values(array_filter(categorias(), fn ($c) => !in_array($c['nombre'], PEDIDO_NO_SE_PIDE, true)));
}

/** Comunas donde se entrega, con su centro aproximado: [comuna => [latitud, longitud]], en orden alfabético. */
function pedido_comunas(): array
{
    $comunas = asistente_conocimiento()['comunas'];
    uksort($comunas, fn ($a, $b) => strcmp(texto_comparable($a), texto_comparable($b)));
    return $comunas;
}

/** Cuántos equipos puede pedir una organización en un mismo pedido. */
function pedido_maximo(): int
{
    return max(1, (int) parametro('pedido_maximo', '30'));
}

/** Deja el código de seguimiento como "RTI-A-XXXXXXXX" o devuelve '' si no tiene la forma correcta. */
function pedido_codigo_normalizar(string $entrada): string
{
    $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $entrada) ?? '');
    $codigo = preg_replace('/^RTIA(?=[A-HJ-NP-Z2-9]{8}$)/', '', $codigo) ?? '';
    return preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $codigo) ? 'RTI-A-' . $codigo : '';
}

/** ¿El texto, que será público, lleva un correo, un teléfono o un RUT? */
function texto_con_datos_personales(string $texto): bool
{
    return preg_match('/[^\s@]+@[^\s@]+\.[^\s@]+/u', $texto) === 1                     // correo
        || preg_match('/\b\d{1,2}\.?\d{3}\.?\d{3}\s?-\s?[\dkK]\b/u', $texto) === 1     // RUT
        || preg_match('/(?:\+?56\s?)?\b9\s?\d{4}\s?\d{4}\b/u', $texto) === 1;          // celular
}

// ---------------------------------------------------------------------------
// Pedir
// ---------------------------------------------------------------------------

/** Revisa el texto público de un pedido. Devuelve el problema o null. */
function pedido_motivo_problema(string $motivo): ?string
{
    if (mb_strlen($motivo) < PEDIDO_MOTIVO_MIN || mb_strlen($motivo) > PEDIDO_MOTIVO_MAX) {
        return 'Cuenta para qué los necesitan, entre ' . PEDIDO_MOTIVO_MIN . ' y ' . PEDIDO_MOTIVO_MAX . ' caracteres.';
    }
    if (texto_con_datos_personales($motivo)) {
        return 'Este texto será público: quita los correos, teléfonos y RUT.';
    }
    return null;
}

/** Deja un texto libre en una sola línea, sin espacios repetidos. */
function texto_una_linea(string $texto): string
{
    return trim(preg_replace('/\s+/u', ' ', texto_limpio($texto)) ?? '');
}

/** Limpia y revisa un pedido. Devuelve [datos, errores por campo]. */
function pedido_validar(array $f): array
{
    $texto = fn (string $campo): string => is_string($f[$campo] ?? null) ? $f[$campo] : '';
    $d = [
        'organizacion' => texto_una_linea($texto('organizacion')),
        'tipo'         => $texto('tipo'),
        'rut'          => rut_normalizar($texto('rut')),
        'comuna'       => $texto('comuna'),
        'direccion'    => texto_una_linea($texto('direccion')),
        'contacto'     => texto_una_linea($texto('contacto')),
        'correo'       => correo_normalizar($texto('correo')),
        'personas'     => preg_match('/^\d{1,5}$/', trim($texto('personas'))) ? (int) trim($texto('personas')) : 0,
        'motivo'       => texto_una_linea($texto('motivo')),
        'items'        => [],
    ];
    $errores = [];
    if (mb_strlen($d['organizacion']) < 4 || mb_strlen($d['organizacion']) > 120) {
        $errores['organizacion'] = 'Escribe el nombre de la organización (entre 4 y 120 caracteres).';
    }
    if (!isset(PEDIDO_TIPOS[$d['tipo']])) {
        $errores['tipo'] = 'Elige qué tipo de organización es.';
    }
    if (!rut_valido($d['rut'])) {
        $errores['rut'] = 'El RUT no es válido. Revisa los números y el dígito verificador.';
    } elseif ((int) strtok($d['rut'], '-') < 50000000) {
        $errores['rut'] = 'Escribe el RUT de la organización, no el de una persona.';
    } elseif (pedido_en_curso_de_rut($d['rut'])) {
        $errores['rut'] = 'Esta organización ya tiene un pedido en curso. Cuando termine, podrá hacer otro.';
    }
    if (!isset(pedido_comunas()[$d['comuna']])) {
        $errores['comuna'] = 'Elige la comuna.';
    }
    if (mb_strlen($d['direccion']) < 8 || mb_strlen($d['direccion']) > 200) {
        $errores['direccion'] = 'Escribe la dirección donde recibirían los equipos: calle y número.';
    }
    if (!nombre_valido($d['contacto'], 3)) {
        $errores['contacto'] = 'Escribe el nombre de quien responde por la organización (solo letras).';
    }
    if (!correo_valido($d['correo'])) {
        $errores['correo'] = 'Escribe un correo válido: ahí te llega el enlace para confirmar el pedido.';
    }
    if ($d['personas'] < 1 || $d['personas'] > 20000) {
        $errores['personas'] = 'Escribe cuántas personas los usarán (entre 1 y 20.000).';
    }
    if ($problema = pedido_motivo_problema($d['motivo'])) {
        $errores['motivo'] = $problema;
    }
    [$d['items'], $problema] = pedido_items_leer((array) ($f['items'] ?? []));
    if ($problema) {
        $errores['items'] = $problema;
    }
    return [$d, $errores];
}

/** Lee las cantidades escritas por categoría. Devuelve [[categoria_id => cantidad], problema o null]. */
function pedido_items_leer(array $enviado): array
{
    $items = [];
    $problema = null;
    foreach (pedido_categorias() as $c) {
        $escrito = trim(is_string($enviado[$c['id']] ?? null) ? $enviado[$c['id']] : '');
        if ($escrito === '' || $escrito === '0') {
            continue;
        }
        if (!preg_match('/^\d{1,3}$/', $escrito)) {
            $problema = 'Las cantidades van en números, sin puntos ni letras.';
            continue;
        }
        $items[(int) $c['id']] = (int) $escrito;
    }
    if (!$problema && !$items) {
        $problema = 'Indica al menos un equipo.';
    }
    if (!$problema && array_sum($items) > pedido_maximo()) {
        $problema = 'Se pueden pedir hasta ' . pedido_maximo() . ' equipos en un mismo pedido.';
    }
    return [$items, $problema];
}

function pedido_en_curso_de_rut(string $rut, int $excepto = 0): bool
{
    return (bool) bd_valor("SELECT COUNT(*) FROM pedido WHERE rut = ? AND estado IN ('pendiente', 'publicado') AND id <> ?", [$rut, $excepto]);
}

/**
 * Crea un pedido y le envía a la organización el enlace para confirmar su correo. Hasta que lo abra no llega
 * al administrador. Devuelve ['errores' => [...]] o ['errores' => [], 'id' => n].
 */
function pedido_crear(array $f): array
{
    [$d, $errores] = pedido_validar($f);
    if (empty($f['acepta'])) {
        $errores['acepta'] = 'Para enviar el pedido, confirma que representas a la organización y acepta la política de privacidad.';
    }
    if ($errores) {
        return ['errores' => $errores];
    }
    $token = bin2hex(random_bytes(32));
    $horas = (int) config('seguridad.confirmar_horas');
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        do {
            $codigo = 'RTI-A-' . codigo_aleatorio();
        } while (bd_valor('SELECT COUNT(*) FROM pedido WHERE codigo = ?', [$codigo]));
        bd_consulta(
            'INSERT INTO pedido (codigo, organizacion, tipo, rut, comuna, direccion, contacto, correo, personas, motivo, estado, token_hash, token_vence_en, acepto_politica_en, creado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$codigo, $d['organizacion'], $d['tipo'], $d['rut'], $d['comuna'], $d['direccion'], $d['contacto'], $d['correo'], $d['personas'],
             $d['motivo'], 'sin_confirmar', hash('sha256', $token), ahora($horas * 3600), ahora(), ahora()]
        );
        $id = (int) $pdo->lastInsertId();
        foreach ($d['items'] as $categoria_id => $cantidad) {
            bd_consulta('INSERT INTO pedido_item (pedido_id, categoria_id, cantidad) VALUES (?, ?, ?)', [$id, $categoria_id, $cantidad]);
        }
        actividad('pidio_ayuda', 'pedido', $id, null, PEDIDO_TIPOS[$d['tipo']][0] . ' · ' . $d['comuna'], ['tipo' => 'sistema', 'id' => null]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    correo_enviar($d['correo'], 'Confirma el pedido de ' . $d['organizacion'], 'pedido-confirmar', [
        'nombre' => $d['contacto'], 'organizacion' => $d['organizacion'], 'pide' => pedido_resumen($id), 'horas' => $horas,
        'enlace' => url_absoluta('seguir-pedido.php?confirmar=' . $token),
    ]);
    return ['errores' => [], 'id' => $id];
}

/**
 * Abre el enlace del correo: el pedido pasa a revisión. Devuelve ['estado' => 'confirmado' | 'ya' | 'repetido' |
 * 'vencido', 'pedido' => fila o null].
 */
function pedido_confirmar(string $token): array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return ['estado' => 'vencido', 'pedido' => null];
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $p = bd_fila('SELECT * FROM pedido WHERE token_hash = ? FOR UPDATE', [hash('sha256', $token)]);
        $estado = match (true) {
            !$p                                                => 'vencido',
            $p['estado'] !== 'sin_confirmar'                   => 'ya',
            $p['token_vence_en'] < ahora()                     => 'vencido',
            pedido_en_curso_de_rut($p['rut'], (int) $p['id'])  => 'repetido',
            default                                            => 'confirmado',
        };
        if ($estado === 'confirmado') {
            bd_consulta("UPDATE pedido SET estado = 'pendiente', confirmado_en = ? WHERE id = ?", [ahora(), $p['id']]);
            actividad('confirmo_pedido', 'pedido', (int) $p['id'], 'sin_confirmar', 'pendiente', ['tipo' => 'sistema', 'id' => null]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    if ($estado === 'confirmado') {
        $datos = ['organizacion' => $p['organizacion'], 'comuna' => $p['comuna'], 'pide' => pedido_resumen((int) $p['id'])];
        pedido_enviar_seguimiento($p);
        foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'administrador' AND activo = 1") as $admin) {
            correo_enviar($admin['correo'], 'Pedido por revisar: ' . $p['organizacion'], 'pedido-por-revisar', $datos + ['enlace' => url_absoluta('admin/comunidad.php')]);
        }
    }
    return ['estado' => $estado, 'pedido' => $p];
}

/** Dirección de la página donde la organización sigue su pedido. */
function pedido_seguimiento(string $codigo): string
{
    return url_absoluta('seguir-pedido.php?codigo=' . rawurlencode($codigo));
}

/** Envía a la organización el enlace para seguir su pedido. */
function pedido_enviar_seguimiento(array $p): void
{
    correo_enviar($p['correo'], 'Tu pedido en RenuevaTI: ' . $p['codigo'], 'pedido-seguimiento', [
        'nombre' => $p['contacto'], 'organizacion' => $p['organizacion'], 'codigo' => $p['codigo'], 'pide' => pedido_resumen((int) $p['id']),
        'enlace' => pedido_seguimiento($p['codigo']),
    ]);
}

/** "10 computadores y 4 pantallas" */
function pedido_resumen(int $id): string
{
    $partes = array_map(
        fn ($i) => categoria_contar($i['nombre'], (int) $i['cantidad']),
        bd_filas('SELECT c.nombre, pi.cantidad FROM pedido_item pi JOIN categoria c ON c.id = pi.categoria_id WHERE pi.pedido_id = ? ORDER BY c.id', [$id])
    );
    return texto_enumerar($partes);
}

/** "a", "a y b" o "a, b y c". */
function texto_enumerar(array $partes): string
{
    $partes = array_values($partes);
    if (count($partes) < 2) {
        return $partes[0] ?? '';
    }
    $ultima = array_pop($partes);
    return implode(', ', $partes) . ' y ' . $ultima;
}

// ---------------------------------------------------------------------------
// Consultas
// ---------------------------------------------------------------------------

function pedido_por_id(int $id): ?array
{
    return bd_fila('SELECT * FROM pedido WHERE id = ?', [$id]);
}

function pedido_por_codigo(string $codigo): ?array
{
    return $codigo === '' ? null : bd_fila('SELECT * FROM pedido WHERE codigo = ?', [$codigo]);
}

/**
 * Cómo va cada pedido: [pedido_id => ['items' => [...], 'pide', 'entregados', 'preparacion', 'faltan', 'avance']].
 * Cada ítem: categoria_id, categoria, cantidad, entregados (con acta), preparacion (asignados, aún en la planta),
 * ofrecidos (alguien los donó para este pedido y todavía no se revisan) y faltan.
 */
function pedidos_avance(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $avance = [];
    foreach (bd_filas(
        "SELECT pi.pedido_id, pi.categoria_id, c.nombre AS categoria, pi.cantidad,
                (SELECT COUNT(*) FROM destino d JOIN equipo q ON q.id = d.equipo_id
                  WHERE d.pedido_id = pi.pedido_id AND q.categoria_id = pi.categoria_id AND d.acta_id IS NOT NULL) AS entregados,
                (SELECT COUNT(*) FROM destino d JOIN equipo q ON q.id = d.equipo_id
                  WHERE d.pedido_id = pi.pedido_id AND q.categoria_id = pi.categoria_id AND d.acta_id IS NULL) AS preparacion,
                (SELECT COUNT(*) FROM equipo q LEFT JOIN destino d ON d.equipo_id = q.id
                  WHERE q.pedido_id = pi.pedido_id AND q.categoria_id = pi.categoria_id AND d.pedido_id IS NULL
                    AND (d.id IS NULL OR d.tipo = 'reacondicionar_donar') AND q.estado NOT IN ('no_recibido', 'entregado_policia', 'finalizado')) AS ofrecidos
           FROM pedido_item pi JOIN categoria c ON c.id = pi.categoria_id
          WHERE pi.pedido_id IN ({$marcas}) ORDER BY pi.categoria_id",
        $ids
    ) as $f) {
        $item = ['categoria_id' => (int) $f['categoria_id'], 'categoria' => $f['categoria'], 'cantidad' => (int) $f['cantidad'],
                 'entregados' => (int) $f['entregados'], 'preparacion' => (int) $f['preparacion'], 'ofrecidos' => (int) $f['ofrecidos']];
        $item['faltan'] = max(0, $item['cantidad'] - $item['entregados'] - $item['preparacion']);
        $p = &$avance[(int) $f['pedido_id']];
        $p ??= ['items' => [], 'pide' => 0, 'entregados' => 0, 'preparacion' => 0, 'ofrecidos' => 0, 'faltan' => 0, 'avance' => 0.0];
        $p['items'][] = $item;
        $p['pide'] += $item['cantidad'];
        foreach (['entregados', 'preparacion', 'ofrecidos', 'faltan'] as $k) {
            $p[$k] += $item[$k];
        }
        $p['avance'] = $p['pide'] ? ($p['pide'] - $p['faltan']) / $p['pide'] : 0.0;
        unset($p);
    }
    return $avance;
}

/** Pedidos en los estados indicados, con su avance. Los publicados van de menos a más avanzado; el resto, del más nuevo al más antiguo. */
function pedidos_lista(array $estados, int $limite = 60): array
{
    $marcas = implode(',', array_fill(0, count($estados), '?'));
    $limite = max(1, min(300, $limite));
    $filas = bd_filas(
        "SELECT p.*, t.nombre AS decidido_por_nombre FROM pedido p LEFT JOIN trabajador t ON t.id = p.decidido_por
          WHERE p.estado IN ({$marcas}) ORDER BY COALESCE(p.terminado_en, p.decidido_en, p.confirmado_en, p.creado_en) DESC, p.id DESC LIMIT {$limite}",
        $estados
    );
    $avance = pedidos_avance(array_column($filas, 'id'));
    foreach ($filas as &$p) {
        $p += $avance[(int) $p['id']] ?? ['items' => [], 'pide' => 0, 'entregados' => 0, 'preparacion' => 0, 'ofrecidos' => 0, 'faltan' => 0, 'avance' => 0.0];
    }
    unset($p);
    if ($estados === ['publicado']) {
        usort($filas, fn ($a, $b) => [$a['avance'], $a['decidido_en'], $a['id']] <=> [$b['avance'], $b['decidido_en'], $b['id']]);
    }
    return $filas;
}

/** Un pedido que se puede ver en el sitio: publicado, completo o cerrado que alcanzó a recibir algo. */
function pedido_publico(int $id): ?array
{
    $p = bd_fila(
        "SELECT p.id, p.organizacion, p.tipo, p.comuna, p.personas, p.motivo, p.estado, p.decidido_en, p.terminado_en
           FROM pedido p WHERE p.id = ? AND (p.estado IN ('publicado', 'completo') OR (p.estado = 'cerrado' AND EXISTS (SELECT 1 FROM acta a WHERE a.pedido_id = p.id)))",
        [$id]
    );
    return $p ? $p + (pedidos_avance([$id])[$id] ?? []) : null;
}

/** Pedidos abiertos para quien dona: id, organización, comuna y cuántos faltan de cada categoría. */
function pedidos_para_elegir(): array
{
    $lista = [];
    foreach (pedidos_lista(['publicado']) as $p) {
        $faltan = [];
        foreach ($p['items'] as $i) {
            if ($i['faltan'] > 0) {
                $faltan[$i['categoria_id']] = $i;
            }
        }
        if ($faltan) {
            $lista[] = ['id' => (int) $p['id'], 'organizacion' => $p['organizacion'], 'comuna' => $p['comuna'], 'faltan' => $faltan];
        }
    }
    return $lista;
}

/** ¿El pedido está publicado y todavía necesita equipos de esa categoría? */
function pedido_acepta(int $pedido_id, int $categoria_id): bool
{
    if (bd_valor('SELECT estado FROM pedido WHERE id = ?', [$pedido_id]) !== 'publicado') {
        return false;
    }
    foreach (pedidos_avance([$pedido_id])[$pedido_id]['items'] ?? [] as $i) {
        if ($i['categoria_id'] === $categoria_id) {
            return $i['faltan'] > 0;
        }
    }
    return false;
}

/** Lo que se ha logrado en total: equipos entregados con acta, organizaciones y personas que los usan. */
function comunidad_cifras(): array
{
    $f = bd_fila(
        'SELECT (SELECT COUNT(*) FROM destino WHERE acta_id IS NOT NULL) AS equipos,
                (SELECT COUNT(DISTINCT a.pedido_id) FROM acta a) AS organizaciones,
                (SELECT COALESCE(SUM(p.personas), 0) FROM pedido p WHERE EXISTS (SELECT 1 FROM acta a WHERE a.pedido_id = p.id)) AS personas'
    );
    return array_map('intval', $f ?: ['equipos' => 0, 'organizaciones' => 0, 'personas' => 0]);
}

// ---------------------------------------------------------------------------
// Revisar (administrador)
// ---------------------------------------------------------------------------

function pedidos_pendientes_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM pedido WHERE estado = 'pendiente'");
}

/**
 * Publica o rechaza un pedido en revisión. Al publicar, el administrador puede ajustar las cantidades y quitar
 * del texto lo que no deba ser público. Devuelve los errores por campo (vacío si resultó).
 */
function pedido_decidir(int $id, bool $aprobar, array $f, array $admin): array
{
    $errores = [];
    $razon = texto_una_linea((string) ($f['razon'] ?? ''));
    $motivo = texto_una_linea((string) ($f['motivo'] ?? ''));
    $items = [];
    if ($aprobar) {
        if ($problema = pedido_motivo_problema($motivo)) {
            $errores['motivo'] = $problema;
        }
        [$items, $problema] = pedido_items_leer((array) ($f['items'] ?? []));
        if ($problema) {
            $errores['items'] = $problema;
        }
    } elseif (mb_strlen($razon) < 5 || mb_strlen($razon) > 255) {
        $errores['razon'] = 'Escribe por qué no se publica (entre 5 y 255 caracteres): se le envía a la organización.';
    }
    if ($errores) {
        return $errores;
    }
    $actor = ['tipo' => 'trabajador', 'id' => $admin['id']];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $p = bd_fila("SELECT * FROM pedido WHERE id = ? AND estado = 'pendiente' FOR UPDATE", [$id]);
        if (!$p) {
            $pdo->rollBack();
            return ['general' => 'Ese pedido ya no está en revisión.'];
        }
        $pedia = pedido_resumen($id);
        if ($aprobar) {
            bd_consulta('DELETE FROM pedido_item WHERE pedido_id = ?', [$id]);
            foreach ($items as $categoria_id => $cantidad) {
                bd_consulta('INSERT INTO pedido_item (pedido_id, categoria_id, cantidad) VALUES (?, ?, ?)', [$id, $categoria_id, $cantidad]);
            }
            bd_consulta("UPDATE pedido SET estado = 'publicado', motivo = ?, decidido_por = ?, decidido_en = ? WHERE id = ?", [$motivo, $admin['id'], ahora(), $id]);
        } else {
            bd_consulta("UPDATE pedido SET estado = 'rechazado', motivo_decision = ?, decidido_por = ?, decidido_en = ? WHERE id = ?", [$razon, $admin['id'], ahora(), $id]);
        }
        $queda = pedido_resumen($id);
        actividad($aprobar ? 'aprobo_pedido' : 'rechazo_pedido', 'pedido', $id, $pedia, $aprobar ? $queda : $razon, $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    correo_enviar($p['correo'], $aprobar ? 'Tu pedido ya está publicado en RenuevaTI' : 'Sobre tu pedido en RenuevaTI', 'pedido-decision', [
        'nombre' => $p['contacto'], 'organizacion' => $p['organizacion'], 'aprobado' => $aprobar, 'razon' => $razon, 'pide' => $queda, 'cambio' => $queda !== $pedia,
        'enlace' => pedido_seguimiento($p['codigo']), 'publico' => url_absoluta('comunidad.php?pedido=' . $id),
    ]);
    return [];
}

/**
 * Cierra un pedido antes de completarlo. Los equipos que esperaban en la planta para él quedan disponibles para
 * otros, y lo que sobre de sus puntos ayuda a los demás pedidos. Devuelve un error o null.
 */
function pedido_cerrar(int $id, string $razon, ?array $trabajador): ?string
{
    $razon = texto_una_linea($razon);
    if (mb_strlen($razon) < 5 || mb_strlen($razon) > 255) {
        return 'Escribe por qué se cierra (entre 5 y 255 caracteres).';
    }
    $actor = $trabajador ? ['tipo' => 'trabajador', 'id' => $trabajador['id']] : ['tipo' => 'sistema', 'id' => null];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $p = bd_fila("SELECT * FROM pedido WHERE id = ? AND estado IN ('pendiente', 'publicado') FOR UPDATE", [$id]);
        if (!$p) {
            $pdo->rollBack();
            return 'Ese pedido ya está cerrado o completo.';
        }
        $libera = bd_consulta('UPDATE destino SET pedido_id = NULL, motivo_pedido = NULL, fondo_pedido = 0, fondo_comun = 0 WHERE pedido_id = ? AND acta_id IS NULL', [$id])->rowCount();
        bd_consulta("UPDATE pedido SET estado = 'cerrado', motivo_decision = ?, terminado_en = ? WHERE id = ?", [$razon, ahora(), $id]);
        actividad('cerro_pedido', 'pedido', $id, $p['estado'], $razon . ($libera ? ' · ' . $libera . ($libera === 1 ? ' equipo queda disponible' : ' equipos quedan disponibles') : ''), $actor);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    correo_enviar($p['correo'], 'Cerramos tu pedido en RenuevaTI', 'pedido-cerrado', [
        'nombre' => $p['contacto'], 'organizacion' => $p['organizacion'], 'razon' => $razon, 'propio' => $trabajador === null,
    ]);
    return null;
}

/** El equipo vuelve a definir su destino: deja libre su cupo en el pedido y lo que había reservado del fondo. */
function pedido_soltar_equipo(int $equipo_id): void
{
    bd_consulta('UPDATE destino SET pedido_id = NULL, motivo_pedido = NULL, fondo_pedido = 0, fondo_comun = 0 WHERE equipo_id = ? AND acta_id IS NULL', [$equipo_id]);
}

/** Borra los pedidos que nadie confirmó y cuyo enlace venció hace más de una semana: solo tenían datos de contacto. */
function pedidos_borrar_sin_confirmar(): int
{
    return bd_consulta("DELETE FROM pedido WHERE estado = 'sin_confirmar' AND token_vence_en < ?", [ahora(-7 * 86400)])->rowCount();
}

// ---------------------------------------------------------------------------
// Donar puntos a un pedido
// ---------------------------------------------------------------------------

/**
 * Una persona dona puntos a un pedido: pagan la reparación de sus equipos. Se descuentan del saldo igual que un
 * canje, dentro de una transacción que bloquea la fila de la persona. Devuelve ['error' => ...] o
 * ['error' => null, 'saldo' => n].
 */
function aporte_hacer(array $cuenta, int $pedido_id, int $puntos): array
{
    if ($cuenta['tipo'] !== 'persona' || $cuenta['estado'] !== 'activa') {
        return ['error' => 'Solo las cuentas de persona tienen puntos.'];
    }
    if ($puntos < APORTE_MINIMO) {
        return ['error' => 'Se pueden donar desde ' . APORTE_MINIMO . ' puntos.'];
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        bd_valor('SELECT id FROM usuario WHERE id = ? FOR UPDATE', [$cuenta['id']]);
        $p = bd_fila("SELECT id, organizacion FROM pedido WHERE id = ? AND estado = 'publicado' FOR UPDATE", [$pedido_id]);
        if (!$p) {
            $pdo->rollBack();
            return ['error' => 'Ese pedido ya no está abierto.'];
        }
        $saldo = puntos_saldo((int) $cuenta['id']);
        if ($saldo < $puntos) {
            $pdo->rollBack();
            return ['error' => $saldo < APORTE_MINIMO ? 'Todavía no tienes puntos para donar.' : 'Tienes ' . numero_cl($saldo) . ' puntos: no alcanzan para donar ' . numero_cl($puntos) . '.'];
        }
        bd_consulta('INSERT INTO aporte (usuario_id, pedido_id, puntos, pesos, creado_en) VALUES (?, ?, ?, ?, ?)',
            [$cuenta['id'], $pedido_id, $puntos, puntos_a_pesos($puntos), ahora()]);
        actividad('aporto_puntos', 'pedido', $pedido_id, (string) $saldo, (string) ($saldo - $puntos));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    correo_enviar($cuenta['correo'], 'Donaste puntos a ' . $p['organizacion'], 'aporte-hecho', [
        'nombre' => cuenta_nombre($cuenta), 'organizacion' => $p['organizacion'], 'puntos' => $puntos, 'pesos' => puntos_a_pesos($puntos),
        'saldo' => $saldo - $puntos, 'enlace' => url_absoluta('comunidad.php?pedido=' . $pedido_id),
    ]);
    return ['error' => null, 'saldo' => $saldo - $puntos];
}

/** El fondo de un pedido, en pesos: lo que donó la gente en puntos, lo que ya pagó reparaciones y lo que queda. */
function fondo_pedido(int $pedido_id): array
{
    $aportado = (int) bd_valor('SELECT COALESCE(SUM(pesos), 0) FROM aporte WHERE pedido_id = ?', [$pedido_id]);
    $usado = (int) bd_valor('SELECT COALESCE(SUM(fondo_pedido), 0) FROM destino WHERE pedido_id = ?', [$pedido_id]);
    return ['aportado' => $aportado, 'usado' => $usado, 'saldo' => max(0, $aportado - $usado)];
}

/** Lo que sobró de los pedidos que ya terminaron y todavía no se usa: ayuda a los demás. */
function fondo_comun(): int
{
    $sobra = (int) bd_valor("SELECT COALESCE(SUM(a.pesos), 0) FROM aporte a JOIN pedido p ON p.id = a.pedido_id WHERE p.estado IN ('completo', 'cerrado')")
           - (int) bd_valor("SELECT COALESCE(SUM(d.fondo_pedido), 0) FROM destino d JOIN pedido p ON p.id = d.pedido_id WHERE p.estado IN ('completo', 'cerrado')");
    return max(0, $sobra - (int) bd_valor('SELECT COALESCE(SUM(fondo_comun), 0) FROM destino'));
}

/** Cuánto de una reparación pagan los puntos donados: primero los de ese pedido y después lo que sobró de otros. */
function fondo_cubre(int $pedido_id, int $reparacion): array
{
    $propio = min($reparacion, fondo_pedido($pedido_id)['saldo']);
    return ['pedido' => $propio, 'comun' => min($reparacion - $propio, fondo_comun())];
}

/** Puntos donados por las personas en total (para la cuenta de los puntos). */
function aportes_puntos_total(): int
{
    return (int) bd_valor('SELECT COALESCE(SUM(puntos), 0) FROM aporte');
}

// ---------------------------------------------------------------------------
// Lo que ve quien ayudó
// ---------------------------------------------------------------------------

/** A quién ha ayudado una cuenta: organizaciones que recibieron sus equipos o sus puntos, lo más reciente primero. */
function ayuda_de_usuario(int $usuario_id): array
{
    $ayuda = [];
    foreach (bd_filas(
        "SELECT p.id, p.organizacion, p.comuna, COUNT(*) AS equipos, MAX(a.entregada_en) AS fecha, MAX(a.recibida_en) AS recibida_en,
                MAX(CASE WHEN a.mensaje_oculto = 0 THEN a.mensaje END) AS mensaje
           FROM equipo q
           JOIN entrega en ON en.id = q.entrega_id
           JOIN destino d ON d.equipo_id = q.id
           JOIN acta a ON a.id = d.acta_id
           JOIN pedido p ON p.id = a.pedido_id
          WHERE en.usuario_id = ? GROUP BY p.id, p.organizacion, p.comuna",
        [$usuario_id]
    ) as $f) {
        $ayuda[(int) $f['id']] = ['puntos' => 0] + $f;
    }
    foreach (bd_filas(
        'SELECT p.id, p.organizacion, p.comuna, SUM(ap.puntos) AS puntos, MIN(ap.creado_en) AS desde, MAX(ap.creado_en) AS fecha
           FROM aporte ap JOIN pedido p ON p.id = ap.pedido_id WHERE ap.usuario_id = ? GROUP BY p.id, p.organizacion, p.comuna',
        [$usuario_id]
    ) as $f) {
        $id = (int) $f['id'];
        if (!isset($ayuda[$id])) {
            // Solo donó puntos: lo último que confirmó la organización desde entonces.
            $llego = bd_fila(
                'SELECT recibida_en, CASE WHEN mensaje_oculto = 0 THEN mensaje END AS mensaje FROM acta
                  WHERE pedido_id = ? AND recibida_en IS NOT NULL AND entregada_en >= ? ORDER BY recibida_en DESC, id DESC LIMIT 1',
                [$id, $f['desde']]
            ) ?? ['recibida_en' => null, 'mensaje' => null];
            $ayuda[$id] = ['equipos' => 0] + $llego + $f;
        }
        $ayuda[$id]['puntos'] = (int) $f['puntos'];
        $ayuda[$id]['fecha'] = max((string) $ayuda[$id]['fecha'], (string) $f['fecha']);
    }
    usort($ayuda, fn ($a, $b) => strcmp((string) $b['fecha'], (string) $a['fecha']));
    return $ayuda;
}
