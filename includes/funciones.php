<?php

// --- Generación de códigos únicos (RNF-11) ---

function generar_codigo(string $prefijo, int $longitud = 8): string
{
    $chars  = CHARSET_CODIGO;
    $result = '';
    for ($i = 0; $i < $longitud; $i++) {
        $result .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $prefijo . $result;
}

function codigo_unico_entrega(PDO $pdo): string
{
    do {
        $n      = (int) $pdo->query("SELECT COUNT(*) FROM entrega")->fetchColumn() + 1;
        $codigo = PREFIJO_ENTREGA . str_pad($n, 5, '0', STR_PAD_LEFT);
        $existe = $pdo->prepare("SELECT id FROM entrega WHERE codigo = ?");
        $existe->execute([$codigo]);
    } while ($existe->fetchColumn());
    return $codigo;
}

function codigo_unico_lote(PDO $pdo): string
{
    do {
        $n      = (int) $pdo->query("SELECT COUNT(*) FROM retiro")->fetchColumn() + 1;
        $codigo = PREFIJO_LOTE . str_pad($n, 4, '0', STR_PAD_LEFT);
        $existe = $pdo->prepare("SELECT id FROM retiro WHERE codigo = ?");
        $existe->execute([$codigo]);
    } while ($existe->fetchColumn());
    return $codigo;
}

function codigo_unico_sticker(PDO $pdo, string $prefijo = PREFIJO_STICKER): string
{
    do {
        $codigo = generar_codigo($prefijo, 8);
        $existe = $pdo->prepare("SELECT id FROM sticker WHERE codigo = ?");
        $existe->execute([$codigo]);
    } while ($existe->fetchColumn());
    return $codigo;
}

function codigo_unico_certificado(PDO $pdo): string
{
    do {
        $codigo = generar_codigo(PREFIJO_CERT, 8);
        $existe = $pdo->prepare("SELECT id FROM certificado WHERE codigo = ?");
        $existe->execute([$codigo]);
    } while ($existe->fetchColumn());
    return $codigo;
}

// --- Validación de RUT chileno ---

function validar_rut(string $rut): bool
{
    $rut = strtoupper(preg_replace('/[\.\-\s]/', '', trim($rut)));
    if (!preg_match('/^[0-9]{7,8}[0-9K]$/', $rut)) {
        return false;
    }
    $dv   = substr($rut, -1);
    $num  = (int) substr($rut, 0, -1);
    $suma = 0;
    $mult = 2;
    while ($num > 0) {
        $suma += ($num % 10) * $mult;
        $num   = (int) ($num / 10);
        $mult  = ($mult === 7) ? 2 : $mult + 1;
    }
    $resto  = 11 - ($suma % 11);
    $dvCalc = ($resto === 11) ? '0' : (($resto === 10) ? 'K' : (string) $resto);
    return $dv === $dvCalc;
}

function formatear_rut(string $rut): string
{
    $rut = strtoupper(preg_replace('/[\.\-\s]/', '', trim($rut)));
    $dv  = substr($rut, -1);
    $num = substr($rut, 0, -1);
    return number_format((int) $num, 0, ',', '.') . '-' . $dv;
}

// --- Registro de actividad (RF-71, RNF-10) ---
// Solo INSERT, nunca UPDATE ni DELETE sobre esta tabla.

function registrar_actividad(
    PDO     $pdo,
    string  $actor_tipo,
    ?int    $actor_id,
    string  $accion,
    string  $entidad,
    ?string $entidad_id = null,
    ?string $antes      = null,
    ?string $despues    = null
): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $st = $pdo->prepare("
        INSERT INTO registro_actividad
               (actor_tipo, actor_id, accion, entidad, entidad_id, antes, despues, ip)
        VALUES (:tipo, :id, :accion, :entidad, :eid, :antes, :despues, :ip)
    ");
    $st->execute([
        'tipo'    => $actor_tipo,
        'id'      => $actor_id,
        'accion'  => $accion,
        'entidad' => $entidad,
        'eid'     => $entidad_id,
        'antes'   => $antes,
        'despues' => $despues,
        'ip'      => $ip,
    ]);
}

// --- Correos en desarrollo (RF-03) ---
// En producción se reemplazaría por un envío real con PHPMailer o similar.

function correo_dev(string $para, string $asunto, string $cuerpo): void
{
    $linea = date('Y-m-d H:i:s') . " → {$para} | {$asunto}\n{$cuerpo}\n"
           . str_repeat('-', 60) . "\n";
    file_put_contents(ROOT . '/correos_dev.log', $linea, FILE_APPEND | LOCK_EX);
}

// --- Mensajes flash ---
// set_flash('exito'|'error'|'aviso'|'info', 'mensaje')
// flash() → ['tipo' => ..., 'mensaje' => ...] | null

function set_flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function flash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// --- Helpers generales ---

function redirigir(string $url): void
{
    header("Location: {$url}");
    exit;
}

// Escapa HTML para prevenir XSS
function h(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function texto_estado_usuario(string $estado): string
{
    $map = TEXTO_ESTADOS_USUARIO;
    return $map[$estado] ?? ucwords(str_replace('_', ' ', $estado));
}

function obtener_parametro(PDO $pdo, string $clave, string $default = ''): string
{
    $st = $pdo->prepare("SELECT valor FROM parametro WHERE clave = ?");
    $st->execute([$clave]);
    $row = $st->fetch();
    return $row ? $row['valor'] : $default;
}
