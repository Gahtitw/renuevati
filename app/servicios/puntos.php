<?php
// -- Los puntos de las personas y los canjes.
/**
 * Puntos de las personas y canje por recompensas (RF-27).
 *
 * Saldo = puntos confirmados de sus equipos (con el bono de bienvenida) − puntos de sus
 * canjes vigentes − puntos que donó a pedidos de la comunidad. Un canje anulado devuelve
 * los puntos. Las empresas no tienen puntos.
 * Cuántos puntos da cada equipo y por qué está en economia.php.
 */

function puntos_saldo(int $usuario_id): int
{
    $ganados = (int) bd_valor("SELECT COALESCE(SUM(puntos + bono), 0) FROM movimiento_puntos WHERE usuario_id = ? AND estado = 'confirmado'", [$usuario_id]);
    $canjeados = (int) bd_valor("SELECT COALESCE(SUM(puntos), 0) FROM canje WHERE usuario_id = ? AND estado <> 'anulado'", [$usuario_id]);
    $donados = (int) bd_valor('SELECT COALESCE(SUM(puntos), 0) FROM aporte WHERE usuario_id = ?', [$usuario_id]);
    return $ganados - $canjeados - $donados;
}

/** ¿Ya recibió puntos por algún equipo? Si no, el próximo lleva el bono de bienvenida. */
function puntos_tiene_movimientos(int $usuario_id): bool
{
    return (bool) bd_valor("SELECT COUNT(*) FROM movimiento_puntos WHERE usuario_id = ? AND estado = 'confirmado'", [$usuario_id]);
}

/** Movimientos del saldo, del más nuevo al más antiguo: puntos ganados (+), canjes (−) y puntos donados (−). */
function puntos_historial(int $usuario_id, int $limite = 100): array
{
    $limite = max(1, min(300, $limite));
    return bd_filas(
        "SELECT * FROM (
            SELECT m.creado_en AS fecha, 'equipo' AS tipo, m.puntos + m.bono AS puntos,
                   COALESCE(NULLIF(q.marca_modelo, ''), cat.nombre) AS detalle, d.estado_equipo AS nota, q.id AS equipo_id,
                   m.bono, d.estado_equipo, d.precio_estimado, d.costo_reparacion, d.puntos_sugeridos, d.ajuste
              FROM movimiento_puntos m
              JOIN equipo q ON q.id = m.equipo_id
              JOIN categoria cat ON cat.id = q.categoria_id
              LEFT JOIN destino d ON d.equipo_id = q.id
             WHERE m.usuario_id = ? AND m.estado = 'confirmado'
            UNION ALL
            SELECT c.creado_en, 'canje', -c.puntos, c.recompensa_nombre, c.estado, NULL, 0, NULL, NULL, NULL, NULL, 0
              FROM canje c
             WHERE c.usuario_id = ? AND c.estado <> 'anulado'
            UNION ALL
            SELECT ap.creado_en, 'aporte', -ap.puntos, p.organizacion, ap.pedido_id, NULL, 0, NULL, NULL, NULL, NULL, 0
              FROM aporte ap JOIN pedido p ON p.id = ap.pedido_id
             WHERE ap.usuario_id = ?
         ) movimientos
         ORDER BY fecha DESC
         LIMIT {$limite}",
        [$usuario_id, $usuario_id, $usuario_id]
    );
}

/** Equipos entregados con "Ganar puntos" que todavía no tienen puntos confirmados. */
function equipos_sin_puntos(int $usuario_id): array
{
    return bd_filas(
        "SELECT q.id, COALESCE(NULLIF(q.marca_modelo, ''), cat.nombre) AS nombre, q.estado, q.categoria_id, q.puntos_ofrecidos, q.peso_kg
           FROM equipo q
           JOIN entrega en ON en.id = q.entrega_id
           JOIN categoria cat ON cat.id = q.categoria_id
           LEFT JOIN movimiento_puntos m ON m.equipo_id = q.id AND m.estado = 'confirmado'
          WHERE en.usuario_id = ? AND q.modalidad = 'ganar_puntos' AND m.id IS NULL
            AND q.estado NOT IN ('no_recibido', 'entregado_policia', 'finalizado')
          ORDER BY q.creado_en DESC",
        [$usuario_id]
    );
}

