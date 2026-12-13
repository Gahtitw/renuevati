<?php
// -- La firma digital de los certificados.
/**
 * Firma digital de los certificados de borrado.
 *
 * Al emitirse, cada certificado se firma con la clave privada de RenuevaTI usando
 * ECDSA sobre la curva P-256 con SHA-256, el mismo tipo de firma que protege los
 * sitios HTTPS. La clave privada vive en storage/claves: nunca se sirve por la web
 * y no se sube a git. La clave pública se descarga desde la verificación pública,
 * así que cualquiera puede comprobar la firma por su cuenta, por ejemplo con OpenSSL.
 *
 * Lo que se firma es un texto fijo con los datos que ya no cambian después de
 * emitir el certificado. Si alguien modifica uno en la base de datos (el método,
 * la serie, una fecha), la firma deja de calzar y la verificación lo avisa.
 */

const FIRMA_ALGORITMO = 'ECDSA P-256 con SHA-256';

/** Ruta de la clave privada o de la pública. */
function firma_archivo(string $cual): string
{
    return RAIZ . '/storage/claves/' . ($cual === 'privada' ? 'firma-privada.pem' : 'firma-publica.pem');
}

/** ¿Ya existe la clave de firma? La verificación pública nunca la crea. */
function firma_lista(): bool
{
    return is_file(firma_archivo('privada'));
}

/** Descarta los mensajes que OpenSSL deja acumulados, para que no se mezclen con los siguientes. */
function firma_vaciar_errores(): void
{
    while (openssl_error_string() !== false) {
    }
}

/**
 * Archivos openssl.cnf que se prueban al crear la clave. En Windows OpenSSL necesita
 * uno para las curvas elípticas; en Linux y macOS suele bastar sin archivo.
 */
function firma_configuraciones_openssl(): array
{
    $candidatos = [
        config('firma.openssl_cnf'),
        getenv('OPENSSL_CONF') ?: null,
        PHP_BINARY !== '' ? dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf' : null,
        'C:/xampp/php/extras/ssl/openssl.cnf',
        'C:/xampp/apache/conf/openssl.cnf',
        '/Applications/XAMPP/xamppfiles/share/openssl/openssl.cnf',
        '/opt/homebrew/etc/openssl@3/openssl.cnf',
        '/usr/local/etc/openssl@3/openssl.cnf',
        '/etc/ssl/openssl.cnf',
        '/usr/lib/ssl/openssl.cnf',
    ];
    $rutas = [null];
    foreach ($candidatos as $ruta) {
        if (is_string($ruta) && $ruta !== '' && is_file($ruta) && !in_array($ruta, $rutas, true)) {
            $rutas[] = $ruta;
        }
    }
    return $rutas;
}

/** Escribe un archivo completo de una vez (temporal + renombrar): nadie alcanza a leerlo a medias. */
function firma_escribir(string $ruta, string $contenido): void
{
    $temporal = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($temporal, $contenido) === false || !rename($temporal, $ruta)) {
        @unlink($temporal);
        throw new RuntimeException('No se pudo guardar ' . basename($ruta));
    }
    @chmod($ruta, 0600);
}

/** Crea el par de claves la primera vez. Un candado evita que dos procesos las creen a la vez. */
// -- La primera vez creo el par de claves (privada y pública) con que se firman los certificados.
function firma_crear_claves(): void
{
    $carpeta = dirname(firma_archivo('privada'));
    if (!is_dir($carpeta) && !mkdir($carpeta, 0700, true) && !is_dir($carpeta)) {
        throw new RuntimeException('No se pudo crear la carpeta ' . $carpeta);
    }
    $candado = fopen($carpeta . '/.candado', 'c');
    flock($candado, LOCK_EX);
    try {
        if (firma_lista()) {
            return;   // otro proceso la creó mientras se esperaba el candado
        }
        foreach (firma_configuraciones_openssl() as $cnf) {
            $opciones = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
            if ($cnf !== null) {
                $opciones['config'] = $cnf;
            }
            $clave = @openssl_pkey_new($opciones);
            $pem = '';
            if ($clave !== false && @openssl_pkey_export($clave, $pem, null, $cnf !== null ? ['config' => $cnf] : [])) {
                firma_escribir(firma_archivo('publica'), openssl_pkey_get_details($clave)['key']);
                firma_escribir(firma_archivo('privada'), $pem);   // va al final: su existencia indica que todo quedó listo
                firma_vaciar_errores();
                return;
            }
            firma_vaciar_errores();
        }
        throw new RuntimeException('OpenSSL no pudo crear la clave de firma. Revisa que PHP tenga la extensión openssl '
            . 'y, si hace falta, indica la ruta de openssl.cnf en firma.openssl_cnf de la configuración.');
    } finally {
        flock($candado, LOCK_UN);
        fclose($candado);
    }
}

