<?php
// -- El ingreso con huella (apagado por ahora en la configuración).
/**
 * Llaves de acceso (passkeys): ingreso con huella, rostro o PIN, sin contraseña.
 *
 * Es el estándar WebAuthn del W3C (FIDO2), programado aquí sin librerías. Al crear una
 * llave, el dispositivo genera un par de claves y solo entrega la pública; la privada
 * queda en su chip de seguridad y se usa después de la huella, el rostro o el PIN.
 * Para ingresar, el sitio manda un desafío al azar y el dispositivo lo firma.
 *
 * Por qué es más seguro que una contraseña:
 *  - No hay nada que adivinar ni filtrar: en la base solo está la clave pública.
 *  - No sirve en un sitio falso: la firma incluye el dominio, y el navegador no usa
 *    la llave de otro.
 *  - Son dos factores en uno: tener el dispositivo y ser (o saber) quien lo desbloquea.
 *    Por eso un trabajador que entra con su llave no necesita el código del correo.
 *
 * Cada respuesta se revisa completa: tipo, desafío de un solo uso, origen, dominio
 * (SHA-256), presencia y verificación de la persona, firma y contador contra clones.
 */

const WEBAUTHN_ALGORITMOS = [-7 => OPENSSL_ALGO_SHA256, -257 => OPENSSL_ALGO_SHA256];
const WEBAUTHN_MINUTOS = 5;          // vida de un desafío
const WEBAUTHN_MAXIMO = 10;          // llaves por cuenta

/** Algo de la respuesta del dispositivo no calza. El mensaje es para el registro, no para la persona. */
class WebauthnError extends RuntimeException
{
}

// ---------------------------------------------------------------------------
// Codificaciones: base64url, CBOR y COSE
// ---------------------------------------------------------------------------

function b64u_codificar(string $datos): string
{
    return rtrim(strtr(base64_encode($datos), '+/', '-_'), '=');
}

function b64u_decodificar(string $texto): string
{
    if (!preg_match('/^[A-Za-z0-9_-]*$/', $texto)) {
        throw new WebauthnError('base64url inválido');
    }
    $datos = base64_decode(strtr($texto, '-_', '+/') . str_repeat('=', (4 - strlen($texto) % 4) % 4), true);
    if ($datos === false) {
        throw new WebauthnError('base64url inválido');
    }
    return $datos;
}

/** Toma $n bytes desde $pos y avanza. */
function webauthn_tomar(string $datos, int &$pos, int $n): string
{
    if ($n < 0 || $pos + $n > strlen($datos)) {
        throw new WebauthnError('Los datos terminan antes de lo esperado');
    }
    $trozo = substr($datos, $pos, $n);
    $pos += $n;
    return $trozo;
}

/**
 * Lee un valor CBOR (RFC 8949), el formato binario en que hablan los dispositivos.
 * Soporta lo que usa WebAuthn: enteros, bytes, texto, listas, mapas y valores simples.
 */
function cbor_leer(string $datos, int &$pos, int $nivel = 0): mixed
{
    if ($nivel > 8) {
        throw new WebauthnError('CBOR con demasiados niveles');
    }
    $inicio = ord(webauthn_tomar($datos, $pos, 1));
    $tipo = $inicio >> 5;
    $info = $inicio & 31;
    $valor = match (true) {
        $info < 24 => $info,
        $info === 24 => ord(webauthn_tomar($datos, $pos, 1)),
        $info === 25 => unpack('n', webauthn_tomar($datos, $pos, 2))[1],
        $info === 26 => unpack('N', webauthn_tomar($datos, $pos, 4))[1],
        $info === 27 => unpack('J', webauthn_tomar($datos, $pos, 8))[1],
        default => throw new WebauthnError('CBOR de largo indefinido'),
    };
    switch ($tipo) {
        case 0:
            return $valor;
        case 1:
            return -1 - $valor;
        case 2:
        case 3:
            return webauthn_tomar($datos, $pos, $valor);
        case 4:
            $lista = [];
            for ($i = 0; $i < $valor; $i++) {
                $lista[] = cbor_leer($datos, $pos, $nivel + 1);
            }
            return $lista;
        case 5:
            $mapa = [];
            for ($i = 0; $i < $valor; $i++) {
                $clave = cbor_leer($datos, $pos, $nivel + 1);
                if (!is_int($clave) && !is_string($clave)) {
                    throw new WebauthnError('CBOR con una clave que no se espera');
                }
                $mapa[$clave] = cbor_leer($datos, $pos, $nivel + 1);
            }
            return $mapa;
        case 7:
            return match ($info) {
                20 => false, 21 => true, 22, 23 => null,
                default => throw new WebauthnError('CBOR con un valor simple que no se espera'),
            };
        default:
            throw new WebauthnError('CBOR con un tipo que no se espera');
    }
}