function canjes_de_usuario(int $usuario_id): array
{
    return bd_filas(
        'SELECT c.id, c.codigo, c.recompensa_nombre, c.puntos, c.estado, c.creado_en, c.usado_en, c.anulado_en, r.descripcion, r.icono
           FROM canje c LEFT JOIN recompensa r ON r.id = c.recompensa_id
          WHERE c.usuario_id = ? ORDER BY c.creado_en DESC',
        [$usuario_id]
    );
}

function canje_de_usuario(int $usuario_id, int $canje_id): ?array
{
    return bd_fila(
        'SELECT c.*, r.descripcion, r.icono, r.categoria
           FROM canje c LEFT JOIN recompensa r ON r.id = c.recompensa_id
          WHERE c.id = ? AND c.usuario_id = ?',
        [$canje_id, $usuario_id]
    );
}

function recompensa_activa(int $id): ?array
{
    return bd_fila('SELECT * FROM recompensa WHERE id = ? AND activo = 1', [$id]);
}

/**
 * Canjea una recompensa. Devuelve ['error' => 'mensaje'] o ['error' => null, 'canje_id' => n].
 *
 * Todo ocurre en una transacción que bloquea la fila del usuario: si la persona
 * aprieta dos veces o abre dos pestañas, los canjes se hacen uno después del
 * otro y el saldo nunca queda negativo.
 */
function canjear(array $cuenta, int $recompensa_id): array
{
    if ($cuenta['tipo'] !== 'persona' || $cuenta['estado'] !== 'activa') {
        return ['error' => 'Solo las cuentas de persona pueden canjear puntos.'];
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        bd_valor('SELECT id FROM usuario WHERE id = ? FOR UPDATE', [$cuenta['id']]);
        $recompensa = recompensa_activa($recompensa_id);
        if (!$recompensa) {
            $pdo->rollBack();
            return ['error' => 'Esa recompensa ya no está disponible.'];
        }
        $saldo = puntos_saldo((int) $cuenta['id']);
        if ($saldo < (int) $recompensa['puntos']) {
            $pdo->rollBack();
            return ['error' => 'Te faltan ' . numero_cl((int) $recompensa['puntos'] - $saldo) . ' puntos para esta recompensa.'];
        }

        // El código es único; si por azar se repite, se genera otro.
        do {
            $codigo = 'RTI-K-' . codigo_aleatorio();
        } while (bd_valor('SELECT COUNT(*) FROM canje WHERE codigo = ?', [$codigo]));

        bd_consulta(
            'INSERT INTO canje (codigo, usuario_id, recompensa_id, recompensa_nombre, puntos, estado, creado_en) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$codigo, $cuenta['id'], $recompensa['id'], $recompensa['nombre'], $recompensa['puntos'], 'emitido', ahora()]
        );
        $canje_id = (int) $pdo->lastInsertId();
        actividad('canjeo_puntos', 'canje', $canje_id, (string) $saldo, (string) ($saldo - (int) $recompensa['puntos']));
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    correo_enviar($cuenta['correo'], 'Tu canje en RenuevaTI: ' . $recompensa['nombre'], 'canje-emitido', [
        'nombre'     => cuenta_nombre($cuenta),
        'recompensa' => $recompensa['nombre'],
        'detalle'    => $recompensa['descripcion'],
        'codigo'     => $codigo,
        'puntos'     => (int) $recompensa['puntos'],
        'saldo'      => $saldo - (int) $recompensa['puntos'],
    ]);
    return ['error' => null, 'canje_id' => $canje_id];
}

// ---------------------------------------------------------------------------
// Atender los canjes (administrador)
// ---------------------------------------------------------------------------

/** Deja un código de canje como "RTI-K-XXXXXXXX" o devuelve '' si no tiene la forma correcta. */
function canje_codigo_normalizar(string $entrada): string
{
    $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $entrada) ?? '');
    $codigo = preg_replace('/^(RTIK|K)(?=[A-HJ-NP-Z2-9]{8}$)/', '', $codigo) ?? '';
    return preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $codigo) ? 'RTI-K-' . $codigo : '';
}

