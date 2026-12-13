<?php
// -- Reviso una serie o un IMEI mientras el trabajador la escribe.
/**
 * Revisa una serie o IMEI mientras el operario o el técnico la anota (zona interna).
 *
 * POST con _csrf, serie y, si se sabe, equipo. Responde {"serie": "…", "mensajes": [{tono, texto}]}:
 * si el IMEI es válido, si calza con la declarada, si es o se parece a la de un equipo
 * reportado y si ya está en otro equipo. No cambia nada: solo avisa antes de guardar.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

function serie_json(int $estado, array $datos): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!es_post()) {
    serie_json(405, ['error' => 'Se espera un POST.']);
}
if (!sesion_trabajador_vigente(['operario', 'tecnico'])) {
    serie_json(401, ['error' => 'La sesión terminó.']);
}
csrf_verificar();

$serie = serie_normalizar(mb_substr(entrada('serie'), 0, 60));
$equipo_id = (int) ($_POST['equipo'] ?? 0);
$mensajes = [];

if (!serie_valida($serie)) {
    $mensajes[] = ['tono' => 'alerta', 'texto' => 'La serie o IMEI solo lleva letras, números y guiones (entre 4 y 40).'];
} else {
    if (imei_valido($serie)) {
        $mensajes[] = ['tono' => 'ok', 'texto' => 'IMEI válido: su dígito verificador calza.'];
    } elseif (imei_mal_escrito($serie)) {
        $mensajes[] = ['tono' => 'alerta', 'texto' => 'Tiene 15 dígitos, pero no es un IMEI válido: hay un número mal leído.'];
    }
    $declarada = $equipo_id ? (string) bd_valor('SELECT serie_declarada FROM equipo WHERE id = ?', [$equipo_id]) : '';
    if ($declarada !== '') {
        if (serie_normalizar($declarada) === $serie) {
            $mensajes[] = ['tono' => 'ok', 'texto' => 'Coincide con la serie declarada.'];
        } elseif (serie_parecida($serie, $declarada) !== null) {
            $mensajes[] = ['tono' => 'alerta', 'texto' => 'Se diferencia en un solo carácter de la declarada (' . $declarada . '): vuelve a leer la etiqueta.'];
        }
    }
    if (reporte_vigente_de([$serie], $equipo_id ?: null)) {
        $mensajes[] = ['tono' => 'error', 'texto' => 'Es la serie de un equipo reportado: al guardarlo quedará retenido y se avisará al supervisor.'];
    } elseif (reporte_parecido($serie)) {
        $mensajes[] = ['tono' => 'alerta', 'texto' => 'Se parece a la serie de un equipo reportado (un carácter distinto): lee la etiqueta con calma.'];
    }
    $repetida = bd_valor(
        "SELECT q.id FROM equipo q WHERE (q.serie_leida = ? OR q.serie_declarada = ?) AND q.id <> ? AND q.estado NOT IN ('declarado', 'no_recibido') ORDER BY q.id DESC LIMIT 1",
        [$serie, $serie, $equipo_id]
    );
    if ($repetida) {
        $mensajes[] = ['tono' => 'alerta', 'texto' => 'Esa serie ya está en otro equipo (N° ' . (int) $repetida . '): compruébalo en el buscador.'];
    }
}
serie_json(200, ['serie' => $serie, 'mensajes' => $mensajes]);