/** Largo y contenido en DER (el formato de las claves públicas). */
function webauthn_der(int $etiqueta, string $contenido): string
{
    $n = strlen($contenido);
    $largo = $n < 128 ? chr($n) : ($n < 256 ? "\x81" . chr($n) : "\x82" . pack('n', $n));
    return chr($etiqueta) . $largo . $contenido;
}

/** Convierte la clave pública del dispositivo (COSE, RFC 9053) a PEM. Devuelve [pem, algoritmo]. */
function cose_a_pem(array $cose): array
{
    $algoritmo = $cose[3] ?? null;
    if (!isset(WEBAUTHN_ALGORITMOS[$algoritmo])) {
        throw new WebauthnError('Algoritmo no admitido');
    }
    if ($algoritmo === -7) {
        // ECDSA en la curva P-256: un punto (x, y) de 32 + 32 bytes
        if (($cose[1] ?? null) !== 2 || ($cose[-1] ?? null) !== 1 || strlen($cose[-2] ?? '') !== 32 || strlen($cose[-3] ?? '') !== 32) {
            throw new WebauthnError('Clave EC inválida');
        }
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $cose[-2] . $cose[-3];
    } else {
        // RSA: módulo n y exponente e
        $n = $cose[-1] ?? '';
        $e = $cose[-2] ?? '';
        if (($cose[1] ?? null) !== 3 || strlen($n) < 256 || strlen($n) > 1024 || $e === '') {
            throw new WebauthnError('Clave RSA inválida');
        }
        $entero = fn (string $b): string => webauthn_der(0x02, (ord($b[0]) & 0x80 ? "\0" : '') . $b);
        $rsa = webauthn_der(0x30, $entero(ltrim($n, "\0")) . $entero(ltrim($e, "\0")));
        $der = webauthn_der(0x30, hex2bin('300d06092a864886f70d0101010500') . webauthn_der(0x03, "\0" . $rsa));
    }
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    if (openssl_pkey_get_public($pem) === false) {
        firma_vaciar_errores();
        throw new WebauthnError('OpenSSL no acepta la clave pública');
    }
    return [$pem, $algoritmo];
}

// ---------------------------------------------------------------------------
// Dominio, origen y desafíos
// ---------------------------------------------------------------------------

/** Origen del sitio ("https://renuevati.cl"), como lo informa el navegador. */
function webauthn_origen(): string
{
    $partes = parse_url(url_absoluta());
    return $partes['scheme'] . '://' . $partes['host'] . (isset($partes['port']) ? ':' . $partes['port'] : '');
}

/** Dominio al que quedan atadas las llaves, o null si se abrió por una dirección IP (el estándar no lo permite). */
function webauthn_dominio(): ?string
{
    $host = (string) parse_url(url_absoluta(), PHP_URL_HOST);
    return $host !== '' && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false ? strtolower($host) : null;
}

/** ¿Se pueden usar llaves en esta dirección? Solo con HTTPS o en localhost. */
/** ¿Están encendidas las llaves de acceso? (config seguridad.llaves_acceso). Apagadas, no aparecen en ninguna pantalla. */
function llaves_activas(): bool
{
    return (bool) config('seguridad.llaves_acceso', false);
}

function webauthn_disponible(): bool
{
    if (!llaves_activas()) {
        return false;
    }
    $dominio = webauthn_dominio();
    return $dominio !== null && (es_https() || $dominio === 'localhost' || str_ends_with($dominio, '.localhost'));
}

/** Crea un desafío al azar de un solo uso para una operación ('registro' o 'ingreso'). */
function webauthn_desafio_crear(string $para): string
{
    $desafio = b64u_codificar(random_bytes(32));
    $_SESSION['webauthn'] = ['desafio' => $desafio, 'para' => $para, 'vence' => time() + WEBAUTHN_MINUTOS * 60];
    return $desafio;
}

/** Entrega el desafío pendiente y lo gasta: no se puede usar dos veces. */
function webauthn_desafio_tomar(string $para): string
{
    $d = $_SESSION['webauthn'] ?? null;
    unset($_SESSION['webauthn']);
    if (!$d || $d['para'] !== $para || $d['vence'] < time()) {
        throw new WebauthnError('No hay un desafío vigente');
    }
    return $d['desafio'];
}

