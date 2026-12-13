<?php
// -- Los estados del equipo y quién puede pasarlo de uno a otro.
/**
 * Máquina de estados del equipo (RF-70, RNF-23).
 *
 * Un equipo pasa por 13 estados. NINGUNA página cambia equipo.estado por su
 * cuenta: todo cambio pasa por equipo_cambiar_estado(), que revisa esta tabla.
 * Si alguien manda una petición "a mano" con un cambio que no está aquí, se rechaza.
 *
 * Formato:  estado actual => [ acción => [estado nuevo, roles que pueden hacerla] ]
 * Roles: 'usuario' (persona o empresa), los cuatro de trabajador y 'sistema'.
 */
const TRANSICIONES = [
    'declarado' => [
        'vincular_sticker'    => ['en_punto_acopio', ['usuario']],
        'confirmar_retiro'    => ['en_traslado', ['administrador']],
        'recibir_sin_sticker' => ['recibido', ['operario']],
    ],
    'en_punto_acopio' => [
        'confirmar_retiro'    => ['en_traslado', ['administrador']],
        'recibir_sin_sticker' => ['recibido', ['operario']],
    ],
    'en_traslado' => [
        'escanear_sticker'    => ['recibido', ['operario']],
        'recibir_sin_sticker' => ['recibido', ['operario']],
        'cerrar_recepcion'    => ['no_recibido', ['operario', 'supervisor']],
    ],
    'recibido' => [
        'retener'              => ['retenido', ['operario', 'tecnico', 'sistema']],
        'clasificar_con_datos' => ['por_diagnosticar', ['operario']],
        'clasificar_sin_datos' => ['por_definir_destino', ['operario']],
    ],
    'retenido' => [
        'liberar'          => ['recibido', ['supervisor']],
        'entregar_policia' => ['entregado_policia', ['supervisor']],
    ],
    'por_diagnosticar' => [
        'retener'                   => ['retenido', ['tecnico', 'sistema']],
        'diagnosticar_con_datos'    => ['por_borrar', ['tecnico']],
        'diagnosticar_sin_datos'    => ['por_definir_destino', ['tecnico']],
    ],
    'por_borrar' => [
        // Un borrado fallido no cambia el estado: solo queda registrado el intento.
        'borrado_completo' => ['por_definir_destino', ['tecnico']],
    ],
    'por_definir_destino' => [
        'confirmar_destino' => ['con_destino', ['tecnico']],
        'pedir_aprobacion'  => ['esperando_aprobacion', ['tecnico']],
    ],
    'esperando_aprobacion' => [
        'aprobar'  => ['con_destino', ['supervisor']],
        'rechazar' => ['por_definir_destino', ['supervisor']],
        'cancelar' => ['por_definir_destino', ['tecnico']],
    ],
    'con_destino' => [
        'marcar_salida' => ['finalizado', ['tecnico', 'administrador']],
    ],
    // no_recibido, entregado_policia y finalizado son estados finales: no tienen salida.
];

/**
 * Lo que ve el dueño del equipo en cada estado y el color de su etiqueta.
 * Retenido se muestra como "En revisión", sin el motivo (RNF-08).
 */
const ESTADOS_USUARIO = [
    'declarado'            => ['Declarado', 'alerta'],
    'en_punto_acopio'      => ['En punto de acopio', 'proceso'],
    'en_traslado'          => ['En traslado', 'proceso'],
    'no_recibido'          => ['No recibido', 'error'],
    'recibido'             => ['Recibido', 'proceso'],
    'retenido'             => ['En revisión', 'neutro'],
    'entregado_policia'    => ['Proceso cerrado', 'neutro'],
    'por_diagnosticar'     => ['Por diagnosticar', 'proceso'],
    'por_borrar'           => ['Por borrar', 'proceso'],
    'por_definir_destino'  => ['Por definir destino', 'proceso'],
    'esperando_aprobacion' => ['Por definir destino', 'proceso'],
    'con_destino'          => ['Con destino', 'ok'],
    'finalizado'           => ['Finalizado', 'ok'],
];

const ESTADOS_FINALES = ['no_recibido', 'entregado_policia', 'finalizado'];

function estado_texto(string $estado): string
{
    return ESTADOS_USUARIO[$estado][0] ?? $estado;
}

function estado_tipo(string $estado): string
{
    return ESTADOS_USUARIO[$estado][1] ?? 'neutro';
}

/**
 * Qué significa cada estado para el dueño del equipo y qué tiene que hacer: [qué está pasando, qué hacer].
 * La usan la página de Ayuda (usuario/ayuda.php) y RecyclenBot, para que digan lo mismo.
 */
