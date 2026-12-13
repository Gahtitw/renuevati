<?php
// -- Lo que el panel muestra en tiempo real.
/**
 * Panel en vivo del administrador (Server-Sent Events).
 *
 * Los eventos salen de dos lugares que ya existen: el registro de actividad,
 * donde queda todo lo que pasa en el sistema, y las lecturas de los sensores
 * de llenado. admin/en-vivo.php los envía al navegador apenas aparecen, y las
 * cifras del día cuando cambian. Lo dibuja assets/js/en-vivo.js.
 */

const EN_VIVO_ESTADOS_PLANTA = "'recibido','retenido','por_diagnosticar','por_borrar','por_definir_destino','esperando_aprobacion','con_destino'";

/** Movimientos del registro con los nombres de quién los hizo y sobre qué equipo. */
function en_vivo_filas_registro(string $donde, array $p, string $orden, int $limite): array
{
    return bd_filas(
        "SELECT r.*, t.nombre AS trabajador, t.rol, u.tipo AS usuario_tipo, u.nombres AS usuario_nombres, e.razon_social,
                q.marca_modelo AS equipo_modelo, s.codigo AS equipo_sticker
           FROM registro_actividad r
           LEFT JOIN trabajador t ON r.actor_tipo = 'trabajador' AND t.id = r.actor_id
           LEFT JOIN usuario u    ON r.actor_tipo = 'usuario' AND u.id = r.actor_id
           LEFT JOIN empresa e    ON e.usuario_id = u.id
           LEFT JOIN equipo q     ON r.entidad = 'equipo' AND q.id = r.entidad_id
           LEFT JOIN sticker s    ON s.id = q.sticker_id
          WHERE {$donde} ORDER BY {$orden} LIMIT " . max(1, min(50, $limite)),
        $p
    );
}

/** Lecturas de los sensores con el nombre del punto: las reales y las de prueba recién enviadas (no el historial simulado ni lo anotado a mano). */
function en_vivo_filas_lecturas(string $donde, array $p, string $orden, int $limite): array
{
    return bd_filas(
        "SELECT l.id, l.nivel, l.origen, l.creado_en, pa.nombre
           FROM lectura_nivel l JOIN punto_acopio pa ON pa.id = l.punto_id
          WHERE (l.origen = 'sensor' OR (l.origen = 'simulado' AND l.creado_en > ?)) AND {$donde} ORDER BY {$orden} LIMIT " . max(1, min(50, $limite)),
        [ahora(-600), ...$p]
    );
}

/** Ícono y tono de cada tipo de movimiento. */
function en_vivo_icono(string $accion): array
{
    return match (true) {
        in_array($accion, ['ingreso_fallido', 'codigo_incorrecto', 'bloqueo_por_intentos', 'retuvo_equipo', 'sensor_nivel_alto', 'detecto_alerta', 'llave_sospechosa'], true)
            => ['exclamation-triangle-fill', 'alerta'],
        str_contains($accion, 'pedido') || in_array($accion, ['pidio_ayuda', 'emitio_acta', 'confirmo_recepcion', 'aporto_puntos'], true) => ['heart-fill', 'ok'],
        str_contains($accion, 'certificado') => ['patch-check-fill', 'ok'],
        str_contains($accion, 'pasaporte') => ['qr-code', 'ok'],
        in_array($accion, ['recibio_equipo', 'registro_sin_sticker', 'cerro_recepcion'], true) => ['box-arrow-in-down', 'info'],
        str_contains($accion, 'retiro') => ['truck', 'info'],
        in_array($accion, ['ingreso', 'cerro_sesion'], true) => ['person-check', 'neutro'],
        str_contains($accion, 'sensor') || in_array($accion, ['anoto_nivel', 'simulo_lecturas'], true) => ['broadcast', 'info'],
        str_contains($accion, 'canje') => ['gift-fill', 'ok'],
        in_array($accion, ['creo_cuenta', 'confirmo_correo'], true) => ['person-plus-fill', 'info'],
        $accion === 'cambio_estado' => ['arrow-repeat', 'info'],
        default => ['dot', 'neutro'],
    };
}

/** "14:32:05" si es de hoy; "21-11 14:32" si es de otro día. */
function en_vivo_hora(string $momento): string
{
    $t = strtotime($momento);
    return date('Y-m-d', $t) === date('Y-m-d') ? date('H:i:s', $t) : date('d-m H:i', $t);
}