/** Identificador estable de una cuenta para el dispositivo: no revela el correo ni el número de cuenta. */
function webauthn_cuenta(string $tipo, int $id): string
{
    return hash_hmac('sha256', 'llave|' . $tipo . '|' . $id, (string) config('app.clave_secreta'), true);
}

// ---------------------------------------------------------------------------
// Verificación
// ---------------------------------------------------------------------------

/** Revisa lo que el navegador dice que firmó: tipo, desafío y origen. */
function webauthn_revisar_cliente(string $json, string $tipo, string $desafio, string $origen): void
{
    $c = json_decode($json, true);
    if (!is_array($c) || ($c['type'] ?? null) !== $tipo) {
        throw new WebauthnError('Tipo de respuesta inesperado');
    }
    if (!is_string($c['challenge'] ?? null) || !hash_equals($desafio, $c['challenge'])) {
        throw new WebauthnError('El desafío no calza');
    }
    if (($c['origin'] ?? null) !== $origen) {
        throw new WebauthnError('La respuesta es de otro sitio');
    }
    if (!empty($c['crossOrigin'])) {
        throw new WebauthnError('La respuesta viene de una página incrustada');
    }
}

/** Lee los datos del autenticador y exige dominio, presencia y verificación de la persona. */
function webauthn_leer_autenticador(string $datos, string $dominio): array
{
    $pos = 0;
    $hash = webauthn_tomar($datos, $pos, 32);
    $marcas = ord(webauthn_tomar($datos, $pos, 1));
    $contador = unpack('N', webauthn_tomar($datos, $pos, 4))[1];
    if (!hash_equals(hash('sha256', $dominio, true), $hash)) {
        throw new WebauthnError('La llave es de otro dominio');
    }
    if (!($marcas & 0x01)) {
        throw new WebauthnError('Falta la presencia de la persona');
    }
    if (!($marcas & 0x04)) {
        throw new WebauthnError('El dispositivo no verificó a la persona');
    }
    $r = ['contador' => $contador, 'sincronizada' => (bool) ($marcas & 0x10), 'credencial' => null, 'cose' => null];
    if ($marcas & 0x40) {
        webauthn_tomar($datos, $pos, 16);   // modelo del autenticador: no se usa
        $largo = unpack('n', webauthn_tomar($datos, $pos, 2))[1];
        $r['credencial'] = webauthn_tomar($datos, $pos, $largo);
        $cose = cbor_leer($datos, $pos);
        if (!is_array($cose)) {
            throw new WebauthnError('La clave pública no viene como se espera');
        }
        $r['cose'] = $cose;
    }
    return $r;
}

/** Comprueba el registro de una llave nueva y devuelve lo que hay que guardar. */
function webauthn_comprobar_registro(array $respuesta, string $desafio, string $origen, string $dominio): array
{
    $cliente = b64u_decodificar((string) ($respuesta['clientDataJSON'] ?? ''));
    webauthn_revisar_cliente($cliente, 'webauthn.create', $desafio, $origen);
    $pos = 0;
    $objeto = cbor_leer(b64u_decodificar((string) ($respuesta['attestationObject'] ?? '')), $pos);
    if (!is_array($objeto) || !is_string($objeto['authData'] ?? null)) {
        throw new WebauthnError('Falta la información del autenticador');
    }
    $a = webauthn_leer_autenticador($objeto['authData'], $dominio);
    if ($a['credencial'] === null || $a['cose'] === null) {
        throw new WebauthnError('La respuesta no trae una llave');
    }
    $id = b64u_codificar($a['credencial']);
    if (strlen($id) > 700 || !hash_equals($id, (string) ($respuesta['id'] ?? ''))) {
        throw new WebauthnError('El identificador de la llave no calza');
    }
    [$pem, $algoritmo] = cose_a_pem($a['cose']);
    return ['credencial' => $id, 'clave_publica' => $pem, 'algoritmo' => $algoritmo, 'contador' => $a['contador'], 'sincronizada' => $a['sincronizada']];
}

