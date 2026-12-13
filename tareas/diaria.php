<?php
// -- La revisión de cada día: tachos por retirar, alertas, registro y limpieza.
/**
 * RenuevaTI · Tarea diaria (RF-35, RNF-09). Se ejecuta desde la consola:
 *
 *     C:\xampp\php\php.exe tareas\diaria.php
 *
 * Para que corra sola todos los días a las 06:00, créala en el Programador de
 * tareas de Windows (o en cron, en un servidor Linux) apuntando a ese comando.
 *
 * Hace cinco cosas:
 * 1. Marca los puntos de acopio que requieren retiro (nivel alto o muchos días
 *    con equipos esperando) y avisa por correo a los administradores.
 * 2. Borra las fotos de los equipos finalizados hace más de 6 meses.
 * 3. Revisa que la cadena del registro de actividad siga íntegra y, si alguien
 *    modificó o borró un movimiento en la base, avisa a los administradores.
 * 4. Vuelve a buscar lo que se sale de lo normal (alertas inteligentes).
 * 5. Borra los pedidos de la comunidad que nadie confirmó: solo tenían datos de contacto.
 */
require_once __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Esta tarea se ejecuta desde la consola.');
}

// --- 1. Puntos que requieren retiro -----------------------------------------
$puntos = puntos_con_estado(true);
$nuevos = [];
foreach ($puntos as $p) {
    $requiere = $p['requiere'] && !$p['retiro_id'];   // con un retiro ya programado no hace falta avisar
    if ($requiere !== (bool) $p['requiere_retiro']) {
        bd_consulta('UPDATE punto_acopio SET requiere_retiro = ? WHERE id = ?', [$requiere ? 1 : 0, $p['id']]);
        if ($requiere) {
            $nuevos[] = $p;
        }
    }
}
if ($nuevos) {
    foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'administrador' AND activo = 1") as $admin) {
        correo_enviar($admin['correo'], 'Puntos de acopio que requieren retiro', 'revision-diaria', ['puntos' => $nuevos]);
    }
}
echo 'Puntos revisados: ' . count($puntos) . '. Nuevos avisos de retiro: ' . count($nuevos) . ".\n";

// --- 2. Fotos de equipos finalizados hace más de 6 meses (RNF-09) -------------
$viejas = bd_filas(
    "SELECT q.id, q.foto_usuario FROM equipo q
      WHERE q.estado = 'finalizado' AND q.foto_usuario IS NOT NULL
        AND (SELECT MAX(h.creado_en) FROM historial_estado h WHERE h.equipo_id = q.id AND h.estado_nuevo = 'finalizado') < ?",
    [date('Y-m-d H:i:s', strtotime('-6 months'))]
);
foreach ($viejas as $q) {
    foto_borrar($q['foto_usuario']);
    bd_consulta('UPDATE equipo SET foto_usuario = NULL WHERE id = ?', [$q['id']]);
}
echo 'Fotos borradas por antigüedad: ' . count($viejas) . ".\n";

actividad('tarea_diaria', 'sistema', null, null, count($nuevos) . ' avisos de retiro, ' . count($viejas) . ' fotos borradas');

// --- 3. Integridad del registro de actividad ---------------------------------
registro_sellar();
$cadena = registro_verificar();
if ($cadena['roto']) {
    foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'administrador' AND activo = 1") as $admin) {
        correo_enviar($admin['correo'], 'Alerta: el registro de actividad fue alterado', 'registro-alterado', ['roto' => $cadena['roto']]);
    }
    echo 'ALERTA: el registro de actividad fue alterado en el movimiento N° ' . $cadena['roto']['secuencia'] . ". Se avisó a los administradores.\n";
} else {
    echo 'Registro de actividad íntegro: ' . $cadena['total'] . ' movimientos encadenados. Huella: ' . $cadena['huella'] . ".\n";
}

// --- 4. Alertas inteligentes --------------------------------------------------
$alertas = alertas_actualizar();
echo 'Alertas nuevas: ' . $alertas['nuevas'] . ', resueltas solas: ' . $alertas['resueltas'] . ', por revisar: ' . alertas_nuevas_total() . ".\n";

// --- 5. Pedidos de la comunidad que nadie confirmó ----------------------------
echo 'Pedidos sin confirmar borrados: ' . pedidos_borrar_sin_confirmar() . ".\n";
