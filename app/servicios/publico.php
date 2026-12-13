<?php
// -- Lo que muestra la parte pública: cifras, puntos y noticias.
/**
 * Consultas de la parte pública: cifras de impacto, puntos de acopio,
 * noticias, empresas que donan, categorías y verificación de certificados.
 */

/** Estados en que un equipo todavía no ha llegado a la planta. */
const ESTADOS_SIN_RECIBIR = "'declarado','en_punto_acopio','en_traslado','no_recibido'";

/** Cifras de impacto en vivo (RF-11). */
function impacto_cifras(): array
{
    $fila = bd_fila(
        'SELECT
            (SELECT COALESCE(SUM(peso_kg), 0) FROM equipo WHERE estado NOT IN (' . ESTADOS_SIN_RECIBIR . ')) AS kilos,
            (SELECT COUNT(*) FROM equipo WHERE estado NOT IN (' . ESTADOS_SIN_RECIBIR . ')) AS recibidos,
            (SELECT COUNT(*) FROM destino WHERE salida = \'donado\') AS donados,
            (SELECT COUNT(*) FROM certificado) AS certificados'
    );
    return [
        'kilos'        => (float) $fila['kilos'],
        'recibidos'    => (int) $fila['recibidos'],
        'donados'      => (int) $fila['donados'],
        'certificados' => (int) $fila['certificados'],
    ];
}

/** Puntos de acopio activos (RF-10). */
function puntos_acopio_activos(): array
{
    return bd_filas(
        'SELECT id, nombre, comuna, direccion, latitud, longitud, horario
           FROM punto_acopio WHERE activo = 1 ORDER BY comuna, nombre'
    );
}

/** Noticias publicadas, de la más nueva a la más antigua (RF-13). */
function noticias_publicadas(int $limite = 20, int $desde = 0): array
{
    $limite = max(1, min(50, $limite));
    $desde = max(0, $desde);
    return bd_filas(
        "SELECT n.id, n.titulo, n.resumen, n.foto, n.publicada_en, e.razon_social AS empresa
           FROM noticia n LEFT JOIN empresa e ON e.usuario_id = n.empresa_id
          WHERE n.estado = 'publicada' AND n.publicada_en <= ?
          ORDER BY n.publicada_en DESC, n.id DESC
          LIMIT {$limite} OFFSET {$desde}",
        [ahora()]
    );
}

function noticias_total(): int
{
    return (int) bd_valor("SELECT COUNT(*) FROM noticia WHERE estado = 'publicada' AND publicada_en <= ?", [ahora()]);
}

function noticia_publicada(int $id): ?array
{
    return bd_fila(
        "SELECT n.*, e.razon_social AS empresa
           FROM noticia n LEFT JOIN empresa e ON e.usuario_id = n.empresa_id
          WHERE n.id = ? AND n.estado = 'publicada' AND n.publicada_en <= ?",
        [$id, ahora()]
    );
}

/**
 * Empresas que donan (RF-15): aprobadas, que aceptaron aparecer y que ya
 * tienen al menos un equipo recibido en la planta.
 */
function empresas_que_donan(int $limite = 12): array
{
    $limite = max(1, min(50, $limite));
    return bd_filas(
        "SELECT e.razon_social, e.logo, COUNT(q.id) AS equipos
           FROM empresa e
           JOIN usuario u ON u.id = e.usuario_id
           JOIN entrega en ON en.usuario_id = u.id
           JOIN equipo q ON q.entrega_id = en.id AND q.estado NOT IN (" . ESTADOS_SIN_RECIBIR . ")
          WHERE u.estado = 'activa' AND u.eliminado_en IS NULL AND e.aparece_en_lista = 1
          GROUP BY e.usuario_id, e.razon_social, e.logo
          ORDER BY equipos DESC, e.razon_social
          LIMIT {$limite}"
    );
}

function categorias(): array
{
    return bd_filas('SELECT id, nombre, guarda_datos FROM categoria ORDER BY id');
}

// --- Puntos y canje ---

/** Recompensas que se pueden canjear, de la más barata a la más cara. */
function recompensas_activas(int $limite = 12): array
{
    $limite = max(1, min(50, $limite));
    return bd_filas(
        "SELECT id, nombre, descripcion, categoria, puntos, icono, foto
           FROM recompensa WHERE activo = 1 ORDER BY orden, puntos LIMIT {$limite}"
    );
}

/**
 * Puntos garantizados de cada tipo de equipo: 'maximo' si funciona y 'minimo' si solo se recicla, según
 * la tabla que mantiene el administrador. Las categorías que se pagan por kilo quedan fuera.
 */
function puntos_por_categoria(int $limite = 4): array
{
    $limite = max(1, min(10, $limite));
    return bd_filas(
        "SELECT c.nombre, MAX(tp.puntos) AS maximo, MIN(tp.puntos) AS minimo
           FROM tabla_puntos tp JOIN categoria c ON c.id = tp.categoria_id
          WHERE tp.por_kg = 0
          GROUP BY c.id, c.nombre
          ORDER BY maximo DESC
          LIMIT {$limite}"
    );
}

/**
 * Lo que necesita la calculadora de puntos (assets/js/calculadora.js): los mínimos de cada categoría, la
 * parte de la persona, lo que vale un punto y las recompensas para decir a qué alcanza.
 */
function puntos_calculadora(): array
{
    $categorias = [];
    foreach (bd_filas('SELECT c.id, c.nombre, tp.estado_equipo, tp.puntos, tp.por_kg FROM tabla_puntos tp JOIN categoria c ON c.id = tp.categoria_id ORDER BY c.id') as $f) {
        $categorias[(int) $f['id']] ??= ['id' => (int) $f['id'], 'nombre' => $f['nombre'], 'porKilo' => (bool) $f['por_kg'], 'minimos' => []];
        $categorias[(int) $f['id']]['minimos'][$f['estado_equipo']] = (int) $f['puntos'];
    }
    $p = eco_parametros();
    return ['categorias' => array_values($categorias), 'parte' => $p['parte'], 'valorPunto' => $p['valor_punto'], 'bono' => $p['bono'],
            'recompensas' => array_map(fn ($r) => ['nombre' => $r['nombre'], 'puntos' => (int) $r['puntos']], recompensas_activas(30))];
}

// --- Certificados (RF-12) ---

/**
 * Deja el código como "RTI-C-XXXXXXXX" o devuelve '' si no tiene la forma correcta.
 * Los códigos no usan 0, O, 1 ni I para que no se confundan al leerlos (RNF-11).
 */
function certificado_codigo_normalizar(string $entrada): string
{
    $codigo = strtoupper(preg_replace('/[\s._]/', '', $entrada) ?? '');
    if (preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $codigo)) {
        $codigo = 'RTI-C-' . $codigo;
    }
    $codigo = preg_replace('/^RTIC-?/', 'RTI-C-', $codigo) ?? $codigo;
    return preg_match('/^RTI-C-[A-HJ-NP-Z2-9]{8}$/', $codigo) ? $codigo : '';
}

