<?php
// -- La voz natural del bot (Piper), sin internet.
/**
 * Voz natural de RecyclenBot, sin internet: síntesis de voz neuronal con Piper.
 *
 * Piper (MIT, github.com/rhasspy/piper) convierte texto en voz con una red neuronal (VITS) que
 * corre en este mismo servidor, sin servicios externos. La voz es es_MX-claude-high (Apache 2.0).
 * Todo está en app/voz (ver su LEEME.txt), carpeta que la web no sirve.
 *
 * Cómo se usa: api/voz.php recibe el texto de una respuesta del bot, voz_sintetizar() lo convierte
 * en un .wav y el navegador lo reproduce. Cada audio queda en storage/voz con el nombre de su huella:
 * la misma respuesta no se vuelve a sintetizar.
 *
 * Piper se ejecuta sin consola de por medio (proc_open con la lista de argumentos) y el texto entra
 * por la entrada estándar: lo que escriba la persona nunca llega a ser parte de un comando.
 */

const VOZ_MAXIMO_CARACTERES = 1500;
const VOZ_CACHE_MAXIMO = 400;          // audios guardados; al pasarse se borran los más antiguos
const VOZ_TIEMPO_MAXIMO_SEG = 30;

/** Rutas de Piper y del modelo de voz. */
function voz_rutas(): array
{
    $modelo = (string) config('voz.modelo', 'es_MX-claude-high');
    return [
        'piper'  => RAIZ . '/app/voz/piper/piper.exe',
        'modelo' => RAIZ . '/app/voz/voces/' . basename($modelo) . '.onnx',
        'cache'  => RAIZ . '/storage/voz',
    ];
}

/** ¿Está la voz natural en este servidor? (Piper viene compilado para Windows, como XAMPP). */
function voz_disponible(): bool
{
    $r = voz_rutas();
    return PHP_OS_FAMILY === 'Windows' && function_exists('proc_open') && is_file($r['piper']) && is_file($r['modelo']) && is_file($r['modelo'] . '.json');
}

/**
 * Deja el texto listo para leerlo en voz alta: sin marcas ni enlaces, sin códigos largos
 * (deletrearlos no sirve de nada) y con montos, horas y abreviaturas como se dicen.
 */
function voz_preparar_texto(string $texto): string
{
    $t = strip_tags(str_replace('**', '', $texto));
    $t = (string) preg_replace('~https?://\S+~u', '', $t);
    $t = (string) preg_replace('/\bRTI-[A-Z]{1,2}-[A-Z0-9]{4,12}\b/u', '', $t);             // códigos de certificado, sticker, etc.
    $t = (string) preg_replace('/\$\s?(\d{1,3}(?:\.\d{3})+|\d+)(?:,\d+)?/u', '$1 pesos', $t);  // $12.000 → 12.000 pesos
    $t = (string) preg_replace('/\b(\d{1,2}):00\b/u', '$1', $t);                               // 9:00 → 9
    $t = (string) preg_replace('/\b(\d{1,2}):(\d{2})\b/u', '$1 y $2', $t);                     // 9:30 → 9 y 30
    $t = (string) preg_replace(['/\bkm\b/u', '/\bkg\b/u', '/\bIA\b/u', '/\bN[°º]\s*/u'], ['kilómetros', 'kilos', 'i a', 'número '], $t);
    $t = str_replace(['·', '→', '•', '«', '»', '“', '”', '"', '…'], [',', ',', ',', '', '', '', '', '', '.'], $t);
    $t = (string) preg_replace('/[\p{So}\p{Cs}]/u', '', $t);                                   // emojis y símbolos
    $t = (string) preg_replace('/\s+([,.;:!?])/u', '$1', $t);
    $t = (string) preg_replace('/\s+/u', ' ', $t);
    return trim(mb_substr($t, 0, VOZ_MAXIMO_CARACTERES));
}

/** Huella con que se guarda el audio: cambia si cambia el texto, la voz o la velocidad. */
function voz_huella(string $texto, float $velocidad): string
{
    return sha1(basename(voz_rutas()['modelo']) . '|' . number_format($velocidad, 2, '.', '') . '|' . $texto);
}

/** Ruta del audio guardado con esa huella, o null si no existe (la huella se valida antes de armar la ruta). */
function voz_archivo(string $huella): ?string
{
    if (!preg_match('/^[a-f0-9]{40}$/', $huella)) {
        return null;
    }
    $ruta = voz_rutas()['cache'] . '/' . $huella . '.wav';
    return is_file($ruta) ? $ruta : null;
}

/**
 * Convierte el texto en voz. Devuelve la huella del .wav (guardado en storage/voz) o null si no se pudo.
 * $velocidad: 0.8 a 1.4 (1 = normal); Piper la recibe como duración de cada sonido (1 / velocidad).
 */
function voz_sintetizar(string $texto, float $velocidad = 1.0): ?string
{
    $texto = voz_preparar_texto($texto);
    if ($texto === '' || !voz_disponible()) {
        return null;
    }
    $velocidad = max(0.8, min(1.4, round($velocidad, 2)));
    $huella = voz_huella($texto, $velocidad);
    if (voz_archivo($huella)) {
        @touch(voz_rutas()['cache'] . '/' . $huella . '.wav');   // recién usado: no se borra primero
        return $huella;
    }

    $r = voz_rutas();
    if (!is_dir($r['cache']) && !@mkdir($r['cache'], 0775, true) && !is_dir($r['cache'])) {
        return null;
    }
    $temporal = $r['cache'] . '/' . $huella . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $comando = [$r['piper'], '--model', $r['modelo'], '--output_file', $temporal,
        '--length_scale', number_format(1 / $velocidad, 2, '.', ''), '--sentence_silence', '0.25'];
    // Lo que Piper escribe va a un archivo y no a una tubería: en Windows, PHP no lee tuberías sin
    // bloquearse, y así el límite de tiempo funciona.
    $registro = $temporal . '.log';
    $proceso = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', $registro, 'w']], $tubos, dirname($r['piper']), null, ['bypass_shell' => true]);
    if (!is_resource($proceso)) {
        return null;
    }
    fwrite($tubos[0], $texto . "\n");
    fclose($tubos[0]);
    $limite = microtime(true) + VOZ_TIEMPO_MAXIMO_SEG;
    while (proc_get_status($proceso)['running']) {
        if (microtime(true) > $limite) {
            proc_terminate($proceso);
            break;
        }
        usleep(20000);
    }
    proc_close($proceso);
    $errores = (string) @file_get_contents($registro);
    @unlink($registro);

    $final = $r['cache'] . '/' . $huella . '.wav';
    if (!is_file($temporal) || filesize($temporal) < 1000 || !@rename($temporal, $final)) {
        @unlink($temporal);
        error_log('[RenuevaTI] Voz: Piper no generó el audio. ' . mb_substr(trim($errores), -300));
        return null;
    }
    voz_limpiar_cache();
    return $huella;
}

/** Deja como máximo VOZ_CACHE_MAXIMO audios: se van los que llevan más tiempo sin usarse. */
function voz_limpiar_cache(): void
{
    $archivos = glob(voz_rutas()['cache'] . '/*.wav') ?: [];
    if (count($archivos) <= VOZ_CACHE_MAXIMO) {
        return;
    }
    usort($archivos, fn ($a, $b) => filemtime($a) <=> filemtime($b));
    foreach (array_slice($archivos, 0, count($archivos) - VOZ_CACHE_MAXIMO) as $viejo) {
        @unlink($viejo);
    }
}
