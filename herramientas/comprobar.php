<?php
// -- Revisa que la instalación esté bien (todo en verde).
/**
 * Comprobación de la instalación. SOLO PARA DESARROLLO.
 *
 * Revisa que el computador tenga lo que el sitio necesita: versión de PHP,
 * extensiones, cifrado de contraseñas, conexión a la base, carpetas con
 * permiso de escritura y generación de PDF. Sirve al instalar el sitio en
 * otro computador (Windows, Mac o Linux).
 *
 * En el navegador:  http://localhost/<carpeta>/herramientas/comprobar.php
 * En texto simple:  http://localhost/<carpeta>/herramientas/comprobar.php?formato=texto
 * Por consola:      php herramientas/comprobar.php
 *
 * La revisión de permisos que vale es la del navegador, porque ahí escribe el
 * usuario de Apache; por consola escribe el usuario que abrió la terminal.
 *
 * En el navegador responde "no encontrada" si el sitio no está en modo
 * desarrollo o si se abre desde otro computador.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    $es_local = in_array(ip_cliente(), ['127.0.0.1', '::1'], true);
    if (!en_desarrollo() || !$es_local) {
        error_pagina(404, 'No encontramos esa página', 'Puede que la dirección esté mal escrita o que la página ya no exista.');
    }
    sin_cache();
}

/** Resultados: [nombre, estado ('ok' | 'falla' | 'aviso'), detalle, cómo arreglarlo]. */
$resultados = [];
$anotar = function (string $nombre, string $estado, string $detalle, string $arreglo = '') use (&$resultados): void {
    $resultados[] = [$nombre, $estado, $detalle, $arreglo];
};

// --- 1. PHP y extensiones ---------------------------------------------------
$anotar('Versión de PHP', version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'falla', 'PHP ' . PHP_VERSION,
    'El sitio necesita PHP 8.1 o superior (se hizo con 8.2). Instala un XAMPP que traiga PHP 8.2.');

$faltan = array_values(array_filter(['pdo_mysql', 'mbstring', 'fileinfo', 'zlib', 'json', 'session', 'ctype'], fn ($x) => !extension_loaded($x)));
$anotar('Extensiones de PHP', $faltan ? 'falla' : 'ok', $faltan ? 'Faltan: ' . implode(', ', $faltan) : 'pdo_mysql, mbstring, fileinfo, zlib, json, session y ctype están activas',
    'Actívalas en el archivo php.ini (quita el punto y coma delante de "extension=…") y reinicia Apache.');

// --- Copias locales: con ellas el sitio funciona sin internet ---------------
$vendor = ['bootstrap-icons/fonts/bootstrap-icons.woff2', 'red-hat/red-hat-text.woff2', 'leaflet/leaflet.js', 'html5-qrcode/html5-qrcode.min.js', 'tfjs/tf.min.js', 'tesseract/tesseract.min.js'];
$sin = array_values(array_filter($vendor, fn ($f) => !is_file(RAIZ . '/assets/vendor/' . $f)));
$anotar('Copias locales (funciona sin internet)', $sin ? 'falla' : 'ok', $sin ? 'Faltan en assets/vendor: ' . implode(', ', $sin) : 'Letras, íconos, mapas, lector de códigos e IA están en assets/vendor',
    'Vuelve a copiar la carpeta assets completa desde el computador original.');

// --- 2. Cifrado de contraseñas ----------------------------------------------
// Las contraseñas guardadas usan Argon2id. Si este PHP no lo trae, nadie puede ingresar.
$hash_conocido = '$argon2id$v=19$m=65536,t=4,p=1$YTJHbDBRZlo4Ulh4aVhBQg$wR/PV0lsDITSavIiJ1rfPMkF+ittNU62q7Yg0RjGfAc';
$argon = defined('PASSWORD_ARGON2ID') && @password_verify('comprobacion-renuevati', $hash_conocido);
$anotar('Cifrado de contraseñas (Argon2id)', $argon ? 'ok' : 'falla',
    $argon ? 'Este PHP lee y crea contraseñas con Argon2id' : 'Este PHP no reconoce Argon2id: las cuentas existentes no podrían ingresar',
    'Usa un PHP que traiga Argon2 o la extensión sodium activa (en php.ini: extension=sodium). El XAMPP oficial con PHP 8.2 lo incluye.');

