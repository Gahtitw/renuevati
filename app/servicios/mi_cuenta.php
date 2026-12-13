<?php
// -- Mi cuenta: cambiar datos, correo y contraseña.
/**
 * Mi cuenta (RF-28, RF-29): editar los datos, cambiar el correo y la
 * contraseña, descargar los datos propios y eliminar la cuenta.
 */

/** Guarda los datos editables de la cuenta. Devuelve los errores por campo. */
function cuenta_actualizar_datos(array $cuenta, array $f): array
{
    $errores = [];
    $nombres = texto_limpio((string) ($f['nombres'] ?? ''));

    if ($cuenta['tipo'] === 'persona') {
        $apellidos = texto_limpio((string) ($f['apellidos'] ?? ''));
        if (!nombre_valido($nombres)) {
            $errores['nombres'] = 'Escribe tus nombres (solo letras, entre 2 y 80 caracteres).';
        }
        if (!nombre_valido($apellidos)) {
            $errores['apellidos'] = 'Escribe tus apellidos (solo letras, entre 2 y 80 caracteres).';
        }
        if ($errores) {
            return $errores;
        }
        bd_consulta('UPDATE usuario SET nombres = ?, apellidos = ? WHERE id = ?', [$nombres, $apellidos, $cuenta['id']]);
        actividad('edito_cuenta', 'usuario', $cuenta['id'], $cuenta['nombres'] . ' ' . $cuenta['apellidos'], $nombres . ' ' . $apellidos);
    } else {
        $direccion = texto_limpio((string) ($f['direccion_retiro'] ?? ''));
        if (!nombre_valido($nombres)) {
            $errores['nombres'] = 'Escribe el nombre de la persona de contacto (solo letras).';
        }
        if (mb_strlen($direccion) < 8 || mb_strlen($direccion) > 200) {
            $errores['direccion_retiro'] = 'Escribe la dirección completa: calle, número y comuna.';
        }
        if ($errores) {
            return $errores;
        }
        bd_consulta('UPDATE usuario SET nombres = ? WHERE id = ?', [$nombres, $cuenta['id']]);
        bd_consulta('UPDATE empresa SET direccion_retiro = ?, aparece_en_lista = ? WHERE usuario_id = ?',
            [$direccion, empty($f['aparece_en_lista']) ? 0 : 1, $cuenta['id']]);
        actividad('edito_cuenta', 'usuario', $cuenta['id'], (string) $cuenta['direccion_retiro'], $direccion);
    }
    // El nombre que se muestra arriba cambia de inmediato.
    $_SESSION['actor']['nombre'] = cuenta_nombre(cuenta_por_id((int) $cuenta['id']));
    return [];
}

/** Revisa la contraseña actual antes de un cambio delicado. */
function cuenta_clave_actual_correcta(array $cuenta, string $clave): bool
{
    return $clave !== '' && password_verify($clave, $cuenta['hash_contrasena']);
}

/**
 * Pide cambiar el correo. El cambio NO es inmediato: se envía un enlace a la
 * dirección nueva y recién al abrirlo se reemplaza. Así nadie puede dejar la
 * cuenta apuntando a un correo que no controla. Devuelve los errores por campo.
 */