/** Comprueba la firma de un ingreso con la llave guardada. Devuelve el contador nuevo. */
function webauthn_comprobar_ingreso(array $respuesta, array $llave, string $desafio, string $origen, string $dominio): int
{
    $cliente = b64u_decodificar((string) ($respuesta['clientDataJSON'] ?? ''));
    webauthn_revisar_cliente($cliente, 'webauthn.get', $desafio, $origen);
    $datos = b64u_decodificar((string) ($respuesta['authenticatorData'] ?? ''));
    $a = webauthn_leer_autenticador($datos, $dominio);
    $firma = b64u_decodificar((string) ($respuesta['signature'] ?? ''));
    $ok = openssl_verify($datos . hash('sha256', $cliente, true), $firma, $llave['clave_publica'], WEBAUTHN_ALGORITMOS[(int) $llave['algoritmo']]) === 1;
    firma_vaciar_errores();
    if (!$ok) {
        throw new WebauthnError('La firma no calza');
    }
    // El contador sube con cada uso: si no avanza, puede haber una copia de la llave. (Las sincronizadas usan siempre 0.)
    $guardado = (int) $llave['contador'];
    if (($a['contador'] > 0 || $guardado > 0) && $a['contador'] <= $guardado) {
        throw new WebauthnError('El contador retrocedió');
    }
    return $a['contador'];
}

// ---------------------------------------------------------------------------
// Llaves de una cuenta
// ---------------------------------------------------------------------------

/** Columna de la tabla según el tipo de cuenta. */
function llave_columna(string $tipo): string
{
    return $tipo === 'trabajador' ? 'trabajador_id' : 'usuario_id';
}

function llaves_de(array $actor): array
{
    return bd_filas('SELECT id, nombre, sincronizada, creado_en, usado_en FROM llave_acceso WHERE ' . llave_columna($actor['tipo']) . ' = ? ORDER BY id', [$actor['id']]);
}

/** Correo y nombre de la cuenta, para que el dispositivo los muestre al elegir la llave. */
function llave_cuenta(array $actor): ?array
{
    $c = $actor['tipo'] === 'trabajador'
        ? bd_fila('SELECT correo, nombre FROM trabajador WHERE id = ? AND activo = 1', [$actor['id']])
        : cuenta_por_id((int) $actor['id']);
    return $c ? ['correo' => $c['correo'], 'nombre' => $c['nombre'] ?? cuenta_nombre($c)] : null;
}

/** Opciones para crear una llave en el dispositivo (navigator.credentials.create). */
function llave_opciones_registro(array $actor): array
{
    $cuenta = llave_cuenta($actor);
    $propias = bd_filas('SELECT credencial FROM llave_acceso WHERE ' . llave_columna($actor['tipo']) . ' = ?', [$actor['id']]);
    return [
        'challenge' => webauthn_desafio_crear('registro'),
        'rp' => ['id' => webauthn_dominio(), 'name' => 'RenuevaTI' . ($actor['tipo'] === 'trabajador' ? ' interno' : '')],
        'user' => ['id' => b64u_codificar(webauthn_cuenta($actor['tipo'], (int) $actor['id'])), 'name' => $cuenta['correo'], 'displayName' => $cuenta['nombre']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'excludeCredentials' => array_map(fn ($l) => ['type' => 'public-key', 'id' => $l['credencial']], $propias),
        'attestation' => 'none',
        'timeout' => 120000,
    ];
}

/** Opciones para ingresar: sin decir qué cuenta; el dispositivo ofrece las llaves que tiene de este sitio. */
function llave_opciones_ingreso(): array
{
    return ['challenge' => webauthn_desafio_crear('ingreso'), 'rpId' => webauthn_dominio(), 'userVerification' => 'required', 'timeout' => 120000, 'allowCredentials' => []];
}

/** Guarda una llave nueva. Devuelve un error para la persona, o null. */
function llave_registrar(array $actor, array $respuesta, string $nombre): ?string
{
    try {
        $l = webauthn_comprobar_registro($respuesta, webauthn_desafio_tomar('registro'), webauthn_origen(), (string) webauthn_dominio());
    } catch (WebauthnError $e) {
        error_log('[RenuevaTI] Registro de llave rechazado: ' . $e->getMessage());
        return 'No pudimos comprobar la llave. Inténtalo de nuevo.';
    }
    if (count(llaves_de($actor)) >= WEBAUTHN_MAXIMO) {
        return 'Ya tienes ' . WEBAUTHN_MAXIMO . ' llaves: elimina una que no uses.';
    }
    $nombre = trim(texto_limpio(mb_substr($nombre, 0, 60))) ?: 'Llave de acceso';
    try {
        bd_consulta(
            'INSERT INTO llave_acceso (' . llave_columna($actor['tipo']) . ', credencial, clave_publica, algoritmo, contador, sincronizada, nombre, creado_en) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$actor['id'], $l['credencial'], $l['clave_publica'], $l['algoritmo'], $l['contador'], $l['sincronizada'] ? 1 : 0, $nombre, ahora()]
        );
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return 'Esa llave ya está registrada.';
        }
        throw $e;
    }
    actividad('agrego_llave', $actor['tipo'], $actor['id'], null, $nombre);
    $cuenta = llave_cuenta($actor);
    correo_enviar($cuenta['correo'], 'Agregaste una llave de acceso', 'llave-agregada', [
        'nombre' => $cuenta['nombre'], 'llave' => $nombre, 'interno' => $actor['tipo'] === 'trabajador',
        'enlace' => url_absoluta($actor['tipo'] === 'trabajador' ? 'interno/llaves.php' : 'usuario/cuenta.php'),
    ]);
    return null;
}

