<?php
// -- Pone al día las fechas de los datos de prueba antes de presentar.
/**
 * RenuevaTI · Pone al día los datos de prueba antes de una presentación.
 *
 * Uso (desde la carpeta del proyecto, la mañana de la defensa):
 *     C:\xampp\php\php.exe tareas\preparar-defensa.php
 *
 * Los datos de prueba envejecen: los retiros programados quedan atrasados y las
 * lecturas simuladas de los sensores, antiguas. Esta tarea hace cuatro cosas:
 * 1. Deja para hoy los retiros programados que ya vencieron (a las empresas se les avisa).
 * 2. Deja recién llegado el pedido de ejemplo que espera la revisión del administrador.
 * 3. Genera de nuevo las lecturas simuladas de los últimos días, hasta este momento.
 * 4. Ejecuta la revisión diaria: puntos que requieren retiro, pedidos, registro y alertas.
 *
 * Se puede ejecutar las veces que haga falta. Las lecturas reales no se tocan.
 */
require_once __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Esta tarea se ejecuta desde la consola.');
}

/** Días de lecturas: los puntos quedan con niveles variados y ninguno rebasa. */
const DIAS_DE_LECTURAS = 6;

/** Pedido de ejemplo por revisar, el de datos_demo.php. Los que creen otras personas no se tocan. */
const PEDIDO_DE_EJEMPLO = 'RTI-A-JARDNES2';

$hoy = date('Y-m-d');
$vencidos = array_filter(retiros_programados(), fn ($r) => $r['fecha_programada'] < $hoy);
foreach ($vencidos as $r) {
    $error = retiro_reprogramar((int) $r['id'], $hoy);
    echo 'Retiro ' . $r['codigo'] . ' (' . ($r['punto'] ?? $r['razon_social']) . '): '
        . ($error ?? 'del ' . fecha_cl($r['fecha_programada']) . ' pasó a hoy') . ".\n";
}
echo $vencidos ? '' : "Ningún retiro programado está atrasado.\n";

$hace = fn (int $minutos): string => date('Y-m-d H:i:s', time() - $minutos * 60);
$alDia = bd_consulta("UPDATE pedido SET creado_en = ?, acepto_politica_en = ?, confirmado_en = ?
                        WHERE codigo = ? AND correo = 'jardin.semillita@ejemplo.cl' AND estado = 'pendiente'",
    [$hace(85), $hace(85), $hace(60), PEDIDO_DE_EJEMPLO])->rowCount();
echo $alDia ? "El pedido de ejemplo por revisar llegó hace una hora.\n" : "No queda un pedido de ejemplo por revisar.\n";

$creadas = lecturas_simular(DIAS_DE_LECTURAS);
actividad('simulo_lecturas', 'sistema', null, null, $creadas . ' lecturas de prueba');
echo "Lecturas simuladas al día: {$creadas}.\n";

require __DIR__ . '/diaria.php';
