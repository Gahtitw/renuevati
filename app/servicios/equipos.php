<?php
// -- Los equipos de la persona: declarar, vincular el sticker y ver su recorrido.
/**
 * Equipos del usuario: declarar, vincular el sticker, listar, ver el
 * recorrido, eliminar y guardar la foto (RF-17 a RF-26).
 */

/** Letras y números de los códigos: sin 0, O, 1 ni I para que no se confundan (RNF-11). */
const ALFABETO_CODIGOS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

function codigo_aleatorio(int $largo = 8): string
{
    $codigo = '';
    for ($i = 0; $i < $largo; $i++) {
        $codigo .= ALFABETO_CODIGOS[random_int(0, strlen(ALFABETO_CODIGOS) - 1)];
    }
    return $codigo;
}

// ---------------------------------------------------------------------------
// Declarar (RF-17, RF-18)
// ---------------------------------------------------------------------------

/**
 * ¿Hay que preguntar si ya quitó la cuenta de iCloud o Google? (RF-18)
 * Sí para celulares y tablets, y para computadores Mac.
 */
function equipo_pregunta_cuenta(string $categoria, string $marca_modelo): bool
{
    if ($categoria === 'Celular o tablet') {
        return true;
    }
    return $categoria === 'Computador' && preg_match('/\b(i?mac|macbook|apple)\b/iu', $marca_modelo) === 1;
}

/** ¿La cuenta puede declarar equipos? Una empresa pendiente o rechazada no puede (RF-04). */
function cuenta_puede_declarar(array $cuenta): bool
{
    return $cuenta['estado'] === 'activa';
}

/**
 * Declara un equipo. Si $entrega_id viene, se agrega a esa entrega; si no, crea una nueva.
 * Devuelve ['errores' => [...]] o ['errores' => [], 'equipo_id' => n, 'entrega_id' => n].
 */
