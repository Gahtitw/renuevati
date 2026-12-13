<?php
// -- Saca un respaldo de la base de datos.
/**
 * RenuevaTI · Respaldo diario de la base de datos (RNF-13). Se ejecuta desde la consola:
 *
 *     C:\xampp\php\php.exe tareas\respaldo.php
 *
 * Guarda un archivo comprimido por día en storage/respaldos y borra los que
 * tienen más de 30 días (config 'respaldo.dias'). Para que corra solo, créalo
 * en el Programador de tareas de Windows, una vez al día.
 *
 * Para restaurar un respaldo: descomprimirlo e importarlo en phpMyAdmin.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Esta tarea se ejecuta desde la consola.');
}

$bd = config('bd');
$programa = (string) config('respaldo.mysqldump', 'mysqldump');
$dias = max(1, (int) config('respaldo.dias', 30));
$carpeta = RAIZ . '/storage/respaldos';
if (!is_dir($carpeta)) {
    mkdir($carpeta, 0775, true);
}
if (!function_exists('gzopen')) {
    exit("Falta la extensión zlib de PHP para comprimir el respaldo.\n");
}

$destino = $carpeta . '/renuevati-' . date('Y-m-d') . '.sql.gz';
$temporal = $destino . '.tmp';

// La contraseña va por una variable de entorno: así no queda a la vista en la lista de procesos.
$orden = [$programa, '--host=' . $bd['host'], '--port=' . (int) $bd['puerto'], '--user=' . $bd['usuario'],
          '--single-transaction', '--default-character-set=utf8mb4', '--skip-comments', $bd['nombre']];
$entorno = array_merge(getenv(), ['MYSQL_PWD' => (string) $bd['contrasena']]);
$proceso = @proc_open($orden, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubos, null, $entorno);
if (!is_resource($proceso)) {
    exit("No se pudo ejecutar mysqldump. Revisa la ruta en config 'respaldo.mysqldump': {$programa}\n");
}

$salida = gzopen($temporal, 'wb6');
$bytes = 0;
while (!feof($tubos[1])) {
    $trozo = fread($tubos[1], 1048576);
    if ($trozo !== false && $trozo !== '') {
        gzwrite($salida, $trozo);
        $bytes += strlen($trozo);
    }
}
gzclose($salida);
$error = trim((string) stream_get_contents($tubos[2]));
fclose($tubos[1]);
fclose($tubos[2]);
$codigo = proc_close($proceso);

if ($codigo !== 0 || $bytes < 1000) {
    @unlink($temporal);
    exit("El respaldo falló (código {$codigo}). {$error}\n");
}
rename($temporal, $destino);

// Limpieza: fuera los respaldos con más de N días.
$borrados = 0;
foreach (glob($carpeta . '/renuevati-*.sql.gz') as $archivo) {
    if (filemtime($archivo) < time() - $dias * 86400) {
        unlink($archivo);
        $borrados++;
    }
}

actividad('respaldo_base', 'sistema', null, null, basename($destino) . ' · ' . numero_cl(filesize($destino) / 1024) . ' KB');
echo 'Respaldo guardado: storage/respaldos/' . basename($destino) . ' (' . numero_cl(filesize($destino) / 1024) . " KB). Respaldos antiguos borrados: {$borrados}.\n";