function en_vivo_evento_registro(array $f): array
{
    [$quien] = registro_actor($f);
    $estados = array_map(fn ($e) => $e[0], ESTADOS_USUARIO);
    $detalle = registro_objeto($f);
    if ($f['accion'] === 'cambio_estado') {
        $detalle .= ': ' . ($estados[$f['antes']] ?? $f['antes']) . ' → ' . ($estados[$f['despues']] ?? $f['despues']);
    } elseif ($f['despues'] !== null && $f['despues'] !== '') {
        $detalle .= ' · ' . $f['despues'];
    }
    [$icono, $tono] = en_vivo_icono($f['accion']);
    return [
        'hora' => en_vivo_hora($f['creado_en']),
        'momento' => $f['creado_en'],
        'icono' => $icono,
        'tono' => $tono,
        'quien' => $quien,
        'texto' => accion_nombre($f['accion']),
        'detalle' => mb_strimwidth($detalle, 0, 90, '…'),
    ];
}

function en_vivo_evento_lectura(array $l): array
{
    $alto = (int) $l['nivel'] >= (int) parametro('nivel_retiro', '80');
    return [
        'hora' => en_vivo_hora($l['creado_en']),
        'momento' => $l['creado_en'],
        'icono' => 'broadcast',
        'tono' => $alto ? 'alerta' : 'info',
        'quien' => $l['origen'] === 'sensor' ? 'Sensor' : 'Sensor (prueba)',
        'texto' => $l['nombre'] . ': ' . (int) $l['nivel'] . ' %',
        'detalle' => $alto ? 'Llegó al nivel de retiro' : 'Lectura de nivel',
    ];
}

/** Los últimos movimientos y lecturas, del más nuevo al más antiguo, para dibujar la página. */
function en_vivo_recientes(int $cantidad = 8): array
{
    $eventos = array_merge(
        array_map('en_vivo_evento_registro', en_vivo_filas_registro('1 = 1', [], 'r.id DESC', $cantidad)),
        array_map('en_vivo_evento_lectura', en_vivo_filas_lecturas('1 = 1', [], 'l.id DESC', $cantidad))
    );
    usort($eventos, fn ($a, $b) => strcmp($b['momento'], $a['momento']));
    return array_slice($eventos, 0, $cantidad);
}

/**
 * Lo nuevo desde el último evento enviado. $marca = [último id del registro, última lectura].
 * Devuelve [eventos en orden, nueva marca].
 */
function en_vivo_nuevos(array $marca): array
{
    [$registro, $lectura] = $marca;
    $eventos = [];
    foreach (en_vivo_filas_registro('r.id > ?', [$registro], 'r.id', 20) as $f) {
        $eventos[] = en_vivo_evento_registro($f);
        $registro = (int) $f['id'];
    }
    foreach (en_vivo_filas_lecturas('l.id > ?', [$lectura], 'l.id', 20) as $l) {
        $eventos[] = en_vivo_evento_lectura($l);
        $lectura = (int) $l['id'];
    }
    usort($eventos, fn ($a, $b) => strcmp($a['momento'], $b['momento']));
    return [$eventos, [$registro, $lectura]];
}

/** Hasta dónde llega hoy cada fuente: desde aquí el canal envía solo lo nuevo. */
function en_vivo_marca_actual(): array
{
    return [(int) bd_valor('SELECT COALESCE(MAX(id), 0) FROM registro_actividad'),
            (int) bd_valor("SELECT COALESCE(MAX(id), 0) FROM lectura_nivel WHERE origen = 'sensor'")];
}

/** Cifras del día que se actualizan en vivo (ya formateadas para mostrar). */
function en_vivo_cifras(): array
{
    $hoy = date('Y-m-d 00:00:00');
    $fila = bd_fila(
        'SELECT (SELECT COUNT(*) FROM registro_actividad WHERE creado_en >= ?) AS movimientos,
                (SELECT COUNT(*) FROM equipo WHERE estado IN (' . EN_VIVO_ESTADOS_PLANTA . ')) AS en_planta,
                (SELECT COUNT(*) FROM certificado WHERE emitido_en >= ?) AS certificados',
        [$hoy, $hoy]
    );
    $por_retirar = count(array_filter(puntos_con_estado(true), fn ($p) => $p['requiere'] && !$p['retiro_id']));
    return [
        'movimientos_hoy' => numero_cl((int) $fila['movimientos']),
        'en_planta' => numero_cl((int) $fila['en_planta']),
        'certificados_hoy' => numero_cl((int) $fila['certificados']),
        'puntos_retiro' => numero_cl($por_retirar),
    ];
}