function equipo_declarar(array $cuenta, array $f, ?int $entrega_id = null): array
{
    $errores = [];
    $categoria = bd_fila('SELECT id, nombre, guarda_datos FROM categoria WHERE id = ?', [(int) ($f['categoria_id'] ?? 0)]);
    $marca_modelo = texto_limpio((string) ($f['marca_modelo'] ?? ''));
    $serie = strtoupper(preg_replace('/\s+/', '', (string) ($f['serie'] ?? '')) ?? '');
    $modalidad = (string) ($f['modalidad'] ?? '');
    $quito = (string) ($f['quito_cuenta'] ?? '');

    if (!$categoria) {
        $errores['categoria_id'] = 'Elige qué tipo de equipo es.';
    }
    if (mb_strlen($marca_modelo) < 2 || mb_strlen($marca_modelo) > 120) {
        $errores['marca_modelo'] = 'Escribe la marca y el modelo, por ejemplo "Notebook HP Pavilion 14".';
    }
    if ($serie !== '' && !preg_match('/^[A-Z0-9\-\/]{4,40}$/', $serie)) {
        $errores['serie'] = 'El número de serie o IMEI solo lleva letras, números y guiones (entre 4 y 40).';
    }

    // Las empresas siempre donan; la persona elige.
    if ($cuenta['tipo'] === 'empresa') {
        $modalidad = 'donar';
    } elseif (!in_array($modalidad, ['donar', 'ganar_puntos'], true)) {
        $errores['modalidad'] = 'Elige si quieres donar el equipo o ganar puntos.';
    }

    if ($categoria && equipo_pregunta_cuenta($categoria['nombre'], $marca_modelo)) {
        if (!in_array($quito, ['si', 'no'], true)) {
            $errores['quito_cuenta'] = 'Cuéntanos si ya quitaste tu cuenta de iCloud o Google.';
        }
    } else {
        $quito = 'no_aplica';
    }

    // Al donar puede elegir a quién ayuda. Sin elegir, va a quien más lo necesite (reparto.php).
    $pedido_id = $modalidad === 'donar' ? ((int) ($f['pedido_id'] ?? 0) ?: null) : null;
    if ($pedido_id !== null && $categoria && !pedido_acepta($pedido_id, (int) $categoria['id'])) {
        $errores['pedido_id'] = 'Ese pedido no necesita este tipo de equipo. Elige otro, o deja que vaya a quien más lo necesite.';
    }

    if ($errores) {
        return ['errores' => $errores];
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        // La entrega en curso tiene que ser de esta cuenta.
        if ($entrega_id !== null && !bd_valor('SELECT COUNT(*) FROM entrega WHERE id = ? AND usuario_id = ?', [$entrega_id, $cuenta['id']])) {
            $entrega_id = null;
        }
        if ($entrega_id === null) {
            // El código E-00000 sigue al último. FOR UPDATE evita que dos entregas tomen el mismo número.
            $ultimo = (int) bd_valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo, 3) AS UNSIGNED)), 0) FROM entrega FOR UPDATE");
            bd_consulta('INSERT INTO entrega (codigo, usuario_id, canal, creada_en) VALUES (?, ?, ?, ?)',
                ['E-' . str_pad((string) ($ultimo + 1), 5, '0', STR_PAD_LEFT), $cuenta['id'], 'tacho', ahora()]);
            $entrega_id = (int) $pdo->lastInsertId();
        }

        bd_consulta(
            'INSERT INTO equipo (entrega_id, categoria_id, marca_modelo, serie_declarada, modalidad, puntos_ofrecidos, pedido_id, quito_cuenta, estado, creado_en, actualizado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$entrega_id, $categoria['id'], $marca_modelo, $serie === '' ? null : $serie, $modalidad,
             $modalidad === 'ganar_puntos' ? puntos_ofrecer((int) $categoria['id']) : null, $pedido_id, $quito, 'declarado', ahora(), ahora()]
        );
        $equipo_id = (int) $pdo->lastInsertId();
        bd_consulta('INSERT INTO historial_estado (equipo_id, estado_anterior, estado_nuevo, usuario_id, creado_en) VALUES (?, NULL, ?, ?, ?)',
            [$equipo_id, 'declarado', $cuenta['id'], ahora()]);
        actividad('declaro_equipo', 'equipo', $equipo_id, null, $categoria['nombre'] . ' · ' . $modalidad . ($pedido_id ? ' · pedido ' . $pedido_id : ''));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['errores' => [], 'equipo_id' => $equipo_id, 'entrega_id' => $entrega_id];
}

// ---------------------------------------------------------------------------
// Consultas
// ---------------------------------------------------------------------------

const SQL_EQUIPO_USUARIO = "
    SELECT q.id, q.entrega_id, q.marca_modelo, q.serie_declarada, q.serie_leida, q.modalidad, q.quito_cuenta,
           q.foto_usuario, q.estado, q.creado_en, q.actualizado_en,
           en.codigo AS entrega, en.canal, cat.nombre AS categoria, cat.guarda_datos,
           s.codigo AS sticker, p.nombre AS punto, p.comuna AS punto_comuna, p.direccion AS punto_direccion,
           d.tipo AS destino, d.salida, c.codigo AS certificado, c.emitido_en AS certificado_en,
           pq.organizacion AS elegido, pq.estado AS elegido_estado, pd.id AS pedido_id, pd.organizacion AS pedido, pd.comuna AS pedido_comuna,
           sr.id AS retiro_solicitud, sr.estado AS retiro_estado
      FROM equipo q
      JOIN entrega en        ON en.id = q.entrega_id
      JOIN categoria cat     ON cat.id = q.categoria_id
      LEFT JOIN sticker s      ON s.id = q.sticker_id
      LEFT JOIN punto_acopio p ON p.id = q.punto_id
      LEFT JOIN destino d      ON d.equipo_id = q.id
      LEFT JOIN certificado c  ON c.equipo_id = q.id
      LEFT JOIN pedido pq      ON pq.id = q.pedido_id
      LEFT JOIN pedido pd      ON pd.id = d.pedido_id
      LEFT JOIN solicitud_retiro sr ON sr.entrega_id = en.id AND sr.estado IN ('pendiente', 'programada')
     WHERE en.usuario_id = ?";

