<?php
// -- Validaciones que se repiten: RUT, correo, nombres y contraseñas.
/**
 * Validaciones que se repiten: RUT, correo, nombres y contraseñas.
 * Siempre se valida en el servidor; lo que hace el navegador es solo ayuda.
 */

// --- RUT chileno ---

/** Deja el RUT como "76123456-7" (sin puntos, con guion y K mayúscula). */
function rut_normalizar(string $rut): string
{
    $limpio = strtoupper(preg_replace('/[^0-9kK]/', '', $rut) ?? '');
    if (strlen($limpio) < 2) {
        return '';
    }
    return ltrim(substr($limpio, 0, -1), '0') . '-' . substr($limpio, -1);
}

/** Calcula el dígito verificador con el algoritmo módulo 11. */
function rut_digito(string $numero): string
{
    $suma = 0;
    $factor = 2;
    for ($i = strlen($numero) - 1; $i >= 0; $i--) {
        $suma += (int) $numero[$i] * $factor;
        $factor = $factor === 7 ? 2 : $factor + 1;
    }
    $resto = 11 - ($suma % 11);
    return match ($resto) {
        11 => '0',
        10 => 'K',
        default => (string) $resto,
    };
}

function rut_valido(string $rut): bool
{
    $rut = rut_normalizar($rut);
    if (!preg_match('/^(\d{7,8})-([\dK])$/', $rut, $m)) {
        return false;
    }
    return rut_digito($m[1]) === $m[2];
}

/** "76123456-7" → "76.123.456-7" */
function rut_formatear(string $rut): string
{
    $rut = rut_normalizar($rut);
    if ($rut === '' || !str_contains($rut, '-')) {
        return $rut;
    }
    [$numero, $dv] = explode('-', $rut);
    return number_format((int) $numero, 0, ',', '.') . '-' . $dv;
}

// --- Correo y textos ---

function correo_normalizar(string $correo): string
{
    return mb_strtolower(trim($correo));
}

function correo_valido(string $correo): bool
{
    return mb_strlen($correo) <= 120 && filter_var($correo, FILTER_VALIDATE_EMAIL) !== false;
}

/** Nombres y apellidos: letras (con tildes y ñ), espacios, guion y apóstrofo. */
function nombre_valido(string $texto, int $minimo = 2, int $maximo = 80): bool
{
    $largo = mb_strlen($texto);
    return $largo >= $minimo && $largo <= $maximo
        && preg_match("/^[\p{L}][\p{L}\p{M}' .\-]*$/u", $texto) === 1;
}

/** Quita caracteres de control (saltos raros, nulos) de un texto libre. */
function texto_limpio(string $texto): string
{
    return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto) ?? '');
}

// --- Contraseñas ---

/**
 * Revisa una contraseña nueva. Devuelve el problema encontrado o null si sirve.
 * Sigue la idea de NIST SP 800-63B: lo que más protege es el largo y no usar
 * claves conocidas; no se obligan símbolos ni mayúsculas.
 *
 * @param string[] $datos_personales correo, nombre u otros datos que la clave no debe contener
 */
function contrasena_problema(string $clave, array $datos_personales = []): ?string
{
    $minimo = (int) config('seguridad.contrasena_minimo', 10);
    $largo = mb_strlen($clave);

    if ($largo < $minimo) {
        return "Usa al menos {$minimo} caracteres.";
    }
    if ($largo > 128) {
        return 'Usa como máximo 128 caracteres.';
    }
    if (count(array_unique(mb_str_split($clave))) < 5) {
        return 'Es demasiado repetitiva. Combina más caracteres distintos.';
    }

    $minusculas = mb_strtolower($clave);
    $comunes = ['1234567890', '0123456789', '12345678910', '123456789a', 'qwertyuiop', 'qwerty12345',
                'contraseña', 'contrasena', 'contraseña1', 'contrasena1', 'contrasena123', 'password123',
                'password1234', 'passwordpassword', 'administrador', 'renuevati', 'renuevati123',
                'renuevati2026', 'abcdefghij', 'abc1234567', 'iloveyou123', 'holahola123', 'chile12345',
                'colocolo123', 'universidad', '1q2w3e4r5t', 'asdfghjkl1', 'aaaaaaaaaa'];
    if (in_array($minusculas, $comunes, true)) {
        return 'Esa contraseña es muy conocida y fácil de adivinar. Elige otra.';
    }

    foreach ($datos_personales as $dato) {
        $dato = mb_strtolower(trim((string) $dato));
        if (str_contains($dato, '@')) {
            $dato = explode('@', $dato)[0];
        }
        if (mb_strlen($dato) >= 4 && str_contains($minusculas, $dato)) {
            return 'No uses tu nombre ni tu correo dentro de la contraseña.';
        }
    }
    return null;
}

function contrasena_hash(string $clave): string
{
    return password_hash($clave, PASSWORD_ARGON2ID);
}
