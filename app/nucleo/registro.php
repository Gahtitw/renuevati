<?php
// -- El registro de actividad encadenado: cada movimiento sella al anterior.
/**
 * Registro de actividad (RF-71, RNF-10).
 *
 * Solo se agregan filas: no existe ninguna función para editar ni borrar.
 * Así queda constancia de quién hizo qué y cuándo.
 *
 * Además, cada movimiento queda encadenado con el anterior (como en una cadena
 * de bloques): su hash SHA-256 se calcula con sus datos y con el hash del
 * movimiento previo. Si alguien modifica o borra un movimiento directamente en
 * la base, la cadena se rompe en ese punto y registro_verificar() lo detecta.
 * Lo único que se escribe en una fila después de agregarla es ese sello, una vez.
 */

/** Hash con que empieza la cadena. */
const REGISTRO_GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

/** Campos de cada movimiento que entran en su hash, siempre en este orden. */
const REGISTRO_CAMPOS_SELLO = ['id', 'actor_tipo', 'actor_id', 'accion', 'entidad', 'entidad_id', 'antes', 'despues', 'ip', 'creado_en'];

/**
 * @param string      $accion  ej. 'ingreso', 'ingreso_fallido', 'creo_cuenta'
 * @param string      $entidad ej. 'usuario', 'trabajador', 'certificado'
 * @param array|null  $actor   si no se indica, se usa quien tiene la sesión abierta
 */
function actividad(string $accion, string $entidad, int|string|null $entidad_id = null,
                   ?string $antes = null, ?string $despues = null, ?array $actor = null): void
{
    $actor = $actor ?? actor();
    bd_consulta(
        'INSERT INTO registro_actividad (actor_tipo, actor_id, accion, entidad, entidad_id, antes, despues, ip, creado_en)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $actor['tipo'] ?? 'sistema',
            $actor['id'] ?? null,
            $accion,
            $entidad,
            $entidad_id === null ? null : (string) $entidad_id,
            $antes === null ? null : mb_substr($antes, 0, 255),
            $despues === null ? null : mb_substr($despues, 0, 255),
            es_cli() ? null : ip_cliente(),
            ahora(),
        ]
    );
    registro_sellar_luego();
    foreach ($GLOBALS['rti_oyentes'] ?? [] as $oyente) {
        $oyente($accion, $entidad, $entidad_id);
    }
}

/**
 * Suscribe una función a los movimientos del registro: se llama con (acción, entidad, id)
 * cada vez que se anota uno. Así un módulo reacciona a lo que pasa sin que los demás lo conozcan.
 */
function registro_escuchar(callable $oyente): void
{
    $GLOBALS['rti_oyentes'][] = $oyente;
}

/**
 * El sello se pone cuando el movimiento ya está confirmado en la base. Si se
 * escribió dentro de una transacción, se sella al terminar la petición.
 */
function registro_sellar_luego(): void
{
    static $pendiente = false;
    if (!bd()->inTransaction()) {
        registro_sellar_seguro();
    } elseif (!$pendiente) {
        $pendiente = true;
        register_shutdown_function(function () use (&$pendiente): void {
            $pendiente = false;
            registro_sellar_seguro();
        });
    }
}

/** Igual que registro_sellar(), pero un problema al sellar nunca interrumpe lo que se estaba haciendo. */
function registro_sellar_seguro(): void
{
    try {
        registro_sellar();
    } catch (Throwable $e) {
        error_log('[RenuevaTI] No se pudo sellar el registro de actividad: ' . $e->getMessage());
    }
}

