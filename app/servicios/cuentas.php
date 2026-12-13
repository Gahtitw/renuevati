<?php
// -- Las cuentas: registro, confirmación del correo e ingreso.
/**
 * Lógica de cuentas: registro, confirmación de correo, ingreso de usuarios,
 * ingreso interno en dos pasos y recuperación de contraseña.
 *
 * Las páginas (cuenta/*.php, interno/*.php) solo leen el formulario, llaman
 * a estas funciones y muestran el resultado (RNF-23).
 */

// ---------------------------------------------------------------------------
// Búsquedas
// ---------------------------------------------------------------------------

function cuenta_por_correo(string $correo): ?array
{
    return bd_fila(
        'SELECT u.*, e.razon_social
           FROM usuario u LEFT JOIN empresa e ON e.usuario_id = u.id
          WHERE u.correo = ? AND u.eliminado_en IS NULL',
        [$correo]
    );
}

function cuenta_por_id(int $id): ?array
{
    return bd_fila(
        'SELECT u.*, e.razon_social, e.rut, e.direccion_retiro, e.aparece_en_lista, e.motivo_rechazo, e.decidida_en
           FROM usuario u LEFT JOIN empresa e ON e.usuario_id = u.id
          WHERE u.id = ? AND u.eliminado_en IS NULL',
        [$id]
    );
}

function trabajador_por_correo(string $correo): ?array
{
    return bd_fila('SELECT * FROM trabajador WHERE correo = ? AND activo = 1', [$correo]);
}

/** Nombre con que se saluda: la razón social en empresas, el nombre en personas. */
function cuenta_nombre(array $usuario): string
{
    return $usuario['tipo'] === 'empresa'
        ? (string) ($usuario['razon_social'] ?? $usuario['nombres'])
        : (string) $usuario['nombres'];
}

// ---------------------------------------------------------------------------
// Registro (RF-01, RF-02, RF-03)
// ---------------------------------------------------------------------------

/**
 * Valida y crea una cuenta de persona o empresa.
 * Devuelve los errores por campo; un arreglo vacío significa que todo salió bien.
 *
 * Si el correo ya tiene cuenta, NO se muestra un error: se responde igual que
 * en un registro normal y se le avisa por correo al dueño de esa cuenta. Así
 * nadie puede usar el formulario para averiguar qué correos están registrados.
 */
