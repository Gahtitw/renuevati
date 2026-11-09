<?php
/**
 * Máquina de estados de RenuevaTI (RF-70, RNF-23).
 *
 * NINGUNA página cambia equipo.estado directamente.
 * Todo cambio pasa por cambiar_estado().
 *
 * Formato: estado_actual => [ accion => [estado_nuevo, [roles_que_pueden_hacerlo]] ]
 * El rol 'usuario' representa a un usuario externo logueado.
 * El rol 'sistema' es el sistema mismo (nunca un humano).
 */
const TRANSICIONES = [
    'declarado' => [
        'vincular_sticker'          => ['en_punto_acopio',     ['usuario']],
        'confirmar_retiro'          => ['en_traslado',         ['operario', 'administrador']],
        'recibir_sin_sticker'       => ['recibido',            ['operario']],
    ],
    'en_punto_acopio' => [
        'confirmar_retiro'          => ['en_traslado',         ['operario', 'administrador']],
        'recibir_sin_sticker'       => ['recibido',            ['operario']],
    ],
    'en_traslado' => [
        'escanear_sticker'          => ['recibido',            ['operario']],
        'recibir_sin_sticker'       => ['recibido',            ['operario']],
        'cerrar_recepcion'          => ['no_recibido',         ['operario', 'supervisor']],
    ],
    'recibido' => [
        'retener'                   => ['retenido',            ['operario', 'tecnico', 'sistema']],
        'clasificar_datos'          => ['por_diagnosticar',   ['operario']],
        'clasificar_sin_datos'      => ['por_definir_destino', ['operario']],
    ],
    'retenido' => [
        'liberar'                   => ['recibido',            ['supervisor']],
        'entregar_policia'          => ['entregado_policia',   ['supervisor']],
    ],
    'por_diagnosticar' => [
        'retener'                           => ['retenido',            ['tecnico', 'sistema']],
        'guardar_diagnostico_con_datos'     => ['por_borrar',          ['tecnico']],
        'guardar_diagnostico_sin_datos'     => ['por_definir_destino', ['tecnico']],
    ],
    'por_borrar' => [
        'borrado_completo'          => ['por_definir_destino', ['tecnico']],
        // 'borrado_fallo' no cambia estado: solo registra el intento fallido
    ],
    'por_definir_destino' => [
        'confirmar_destino_directo'     => ['con_destino',           ['tecnico']],
        'confirmar_destino_aprobacion'  => ['esperando_aprobacion',  ['tecnico']],
    ],
    'esperando_aprobacion' => [
        'aprobar'                   => ['con_destino',         ['supervisor']],
        'rechazar'                  => ['por_definir_destino', ['supervisor']],
        'cancelar'                  => ['por_definir_destino', ['tecnico']],
    ],
    'con_destino' => [
        'marcar_salida'             => ['finalizado',          ['tecnico', 'administrador']],
    ],
];

/**
 * Cambia el estado de un equipo validando rol y transición permitida.
 *
 * @throws RuntimeException si la transición no existe o el rol no está autorizado.
 */
function cambiar_estado(
    PDO    $pdo,
    int    $equipo_id,
    string $accion,
    string $actor_tipo,  // 'usuario' | 'trabajador' | 'sistema'
    ?int   $actor_id
): string {
    $pdo->beginTransaction();
    try {
        // Leer estado actual con lock (evita condición de carrera)
        $st = $pdo->prepare("SELECT estado FROM equipo WHERE id = ? FOR UPDATE");
        $st->execute([$equipo_id]);
        $equipo = $st->fetch();

        if (!$equipo) {
            throw new RuntimeException("Equipo {$equipo_id} no encontrado.");
        }
        $estado_actual = $equipo['estado'];

        if (!isset(TRANSICIONES[$estado_actual][$accion])) {
            throw new RuntimeException(
                "Transición '{$accion}' no está permitida desde '{$estado_actual}'."
            );
        }

        [$estado_nuevo, $roles_permitidos] = TRANSICIONES[$estado_actual][$accion];

        // Verificar rol (el sistema siempre puede; los humanos deben tener el rol)
        if ($actor_tipo !== 'sistema') {
            $rol = ($actor_tipo === 'usuario')
                ? 'usuario'
                : ($_SESSION['trabajador_rol'] ?? '');
            if (!in_array($rol, $roles_permitidos, true)) {
                throw new RuntimeException(
                    "El rol '{$rol}' no tiene permiso para '{$accion}'."
                );
            }
        }

        // Cambiar el estado
        $pdo->prepare("UPDATE equipo SET estado = ? WHERE id = ?")
            ->execute([$estado_nuevo, $equipo_id]);

        // Registrar en historial_estado
        $pdo->prepare("
            INSERT INTO historial_estado
                   (equipo_id, estado_anterior, estado_nuevo, usuario_id, trabajador_id)
            VALUES (?, ?, ?, ?, ?)
        ")->execute([
            $equipo_id,
            $estado_actual,
            $estado_nuevo,
            $actor_tipo === 'usuario'    ? $actor_id : null,
            $actor_tipo === 'trabajador' ? $actor_id : null,
        ]);

        // Registrar en actividad general
        registrar_actividad(
            $pdo,
            $actor_tipo,
            $actor_id,
            $accion,
            'equipo',
            (string) $equipo_id,
            $estado_actual,
            $estado_nuevo
        );

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $estado_nuevo;
}