// --- 3. Configuración -------------------------------------------------------
$local = is_file(RAIZ . '/app/config/config.local.php');
$anotar('Archivo de configuración', $local ? 'ok' : 'falla', $local ? 'Existe app/config/config.local.php' : 'Falta app/config/config.local.php',
    'Copia app/config/config.local.ejemplo.php como config.local.php y completa los datos de la base y la clave secreta.');
if ($local) {
    $anotar('Clave secreta', config('app.clave_secreta') !== '' ? 'ok' : 'falla', config('app.clave_secreta') !== '' ? 'Está definida' : 'Está vacía',
        'Escribe una cadena larga al azar en app.clave_secreta de config.local.php.');
    $anotar('Modo del sitio', 'ok', 'Entorno: ' . config('app.entorno') . ' · correos: ' . (correo_simulado() ? 'se guardan en storage/correos (bandeja de pruebas)' : 'se envían de verdad'));
}

// --- 4. Base de datos -------------------------------------------------------
try {
    $nombre = (string) bd_valor('SELECT DATABASE()');
    $tablas = (int) bd_valor('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
    $anotar('Conexión a la base de datos', 'ok', "Conectado a «{$nombre}»");
    if ($tablas < 38) {
        $anotar('Tablas de la base', 'falla', "La base tiene {$tablas} tablas y deberían ser 38",
            'Importa en phpMyAdmin el respaldo .sql del proyecto, o ejecuta las migraciones pendientes de database/migraciones (005: lectura_nivel, 006: pasaporte, 007: alerta, 008: llave_acceso, 010: pedido, pedido_item, acta y aporte).');
    } else {
        $usuarios = (int) bd_valor('SELECT COUNT(*) FROM usuario');
        $trabajadores = (int) bd_valor('SELECT COUNT(*) FROM trabajador WHERE activo = 1');
        $equipos = (int) bd_valor('SELECT COUNT(*) FROM equipo');
        $anotar('Tablas de la base', 'ok', "{$tablas} tablas");
        $anotar('Datos cargados', $trabajadores > 0 ? 'ok' : 'aviso', "{$usuarios} cuentas de usuario, {$trabajadores} trabajadores activos y {$equipos} equipos",
            'No hay trabajadores: nadie puede entrar a la zona interna. Importa el respaldo con datos o crea un administrador con tareas/crear-administrador.php.');
    }
} catch (Throwable $e) {
    $anotar('Conexión a la base de datos', 'falla', 'No se pudo conectar: ' . $e->getMessage(),
        'Revisa que MySQL esté encendido y que exista la base indicada en config.local.php (bd.nombre), con ese usuario y contraseña.');
}

// --- Voz natural de RecyclenBot (Piper, sin internet) ----------------------
if (voz_disponible()) {
    $inicio_voz = microtime(true);
    $huella_voz = voz_sintetizar('Hola, soy RecyclenBot.');
    $anotar('Voz natural del bot (sin internet)', $huella_voz ? 'ok' : 'aviso',
        $huella_voz ? sprintf('Piper habla con la voz %s (respondió en %.1f s)', basename(voz_rutas()['modelo'], '.onnx'), microtime(true) - $inicio_voz) : 'Piper está, pero no generó el audio: el bot usará las voces del navegador',
        'Revisa storage/logs y que el antivirus no bloquee app/voz/piper/piper.exe.');
} else {
    $anotar('Voz natural del bot (sin internet)', 'aviso', 'No está: el bot leerá con las voces del navegador',
        'Copia la carpeta app/voz completa (Piper y la voz es_MX-claude-high). Solo funciona en Windows.');
}

// --- 5. Carpetas donde el sitio escribe -------------------------------------
$sin_permiso = [];
foreach (['storage/correos', 'storage/logs', 'storage/fotos', 'storage/certificados', 'storage/respaldos', 'storage/voz', 'archivos/noticias', 'archivos/recompensas'] as $carpeta) {
    $ruta = RAIZ . '/' . $carpeta;
    if (!is_dir($ruta)) {
        @mkdir($ruta, 0775, true);
    }
    $prueba = $ruta . '/.prueba-' . bin2hex(random_bytes(4));
    if (@file_put_contents($prueba, 'ok') === false) {
        $sin_permiso[] = $carpeta;
    } else {
        @unlink($prueba);
    }
}
$anotar('Permiso de escritura en las carpetas', $sin_permiso ? 'falla' : 'ok',
    $sin_permiso ? 'El servidor no puede escribir en: ' . implode(', ', $sin_permiso) : 'storage/ y archivos/ aceptan archivos nuevos',
    'En Mac o Linux, desde la carpeta del proyecto: chmod -R 777 storage archivos');

$sesiones = session_save_path() !== '' ? session_save_path() : sys_get_temp_dir();
$anotar('Carpeta de sesiones de PHP', is_writable($sesiones) ? 'ok' : 'falla', $sesiones,
    'PHP no puede guardar las sesiones: revisa session.save_path en php.ini.');

// --- 6. PDF (stickers y certificados) ---------------------------------------
try {
    $pdf = pdf_etiquetas([['codigo' => 'RTI-ST-PRUEBA22', 'lineas' => ['Comprobación']]], 'Comprobación');
    $anotar('Generación de PDF con código QR', str_starts_with($pdf, '%PDF') ? 'ok' : 'falla', 'Se generó un PDF de prueba de ' . numero_cl(strlen($pdf) / 1024) . ' KB',
        'Revisa que existan las carpetas app/libs/fpdf y app/libs/phpqrcode.');
} catch (Throwable $e) {
    $anotar('Generación de PDF con código QR', 'falla', $e->getMessage(), 'Revisa que existan las carpetas app/libs/fpdf y app/libs/phpqrcode.');
}

// --- 6b. Firma digital de los certificados (OpenSSL, ECDSA P-256) ------------
$arreglo_firma = 'Activa la extensión openssl en php.ini. Si la clave no se puede crear, indica la ruta de openssl.cnf en firma.openssl_cnf de config.local.php.';
try {
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('La extensión openssl de PHP no está activa');
    }
    $muestra = 'comprobacion-' . bin2hex(random_bytes(4));
    $firma_prueba = '';
    openssl_sign($muestra, $firma_prueba, firma_clave_privada(), OPENSSL_ALGO_SHA256);   // crea la clave la primera vez
    $firma_ok = openssl_verify($muestra, $firma_prueba, firma_clave_publica(), OPENSSL_ALGO_SHA256) === 1;
    $sin_firma = (int) bd_valor('SELECT COUNT(*) FROM certificado WHERE firma IS NULL');
    $anotar('Firma digital de certificados', !$firma_ok ? 'falla' : ($sin_firma ? 'aviso' : 'ok'),
        FIRMA_ALGORITMO . ' · huella ' . substr(firma_huella(), 0, 19) . '…' . ($sin_firma ? " · {$sin_firma} certificados antiguos sin firma" : ''),
        $sin_firma ? 'Ejecuta una vez: php tareas/firmar-certificados.php' : $arreglo_firma);
} catch (Throwable $e) {
    $anotar('Firma digital de certificados', 'falla', $e->getMessage(), $arreglo_firma);
}