function cuenta_pedir_cambio_correo(array $cuenta, string $nuevo, string $clave): array
{
    $nuevo = correo_normalizar($nuevo);
    if (!correo_valido($nuevo)) {
        return ['correo_nuevo' => 'Escribe un correo válido, por ejemplo nombre@correo.cl.'];
    }
    if ($nuevo === $cuenta['correo']) {
        return ['correo_nuevo' => 'Ese ya es el correo de tu cuenta.'];
    }
    if (!cuenta_clave_actual_correcta($cuenta, $clave)) {
        return ['clave_correo' => 'La contraseña no es correcta.'];
    }

    // Si la dirección ya es de otra cuenta no se dice aquí (no se delata quién
    // está registrado): simplemente no se envía el enlace.
    if (!bd_valor('SELECT COUNT(*) FROM usuario WHERE correo = ?', [$nuevo])) {
        bd_consulta('UPDATE usuario SET correo_pendiente = ? WHERE id = ?', [$nuevo, $cuenta['id']]);
        $horas = (int) config('seguridad.confirmar_horas');
        $token = token_crear('confirmar_correo', (int) $cuenta['id'], null, $horas * 60);
        correo_enviar($nuevo, 'Confirma tu nuevo correo en RenuevaTI', 'confirmar-correo-nuevo', [
            'nombre' => cuenta_nombre($cuenta),
            'enlace' => url_absoluta('cuenta/confirmar.php?token=' . $token),
            'horas'  => $horas,
        ]);
        correo_enviar($cuenta['correo'], 'Pidieron cambiar el correo de tu cuenta RenuevaTI', 'correo-cambio-aviso', [
            'nombre' => cuenta_nombre($cuenta),
            'nuevo'  => correo_oculto($nuevo),
        ]);
    }
    actividad('pidio_cambio_correo', 'usuario', $cuenta['id']);
    return [];
}

/** Cambia la contraseña estando dentro de la cuenta. Devuelve los errores por campo. */
function cuenta_cambiar_contrasena(array $cuenta, string $actual, string $nueva, string $nueva2): array
{
    if (!cuenta_clave_actual_correcta($cuenta, $actual)) {
        return ['clave_actual' => 'La contraseña actual no es correcta.'];
    }
    $personales = [$cuenta['correo'], (string) $cuenta['nombres'], (string) ($cuenta['apellidos'] ?? ''), (string) ($cuenta['razon_social'] ?? '')];
    if ($problema = contrasena_problema($nueva, $personales)) {
        return ['clave_nueva' => $problema];
    }
    if (!hash_equals($nueva, $nueva2)) {
        return ['clave_nueva2' => 'Las dos contraseñas no coinciden.'];
    }
    if (hash_equals($actual, $nueva)) {
        return ['clave_nueva' => 'La contraseña nueva tiene que ser distinta de la actual.'];
    }

    $hash = contrasena_hash($nueva);
    bd_consulta('UPDATE usuario SET hash_contrasena = ? WHERE id = ?', [$hash, $cuenta['id']]);
    // Esta sesión sigue abierta con la clave nueva; las de otros dispositivos dejan de servir.
    $_SESSION['clave_ref'] = clave_referencia($hash);
    actividad('cambio_contrasena', 'usuario', $cuenta['id'], null, 'desde Mi cuenta');
    correo_enviar($cuenta['correo'], 'Tu contraseña de RenuevaTI cambió', 'contrasena-cambiada', [
        'nombre' => cuenta_nombre($cuenta),
        'fecha'  => fecha_hora_cl(ahora()),
    ]);
    return [];
}

