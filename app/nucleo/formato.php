<?php
// -- Formatos chilenos: fechas, números con punto de miles y pesos.
/**
 * Formatos chilenos (RNF-16): fechas dd-mm-aaaa, números con punto de miles,
 * y funciones para mostrar texto de forma segura.
 */

/** Escapa un texto antes de escribirlo en HTML (evita XSS, RNF-03). */
function e(mixed $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fecha_cl(?string $fecha): string
{
    return $fecha ? date('d-m-Y', strtotime($fecha)) : '';
}

function fecha_hora_cl(?string $fecha): string
{
    return $fecha ? date('d-m-Y H:i', strtotime($fecha)) : '';
}

/** "10 de noviembre de 2026" */
function fecha_larga(?string $fecha): string
{
    if (!$fecha) {
        return '';
    }
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
              'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $t = strtotime($fecha);
    return (int) date('j', $t) . ' de ' . $meses[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
}

function numero_cl(int|float|string|null $n, int $decimales = 0): string
{
    return number_format((float) $n, $decimales, ',', '.');
}

/** Oculta una serie o IMEI dejando solo los últimos 4 caracteres (RNF-07). */
function serie_oculta(?string $serie): string
{
    $serie = trim((string) $serie);
    if ($serie === '') {
        return 'No registrada';
    }
    $largo = mb_strlen($serie);
    $visibles = min(4, max(1, $largo - 2));
    return str_repeat('•', max(4, $largo - $visibles)) . mb_substr($serie, -$visibles);
}

/** ana.perez@correo.cl → ana•••@correo.cl */
function correo_oculto(string $correo): string
{
    [$nombre, $dominio] = array_pad(explode('@', $correo, 2), 2, '');
    return mb_substr($nombre, 0, min(3, mb_strlen($nombre))) . '•••@' . $dominio;
}

/** "Diego Soto Rojas" → "Diego S." (el certificado público no muestra el apellido completo). */
function nombre_corto(string $nombre): string
{
    $partes = preg_split('/\s+/', trim($nombre)) ?: [];
    if (count($partes) < 2) {
        return $partes[0] ?? '';
    }
    return $partes[0] . ' ' . mb_strtoupper(mb_substr($partes[1], 0, 1)) . '.';
}

/** Corta un texto largo sin partir palabras. */
function recortar(string $texto, int $largo): string
{
    $texto = trim($texto);
    if (mb_strlen($texto) <= $largo) {
        return $texto;
    }
    $corte = mb_substr($texto, 0, $largo);
    $espacio = mb_strrpos($corte, ' ');
    return rtrim($espacio ? mb_substr($corte, 0, $espacio) : $corte, " ,.;:") . '…';
}