// --- 6c. Pasaportes digitales de los equipos que salieron donados o vendidos --
try {
    $sin_pasaporte = (int) bd_valor(
        "SELECT COUNT(*) FROM destino d LEFT JOIN pasaporte pa ON pa.equipo_id = d.equipo_id
          WHERE d.tipo IN ('reacondicionar_donar', 'vender') AND d.salida IS NOT NULL AND pa.firma IS NULL"
    );
    $con_pasaporte = (int) bd_valor('SELECT COUNT(*) FROM pasaporte WHERE firma IS NOT NULL');
    $anotar('Pasaportes digitales', $sin_pasaporte ? 'aviso' : 'ok',
        "{$con_pasaporte} firmados" . ($sin_pasaporte ? " · {$sin_pasaporte} equipos que ya salieron no lo tienen" : ''),
        'Ejecuta una vez: php tareas/emitir-pasaportes.php');
} catch (Throwable $e) {
    $anotar('Pasaportes digitales', 'falla', $e->getMessage(), 'Ejecuta la migración database/migraciones/006_pasaporte.sql.');
}

// --- 6d. Actas de las entregas a la comunidad ---------------------------------
try {
    $actas_mal = array_filter(array_column(bd_filas('SELECT codigo FROM acta'), 'codigo'), fn ($c) => acta_verificar($c)['estado'] !== 'valida');
    $actas_todas = (int) bd_valor('SELECT COUNT(*) FROM acta');
    $anotar('Actas de entrega a la comunidad', $actas_mal ? 'falla' : 'ok',
        "{$actas_todas} actas" . ($actas_mal ? ' · no calzan: ' . implode(', ', $actas_mal) : ', todas con su firma y su anclaje'),
        'Alguien cambió datos de esa entrega después de firmarla, o la clave de firma (storage/claves) no es la misma.');
} catch (Throwable $e) {
    $anotar('Actas de entrega a la comunidad', 'falla', $e->getMessage(), 'Ejecuta la migración database/migraciones/010_comunidad.sql.');
}

