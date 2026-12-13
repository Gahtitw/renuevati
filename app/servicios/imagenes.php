<?php
// -- Las fotos que sube el administrador (noticias y recompensas).
/**
 * Imágenes públicas que sube el administrador (fotos de noticias y de
 * recompensas). Se guardan en archivos/<carpeta>/, que sí se sirve por la web;
 * por eso esa carpeta tiene un .htaccess que impide ejecutar programas ahí.
 */

const IMAGEN_PUBLICA_MAXIMO = 4 * 1024 * 1024;
const IMAGEN_PUBLICA_TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const IMAGEN_PUBLICA_CARPETAS = ['noticias', 'recompensas'];

/**
 * Guarda una imagen subida. Devuelve [ruta relativa, null] o [null, mensaje de error].
 * No se confía en el nombre ni en el tipo que informa el navegador: se revisa el
 * contenido real y el archivo se guarda con un nombre al azar.
 */
function imagen_publica_guardar(array $archivo, string $carpeta): array
{
    if (!in_array($carpeta, IMAGEN_PUBLICA_CARPETAS, true)) {
        throw new InvalidArgumentException('Carpeta de imágenes desconocida.');
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return [null, 'No pudimos recibir la imagen. Inténtalo otra vez.'];
    }
    if ($archivo['size'] > IMAGEN_PUBLICA_MAXIMO) {
        return [null, 'La imagen pesa demasiado (máximo 4 MB).'];
    }
    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    $medidas = @getimagesize($archivo['tmp_name']);
    if (!isset(IMAGEN_PUBLICA_TIPOS[$tipo]) || $medidas === false) {
        return [null, 'La imagen debe ser JPG, PNG o WebP.'];
    }
    if ($medidas[0] < 300 || $medidas[1] < 200) {
        return [null, 'La imagen es muy pequeña: usa una de al menos 300 × 200 píxeles.'];
    }

    $directorio = RAIZ . '/archivos/' . $carpeta;
    if (!is_dir($directorio)) {
        mkdir($directorio, 0775, true);
    }
    $nombre = bin2hex(random_bytes(16)) . '.' . IMAGEN_PUBLICA_TIPOS[$tipo];
    if (!move_uploaded_file($archivo['tmp_name'], $directorio . '/' . $nombre)) {
        return [null, 'No pudimos guardar la imagen. Inténtalo otra vez.'];
    }
    return ['archivos/' . $carpeta . '/' . $nombre, null];
}

/** Borra una imagen pública, solo si su ruta tiene la forma que genera el sistema. */
function imagen_publica_borrar(?string $ruta): void
{
    if ($ruta && preg_match('#^archivos/(noticias|recompensas)/[a-f0-9]{32}\.(jpg|png|webp)$#', $ruta)) {
        $archivo = RAIZ . '/' . $ruta;
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }
}