/** Hash de un movimiento: SHA-256 del hash anterior, su lugar en la cadena y todos sus datos. */
function registro_hash(string $anterior, int $secuencia, array $fila): string
{
    $datos = [];
    foreach (REGISTRO_CAMPOS_SELLO as $campo) {
        $datos[] = isset($fila[$campo]) ? (string) $fila[$campo] : null;
    }
    return hash('sha256', $anterior . '|' . $secuencia . '|' . json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * Sella, en orden, los movimientos confirmados que aún no están en la cadena.
 * Un candado de MySQL evita que dos peticiones sellen al mismo tiempo.
 * Devuelve cuántos movimientos selló.
 */
// -- El sello: cada movimiento guarda la huella del anterior, como una cadena; si alguien cambia uno, se rompe.
function registro_sellar(): int
{
    $pdo = bd();
    if ($pdo->inTransaction() || (int) bd_valor("SELECT GET_LOCK('rti_registro_sello', 5)") !== 1) {
        return 0;
    }
    $sellados = 0;
    try {
        $campos = implode(', ', REGISTRO_CAMPOS_SELLO);
        do {
            $pdo->beginTransaction();
            $ultimo = bd_fila('SELECT secuencia, hash FROM registro_actividad WHERE secuencia IS NOT NULL ORDER BY secuencia DESC LIMIT 1');
            $secuencia = $ultimo ? (int) $ultimo['secuencia'] : 0;
            $anterior = $ultimo ? (string) $ultimo['hash'] : REGISTRO_GENESIS;
            $filas = bd_filas("SELECT {$campos} FROM registro_actividad WHERE hash IS NULL ORDER BY id LIMIT 500");
            foreach ($filas as $fila) {
                $secuencia++;
                $anterior = registro_hash($anterior, $secuencia, $fila);
                bd_consulta('UPDATE registro_actividad SET secuencia = ?, hash = ? WHERE id = ? AND hash IS NULL', [$secuencia, $anterior, $fila['id']]);
                $sellados++;
            }
            $pdo->commit();
        } while (count($filas) === 500);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        bd_valor("SELECT RELEASE_LOCK('rti_registro_sello')");
    }
    return $sellados;
}

/**
 * Recorre toda la cadena guardada y recalcula cada hash.
 * Devuelve: total (sellados), pendientes, huella (hash del último), ultimo (su fecha)
 * y roto: null si está íntegra, o el primer movimiento que no calza
 * ['id', 'secuencia', 'motivo' => 'modificado' | 'falta', 'creado_en', 'accion'].
 */
// -- Aquí reviso la cadena completa para comprobar que nadie cambió nada.
function registro_verificar(): array
{
    $campos = implode(', ', REGISTRO_CAMPOS_SELLO);
    $consulta = bd()->prepare("SELECT {$campos}, secuencia, hash FROM registro_actividad WHERE secuencia IS NOT NULL ORDER BY secuencia");
    $consulta->execute();
    $consulta->setFetchMode(PDO::FETCH_ASSOC);
    return registro_revisar_cadena($consulta)
        + ['pendientes' => (int) bd_valor('SELECT COUNT(*) FROM registro_actividad WHERE hash IS NULL')];
}

/**
 * Comprueba un solo eslabón: que el movimiento calce con el hash guardado del anterior.
 * Es lo que revisa una página pública (por ejemplo, el pasaporte de un equipo) sin
 * recorrer toda la cadena; la revisión completa la hace la tarea diaria.
 * $fila trae los campos del sello más secuencia y hash.
 */
function registro_eslabon_integro(array $fila): bool
{
    if (empty($fila['secuencia']) || empty($fila['hash'])) {
        return false;
    }
    $secuencia = (int) $fila['secuencia'];
    $anterior = $secuencia === 1
        ? REGISTRO_GENESIS
        : (string) bd_valor('SELECT hash FROM registro_actividad WHERE secuencia = ?', [$secuencia - 1]);
    return $anterior !== '' && hash_equals(registro_hash($anterior, $secuencia, $fila), (string) $fila['hash']);
}

/** Revisa una cadena ya ordenada por secuencia (de la base o, en las pruebas, armada en memoria). */
function registro_revisar_cadena(iterable $filas): array
{
    $anterior = REGISTRO_GENESIS;
    $esperada = 1;
    $total = 0;
    $roto = null;
    $ultimo = null;
    foreach ($filas as $fila) {
        $total++;
        $secuencia = (int) $fila['secuencia'];
        if ($roto === null) {
            if ($secuencia !== $esperada) {
                $roto = ['motivo' => 'falta', 'secuencia' => $esperada];
            } elseif (!hash_equals(registro_hash($anterior, $secuencia, $fila), (string) $fila['hash'])) {
                $roto = ['motivo' => 'modificado', 'secuencia' => $secuencia];
            }
            if ($roto !== null) {
                $roto += ['id' => (int) $fila['id'], 'creado_en' => $fila['creado_en'], 'accion' => $fila['accion']];
            }
        }
        $anterior = (string) $fila['hash'];
        $esperada = $secuencia + 1;
        $ultimo = $fila['creado_en'];
    }
    return ['total' => $total, 'huella' => $anterior, 'ultimo' => $ultimo, 'roto' => $roto];
}

/**
 * Qué pasaría si alguien cambiara un movimiento directamente en la base. Todo ocurre en memoria: se copia
 * la cadena, se altera ese movimiento y se revisa. Devuelve null si no existe, o:
 *  fila, antes y alterado (el texto cambiado), simple (cambia el dato), rehecho (cambia el dato y recalcula
 *  su sello), siguientes (cuántos tendría que rehacer) y huella_falsa (la que quedaría si rehace todos).
 */
function registro_simular(int $secuencia): ?array
{
    $campos = implode(', ', REGISTRO_CAMPOS_SELLO);
    $filas = bd_filas("SELECT {$campos}, secuencia, hash FROM registro_actividad WHERE secuencia IS NOT NULL ORDER BY secuencia");
    $i = array_search($secuencia, array_map(fn ($f) => (int) $f['secuencia'], $filas), true);
    if ($i === false) {
        return null;
    }
    $antes = (string) ($filas[$i]['despues'] ?? '');
    $alterado = $antes === '' ? 'dato inventado' : $antes . ' (alterado)';

    $copia = $filas;
    $copia[$i]['despues'] = $alterado;
    $simple = registro_revisar_cadena($copia)['roto'];

    $copia[$i]['hash'] = registro_hash($i === 0 ? REGISTRO_GENESIS : (string) $copia[$i - 1]['hash'], $secuencia, $copia[$i]);
    $rehecho = registro_revisar_cadena($copia)['roto'];

    $hash = $copia[$i]['hash'];
    for ($j = $i + 1; $j < count($copia); $j++) {
        $hash = registro_hash($hash, (int) $copia[$j]['secuencia'], $copia[$j]);
    }
    return ['fila' => $filas[$i], 'antes' => $antes, 'alterado' => $alterado, 'simple' => $simple, 'rehecho' => $rehecho,
            'siguientes' => count($filas) - $i - 1, 'huella' => (string) end($filas)['hash'], 'huella_falsa' => $hash];
}