const SQL_CANJE_ADMIN = "
    SELECT c.*, u.nombres, u.apellidos, r.categoria, r.costo, t.nombre AS atendido_por_nombre
      FROM canje c
      JOIN usuario u ON u.id = c.usuario_id
      LEFT JOIN recompensa r ON r.id = c.recompensa_id
      LEFT JOIN trabajador t ON t.id = c.atendido_por";

/** Canjes por estado ('emitido', 'usado', 'anulado' o 'todos'), los más nuevos primero. */
function canjes_admin(string $estado = 'emitido', int $limite = 60): array
{
    $limite = max(1, min(300, $limite));
    $filtro = in_array($estado, ['emitido', 'usado', 'anulado'], true);
    return bd_filas(SQL_CANJE_ADMIN . ($filtro ? ' WHERE c.estado = ?' : '') . " ORDER BY c.creado_en DESC, c.id DESC LIMIT {$limite}", $filtro ? [$estado] : []);
}

function canje_por_codigo(string $codigo): ?array
{
    return bd_fila(SQL_CANJE_ADMIN . ' WHERE c.codigo = ?', [$codigo]);
}

function canjes_totales(): array
{
    $totales = ['emitido' => 0, 'usado' => 0, 'anulado' => 0];
    foreach (bd_filas('SELECT estado, COUNT(*) AS n FROM canje GROUP BY estado') as $f) {
        $totales[$f['estado']] = (int) $f['n'];
    }
    return $totales;
}

/**
 * Marca un canje como usado (el comercio ya entregó la recompensa) o lo anula y devuelve los puntos.
 * Solo una vez: si dos personas lo atienden a la vez, la segunda recibe el aviso. Devuelve un error o null.
 */
function canje_atender(int $canje_id, string $accion, string $motivo, array $trabajador): ?string
{
    if (!in_array($accion, ['usado', 'anulado'], true)) {
        return 'Elige si el canje se usó o se anula.';
    }
    $motivo = texto_limpio($motivo);
    if ($accion === 'anulado' && (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 200)) {
        return 'Para anular, escribe el motivo (entre 5 y 200 caracteres): se le envía a la persona.';
    }
    $pdo = bd();
    $pdo->beginTransaction();
    try {
        $c = bd_fila('SELECT c.id, c.codigo, c.usuario_id, c.puntos, c.recompensa_nombre, c.estado, u.correo, u.nombres
                        FROM canje c JOIN usuario u ON u.id = c.usuario_id WHERE c.id = ? FOR UPDATE', [$canje_id]);
        if (!$c || $c['estado'] !== 'emitido') {
            $pdo->rollBack();
            return $c ? 'Ese canje ya estaba ' . ($c['estado'] === 'usado' ? 'usado' : 'anulado') . ': un código sirve una sola vez.' : 'Ese canje no existe.';
        }
        bd_consulta('UPDATE canje SET estado = ?, ' . ($accion === 'usado' ? 'usado_en' : 'anulado_en') . ' = ?, atendido_por = ?, motivo = ? WHERE id = ?',
            [$accion, ahora(), $trabajador['id'], $accion === 'anulado' ? $motivo : null, $canje_id]);
        actividad($accion === 'usado' ? 'canje_usado' : 'canje_anulado', 'canje', $canje_id, 'emitido', $accion . ' · ' . $c['recompensa_nombre'],
            ['tipo' => 'trabajador', 'id' => $trabajador['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    if ($accion === 'anulado') {
        correo_enviar($c['correo'], 'Devolvimos tus puntos en RenuevaTI', 'canje-anulado', [
            'nombre' => $c['nombres'], 'recompensa' => $c['recompensa_nombre'], 'codigo' => $c['codigo'], 'puntos' => (int) $c['puntos'],
            'motivo' => $motivo, 'saldo' => puntos_saldo((int) $c['usuario_id']),
        ]);
    }
    return null;
}