function firma_clave_privada(): OpenSSLAsymmetricKey
{
    static $clave = null;
    if ($clave === null) {
        if (!firma_lista()) {
            firma_crear_claves();
        }
        $clave = openssl_pkey_get_private((string) file_get_contents(firma_archivo('privada')));
        if ($clave === false) {
            firma_vaciar_errores();
            throw new RuntimeException('No se pudo leer la clave privada de firma.');
        }
    }
    return $clave;
}

/** Clave pública en formato PEM: es la que se publica para comprobar las firmas. */
function firma_clave_publica(): string
{
    static $pem = null;
    if ($pem === null) {
        $archivo = firma_archivo('publica');
        if (!is_file($archivo)) {
            firma_escribir($archivo, openssl_pkey_get_details(firma_clave_privada())['key']);
        }
        $pem = (string) file_get_contents($archivo);
    }
    return $pem;
}

/**
 * Huella SHA-256 de la clave pública, en grupos de 4. Es la misma que entrega
 * openssl pkey -pubin -in clave.pem -outform DER | openssl dgst -sha256
 */
function firma_huella(): string
{
    $der = base64_decode(preg_replace('/-----[A-Z ]+-----|\s+/', '', firma_clave_publica()) ?? '');
    return trim(chunk_split(hash('sha256', $der), 4, ' '));
}

// ---------------------------------------------------------------------------
// Certificados
// ---------------------------------------------------------------------------

/** Datos del certificado que entran en la firma, tal como están hoy en la base. */
function certificado_datos_firma(string $codigo): ?array
{
    return bd_fila(
        "SELECT c.codigo, c.equipo_id, c.emitido_en, c.firma,
                b.creado_en AS borrado_en, b.metodo, b.tecnica, b.herramienta, b.tecnico_id,
                cat.nombre AS categoria, q.marca_modelo,
                COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie
           FROM certificado c
           JOIN borrado b     ON b.id = c.borrado_id
           JOIN equipo q      ON q.id = c.equipo_id
           JOIN categoria cat ON cat.id = q.categoria_id
          WHERE c.codigo = ?",
        [$codigo]
    );
}

/**
 * Huella del número de serie. La serie no se escribe en el contenido firmado (que es
 * público): va su HMAC-SHA256 con una clave derivada de la clave privada, así nadie
 * fuera de RenuevaTI puede adivinarla probando números.
 */
function certificado_serie_huella(string $codigo, ?string $serie): string
{
    $serie = serie_normalizar((string) $serie);
    if ($serie === '') {
        return 'sin serie';
    }
    $clave = hash('sha256', 'renuevati|serie|' . file_get_contents(firma_archivo('privada')), true);
    return hash_hmac('sha256', $codigo . '|' . $serie, $clave);
}

/**
 * Texto exacto que se firma: una línea por dato, siempre en el mismo orden.
 * Solo lleva datos que no cambian después de emitir el certificado. Del técnico
 * va su número interno y no su nombre, que el administrador puede corregir.
 */