function estados_para_dueno(bool $es_persona, int $umbral): array
{
    return [
        'declarado' => [
            $es_persona ? 'Lo declaraste en la web, pero todavía no tiene sticker.' : 'Lo declaraste en la web. Todavía no lo retiramos ni tiene sticker de un punto de acopio.',
            $es_persona ? 'Llévalo a un punto de acopio, pega un sticker de la cinta, vincúlalo con «Vincular sticker» y déjalo en el tacho.'
                        : "Si pediste retiro, espera el correo con la fecha. Si son menos de {$umbral} equipos, llévalos a un punto de acopio y vincula un sticker a cada uno.",
        ],
        'en_punto_acopio' => ['Está en el tacho del punto de acopio, con su sticker, esperando el camión.', 'Nada. Te avisaremos cuando llegue a la planta.'],
        'en_traslado'     => ['Va en el camión camino a nuestra planta.', 'Nada.'],
        'recibido'        => ['Llegó a la planta y lo estamos registrando.', 'Nada.'],
        'retenido'        => ['Lo estamos revisando antes de seguir. Puede tardar unos días.', 'Nada. Te escribiremos cuando terminemos la revisión.'],
        'por_diagnosticar' => ['Un técnico va a revisar si funciona, si se puede reparar o si solo sirve para reciclar.', 'Nada.'],
        'por_borrar'      => ['Ya se revisó. Ahora se borran sus datos con un método certificado.', 'Nada. El certificado te llega por correo.'],
        'por_definir_destino' => ['Sus datos ya están borrados (si guardaba datos) y estamos decidiendo su destino.', 'Nada. Puedes descargar el certificado desde el detalle del equipo.'],
        'con_destino'     => [$es_persona ? 'Ya tiene destino. Si elegiste «Ganar puntos», los puntos ya están en tu cuenta.' : 'Ya tiene destino: se donará o se reciclará.',
                              $es_persona ? 'Si tienes puntos, puedes canjearlos en Mis puntos.' : 'Nada.'],
        'finalizado'      => [$es_persona ? 'Salió de RenuevaTI: se donó, se vendió reacondicionado o se recicló.' : 'Salió de RenuevaTI: se donó o se recicló. Lo que entrega una empresa nunca se vende.', 'Nada. En el detalle del equipo ves su recorrido completo y su certificado.'],
        'no_recibido'     => ['No venía en el retiro del punto de acopio.', 'Si lo dejaste en el tacho, escríbenos con el código del sticker para buscarlo.'],
        'entregado_policia' => ['El proceso de este equipo quedó cerrado y no continuará el recorrido.', 'Si tienes dudas, escríbenos.'],
    ];
}

/**
 * Cambia el estado de un equipo si la acción está permitida para ese rol.
 * Devuelve el estado nuevo o lanza una excepción.
 *
 * Debe llamarse dentro de una transacción: bloquea la fila del equipo
 * (FOR UPDATE) para que dos peticiones simultáneas no lo cambien a la vez.
 *
 * @param string     $rol   'usuario', 'operario', 'tecnico', 'supervisor', 'administrador' o 'sistema'
 * @param array|null $actor ['tipo' => 'usuario'|'trabajador', 'id' => n]; null si lo hace el sistema
 */
function equipo_cambiar_estado(int $equipo_id, string $accion, string $rol, ?array $actor = null): string
{
    $actual = bd_valor('SELECT estado FROM equipo WHERE id = ? FOR UPDATE', [$equipo_id]);
    if ($actual === null) {
        throw new RuntimeException("El equipo {$equipo_id} no existe.");
    }

    $regla = TRANSICIONES[$actual][$accion] ?? null;
    if ($regla === null) {
        throw new RuntimeException("No se puede hacer \"{$accion}\" con un equipo en estado \"{$actual}\".");
    }
    [$nuevo, $roles] = $regla;
    if (!in_array($rol, $roles, true)) {
        throw new RuntimeException("El rol \"{$rol}\" no puede hacer \"{$accion}\".");
    }

    bd_consulta('UPDATE equipo SET estado = ?, actualizado_en = ? WHERE id = ?', [$nuevo, ahora(), $equipo_id]);
    bd_consulta(
        'INSERT INTO historial_estado (equipo_id, estado_anterior, estado_nuevo, usuario_id, trabajador_id, creado_en)
         VALUES (?, ?, ?, ?, ?, ?)',
        [$equipo_id, $actual, $nuevo,
         ($actor['tipo'] ?? '') === 'usuario' ? $actor['id'] : null,
         ($actor['tipo'] ?? '') === 'trabajador' ? $actor['id'] : null,
         ahora()]
    );
    actividad('cambio_estado', 'equipo', $equipo_id, $actual, $nuevo, $actor);
    return $nuevo;
}