/** ¿La entrega de este equipo tiene una solicitud de retiro en curso? Entonces no lleva sticker de un punto. */
function entrega_espera_retiro(int $entrega_id): bool
{
    return (bool) bd_valor(
        "SELECT COUNT(*) FROM solicitud_retiro WHERE entrega_id = ? AND estado IN ('pendiente', 'programada')",
        [$entrega_id]
    );
}

/** Equipos del usuario. Filtros: todas, en_proceso, finalizadas, no_recibidas (RF-23). */
function equipos_de_usuario(int $usuario_id, string $filtro = 'todas', int $limite = 200): array
{
    $condicion = match ($filtro) {
        'en_proceso'   => " AND q.estado NOT IN ('finalizado', 'no_recibido', 'entregado_policia')",
        'finalizadas'  => " AND q.estado IN ('finalizado', 'entregado_policia')",
        'no_recibidas' => " AND q.estado = 'no_recibido'",
        default        => '',
    };
    $limite = max(1, min(500, $limite));
    return bd_filas(SQL_EQUIPO_USUARIO . $condicion . " ORDER BY q.creado_en DESC, q.id DESC LIMIT {$limite}", [$usuario_id]);
}

/** Un equipo, solo si pertenece a ese usuario. */
function equipo_de_usuario(int $usuario_id, int $equipo_id): ?array
{
    return bd_fila(SQL_EQUIPO_USUARIO . ' AND q.id = ?', [$usuario_id, $equipo_id]);
}

/** Nombre para mostrar: "Notebook HP Pavilion 14" o, si falta, la categoría. */
function equipo_nombre(array $equipo): string
{
    return trim((string) ($equipo['marca_modelo'] ?? '')) !== '' ? $equipo['marca_modelo'] : $equipo['categoria'];
}

/** Texto del estado tal como lo ve el dueño, con la salida si ya finalizó. */
function equipo_estado_texto(array $equipo): string
{
    if ($equipo['estado'] === 'finalizado' && $equipo['salida']) {
        return 'Finalizado: ' . $equipo['salida'];
    }
    if ($equipo['estado'] === 'declarado' && !empty($equipo['retiro_solicitud'])) {
        return 'Declarado: espera el retiro';
    }
    if ($equipo['estado'] === 'declarado' && !$equipo['sticker']) {
        return 'Declarado: falta el sticker';
    }
    return estado_texto($equipo['estado']);
}

/** Cifras del panel (RF-16). */
function resumen_usuario(int $usuario_id): array
{
    $fila = bd_fila(
        "SELECT
            SUM(q.estado NOT IN ('declarado', 'no_recibido')) AS entregados,
            SUM(q.estado NOT IN ('finalizado', 'no_recibido', 'entregado_policia')) AS en_proceso,
            SUM(q.estado = 'declarado' AND q.sticker_id IS NULL AND sr.id IS NULL) AS sin_sticker,
            SUM(d.salida = 'donado') AS donados,
            COUNT(c.id) AS certificados
           FROM equipo q
           JOIN entrega en ON en.id = q.entrega_id
           LEFT JOIN destino d ON d.equipo_id = q.id
           LEFT JOIN certificado c ON c.equipo_id = q.id
           LEFT JOIN solicitud_retiro sr ON sr.entrega_id = en.id AND sr.estado IN ('pendiente', 'programada')
          WHERE en.usuario_id = ?",
        [$usuario_id]
    );
    return array_map('intval', $fila ?: []);
}

/**
 * Recorrido del equipo para la línea de tiempo (RF-25).
 * Cada paso: ['texto', 'fecha' (o null si aún no ocurre), 'momento' => pasado | actual | futuro].
 * Los estados internos se traducen a lo que puede ver el dueño.
 */