// --- 7. Protección de carpetas (solo se puede revisar desde el navegador) ----
if (!es_cli()) {
    $contexto = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true]]);
    $respuesta = @file_get_contents(url_absoluta('app/config/config.php'), false, $contexto);
    $estado_http = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int) $m[1] : 0;
    if ($estado_http === 0) {
        $anotar('Carpetas privadas cerradas (.htaccess)', 'aviso', 'No se pudo comprobar desde aquí',
            'Abre a mano ' . url_absoluta('app/config/config.php') . ': debe decir «No disponible», no mostrar código.');
    } else {
        $anotar('Carpetas privadas cerradas (.htaccess)', $estado_http === 403 ? 'ok' : 'falla', "Apache respondió {$estado_http} al pedir app/config/config.php (debe ser 403)",
            'Apache no está leyendo los archivos .htaccess: en httpd.conf pon «AllowOverride All» para la carpeta htdocs y reinicia Apache.');
    }
    $anotar('Dirección del sitio', 'ok', url_absoluta(''));
} else {
    $anotar('Dirección que usarán los correos enviados por consola', 'ok', url_absoluta(''));
}

$fallas = count(array_filter($resultados, fn ($r) => $r[1] === 'falla'));
$avisos = count(array_filter($resultados, fn ($r) => $r[1] === 'aviso'));

// --- Salida en texto: por consola, o en el navegador con ?formato=texto --------
// La del navegador es la que vale para los permisos: ahí corre el usuario de Apache.
if (es_cli() || entrada('formato') === 'texto') {
    if (!es_cli()) {
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo "RenuevaTI · comprobación de la instalación\n\n";
    foreach ($resultados as [$nombre, $estado, $detalle, $arreglo]) {
        echo ['ok' => '[  OK  ]', 'falla' => '[FALLA ]', 'aviso' => '[AVISO ]'][$estado], ' ', $nombre, ': ', $detalle, "\n";
        if ($estado !== 'ok' && $arreglo !== '') {
            echo '          → ', $arreglo, "\n";
        }
    }
    echo "\n", $fallas ? "Hay {$fallas} problema(s) que impiden usar el sitio." : 'Todo lo necesario está en orden.', $avisos ? " Avisos: {$avisos}." : '', "\n";
    exit($fallas ? 1 : 0);
}

// --- Salida en el navegador --------------------------------------------------
vista_cabecera(['titulo' => 'Comprobación de la instalación', 'indexar' => false]);
?>

<div class="contenedor seccion">
  <h1>Comprobación de la instalación</h1>
  <p>Esta página revisa que este computador tenga lo que RenuevaTI necesita. Solo se ve en modo desarrollo y desde este mismo computador.</p>

  <?= vista_aviso($fallas ? 'error' : 'exito', $fallas
      ? '<strong>Hay ' . $fallas . ($fallas === 1 ? ' problema' : ' problemas') . ' que impiden usar el sitio.</strong> Cada uno trae abajo cómo arreglarlo.'
      : '<strong>Todo lo necesario está en orden.</strong> El sitio puede usarse en este computador.' . ($avisos ? ' Revisa los avisos.' : '')) ?>

  <?php foreach ($resultados as [$nombre, $estado, $detalle, $arreglo]): ?>
  <?= vista_aviso(['ok' => 'exito', 'falla' => 'error', 'aviso' => 'alerta'][$estado],
      '<strong>' . e($nombre) . '.</strong> ' . e($detalle) . ($estado !== 'ok' && $arreglo !== '' ? '<br>Cómo arreglarlo: ' . e($arreglo) : '')) ?>
  <?php endforeach; ?>

  <p><a class="boton" href="<?= e(url('index.php')) ?>">Ir al sitio</a> <a class="boton boton--secundario" href="<?= e(url('herramientas/correos.php')) ?>">Bandeja de correos de prueba</a></p>
</div>

<?php vista_pie();