/** Datos públicos de un certificado. Nunca incluye al dueño del equipo (RNF-07). */
function certificado_publico(string $codigo): ?array
{
    return bd_fila(
        "SELECT c.codigo, c.emitido_en, b.creado_en AS borrado_en, b.metodo, b.tecnica,
                cat.nombre AS categoria, q.marca_modelo,
                COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie,
                t.nombre AS tecnico
           FROM certificado c
           JOIN equipo q      ON q.id = c.equipo_id
           JOIN categoria cat ON cat.id = q.categoria_id
           JOIN borrado b     ON b.id = c.borrado_id
           JOIN trabajador t  ON t.id = b.tecnico_id
          WHERE c.codigo = ?",
        [$codigo]
    );
}

/** Nombres de los métodos de borrado según NIST SP 800-88 (RNF-12). */
function metodos_borrado(): array
{
    return [
        'limpiar'  => ['Limpiar', 'Sobrescribe los datos con técnicas estándar. Protege contra una recuperación con programas comunes.'],
        'purgar'   => ['Purgar', 'Usa técnicas más profundas, como el borrado criptográfico. Protege incluso contra una recuperación de laboratorio.'],
        'destruir' => ['Destruir', 'Inutiliza físicamente el disco o la memoria. El soporte no se puede volver a usar.'],
    ];
}

/** Preguntas frecuentes con los valores de negocio ya reemplazados. */
function preguntas_frecuentes(): array
{
    $preguntas = require RAIZ . '/app/config/preguntas.php';
    $valores = ['{umbral_empresa}' => parametro('umbral_empresa', '20'), '{parte_persona}' => parametro('parte_persona', '25'), '{valor_punto}' => parametro('valor_punto', '10')];
    foreach ($preguntas as &$p) {
        $p['respuesta'] = strtr($p['respuesta'], $valores);
    }
    return $preguntas;
}