function equipo_recorrido(array $equipo): array
{
    $pasos = [];
    $filas = bd_filas('SELECT estado_nuevo, creado_en FROM historial_estado WHERE equipo_id = ? ORDER BY id', [$equipo['id']]);
    foreach ($filas as $fila) {
        $texto = estado_texto($fila['estado_nuevo']);
        // "Esperando aprobación" se ve igual que "Por definir destino": no se repite.
        if ($pasos && end($pasos)['texto'] === $texto) {
            continue;
        }
        $pasos[] = ['texto' => $texto, 'fecha' => $fila['creado_en'], 'momento' => 'pasado'];
    }
    if ($pasos) {
        $pasos[count($pasos) - 1]['momento'] = 'actual';
        if ($equipo['estado'] === 'finalizado' && $equipo['salida']) {
            $pasos[count($pasos) - 1]['texto'] = 'Finalizado: ' . $equipo['salida'];
        }
    }

    // Lo que falta, solo si el equipo sigue su camino normal (no en revisión ni en un estado final).
    if (!in_array($equipo['estado'], ESTADOS_FINALES, true) && $equipo['estado'] !== 'retenido') {
        $camino = $equipo['guarda_datos']
            ? ['declarado', 'en_punto_acopio', 'en_traslado', 'recibido', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'con_destino', 'finalizado']
            : ['declarado', 'en_punto_acopio', 'en_traslado', 'recibido', 'por_definir_destino', 'con_destino', 'finalizado'];
        // Con retiro en la empresa el equipo no pasa por un punto de acopio: va directo al camión.
        if (($equipo['canal'] ?? '') === 'retiro_empresa') {
            $camino = array_values(array_diff($camino, ['en_punto_acopio']));
        }
        $actual = $equipo['estado'] === 'esperando_aprobacion' ? 'por_definir_destino' : $equipo['estado'];
        $posicion = array_search($actual, $camino, true);
        if ($posicion !== false) {
            foreach (array_slice($camino, $posicion + 1) as $estado) {
                $pasos[] = ['texto' => estado_texto($estado), 'fecha' => null, 'momento' => 'futuro'];
            }
        }
    }
    return $pasos;
}

// ---------------------------------------------------------------------------
// Vincular sticker (RF-21, RF-22)
// ---------------------------------------------------------------------------

/**
 * Deja el código como "RTI-ST-XXXXXXXX". Acepta lo que lee la cámara (el código
 * solo, o una dirección que lo contenga) y lo que la persona escribe a mano.
 */
function sticker_codigo_normalizar(string $entrada): string
{
    $texto = strtoupper(trim($entrada));
    if (preg_match('/RTI-(ST|IN)-[A-HJ-NP-Z2-9]{8}/', $texto, $m)) {
        return $m[0];
    }
    $solo = preg_replace('/[^A-Z0-9]/', '', $texto) ?? '';
    if (preg_match('/^(?:RTI)?(ST|IN)?([A-HJ-NP-Z2-9]{8})$/', $solo, $m)) {
        return 'RTI-' . ($m[1] ?: 'ST') . '-' . $m[2];
    }
    return '';
}

/**
 * Vincula un sticker a un equipo declarado del usuario.
 * Devuelve ['error' => 'mensaje'] o ['error' => null, 'codigo' => ..., 'punto' => ..., 'comuna' => ...].
 */