/** Todo lo que guardamos de la cuenta, para verlo o descargarlo (derechos de acceso y portabilidad). */
function cuenta_exportar(int $usuario_id): array
{
    $cuenta = cuenta_por_id($usuario_id);
    $datos = [
        'generado_el' => ahora(),
        'cuenta' => [
            'tipo' => $cuenta['tipo'], 'nombres' => $cuenta['nombres'], 'apellidos' => $cuenta['apellidos'],
            'correo' => $cuenta['correo'], 'estado' => $cuenta['estado'], 'creada_el' => $cuenta['creado_en'],
            'correo_confirmado_el' => $cuenta['correo_confirmado_en'], 'acepto_politica_el' => $cuenta['acepto_politica_en'],
        ],
    ];
    if ($cuenta['tipo'] === 'empresa') {
        $datos['empresa'] = [
            'razon_social' => $cuenta['razon_social'], 'rut' => rut_formatear((string) $cuenta['rut']),
            'direccion_retiro' => $cuenta['direccion_retiro'], 'aparece_en_lista' => (bool) $cuenta['aparece_en_lista'],
        ];
    }
    $datos['equipos'] = array_map(fn ($q) => [
        'entrega' => $q['entrega'], 'categoria' => $q['categoria'], 'marca_modelo' => $q['marca_modelo'],
        'serie_declarada' => $q['serie_declarada'], 'modalidad' => $q['modalidad'], 'sticker' => $q['sticker'],
        'punto_de_acopio' => $q['punto'], 'estado' => estado_texto($q['estado']), 'tiene_foto' => (bool) $q['foto_usuario'],
        'certificado' => $q['certificado'], 'quiso_ayudar_a' => $q['elegido'], 'entregado_a' => $q['pedido'], 'declarado_el' => $q['creado_en'],
    ], equipos_de_usuario($usuario_id, 'todas', 500));

    if ($cuenta['tipo'] === 'persona') {
        $datos['puntos'] = [
            'saldo' => puntos_saldo($usuario_id),
            'movimientos' => array_map(fn ($m) => [
                'fecha' => $m['fecha'], 'tipo' => $m['tipo'], 'puntos' => (int) $m['puntos'], 'detalle' => $m['detalle'],
            ], puntos_historial($usuario_id, 300)),
        ];
    }
    $datos['llaves_de_acceso'] = array_map(fn ($l) => ['nombre' => $l['nombre'], 'creada_el' => $l['creado_en'], 'usada_el' => $l['usado_en']],
        llaves_de(['tipo' => 'usuario', 'id' => (int) $usuario_id]));
    return $datos;
}

/** No se puede eliminar la cuenta mientras un equipo esté en revisión (RF-29). */
function cuenta_puede_eliminarse(int $usuario_id): bool
{
    $en_revision = bd_valor(
        "SELECT COUNT(*) FROM equipo q JOIN entrega en ON en.id = q.entrega_id WHERE en.usuario_id = ? AND q.estado = 'retenido'",
        [$usuario_id]
    );
    // Una empresa tampoco puede irse con un retiro pedido o programado.
    $retiros = bd_valor(
        "SELECT COUNT(*) FROM solicitud_retiro WHERE empresa_id = ? AND estado IN ('pendiente', 'programada')",
        [$usuario_id]
    );
    return !$en_revision && !$retiros;
}

/**
 * Elimina una cuenta de persona o de empresa (RF-29): borra los datos
 * personales, deja sus equipos como donaciones anónimas y descarta sus puntos.
 * No se puede deshacer.
 * Devuelve un mensaje de error o null.
 */
