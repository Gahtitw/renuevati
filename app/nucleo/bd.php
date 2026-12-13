<?php
// -- Aquí me conecto a la base de datos.
/**
 * Acceso a la base de datos con PDO.
 *
 * Todas las consultas usan parámetros (?), nunca texto armado con datos
 * del usuario: así se evita la inyección SQL (RNF-03).
 */

function bd(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = config('bd');
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['puerto'], $c['nombre']);
    $pdo = new PDO($dsn, $c['usuario'], $c['contrasena'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    // La base trabaja con la misma hora que PHP (America/Santiago).
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

/** Ejecuta una consulta preparada y devuelve el resultado. */
function bd_consulta(string $sql, array $parametros = []): PDOStatement
{
    $stmt = bd()->prepare($sql);
    $stmt->execute($parametros);
    return $stmt;
}

/** Primera fila o null. */
function bd_fila(string $sql, array $parametros = []): ?array
{
    $fila = bd_consulta($sql, $parametros)->fetch();
    return $fila === false ? null : $fila;
}

/** Todas las filas. */
function bd_filas(string $sql, array $parametros = []): array
{
    return bd_consulta($sql, $parametros)->fetchAll();
}

/** Primer valor de la primera fila (para COUNT, SUM, etc.). */
function bd_valor(string $sql, array $parametros = []): mixed
{
    $valor = bd_consulta($sql, $parametros)->fetchColumn();
    return $valor === false ? null : $valor;
}

/** Fecha y hora actual en el formato de la base. */
function ahora(int $segundos_extra = 0): string
{
    return date('Y-m-d H:i:s', time() + $segundos_extra);
}

/** Valor de la tabla parametro (RNF-22: los valores de negocio no van fijos en el código). */
function parametro(string $clave, string $defecto = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (bd_filas('SELECT clave, valor FROM parametro') as $fila) {
            $cache[$fila['clave']] = $fila['valor'];
        }
    }
    return $cache[$clave] ?? $defecto;
}