function sticker_vincular(array $cuenta, int $equipo_id, string $entrada): array
{
    $codigo = sticker_codigo_normalizar($entrada);
    if ($codigo === '') {
        return ['error' => 'Ese código no tiene la forma de un sticker. Debe verse así: RTI-ST-7KQ4M2XA.'];
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $equipo = bd_fila(
            'SELECT q.id, q.entrega_id, q.estado, q.sticker_id, q.marca_modelo, cat.nombre AS categoria
               FROM equipo q JOIN entrega en ON en.id = q.entrega_id JOIN categoria cat ON cat.id = q.categoria_id
              WHERE q.id = ? AND en.usuario_id = ? FOR UPDATE',
            [$equipo_id, $cuenta['id']]
        );
        if (!$equipo || $equipo['estado'] !== 'declarado' || $equipo['sticker_id']) {
            $pdo->rollBack();
            return ['error' => 'Este equipo ya tiene un sticker o ya no se puede vincular.'];
        }
        if (entrega_espera_retiro((int) $equipo['entrega_id'])) {
            $pdo->rollBack();
            return ['error' => 'Este equipo espera el retiro en tu empresa: no lleva sticker de un punto de acopio.'];
        }

        $sticker = bd_fila(
            'SELECT s.id, s.estado, l.tipo AS lote_tipo, l.punto_id, p.nombre AS punto, p.comuna
               FROM sticker s
               LEFT JOIN lote_sticker l ON l.id = s.lote_id
               LEFT JOIN punto_acopio p ON p.id = l.punto_id
              WHERE s.codigo = ? FOR UPDATE',
            [$codigo]
        );
        $error = match (true) {
            !$sticker                         => 'Ese código no existe. Revisa que esté bien escrito.',
            $sticker['estado'] === 'anulado'   => 'Ese sticker fue anulado. Toma otro de la cinta.',
            $sticker['estado'] === 'vinculado' => 'Ese código ya fue usado. Toma otro sticker.',
            $sticker['lote_tipo'] !== 'punto' || !$sticker['punto_id']
                                              => 'Ese sticker no es de un punto de acopio. Toma uno de la cinta junto al tacho.',
            default                           => null,
        };
        if ($error !== null) {
            $pdo->rollBack();
            return ['error' => $error];
        }

        // El punto de acopio sale del lote al que pertenece el sticker.
        bd_consulta("UPDATE sticker SET estado = 'vinculado' WHERE id = ?", [$sticker['id']]);
        bd_consulta('UPDATE equipo SET sticker_id = ?, punto_id = ? WHERE id = ?', [$sticker['id'], $sticker['punto_id'], $equipo_id]);
        equipo_cambiar_estado($equipo_id, 'vincular_sticker', 'usuario', ['tipo' => 'usuario', 'id' => $cuenta['id']]);
        actividad('vinculo_sticker', 'equipo', $equipo_id, null, $codigo);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    correo_enviar($cuenta['correo'], 'Sticker vinculado: deja tu equipo en el tacho', 'sticker-vinculado', [
        'nombre'  => cuenta_nombre($cuenta),
        'equipo'  => trim((string) $equipo['marca_modelo']) !== '' ? $equipo['marca_modelo'] : $equipo['categoria'],
        'codigo'  => $codigo,
        'punto'   => $sticker['punto'],
        'comuna'  => $sticker['comuna'],
        'enlace'  => url_absoluta('usuario/equipo.php?id=' . $equipo_id),
    ]);
    return ['error' => null, 'codigo' => $codigo, 'punto' => $sticker['punto'], 'comuna' => $sticker['comuna']];
}

// ---------------------------------------------------------------------------
// Eliminar (RF-24)
// ---------------------------------------------------------------------------

/**
 * Solo se elimina (o se vincula a un sticker) un equipo Declarado que todavía no
 * tiene sticker y que no está esperando un retiro en la empresa.
 */
function equipo_se_puede_eliminar(array $equipo): bool
{
    return $equipo['estado'] === 'declarado' && !$equipo['sticker'] && empty($equipo['retiro_solicitud']);
}

function equipo_eliminar(int $usuario_id, int $equipo_id): bool
{
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $equipo = bd_fila(
            'SELECT q.id, q.entrega_id, q.estado, q.sticker_id, q.foto_usuario, q.marca_modelo
               FROM equipo q JOIN entrega en ON en.id = q.entrega_id
              WHERE q.id = ? AND en.usuario_id = ? FOR UPDATE',
            [$equipo_id, $usuario_id]
        );
        if (!$equipo || $equipo['estado'] !== 'declarado' || $equipo['sticker_id'] || entrega_espera_retiro((int) $equipo['entrega_id'])) {
            $pdo->rollBack();
            return false;
        }
        bd_consulta('DELETE FROM historial_estado WHERE equipo_id = ?', [$equipo_id]);
        bd_consulta('DELETE FROM equipo WHERE id = ?', [$equipo_id]);
        // Si la entrega quedó sin equipos, también se va.
        if (!bd_valor('SELECT COUNT(*) FROM equipo WHERE entrega_id = ?', [$equipo['entrega_id']])) {
            // Si la entrega tuvo una solicitud de retiro ya cancelada, se borra antes: apunta a la entrega.
            bd_consulta('DELETE FROM solicitud_retiro WHERE entrega_id = ?', [$equipo['entrega_id']]);
            bd_consulta('DELETE FROM entrega WHERE id = ?', [$equipo['entrega_id']]);
        }
        actividad('elimino_equipo', 'equipo', $equipo_id, (string) $equipo['marca_modelo'], null);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    foto_borrar($equipo['foto_usuario']);
    return true;
}

// ---------------------------------------------------------------------------
// Foto del equipo (RF-21). Se guarda fuera del alcance de la web, en storage/fotos.
// ---------------------------------------------------------------------------

const FOTO_MAXIMO_BYTES = 6 * 1024 * 1024;
const FOTO_TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function foto_ruta(?string $nombre): ?string
{
    // Solo nombres generados por el sistema: evita que alguien pida "../../algo".
    if (!$nombre || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $nombre)) {
        return null;
    }
    $ruta = RAIZ . '/storage/fotos/' . $nombre;
    return is_file($ruta) ? $ruta : null;
}

