<?php
// -- La seguridad de todo el sitio: protección de formularios, límites de intentos y cabeceras.
/**
 * Seguridad transversal: cabeceras HTTP, protección CSRF, límites de
 * intentos por IP y enlaces de un solo uso (tokens).
 */

// --- Cabeceras ---

/**
 * Cabeceras que le dicen al navegador qué puede cargar la página.
 * La política (CSP) solo permite nuestros archivos. La única excepción son las
 * imágenes del mapa (OpenStreetMap): letras, íconos y librerías son copias locales.
 */
function cabeceras_seguridad(bool $permitir_estilos_en_linea = false): void
{
    $estilos = "'self'";
    if ($permitir_estilos_en_linea) {
        $estilos .= " 'unsafe-inline'";
    }
    $csp = [
        "default-src 'self'",
        "script-src 'self'",
        "style-src {$estilos}",
        "font-src 'self'",
        "img-src 'self' data: blob: https://tile.openstreetmap.org",   // blob: vista previa de la foto antes de subirla
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ];
    header('Content-Security-Policy: ' . implode('; ', $csp));
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // Ubicación (punto más cercano), cámara (leer stickers) y micrófono (dictarle a RecyclenBot):
    // solo para este sitio, nunca para contenido incrustado de terceros.
    header('Permissions-Policy: geolocation=(self), camera=(self), microphone=(self)');
    header_remove('X-Powered-By');
    if (es_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/** Para páginas con datos de una persona: que el navegador no las guarde. */
function sin_cache(): void
{
    header('Cache-Control: no-store, max-age=0');
}

// --- CSRF ---
// Cada formulario lleva un valor secreto que solo conoce la sesión del visitante.
// Si un sitio ajeno intenta enviar el formulario por él, no conoce ese valor
// y la petición se rechaza (RNF-03).

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verificar(): void
{
    $enviado = $_POST['_csrf'] ?? '';
    if (!is_string($enviado) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
        error_pagina(400, 'El formulario venció',
            'Por seguridad, los formularios dejan de servir después de un rato sin uso. Vuelve atrás, recarga la página e inténtalo otra vez.');
    }
}

// --- Límite de intentos por IP ---
// Complementa el bloqueo por cuenta: frena a quien prueba muchas cuentas
// o muchos códigos desde un mismo computador.

function ip_cliente(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** Huella de la IP: sirve para contar intentos sin guardar la IP misma. */
function ip_huella(): string
{
    return hash_hmac('sha256', ip_cliente(), (string) config('app.clave_secreta'));
}

function limite_superado(string $accion, int $maximo, int $ventana_seg): bool
{
    $cuantos = (int) bd_valor(
        'SELECT COUNT(*) FROM limite_intento WHERE accion = ? AND huella = ? AND creado_en > ?',
        [$accion, ip_huella(), ahora(-$ventana_seg)]
    );
    return $cuantos >= $maximo;
}

function limite_anotar(string $accion): void
{
    bd_consulta('INSERT INTO limite_intento (accion, huella, creado_en) VALUES (?, ?, ?)',
        [$accion, ip_huella(), ahora()]);
    // De vez en cuando se limpian los registros de más de un día.
    if (random_int(1, 50) === 1) {
        bd_consulta('DELETE FROM limite_intento WHERE creado_en < ?', [ahora(-86400)]);
    }
}

function error_demasiados_intentos(): never
{
    error_pagina(429, 'Demasiados intentos',
        'Hiciste muchas solicitudes seguidas desde esta conexión. Espera unos minutos y vuelve a intentarlo.');
}

// --- Tokens: enlaces de un solo uso que se envían por correo ---
// En la base solo se guarda el hash SHA-256 del token (RNF-05). Si alguien
// llegara a leer la tabla, no podría reconstruir los enlaces.

/** Crea un token, anula los anteriores del mismo tipo y devuelve el valor que va en el correo. */
function token_crear(string $tipo, ?int $usuario_id, ?int $trabajador_id, int $minutos): string
{
    $columna = $usuario_id !== null ? 'usuario_id' : 'trabajador_id';
    $id = $usuario_id ?? $trabajador_id;
    bd_consulta("UPDATE token SET usado_en = ? WHERE tipo = ? AND {$columna} = ? AND usado_en IS NULL",
        [ahora(), $tipo, $id]);

    $token = bin2hex(random_bytes(32));
    bd_consulta('INSERT INTO token (tipo, usuario_id, trabajador_id, token_hash, vence_en) VALUES (?, ?, ?, ?, ?)',
        [$tipo, $usuario_id, $trabajador_id, hash('sha256', $token), ahora($minutos * 60)]);
    return $token;
}

/** Busca un token vigente (ni usado ni vencido). */
function token_vigente(string $tipo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return bd_fila('SELECT * FROM token WHERE tipo = ? AND token_hash = ? AND usado_en IS NULL AND vence_en > ?',
        [$tipo, hash('sha256', $token), ahora()]);
}

function token_marcar_usado(int $id): void
{
    bd_consulta('UPDATE token SET usado_en = ? WHERE id = ? AND usado_en IS NULL', [ahora(), $id]);
}