function cuenta_eliminar(array $cuenta, string $clave): ?string
{
    if (!cuenta_clave_actual_correcta($cuenta, $clave)) {
        return 'La contraseña no es correcta.';
    }
    if (!cuenta_puede_eliminarse((int) $cuenta['id'])) {
        return 'No puedes eliminar la cuenta mientras tengas un equipo en revisión o un retiro pendiente.';
    }

    $id = (int) $cuenta['id'];
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $fotos = array_column(bd_filas(
            'SELECT q.foto_usuario FROM equipo q JOIN entrega en ON en.id = q.entrega_id
              WHERE en.usuario_id = ? AND q.foto_usuario IS NOT NULL',
            [$id]
        ), 'foto_usuario');

        // Los equipos declarados que nunca se entregaron simplemente se borran.
        bd_consulta(
            "DELETE h FROM historial_estado h
               JOIN equipo q ON q.id = h.equipo_id
               JOIN entrega en ON en.id = q.entrega_id
              WHERE en.usuario_id = ? AND q.estado = 'declarado' AND q.sticker_id IS NULL",
            [$id]
        );
        bd_consulta(
            "DELETE q FROM equipo q JOIN entrega en ON en.id = q.entrega_id
              WHERE en.usuario_id = ? AND q.estado = 'declarado' AND q.sticker_id IS NULL",
            [$id]
        );
        // Una entrega que quedó vacía se borra; si tuvo una solicitud de retiro
        // (ya cancelada), la solicitud se va primero porque apunta a la entrega.
        bd_consulta(
            'DELETE sr FROM solicitud_retiro sr
               JOIN entrega en ON en.id = sr.entrega_id
               LEFT JOIN equipo q ON q.entrega_id = en.id
              WHERE en.usuario_id = ? AND q.id IS NULL',
            [$id]
        );
        bd_consulta(
            'DELETE en FROM entrega en LEFT JOIN equipo q ON q.entrega_id = en.id
              WHERE en.usuario_id = ? AND q.id IS NULL',
            [$id]
        );

        // Los entregados siguen su camino como donaciones anónimas. La serie de un equipo
        // con certificado o con pasaporte firmado se conserva: forma parte de lo firmado (si
        // cambiara, la firma dejaría de calzar) y, sin la cuenta, ya no queda ligada a ninguna persona.
        bd_consulta(
            "UPDATE equipo q JOIN entrega en ON en.id = q.entrega_id
               LEFT JOIN certificado c ON c.equipo_id = q.id
               LEFT JOIN pasaporte pa  ON pa.equipo_id = q.id
                SET q.modalidad = 'donar', q.foto_usuario = NULL,
                    q.serie_declarada = IF(c.id IS NULL AND pa.firma IS NULL, NULL, q.serie_declarada)
              WHERE en.usuario_id = ?",
            [$id]
        );
        bd_consulta('DELETE FROM movimiento_puntos WHERE usuario_id = ?', [$id]);
        bd_consulta('DELETE FROM canje WHERE usuario_id = ?', [$id]);
        bd_consulta('UPDATE aporte SET usuario_id = NULL WHERE usuario_id = ?', [$id]);   // lo que donó sigue siendo del pedido, sin su nombre
        bd_consulta('DELETE FROM token WHERE usuario_id = ?', [$id]);
        bd_consulta('DELETE FROM llave_acceso WHERE usuario_id = ?', [$id]);
        bd_consulta('DELETE FROM alerta WHERE usuario_id = ?', [$id]);
        bd_consulta('UPDATE historial_estado SET usuario_id = NULL WHERE usuario_id = ?', [$id]);
        bd_consulta("UPDATE entrega SET usuario_id = NULL, canal = 'anonima' WHERE usuario_id = ?", [$id]);

        // Empresa: sus datos también se borran. La fila se conserva vacía porque
        // las solicitudes de retiro antiguas apuntan a ella.
        if ($cuenta['tipo'] === 'empresa') {
            bd_consulta("UPDATE solicitud_retiro SET direccion = '' WHERE empresa_id = ?", [$id]);
            bd_consulta('UPDATE noticia SET empresa_id = NULL WHERE empresa_id = ?', [$id]);
            bd_consulta(
                "UPDATE empresa SET razon_social = 'Empresa eliminada', rut = ?, direccion_retiro = '', aparece_en_lista = 0, logo = NULL WHERE usuario_id = ?",
                ['ELIM-' . $id, $id]
            );
        }

        // La fila queda sin datos personales; se conserva solo para que los
        // registros antiguos no pierdan su referencia.
        bd_consulta(
            'UPDATE usuario SET nombres = NULL, apellidos = NULL, correo = ?, correo_pendiente = NULL,
                    hash_contrasena = ?, intentos_fallidos = 0, bloqueado_hasta = NULL, eliminado_en = ?
              WHERE id = ?',
            ['eliminada-' . $id . '@anonimo.invalid', contrasena_hash(bin2hex(random_bytes(32))), ahora(), $id]
        );
        actividad('elimino_cuenta', 'usuario', $id);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    foreach ($fotos as $foto) {
        foto_borrar($foto);
    }
    correo_enviar($cuenta['correo'], 'Tu cuenta de RenuevaTI fue eliminada', 'cuenta-eliminada', [
        'nombre' => (string) $cuenta['nombres'],
    ]);
    return null;
}
