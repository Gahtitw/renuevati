<?php
// -- Aquí se envían los correos (o se guardan en la bandeja de pruebas).
/**
 * Envío de correos.
 *
 * Con XAMPP no hay servidor de correo, así que en modo 'archivo' cada correo
 * se guarda como un archivo HTML en storage/correos. En desarrollo se pueden
 * leer en herramientas/correos.php. En producción se cambia el modo a 'mail'.
 */

/**
 * @param string $plantilla nombre del archivo en app/vistas/correos (sin .php)
 * @param array  $datos     variables que usa la plantilla
 */
function correo_enviar(string $para, string $asunto, string $plantilla, array $datos = []): bool
{
    $archivo = RAIZ . '/app/vistas/correos/' . basename($plantilla) . '.php';
    if (!is_file($archivo)) {
        throw new RuntimeException("No existe la plantilla de correo: {$plantilla}");
    }

    // La plantilla escribe el cuerpo; la base le pone el encabezado y el pie comunes.
    ob_start();
    extract($datos, EXTR_SKIP);
    require $archivo;
    $cuerpo = ob_get_clean();

    ob_start();
    require RAIZ . '/app/vistas/correos/_base.php';
    $html = ob_get_clean();

    if (config('correo.modo') === 'mail') {
        $remitente = config('correo.remitente');
        $cabeceras = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . mb_encode_mimeheader((string) config('correo.remitente_nombre')) . " <{$remitente}>",
        ];
        return mail($para, mb_encode_mimeheader($asunto), $html, implode("\r\n", $cabeceras));
    }

    // Modo archivo: la primera línea guarda los datos del sobre para la bandeja de desarrollo.
    // Va dentro de un comentario HTML: JSON_HEX_TAG evita que un asunto con «-->» lo cierre.
    $sobre = json_encode(['para' => $para, 'asunto' => $asunto, 'fecha' => ahora()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    $nombre = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.html';
    return file_put_contents(RAIZ . '/storage/correos/' . $nombre, "<!--SOBRE {$sobre} -->\n" . $html) !== false;
}

/** True si los correos se están guardando en archivos y se puede mostrar la ayuda de desarrollo. */
function correo_simulado(): bool
{
    return en_desarrollo() && config('correo.modo') === 'archivo';
}