function cuenta_registrar(string $tipo, array $f): array
{
    $errores = [];
    $correo      = correo_normalizar((string) ($f['correo'] ?? ''));
    $contrasena  = (string) ($f['contrasena'] ?? '');
    $contrasena2 = (string) ($f['contrasena2'] ?? '');
    $nombres     = texto_limpio((string) ($f['nombres'] ?? ''));

    if (!correo_valido($correo)) {
        $errores['correo'] = 'Escribe un correo válido, por ejemplo nombre@correo.cl.';
    }

    if ($tipo === 'persona') {
        $apellidos = texto_limpio((string) ($f['apellidos'] ?? ''));
        if (!nombre_valido($nombres)) {
            $errores['nombres'] = 'Escribe tus nombres (solo letras, entre 2 y 80 caracteres).';
        }
        if (!nombre_valido($apellidos)) {
            $errores['apellidos'] = 'Escribe tus apellidos (solo letras, entre 2 y 80 caracteres).';
        }
        $personales = [$correo, $nombres, $apellidos];
    } else {
        $razon_social = texto_limpio((string) ($f['razon_social'] ?? ''));
        $rut          = rut_normalizar((string) ($f['rut'] ?? ''));
        $direccion    = texto_limpio((string) ($f['direccion_retiro'] ?? ''));

        if (mb_strlen($razon_social) < 3 || mb_strlen($razon_social) > 150) {
            $errores['razon_social'] = 'Escribe la razón social de la empresa (entre 3 y 150 caracteres).';
        }
        if (!rut_valido($rut)) {
            $errores['rut'] = 'El RUT no es válido. Revisa los números y el dígito verificador.';
        } elseif (bd_valor('SELECT COUNT(*) FROM empresa WHERE rut = ?', [$rut])) {
            $errores['rut'] = 'Ya existe una empresa registrada con este RUT. Si es la tuya, ingresa o recupera la contraseña.';
        }
        if (!nombre_valido($nombres)) {
            $errores['nombres'] = 'Escribe el nombre de la persona de contacto (solo letras).';
        }
        if (mb_strlen($direccion) < 8 || mb_strlen($direccion) > 200) {
            $errores['direccion_retiro'] = 'Escribe la dirección completa: calle, número y comuna.';
        }
        $personales = [$correo, $nombres, $razon_social];
    }

    if ($problema = contrasena_problema($contrasena, $personales)) {
        $errores['contrasena'] = $problema;
    } elseif (!hash_equals($contrasena, $contrasena2)) {
        $errores['contrasena2'] = 'Las dos contraseñas no coinciden.';
    }

    if (empty($f['acepta'])) {
        $errores['acepta'] = 'Para crear la cuenta debes aceptar los términos y la política de privacidad.';
    }

    if ($errores) {
        return $errores;
    }

    // El correo ya tiene cuenta: se avisa por correo y se responde como siempre.
    if ($existente = cuenta_por_correo($correo)) {
        if ($existente['estado'] === 'sin_confirmar') {
            cuenta_enviar_confirmacion($existente);
        } else {
            correo_enviar($correo, 'Ya tienes una cuenta en RenuevaTI', 'cuenta-existente', [
                'nombre' => cuenta_nombre($existente),
            ]);
        }
        actividad('registro_correo_repetido', 'usuario', $existente['id']);
        return [];
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        bd_consulta(
            'INSERT INTO usuario (tipo, nombres, apellidos, correo, hash_contrasena, estado, acepto_politica_en, creado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$tipo, $nombres, $tipo === 'persona' ? $apellidos : null, $correo,
             contrasena_hash($contrasena), 'sin_confirmar', ahora(), ahora()]
        );
        $id = (int) $pdo->lastInsertId();

        if ($tipo === 'empresa') {
            bd_consulta(
                'INSERT INTO empresa (usuario_id, razon_social, rut, direccion_retiro, aparece_en_lista)
                 VALUES (?, ?, ?, ?, ?)',
                [$id, $razon_social, $rut, $direccion, empty($f['aparece_en_lista']) ? 0 : 1]
            );
        }
        actividad('creo_cuenta', 'usuario', $id, null, $tipo, ['tipo' => 'usuario', 'id' => $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    cuenta_enviar_confirmacion(cuenta_por_id($id));
    return [];
}

/** Envía (o reenvía) el enlace para confirmar el correo. Vence en 24 horas. */
function cuenta_enviar_confirmacion(array $usuario): void
{
    $horas = (int) config('seguridad.confirmar_horas');
    $token = token_crear('confirmar_correo', (int) $usuario['id'], null, $horas * 60);
    correo_enviar($usuario['correo'], 'Confirma tu correo en RenuevaTI', 'confirmar-correo', [
        'nombre'  => cuenta_nombre($usuario),
        'enlace'  => url_absoluta('cuenta/confirmar.php?token=' . $token),
        'horas'   => $horas,
        'empresa' => $usuario['tipo'] === 'empresa',
    ]);
}

/**
 * Confirma el correo con el token del enlace. Devuelve la cuenta o null si
 * el enlace no sirve. La persona queda Activa; la empresa queda Pendiente
 * hasta que un administrador la revise (RF-04).
 */
function cuenta_confirmar(string $token): ?array
{
    $fila = token_vigente('confirmar_correo', $token);
    if (!$fila || !$fila['usuario_id']) {
        return null;
    }
    $usuario = cuenta_por_id((int) $fila['usuario_id']);
    if (!$usuario) {
        return null;
    }

    if ($usuario['estado'] === 'sin_confirmar') {
        $nuevo = $usuario['tipo'] === 'empresa' ? 'pendiente' : 'activa';
        bd_consulta('UPDATE usuario SET estado = ?, correo_confirmado_en = ? WHERE id = ?',
            [$nuevo, ahora(), $usuario['id']]);
        actividad('confirmo_correo', 'usuario', $usuario['id'], 'sin_confirmar', $nuevo,
            ['tipo' => 'usuario', 'id' => $usuario['id']]);
        $usuario['estado'] = $nuevo;
        $usuario['recien_confirmada'] = true;

        if ($nuevo === 'pendiente') {
            // Se avisa a los administradores que hay una empresa por revisar.
            $admins = bd_filas("SELECT correo FROM trabajador WHERE rol = 'administrador' AND activo = 1");
            foreach ($admins as $admin) {
                correo_enviar($admin['correo'], 'Nueva empresa por revisar: ' . $usuario['razon_social'], 'empresa-pendiente', [
                    'razon_social' => $usuario['razon_social'],
                    'rut'          => rut_formatear((string) $usuario['rut']),
                    'horas'        => parametro('plazo_empresas_h', '72'),
                ]);
            }
        }
    }
    elseif (!empty($usuario['correo_pendiente'])) {
        // Cambio de correo pedido desde Mi cuenta: recién ahora se reemplaza la dirección.
        $pendiente = $usuario['correo_pendiente'];
        if (!bd_valor('SELECT COUNT(*) FROM usuario WHERE correo = ?', [$pendiente])) {
            bd_consulta('UPDATE usuario SET correo = ?, correo_pendiente = NULL WHERE id = ?', [$pendiente, $usuario['id']]);
            actividad('cambio_correo', 'usuario', $usuario['id'], correo_oculto($usuario['correo']), correo_oculto($pendiente),
                ['tipo' => 'usuario', 'id' => $usuario['id']]);
            $usuario['correo'] = $pendiente;
            $usuario['correo_cambiado'] = true;
        } else {
            bd_consulta('UPDATE usuario SET correo_pendiente = NULL WHERE id = ?', [$usuario['id']]);
        }
    }
    token_marcar_usado((int) $fila['id']);
    return $usuario;
}

// ---------------------------------------------------------------------------
// Ingreso (RF-05) y bloqueo por intentos fallidos
// ---------------------------------------------------------------------------

/**
 * Anota un intento fallido. Al llegar al máximo bloquea la cuenta y devuelve
 * la hora hasta la que queda bloqueada; si no, devuelve null.
 */
function ingreso_anotar_fallo(string $tabla, array $cuenta): ?string
{
    $tabla = $tabla === 'trabajador' ? 'trabajador' : 'usuario';
    $intentos = (int) $cuenta['intentos_fallidos'] + 1;

    if ($intentos >= (int) config('seguridad.intentos_maximos')) {
        $hasta = ahora((int) config('seguridad.bloqueo_minutos') * 60);
        bd_consulta("UPDATE {$tabla} SET intentos_fallidos = 0, bloqueado_hasta = ? WHERE id = ?", [$hasta, $cuenta['id']]);
        actividad('bloqueo_por_intentos', $tabla, $cuenta['id'], null, $hasta, ['tipo' => $tabla, 'id' => $cuenta['id']]);
        return $hasta;
    }
    bd_consulta("UPDATE {$tabla} SET intentos_fallidos = ? WHERE id = ?", [$intentos, $cuenta['id']]);
    actividad('ingreso_fallido', $tabla, $cuenta['id'], null, "intento {$intentos}", ['tipo' => $tabla, 'id' => $cuenta['id']]);
    return null;
}

/** Revisa la contraseña y, si el algoritmo de hash cambió, la vuelve a guardar con el nuevo. */
function ingreso_clave_correcta(string $tabla, array $cuenta, string $clave): bool
{
    $tabla = $tabla === 'trabajador' ? 'trabajador' : 'usuario';
    if (!$cuenta['hash_contrasena'] || !password_verify($clave, $cuenta['hash_contrasena'])) {
        return false;
    }
    $hash = $cuenta['hash_contrasena'];
    if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
        $hash = contrasena_hash($clave);
    }
    bd_consulta("UPDATE {$tabla} SET intentos_fallidos = 0, bloqueado_hasta = NULL, hash_contrasena = ? WHERE id = ?",
        [$hash, $cuenta['id']]);
    return true;
}

/**
 * Ingreso de persona o empresa.
 * Devuelve ['ok' => true, 'usuario' => [...]] o ['ok' => false, 'motivo' => ..., 'hasta' => ...].
 * Motivos: credenciales, bloqueada, sin_confirmar.
 */
function cuenta_ingresar(string $correo, string $clave): array
{
    $usuario = cuenta_por_correo(correo_normalizar($correo));

    if (!$usuario) {
        // Se gasta el mismo tiempo que con una cuenta real, para no delatar si el correo existe.
        password_hash($clave, PASSWORD_ARGON2ID);
        return ['ok' => false, 'motivo' => 'credenciales'];
    }
    if ($usuario['bloqueado_hasta'] && $usuario['bloqueado_hasta'] > ahora()) {
        return ['ok' => false, 'motivo' => 'bloqueada', 'hasta' => $usuario['bloqueado_hasta']];
    }
    if (!ingreso_clave_correcta('usuario', $usuario, $clave)) {
        $hasta = ingreso_anotar_fallo('usuario', $usuario);
        return $hasta
            ? ['ok' => false, 'motivo' => 'bloqueada', 'hasta' => $hasta]
            : ['ok' => false, 'motivo' => 'credenciales'];
    }
    if ($usuario['estado'] === 'sin_confirmar') {
        return ['ok' => false, 'motivo' => 'sin_confirmar'];
    }

    $usuario = cuenta_por_id((int) $usuario['id']);
    sesion_abrir('usuario', (int) $usuario['id'], $usuario['tipo'], cuenta_nombre($usuario), $usuario['hash_contrasena']);
    actividad('ingreso', 'usuario', $usuario['id']);
    return ['ok' => true, 'usuario' => $usuario];
}

// ---------------------------------------------------------------------------
// Ingreso interno en dos pasos (RF-07)
// ---------------------------------------------------------------------------

/** Paso 1: correo y contraseña del trabajador. Mismos motivos que cuenta_ingresar(). */
function interno_verificar_clave(string $correo, string $clave): array
{
    $trabajador = trabajador_por_correo(correo_normalizar($correo));

    if (!$trabajador || !$trabajador['hash_contrasena']) {
        password_hash($clave, PASSWORD_ARGON2ID);
        return ['ok' => false, 'motivo' => 'credenciales'];
    }
    if ($trabajador['bloqueado_hasta'] && $trabajador['bloqueado_hasta'] > ahora()) {
        return ['ok' => false, 'motivo' => 'bloqueada', 'hasta' => $trabajador['bloqueado_hasta']];
    }
    if (!ingreso_clave_correcta('trabajador', $trabajador, $clave)) {
        $hasta = ingreso_anotar_fallo('trabajador', $trabajador);
        return $hasta
            ? ['ok' => false, 'motivo' => 'bloqueada', 'hasta' => $hasta]
            : ['ok' => false, 'motivo' => 'credenciales'];
    }
    return ['ok' => true, 'trabajador' => $trabajador];
}

function interno_codigo_hash(int $trabajador_id, string $codigo): string
{
    // Un código de 6 dígitos se podría adivinar probando el millón de combinaciones
    // contra el hash; por eso se firma con la clave secreta del sitio.
    return hash_hmac('sha256', $trabajador_id . ':' . $codigo, (string) config('app.clave_secreta'));
}

/** Paso 2: crea un código de 6 dígitos, anula los anteriores y lo envía por correo. */
function interno_enviar_codigo(array $trabajador): void
{
    $minutos = (int) config('seguridad.codigo_minutos');
    $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    bd_consulta('UPDATE codigo_ingreso SET usado_en = ? WHERE trabajador_id = ? AND usado_en IS NULL',
        [ahora(), $trabajador['id']]);
    bd_consulta('INSERT INTO codigo_ingreso (trabajador_id, codigo_hash, vence_en) VALUES (?, ?, ?)',
        [$trabajador['id'], interno_codigo_hash((int) $trabajador['id'], $codigo), ahora($minutos * 60)]);

    correo_enviar($trabajador['correo'], 'Tu código de ingreso a RenuevaTI', 'codigo-ingreso', [
        'nombre'  => $trabajador['nombre'],
        'codigo'  => $codigo,
        'minutos' => $minutos,
    ]);
}

function interno_codigo_actual(int $trabajador_id): ?array
{
    return bd_fila('SELECT * FROM codigo_ingreso WHERE trabajador_id = ? AND usado_en IS NULL ORDER BY id DESC LIMIT 1',
        [$trabajador_id]);
}

/** Segundos que faltan para poder pedir otro código (0 = ya se puede). */
function interno_espera_reenvio(int $trabajador_id): int
{
    $actual = interno_codigo_actual($trabajador_id);
    if (!$actual) {
        return 0;
    }
    $creado = strtotime($actual['vence_en']) - (int) config('seguridad.codigo_minutos') * 60;
    return max(0, (int) config('seguridad.codigo_reenvio_seg') - (time() - $creado));
}

/**
 * Revisa el código. Devuelve ['ok' => true, 'trabajador' => [...]] o
 * ['ok' => false, 'motivo' => 'incorrecto' | 'vencido' | 'agotado', 'restantes' => n].
 */
function interno_verificar_codigo(int $trabajador_id, string $codigo): array
{
    $maximo = (int) config('seguridad.codigo_intentos');
    $actual = interno_codigo_actual($trabajador_id);

    if (!$actual || $actual['vence_en'] <= ahora()) {
        return ['ok' => false, 'motivo' => 'vencido'];
    }
    if ((int) $actual['intentos'] >= $maximo) {
        return ['ok' => false, 'motivo' => 'agotado'];
    }
    if (!preg_match('/^\d{6}$/', $codigo)
        || !hash_equals($actual['codigo_hash'], interno_codigo_hash($trabajador_id, $codigo))) {
        bd_consulta('UPDATE codigo_ingreso SET intentos = intentos + 1 WHERE id = ?', [$actual['id']]);
        $restantes = $maximo - (int) $actual['intentos'] - 1;
        actividad('codigo_incorrecto', 'trabajador', $trabajador_id, null, null, ['tipo' => 'trabajador', 'id' => $trabajador_id]);
        return $restantes > 0
            ? ['ok' => false, 'motivo' => 'incorrecto', 'restantes' => $restantes]
            : ['ok' => false, 'motivo' => 'agotado'];
    }

    bd_consulta('UPDATE codigo_ingreso SET usado_en = ? WHERE id = ?', [ahora(), $actual['id']]);
    $trabajador = bd_fila('SELECT * FROM trabajador WHERE id = ? AND activo = 1', [$trabajador_id]);
    if (!$trabajador) {
        return ['ok' => false, 'motivo' => 'vencido'];
    }
    sesion_abrir('trabajador', (int) $trabajador['id'], $trabajador['rol'], $trabajador['nombre'], $trabajador['hash_contrasena']);
    actividad('ingreso', 'trabajador', $trabajador['id']);
    return ['ok' => true, 'trabajador' => $trabajador];
}

// ---------------------------------------------------------------------------
// Recuperar contraseña (RF-06): sirve para usuarios y trabajadores
// ---------------------------------------------------------------------------

/** Envía el enlace si el correo tiene cuenta. No devuelve nada: la página responde siempre igual. */
function cuenta_solicitar_recuperacion(string $correo): void
{
    $correo = correo_normalizar($correo);
    $minutos = (int) config('seguridad.recuperar_minutos');

    $destinos = [];
    if ($usuario = cuenta_por_correo($correo)) {
        $destinos[] = ['usuario', (int) $usuario['id'], cuenta_nombre($usuario)];
    }
    if ($trabajador = trabajador_por_correo($correo)) {
        $destinos[] = ['trabajador', (int) $trabajador['id'], $trabajador['nombre']];
    }

    foreach ($destinos as [$tabla, $id, $nombre]) {
        $token = token_crear('recuperar_contrasena',
            $tabla === 'usuario' ? $id : null, $tabla === 'trabajador' ? $id : null, $minutos);
        correo_enviar($correo, 'Crea una nueva contraseña en RenuevaTI', 'recuperar-contrasena', [
            'nombre'  => $nombre,
            'enlace'  => url_absoluta('cuenta/restablecer.php?token=' . $token),
            'minutos' => $minutos,
        ]);
        actividad('pidio_recuperar_contrasena', $tabla, $id, null, null, ['tipo' => $tabla, 'id' => $id]);
    }
}

/** A quién pertenece un token de recuperación: ['tabla', 'id', 'correo', 'nombre'] o null. */
function recuperacion_destinatario(array $token): ?array
{
    if ($token['usuario_id']) {
        $u = cuenta_por_id((int) $token['usuario_id']);
        return $u ? ['tabla' => 'usuario', 'id' => (int) $u['id'], 'correo' => $u['correo'], 'nombre' => cuenta_nombre($u)] : null;
    }
    if ($token['trabajador_id']) {
        $t = bd_fila('SELECT * FROM trabajador WHERE id = ? AND activo = 1', [$token['trabajador_id']]);
        return $t ? ['tabla' => 'trabajador', 'id' => (int) $t['id'], 'correo' => $t['correo'], 'nombre' => $t['nombre']] : null;
    }
    return null;
}

/** Guarda la contraseña nueva, gasta el token y avisa por correo del cambio. */
function cuenta_restablecer(array $token, array $destinatario, string $clave): void
{
    $tabla = $destinatario['tabla'] === 'trabajador' ? 'trabajador' : 'usuario';
    bd_consulta("UPDATE {$tabla} SET hash_contrasena = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?",
        [contrasena_hash($clave), $destinatario['id']]);
    token_marcar_usado((int) $token['id']);
    actividad('cambio_contrasena', $tabla, $destinatario['id'], null, 'por enlace de recuperación',
        ['tipo' => $tabla, 'id' => $destinatario['id']]);
    correo_enviar($destinatario['correo'], 'Tu contraseña de RenuevaTI cambió', 'contrasena-cambiada', [
        'nombre' => $destinatario['nombre'],
        'fecha'  => fecha_hora_cl(ahora()),
    ]);
}