function certificado_contenido(array $c): string
{
    $linea = fn (?string $valor): string => trim(str_replace(["\r", "\n"], ' ', (string) $valor));
    return implode("\n", [
        'RenuevaTI - Certificado de borrado de datos (NIST SP 800-88)',
        'formato: 1',
        'codigo: ' . $c['codigo'],
        'equipo: ' . $c['equipo_id'],
        'categoria: ' . $linea($c['categoria']),
        'marca_modelo: ' . $linea($c['marca_modelo']),
        'serie_hmac: ' . certificado_serie_huella($c['codigo'], $c['serie']),
        'metodo: ' . $c['metodo'],
        'tecnica: ' . $linea($c['tecnica']),
        'herramienta: ' . $linea($c['herramienta']),
        'tecnico: ' . $c['tecnico_id'],
        'borrado_en: ' . $c['borrado_en'],
        'emitido_en: ' . $c['emitido_en'],
    ]) . "\n";
}

/** Firma un certificado y guarda la firma. Se llama dentro de la transacción que lo emite. */
// -- Aquí se firma un certificado: con la clave privada, para que cualquiera lo compruebe con la pública.
function certificado_firmar(string $codigo): string
{
    $c = certificado_datos_firma($codigo);
    if (!$c) {
        throw new RuntimeException('No existe el certificado ' . $codigo);
    }
    $firma = '';
    $clave = firma_clave_privada();   // va primero: la primera vez la crea, y la huella de la serie depende de ella
    if (!openssl_sign(certificado_contenido($c), $firma, $clave, OPENSSL_ALGO_SHA256)) {
        firma_vaciar_errores();
        throw new RuntimeException('OpenSSL no pudo firmar el certificado ' . $codigo);
    }
    $base64 = base64_encode($firma);
    bd_consulta('UPDATE certificado SET firma = ? WHERE codigo = ?', [$base64, $codigo]);
    return $base64;
}

/**
 * Comprueba la firma contra los datos que hay hoy en la base.
 * estado: 'valida' (calza), 'alterada' (algún dato cambió o la firma no es de RenuevaTI),
 * 'sin_firma' (no tiene) o 'no_existe'.
 */
function certificado_firma_estado(string $codigo): array
{
    $c = certificado_datos_firma($codigo);
    if (!$c) {
        return ['estado' => 'no_existe'];
    }
    if (!$c['firma'] || !firma_lista()) {
        return ['estado' => 'sin_firma'];
    }
    $contenido = certificado_contenido($c);
    $firma = base64_decode($c['firma'], true);
    $valida = $firma !== false && openssl_verify($contenido, $firma, firma_clave_publica(), OPENSSL_ALGO_SHA256) === 1;
    firma_vaciar_errores();
    return [
        'estado' => $valida ? 'valida' : 'alterada',
        'contenido' => $contenido,
        'firma' => $firma,
        'con_serie' => serie_normalizar((string) $c['serie']) !== '',
    ];
}

/** ¿La serie que escribe alguien es la del equipo certificado? Nunca se muestra la serie completa. */
function certificado_serie_coincide(string $codigo, string $serie_escrita): bool
{
    $c = certificado_datos_firma($codigo);
    if (!$c || serie_normalizar((string) $c['serie']) === '' || serie_normalizar($serie_escrita) === '') {
        return false;
    }
    return hash_equals(certificado_serie_huella($codigo, $c['serie']), certificado_serie_huella($codigo, $serie_escrita));
}

/**
 * Firma los certificados que todavía no tienen firma y vuelve a generar su PDF.
 * Es para los emitidos antes de que existiera la firma: se ejecuta una vez desde
 * la consola (tareas/firmar-certificados.php) o al cargar los datos de demostración.
 */
function certificados_firmar_pendientes(): int
{
    $firmados = 0;
    foreach (bd_filas('SELECT codigo FROM certificado WHERE firma IS NULL ORDER BY id') as $fila) {
        certificado_firmar($fila['codigo']);
        $ruta = certificado_pdf_ruta($fila['codigo']);
        if ($ruta && is_file($ruta)) {
            unlink($ruta);   // el PDF se vuelve a generar con el bloque de la firma
        }
        $firmados++;
    }
    return $firmados;
}

/** Envía un archivo de texto o binario para descargar (contenido firmado, firma o clave pública). */
function firma_enviar_archivo(string $contenido, string $nombre, string $tipo): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $tipo);
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . strlen($contenido));
    header('Cache-Control: no-store');
    echo $contenido;
    exit;
}