/** Elimina una llave propia. */
function llave_eliminar(array $actor, int $id): bool
{
    $nombre = bd_valor('SELECT nombre FROM llave_acceso WHERE id = ? AND ' . llave_columna($actor['tipo']) . ' = ?', [$id, $actor['id']]);
    if ($nombre === null || $nombre === false) {
        return false;
    }
    bd_consulta('DELETE FROM llave_acceso WHERE id = ?', [$id]);
    actividad('elimino_llave', $actor['tipo'], $actor['id'], (string) $nombre, null);
    return true;
}

/**
 * Ingresa con una llave. Abre la sesión de su dueño y devuelve ['ok' => true, 'ir' => ruta],
 * o ['ok' => false, 'error' => texto para la persona].
 */
function llave_ingresar(array $respuesta): array
{
    $falla = ['ok' => false, 'error' => 'No pudimos comprobar tu llave. Ingresa con tu contraseña.'];
    try {
        $desafio = webauthn_desafio_tomar('ingreso');
        $llave = bd_fila('SELECT * FROM llave_acceso WHERE credencial = ?', [mb_substr((string) ($respuesta['id'] ?? ''), 0, 700)]);
        if (!$llave) {
            return ['ok' => false, 'error' => 'Esa llave no está registrada en RenuevaTI (o la eliminaste). Ingresa con tu contraseña.'];
        }
        $tipo = $llave['trabajador_id'] ? 'trabajador' : 'usuario';
        $id = (int) $llave[llave_columna($tipo)];
        $dueno = (string) ($respuesta['userHandle'] ?? '');
        if ($dueno !== '' && !hash_equals(b64u_codificar(webauthn_cuenta($tipo, $id)), $dueno)) {
            throw new WebauthnError('La llave es de otra cuenta');
        }
        $contador = webauthn_comprobar_ingreso($respuesta, $llave, $desafio, webauthn_origen(), (string) webauthn_dominio());
    } catch (WebauthnError $e) {
        error_log('[RenuevaTI] Ingreso con llave rechazado: ' . $e->getMessage());
        if (isset($llave, $tipo, $id) && $e->getMessage() === 'El contador retrocedió') {
            actividad('llave_sospechosa', $tipo, $id, null, 'El contador de la llave «' . $llave['nombre'] . '» retrocedió: puede haber una copia', ['tipo' => 'sistema', 'id' => null]);
        }
        return $falla;
    }

    if ($tipo === 'trabajador') {
        $t = bd_fila('SELECT * FROM trabajador WHERE id = ? AND activo = 1', [$id]);
        if (!$t) {
            return $falla;
        }
        sesion_abrir('trabajador', $id, $t['rol'], $t['nombre'], (string) $t['hash_contrasena']);
        $ir = 'interno/inicio.php';
    } else {
        $u = cuenta_por_id($id);
        if (!$u || $u['estado'] === 'sin_confirmar') {
            return ['ok' => false, 'error' => 'Todavía no confirmas tu correo. Revisa tu bandeja de entrada.'];
        }
        sesion_abrir('usuario', $id, $u['tipo'], cuenta_nombre($u), (string) $u['hash_contrasena']);
        $ir = 'usuario/panel.php';
    }
    bd_consulta('UPDATE llave_acceso SET contador = ?, usado_en = ? WHERE id = ?', [$contador, ahora(), $llave['id']]);
    actividad('ingreso', $tipo, $id, null, 'con la llave «' . $llave['nombre'] . '»');
    return ['ok' => true, 'ir' => $ir];
}