function foto_borrar(?string $nombre): void
{
    if ($ruta = foto_ruta($nombre)) {
        @unlink($ruta);
    }
}

/**
 * Guarda la foto subida para un equipo del usuario. Devuelve un mensaje de error o null.
 * No se confía en el nombre ni en el tipo que dice el navegador: se revisa el contenido real.
 */
function equipo_guardar_foto(int $usuario_id, int $equipo_id, array $archivo): ?string
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;   // no subió foto: es opcional
    }
    $equipo = equipo_de_usuario($usuario_id, $equipo_id);
    if (!$equipo || in_array($equipo['estado'], ESTADOS_FINALES, true)) {
        return 'Ya no se puede cambiar la foto de este equipo.';
    }

    [$nombre, $error] = foto_archivo_guardar($archivo);
    if ($error || $nombre === null) {
        return $error;
    }
    bd_consulta('UPDATE equipo SET foto_usuario = ? WHERE id = ?', [$nombre, $equipo_id]);
    foto_borrar($equipo['foto_usuario']);
    actividad('subio_foto', 'equipo', $equipo_id);
    return null;
}

/**
 * Revisa y guarda una foto subida en storage/fotos. La usan el dueño (foto del equipo
 * con su sticker) y el operario (foto de recepción).
 * Devuelve [nombre del archivo, error]: [null, null] si no se subió nada.
 */
function foto_archivo_guardar(array $archivo): array
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return [null, 'No pudimos recibir la foto. Inténtalo otra vez o súbela después.'];
    }
    if ($archivo['size'] > FOTO_MAXIMO_BYTES) {
        return [null, 'La foto pesa demasiado (máximo 6 MB).'];
    }
    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset(FOTO_TIPOS[$tipo]) || @getimagesize($archivo['tmp_name']) === false) {
        return [null, 'La foto debe ser una imagen JPG, PNG o WebP.'];
    }

    $extension = FOTO_TIPOS[$tipo];
    $nombre = bin2hex(random_bytes(16)) . '.' . $extension;
    $destino = RAIZ . '/storage/fotos/' . $nombre;

    // Con la extensión GD la foto se reduce y se vuelve a guardar, lo que además
    // elimina los datos ocultos de la cámara (ubicación, modelo del teléfono).
    $guardada = false;
    if (function_exists('imagecreatefromstring') && ($imagen = @imagecreatefromstring((string) file_get_contents($archivo['tmp_name'])))) {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1, 1600 / max($ancho, $alto));
        if ($escala < 1) {
            $imagen = imagescale($imagen, (int) round($ancho * $escala), (int) round($alto * $escala));
        }
        $nombre = bin2hex(random_bytes(16)) . '.jpg';
        $destino = RAIZ . '/storage/fotos/' . $nombre;
        $guardada = imagejpeg($imagen, $destino, 82);
    }
    if (!$guardada && !move_uploaded_file($archivo['tmp_name'], $destino)) {
        return [null, 'No pudimos guardar la foto. Inténtalo otra vez.'];
    }
    return [$nombre, null];
}
