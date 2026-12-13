<?php
// -- El cerebro del bot: entiende la pregunta y arma la respuesta, sin servicios externos.
/**
 * RecyclenBot: asistente con inteligencia artificial propia (procesamiento de
 * lenguaje natural), programada en PHP y sin servicios externos.
 *
 * Entiende preguntas escritas con palabras propias, con errores de tipeo o con
 * sinónimos, y responde con la información del sitio y con datos reales:
 *
 *  1. Normalización: minúsculas, sin tildes ni signos.
 *  2. Palabras vacías: se quitan las que no aportan al tema ("el", "de", "mi").
 *  3. Corrección de tipeo: una palabra desconocida se reemplaza por la más
 *     parecida del vocabulario (distancia de Levenshtein).
 *  4. Sinónimos: "notebook", "laptop" y "pc" pasan a "computador".
 *  5. Vectorización TF-IDF con palabras completas y trigramas de caracteres:
 *     los trigramas acercan plurales y conjugaciones ("borran" ≈ "borrado").
 *  6. Similitud coseno contra las frases de ejemplo de cada intención; gana la
 *     más parecida (clasificación por vecino más cercano).
 *  7. Entidades: códigos de certificado, pasaporte y sticker, comunas, tipo y estado del
 *     equipo, cantidades.
 *  8. Contexto: recuerda el tema anterior ("¿y en Maipú?", "¿y si no funciona?").
 *  9. Habilidades: consultas a la base (verificar un certificado con su firma
 *     digital, el punto más cercano, cuántos puntos da un equipo, recompensas,
 *     cifras de impacto y los equipos de quien está conectado).
 *
 * El conocimiento (intenciones y frases de ejemplo) está en app/config/asistente.php.
 * No se guarda lo que escribe la persona: solo el tema de la conversación.
 */

const ASISTENTE_SEGURO = 0.38;           // similitud desde la que se responde sin dudar
const ASISTENTE_POSIBLE = 0.28;          // desde aquí responde, pero ofrece otras opciones (fijado con el grupo de ajuste)
const ASISTENTE_PESO_TRIGRAMAS = 0.35;   // los trigramas pesan menos que las palabras completas
const ASISTENTE_PESO_VECINO = 0.65;      // peso del vecino más cercano frente al centroide de la intención
const ASISTENTE_CONTEXTO_SEG = 600;      // el tema anterior se recuerda 10 minutos
const ASISTENTE_MOTOR = 'IA local · TF-IDF con palabras y trigramas + similitud coseno';

function asistente_conocimiento(): array
{
    static $conocimiento = null;
    return $conocimiento ??= require RAIZ . '/app/config/asistente.php';
}

/** Minúsculas, sin tildes ni signos: "¿Dónde DEJO mi celu?" → "donde dejo mi celu". */
// -- Paso 1 del bot: dejo la pregunta en minúsculas, sin tildes ni signos, para compararla fácil.
function asistente_normalizar(string $texto): string
{
    $texto = strtr(mb_strtolower($texto), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '');
}

/** Palabras de un texto normalizado, sin las palabras vacías. */
function asistente_sin_vacias(string $normalizado): array
{
    static $vacias = null;
    $vacias ??= array_flip(asistente_conocimiento()['vacias']);
    return array_values(array_filter(explode(' ', $normalizado), fn ($p) => $p !== '' && !isset($vacias[$p])));
}

/** Reemplaza cada sinónimo por su forma principal. Devuelve [palabras, [[original, reemplazo], …]]. */
function asistente_sinonimos(array $palabras): array
{
    static $mapa = null;
    if ($mapa === null) {
        $mapa = [];
        foreach (asistente_conocimiento()['sinonimos'] as $principal => $variantes) {
            foreach ($variantes as $variante) {
                $mapa[$variante] = $principal;
            }
        }
    }
    $aplicados = [];
    foreach ($palabras as $i => $p) {
        if (isset($mapa[$p]) && $mapa[$p] !== $p) {
            $aplicados[] = [$p, $mapa[$p]];
            $palabras[$i] = $mapa[$p];
        }
    }
    return [$palabras, $aplicados];
}

/** Rasgos de una lista de palabras: cada palabra completa y sus trigramas de caracteres. */
function asistente_rasgos(array $palabras): array
{
    $rasgos = [];
    foreach ($palabras as $p) {
        $rasgos['p:' . $p] = ($rasgos['p:' . $p] ?? 0) + 1;
        $marcada = '#' . $p . '#';
        for ($i = 0, $n = strlen($marcada) - 2; $i < $n; $i++) {
            $t = 't:' . substr($marcada, $i, 3);
            $rasgos[$t] = ($rasgos[$t] ?? 0) + 1;
        }
    }
    return $rasgos;
}

/** Vector TF-IDF normalizado (largo 1). Un rasgo que no aparece en el conocimiento recibe el IDF más alto. */
function asistente_vector(array $rasgos, array $idf, float $idf_desconocido): array
{
    $vector = [];
    $suma = 0.0;
    foreach ($rasgos as $rasgo => $tf) {
        $peso = (1 + log($tf)) * ($idf[$rasgo] ?? $idf_desconocido) * (str_starts_with($rasgo, 't:') ? ASISTENTE_PESO_TRIGRAMAS : 1.0);
        $vector[$rasgo] = $peso;
        $suma += $peso * $peso;
    }
    $norma = sqrt($suma);
    if ($norma > 0) {
        foreach ($vector as $rasgo => $peso) {
            $vector[$rasgo] = $peso / $norma;
        }
    }
    return $vector;
}

/** Producto punto de dos vectores ya normalizados = similitud coseno. */
function asistente_coseno(array $a, array $b): float
{
    if (count($a) > count($b)) {
        [$a, $b] = [$b, $a];
    }
    $suma = 0.0;
    foreach ($a as $rasgo => $peso) {
        if (isset($b[$rasgo])) {
            $suma += $peso * $b[$rasgo];
        }
    }
    return $suma;
}

/**
 * Índice del conocimiento: cada frase de ejemplo (y el título de cada intención)
 * convertida en vector, el IDF de cada rasgo y el vocabulario conocido.
 */
// -- Aquí el bot «estudia»: convierte todas las frases de ejemplo en números (TF-IDF) para poder compararlas.
function asistente_indice(): array
{
    static $indice = null;
    if ($indice !== null) {
        return $indice;
    }
    $conocimiento = asistente_conocimiento();
    $documentos = [];
    $vocabulario = [];
    foreach ($conocimiento['intenciones'] as $id => $intencion) {
        foreach (array_merge([$intencion['titulo']], $intencion['frases']) as $frase) {
            [$texto] = asistente_enmascarar(asistente_normalizar($frase));
            [$texto] = asistente_expresiones($texto);
            $palabras = asistente_sin_vacias($texto);
            foreach ($palabras as $p) {
                $vocabulario[$p] = true;
            }
            [$palabras] = asistente_sinonimos($palabras);
            $palabras = asistente_generalizar($palabras);
            if ($palabras) {
                $documentos[] = ['intencion' => $id, 'frase' => $frase, 'rasgos' => asistente_rasgos($palabras)];
            }
        }
    }
    foreach ($conocimiento['sinonimos'] as $principal => $variantes) {
        foreach (array_merge([$principal], $variantes) as $p) {
            $vocabulario[$p] = true;
        }
    }
    foreach (array_keys(asistente_comunas()) as $comuna) {
        foreach (explode(' ', asistente_normalizar($comuna)) as $p) {
            $vocabulario[$p] = true;
        }
    }
    $frecuencia = [];
    foreach ($documentos as $d) {
        foreach ($d['rasgos'] as $rasgo => $_) {
            $frecuencia[$rasgo] = ($frecuencia[$rasgo] ?? 0) + 1;
        }
    }
    $total = count($documentos);
    $idf = [];
    foreach ($frecuencia as $rasgo => $f) {
        $idf[$rasgo] = log(($total + 1) / ($f + 1)) + 1;
    }
    $idf_desconocido = log($total + 1) + 1;
    // Centroide de cada intención: el promedio de sus frases (clasificador de Rocchio).
    $centroides = [];
    foreach ($documentos as &$d) {
        $d['vector'] = asistente_vector($d['rasgos'], $idf, $idf_desconocido);
        unset($d['rasgos']);
        foreach ($d['vector'] as $rasgo => $peso) {
            $centroides[$d['intencion']][$rasgo] = ($centroides[$d['intencion']][$rasgo] ?? 0.0) + $peso;
        }
    }
    unset($d);
    foreach ($centroides as $id => $vector) {
        $norma = sqrt(array_sum(array_map(fn ($x) => $x * $x, $vector)));
        $centroides[$id] = array_map(fn ($x) => $x / $norma, $vector);
    }
    return $indice = ['documentos' => $documentos, 'centroides' => $centroides, 'idf' => $idf,
                      'idf_desconocido' => $idf_desconocido, 'vocabulario' => $vocabulario];
}

/** Corrige palabras desconocidas con la más parecida del vocabulario (distancia de Levenshtein). */
// -- Corrijo los errores de tipeo: cambio una palabra desconocida por la más parecida que el bot sí conoce.
function asistente_corregir(array $palabras): array
{
    $vocabulario = asistente_indice()['vocabulario'];
    $correcciones = [];
    foreach ($palabras as $i => $p) {
        if (isset($vocabulario[$p]) || strlen($p) < 4 || ctype_digit($p)) {
            continue;
        }
        $maximo = strlen($p) >= 7 ? 2 : 1;
        $mejor = null;
        $distancia = $maximo + 1;
        foreach ($vocabulario as $conocida => $_) {
            if (abs(strlen($conocida) - strlen($p)) > $maximo) {
                continue;
            }
            $d = levenshtein($p, (string) $conocida);
            if ($d < $distancia) {
                [$distancia, $mejor] = [$d, (string) $conocida];
            }
        }
        if ($mejor !== null) {
            $correcciones[] = [$p, $mejor];
            $palabras[$i] = $mejor;
        }
    }
    return [$palabras, $correcciones];
}

/**
 * Intenciones ordenadas de la más parecida a la menos. La similitud combina dos
 * clasificadores: el vecino más cercano (la frase de ejemplo más parecida) y el
 * centroide de la intención (el promedio de todas sus frases). El primero acierta
 * con preguntas muy parecidas a un ejemplo; el segundo evita que una frase corta
 * se lleve preguntas que en conjunto apuntan a otro tema.
 */
// -- Aquí decide de qué tema es la pregunta: busca las frases de ejemplo más parecidas (similitud coseno).
function asistente_clasificar(array $palabras): array
{
    $indice = asistente_indice();
    $consulta = asistente_vector(asistente_rasgos($palabras), $indice['idf'], $indice['idf_desconocido']);
    $mejores = [];
    foreach ($indice['documentos'] as $d) {
        $similitud = asistente_coseno($consulta, $d['vector']);
        if ($similitud > ($mejores[$d['intencion']]['vecino'] ?? -1.0)) {
            $mejores[$d['intencion']] = ['intencion' => $d['intencion'], 'vecino' => $similitud, 'frase' => $d['frase']];
        }
    }
    foreach ($mejores as $id => &$m) {
        $m['centroide'] = asistente_coseno($consulta, $indice['centroides'][$id]);
        $m['similitud'] = ASISTENTE_PESO_VECINO * $m['vecino'] + (1 - ASISTENTE_PESO_VECINO) * $m['centroide'];
    }
    unset($m);
    usort($mejores, fn ($a, $b) => $b['similitud'] <=> $a['similitud']);
    return $mejores;
}

/** Comunas conocidas con su centro aproximado, más las de los puntos de acopio. */
function asistente_comunas(): array
{
    static $comunas = null;
    if ($comunas === null) {
        $comunas = asistente_conocimiento()['comunas'];
        try {
            foreach (bd_filas('SELECT comuna, AVG(latitud) AS lat, AVG(longitud) AS lng FROM punto_acopio GROUP BY comuna') as $c) {
                $comunas[$c['comuna']] ??= [(float) $c['lat'], (float) $c['lng']];
            }
        } catch (Throwable) {
            // sin base de datos sirven las comunas del archivo de conocimiento
        }
    }
    return $comunas;
}

/** Reemplaza códigos y comunas por su tipo ("certificado", "sticker", "comuna") y devuelve los datos encontrados. */
function asistente_enmascarar(string $normalizado): array
{
    $entidades = [];
    if (preg_match('/\brti\s*c\s*([a-hj-np-z2-9]{8})\b/', $normalizado, $m)) {
        $entidades['certificado'] = 'RTI-C-' . strtoupper($m[1]);
        $normalizado = str_replace($m[0], 'certificado', $normalizado);
    }
    if (preg_match('/\brti\s*p\s*([a-hj-np-z2-9]{8})\b/', $normalizado, $m)) {
        $entidades['pasaporte'] = 'RTI-P-' . strtoupper($m[1]);
        $normalizado = str_replace($m[0], 'pasaporte', $normalizado);
    }
    if (preg_match('/\brti\s*st\s*([a-hj-np-z2-9]{8})\b/', $normalizado, $m)) {
        $entidades['sticker'] = 'RTI-ST-' . strtoupper($m[1]);
        $normalizado = str_replace($m[0], 'sticker', $normalizado);
    }
    $comunas = array_keys(asistente_comunas());
    usort($comunas, fn ($a, $b) => strlen($b) <=> strlen($a));
    foreach ($comunas as $comuna) {
        $patron = '/\b' . preg_quote(asistente_normalizar($comuna), '/') . '\b/';
        if (preg_match($patron, $normalizado)) {
            $entidades['comuna'] = $comuna;
            $normalizado = preg_replace($patron, 'comuna', $normalizado, 1) ?? $normalizado;
            break;
        }
    }
    return [$normalizado, $entidades];
}

/** Expresiones de varias palabras que significan una sola cosa: "no prende" → "averiado". Las más largas primero. */
function asistente_expresiones(string $texto): array
{
    static $lista = null;
    if ($lista === null) {
        $lista = asistente_conocimiento()['expresiones'] ?? [];
        uksort($lista, fn ($a, $b) => strlen($b) <=> strlen($a));
    }
    $aplicadas = [];
    foreach ($lista as $expresion => $reemplazo) {
        $patron = '/\b' . preg_quote($expresion, '/') . '\b/';
        if (preg_match($patron, $texto)) {
            $texto = preg_replace($patron, $reemplazo, $texto) ?? $texto;
            $aplicadas[] = [$expresion, $reemplazo];
        }
    }
    return [$texto, $aplicadas];
}

/** Los tipos de equipo se generalizan a "equipo": el tema no depende del tipo, que queda como dato aparte. */
function asistente_generalizar(array $palabras): array
{
    $tipos = ['computador', 'celular', 'tablet', 'pantalla', 'audio', 'periferico', 'cable'];
    return array_map(fn ($p) => in_array($p, $tipos, true) ? 'equipo' : $p, $palabras);
}

/** Datos concretos de la pregunta: códigos, comuna, tipo y estado del equipo, cantidad. */
function asistente_entidades(string $original, string $normalizado, array $palabras): array
{
    $entidades = [];
    if (preg_match('/RTI[\s\-_]*C[\s\-_]*([A-HJ-NP-Z2-9]{8})(?![A-Z0-9])/i', $original, $m)) {
        $entidades['certificado'] = 'RTI-C-' . strtoupper($m[1]);
    }
    if (preg_match('/RTI[\s\-_]*P[\s\-_]*([A-HJ-NP-Z2-9]{8})(?![A-Z0-9])/i', $original, $m)) {
        $entidades['pasaporte'] = 'RTI-P-' . strtoupper($m[1]);
    }
    if (preg_match('/RTI[\s\-_]*ST[\s\-_]*([A-HJ-NP-Z2-9]{8})(?![A-Z0-9])/i', $original, $m)) {
        $entidades['sticker'] = 'RTI-ST-' . strtoupper($m[1]);
    }

    // Comuna: primero los nombres más largos ("Estación Central" antes que "Santiago").
    $comunas = array_keys(asistente_comunas());
    usort($comunas, fn ($a, $b) => strlen($b) <=> strlen($a));
    foreach ($comunas as $comuna) {
        if (preg_match('/\b' . preg_quote(asistente_normalizar($comuna), '/') . '\b/', $normalizado)) {
            $entidades['comuna'] = $comuna;
            break;
        }
    }

    $categorias = ['computador' => 'Computador', 'celular' => 'Celular o tablet', 'tablet' => 'Celular o tablet', 'pantalla' => 'Pantalla',
                   'audio' => 'Audio', 'periferico' => 'Periférico', 'cable' => 'Cables'];
    foreach ($palabras as $p) {
        if (isset($categorias[$p])) {
            $entidades['categoria'] = $categorias[$p];
            break;
        }
    }

    if (preg_match('/\b(no sirve para nada|chatarra|quemad[oa]|destruid[oa]|muert[oa]|inservible|para reciclar|solo reciclaje|hecho pedazos)\b/', $normalizado)) {
        $entidades['estado'] = 'solo_reciclaje';
    } elseif (preg_match('/\b(no (funciona|prende|enciende|anda|sirve|carga)|mal[oa]|rot[oa]|falla|fallando|danad[oa]|reparar|arreglar|quebrad[oa]|trizad[oa]|lent[oa])\b/', $normalizado)) {
        $entidades['estado'] = 'se_puede_reparar';
    } elseif (preg_match('/\b(funciona|funcionando|sirve|buen[oa]?|nuev[oa]|perfect[oa]|anda bien|impecable|operativ[oa]|prende)\b/', $normalizado)) {
        $entidades['estado'] = 'funciona';
    }

    if (!isset($entidades['certificado']) && preg_match('/\b(\d{1,4})\b/', $normalizado, $m)) {
        $entidades['cantidad'] = (int) $m[1];
    }
    return $entidades;
}

/**
 * Entiende un mensaje: lo procesa paso a paso y elige la intención.
 * $contexto es el tema anterior: ['intencion' => …, 'entidades' => […]].
 */
// -- Este es el proceso completo para entender una pregunta: limpiar, corregir, buscar el tema y sacar los datos (comuna, equipo, código).
function asistente_entender(string $mensaje, array $contexto = []): array
{
    $normalizado = asistente_normalizar($mensaje);
    // Enmascarado de entidades: "notebook en Maipú" se clasifica como "equipo en comuna"; el dato concreto se guarda aparte.
    [$enmascarado, $entidades_texto] = asistente_enmascarar($normalizado);
    [$expresado, $expresiones] = asistente_expresiones($enmascarado);
    [$corregidas, $correcciones] = asistente_corregir(asistente_sin_vacias($expresado));
    [$canonicas, $sinonimos] = asistente_sinonimos($corregidas);
    $sinonimos = array_merge($expresiones, $sinonimos);
    // Las entidades se buscan en el texto ya corregido, para que un error de tipeo no las esconda.
    $corregido = $enmascarado;
    foreach ($correcciones as [$mal, $bien]) {
        $corregido = preg_replace('/\b' . preg_quote($mal, '/') . '\b/', $bien, $corregido) ?? $corregido;
    }
    $entidades = $entidades_texto + asistente_entidades($mensaje, $corregido, $canonicas);
    $palabras = asistente_generalizar($canonicas);

    $ranking = $palabras ? asistente_clasificar($palabras) : [];
    $mejor = $ranking[0] ?? ['intencion' => null, 'similitud' => 0.0, 'frase' => null];
    $intencion = $mejor['similitud'] >= ASISTENTE_POSIBLE ? $mejor['intencion'] : null;
    $origen = 'similitud';
    // Temas que no son de RenuevaTI (chistes, fútbol, cuentas): se reconocen para no responder cualquier cosa.
    if ($intencion !== null && !empty(asistente_conocimiento()['intenciones'][$intencion]['fuera'])) {
        [$intencion, $origen] = [null, 'fuera_de_tema'];
    }

    // Las entidades mandan sobre la similitud: un código de certificado o de pasaporte siempre se verifica.
    if (isset($entidades['certificado'])) {
        [$intencion, $origen] = ['certificado', 'entidad'];
    } elseif (isset($entidades['pasaporte'])) {
        [$intencion, $origen] = ['pasaporte', 'entidad'];
    } elseif (isset($entidades['sticker'])) {
        [$intencion, $origen] = ['mis_equipos', 'entidad'];
    }

    // Seguimiento del tema anterior: "¿y en Maipú?", "¿y si no funciona?", "¿y un celular?".
    $temas = ['donde' => ['comuna'], 'horario' => ['comuna'], 'cuantos_puntos' => ['categoria', 'estado'], 'empresa' => ['cantidad']];
    $previa = $contexto['intencion'] ?? null;
    if ($origen === 'similitud' && $previa && isset($temas[$previa])) {
        $nuevas = array_intersect_key($entidades, array_flip($temas[$previa]));
        $explicito = preg_match('/^(y|e|ademas|tambien|entonces)\b/', $normalizado) === 1;
        if ($nuevas && ($explicito || $intencion === null || $mejor['similitud'] < ASISTENTE_SEGURO || $intencion === $previa)) {
            $intencion = $previa;
            $entidades += array_intersect_key($contexto['entidades'] ?? [], array_flip($temas[$previa]));
            $origen = 'contexto';
        }
    }
    // Una comuna sola ("Maipú") se entiende como búsqueda de puntos de acopio.
    if ($intencion === null && isset($entidades['comuna'])) {
        [$intencion, $origen] = ['donde', 'entidad'];
    }

    return [
        'mensaje' => $mensaje,
        'normalizado' => $normalizado,
        'palabras' => $palabras,
        'correcciones' => $correcciones,
        'sinonimos' => $sinonimos,
        'entidades' => $entidades,
        'intencion' => $intencion,
        'similitud' => (float) $mejor['similitud'],
        'origen' => $origen,
        'ranking' => array_slice($ranking, 0, 4),
        'previa' => $previa,
    ];
}

/**
 * Responde un mensaje de la persona. Usa y actualiza el tema de la conversación
 * guardado en la sesión. $ubicacion = [latitud, longitud] si la persona la compartió.
 */
// -- Lo que se llama desde la API: entiende la pregunta, arma la respuesta y recuerda el tema de la conversación.
function asistente_responder(string $mensaje, ?array $ubicacion = null): array
{
    $inicio = microtime(true);
    $contexto = $_SESSION['asistente'] ?? [];
    if (($contexto['momento'] ?? 0) < time() - ASISTENTE_CONTEXTO_SEG) {
        $contexto = [];
    }
    $e = asistente_entender($mensaje, $contexto);
    if ($ubicacion !== null) {
        $e['intencion'] = in_array($e['intencion'], ['donde', 'horario'], true) ? $e['intencion'] : 'donde';
        $e['entidades']['ubicacion'] = $ubicacion;
        $e['origen'] = 'ubicacion';
    }

    $respuesta = asistente_contestar($e);

    // Se recuerda solo el tema y los datos del equipo o la comuna, nunca el texto escrito.
    if ($e['intencion'] && !in_array($e['intencion'], ['saludo', 'gracias', 'despedida'], true)) {
        $_SESSION['asistente'] = [
            'intencion' => $e['intencion'],
            'entidades' => array_intersect_key($e['entidades'], array_flip(['comuna', 'categoria', 'estado', 'cantidad'])),
            'momento' => time(),
        ];
    }
    $respuesta['analisis'] = asistente_analisis($e, $respuesta['fuente'] ?? null, (microtime(true) - $inicio) * 1000);
    unset($respuesta['fuente']);
    return $respuesta;
}

/** Arma la respuesta para la intención entendida. */
// -- Arma la respuesta del tema: el texto, los botones y las sugerencias.
function asistente_contestar(array $e): array
{
    $intenciones = asistente_conocimiento()['intenciones'];
    if ($e['intencion'] === null || !isset($intenciones[$e['intencion']])) {
        return asistente_no_entendi($e);
    }
    $intencion = $intenciones[$e['intencion']];
    $r = [
        'texto' => [],
        'acciones' => $intencion['acciones'] ?? [],
        'sugerencias' => $intencion['sugerencias'] ?? [],
    ];
    if (isset($intencion['faq'])) {
        $r['texto'][] = preguntas_frecuentes()[$intencion['faq']]['respuesta'] ?? '';
    } elseif (isset($intencion['respuesta'])) {
        // Una lista de listas son variantes: se elige una al azar para que la charla suene natural.
        $texto = $intencion['respuesta'];
        $r['texto'] = is_array($texto[0]) ? $texto[array_rand($texto)] : $texto;
    }
    if (isset($intencion['habilidad'])) {
        $r = asistente_habilidad($intencion['habilidad'], $e, $r);
    }
    // Con una similitud media, se dice qué se entendió y se ofrecen otras opciones.
    if ($e['origen'] === 'similitud' && $e['similitud'] < ASISTENTE_SEGURO) {
        array_unshift($r['texto'], 'Creo que preguntas por «' . $intencion['titulo'] . '».');
        $otras = array_map(fn ($x) => $intenciones[$x['intencion']]['titulo'],
            array_filter(array_slice($e['ranking'], 1, 3), fn ($x) => $x['similitud'] >= 0.12 && empty($intenciones[$x['intencion']]['fuera'])));
        $r['sugerencias'] = array_values(array_unique(array_merge($otras, $r['sugerencias'])));
    }
    $r['texto'] = array_map('asistente_reemplazar', array_values(array_filter($r['texto'], fn ($t) => $t !== '')));
    $r['acciones'] = asistente_acciones($r['acciones']);
    $r['sugerencias'] = array_slice(array_values(array_unique($r['sugerencias'])), 0, 3);
    return $r;
}

function asistente_no_entendi(array $e): array
{
    $intenciones = asistente_conocimiento()['intenciones'];
    if ($e['origen'] === 'fuera_de_tema') {
        return [
            'texto' => ['De eso no sé: solo sé de RenuevaTI y de cómo darle una segunda vida a tus equipos.', '¿Te ayudo con algo de eso?'],
            'acciones' => [],
            'sugerencias' => ['¿Cómo funciona?', '¿Dónde dejo mi equipo?', '¿Cuántos puntos me dan por un notebook?'],
        ];
    }
    $parecidas = array_map(fn ($x) => $intenciones[$x['intencion']]['titulo'],
        array_filter(array_slice($e['ranking'], 0, 3), fn ($x) => $x['similitud'] >= 0.10 && empty($intenciones[$x['intencion']]['fuera'])));
    return [
        'texto' => [$e['palabras'] ? 'No estoy seguro de haber entendido tu pregunta.' : 'Escríbeme tu pregunta con tus palabras.',
                    $parecidas ? '¿Quisiste preguntar alguna de estas?' : 'Prueba con otras palabras o escríbenos y te responde una persona.'],
        'acciones' => asistente_acciones([['Escribir a una persona', 'contacto.php']]),
        'sugerencias' => $parecidas ?: ['¿Cómo funciona?', '¿Dónde dejo mi equipo?', '¿Qué equipos reciben?'],
    ];
}

/** Reemplaza los valores que cambian con la configuración: {umbral_empresa}, {correo_contacto}, etc. */
function asistente_reemplazar(string $texto): string
{
    return strtr($texto, [
        '{umbral_empresa}' => parametro('umbral_empresa', '20'),
        '{parte_persona}' => parametro('parte_persona', '25'),
        '{valor_punto}' => parametro('valor_punto', '10'),
        '{nivel_retiro}' => parametro('nivel_retiro', '80'),
        '{dias_sin_retiro}' => parametro('dias_sin_retiro', '14'),
        '{correo_contacto}' => (string) config('correo.contacto'),
        '{recuperar_minutos}' => (string) config('seguridad.recuperar_minutos', 30),
    ]);
}

/** Convierte [texto, ruta] en enlaces del sitio; ['texto', 'tipo' => 'ubicacion'] es un botón especial. */
function asistente_acciones(array $acciones): array
{
    $salida = [];
    foreach ($acciones as $a) {
        if (isset($a['tipo'])) {
            $salida[] = $a;
        } else {
            [$texto, $ruta] = $a;
            $salida[] = ['texto' => $texto, 'url' => str_starts_with($ruta, '#') ? url('') . $ruta : url($ruta)];
        }
    }
    return $salida;
}

// ---------------------------------------------------------------------------
// Habilidades: respuestas que consultan la base de datos
// ---------------------------------------------------------------------------

// -- Las habilidades: respuestas que consultan la base de datos (verificar un certificado, el punto más cercano, cuántos puntos da un equipo…).
function asistente_habilidad(string $habilidad, array $e, array $r): array
{
    return match ($habilidad) {
        'certificado'   => asistente_h_certificado($e, $r),
        'pasaporte'     => asistente_h_pasaporte($e, $r),
        'puntos_acopio' => asistente_h_puntos_acopio($e, $r),
        'puntos_equipo' => asistente_h_puntos_equipo($e, $r),
        'recompensas'   => asistente_h_recompensas($r),
        'empresa'       => asistente_h_empresa($e, $r),
        'mis_equipos'   => asistente_h_mis_equipos($e, $r),
        'retiro_tacho'  => asistente_h_retiro_tacho($r),
        'impacto'       => asistente_h_impacto($r),
        'metodos'       => asistente_h_metodos($r),
        'comunidad'     => asistente_h_comunidad($e, $r),
        'hora'          => asistente_h_hora($r),
        'estados'       => asistente_h_estados($e, $r),
        default         => $r,
    };
}

/** Explica un estado del equipo («¿qué significa En traslado?») con las mismas palabras de la página de Ayuda. */
function asistente_h_estados(array $e, array $r): array
{
    $estados = estados_para_dueno(true, umbral_retiro());
    // Cómo lo nombra la persona: tal como lo ve en su cuenta (un equipo retenido se ve «En revisión»).
    $nombres = [];
    foreach (array_keys($estados) as $estado) {
        $nombres[asistente_normalizar(estado_texto($estado))] = $estado;
    }
    $nombres['revision'] = 'retenido';
    $nombres['diagnostico'] = 'por_diagnosticar';
    $nombres['traslado'] = 'en_traslado';
    uksort($nombres, fn ($a, $b) => strlen($b) <=> strlen($a));   // «no recibido» antes que «recibido»
    $elegido = null;
    foreach ($nombres as $nombre => $estado) {
        if (preg_match('/\b' . preg_quote($nombre, '/') . '\b/', $e['normalizado'])) {
            $elegido = $estado;
            break;
        }
    }
    if ($elegido !== null) {
        [$pasa, $hacer] = $estados[$elegido];
        $r['texto'] = ['**' . estado_texto($elegido) . '**: ' . $pasa, $hacer === 'Nada.' ? 'No tienes que hacer nada.' : 'Qué hacer: ' . $hacer];
    } else {
        $camino = ['declarado', 'en_punto_acopio', 'en_traslado', 'recibido', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'con_destino', 'finalizado'];
        $r['texto'] = ['Tu equipo pasa por estos estados: ' . implode(' → ', array_map('estado_texto', $camino)) . '.',
                       'Pregúntame por cualquiera, por ejemplo: «¿qué significa Por diagnosticar?».'];
    }
    $r['acciones'][] = ['Ver mis entregas', 'usuario/entregas.php'];
    return $r;
}

/** Verifica un certificado por su código, incluida su firma digital. */
function asistente_h_certificado(array $e, array $r): array
{
    $codigo = $e['entidades']['certificado'] ?? null;
    if ($codigo === null) {
        $r['texto'][] = 'Si me escribes el código (empieza con RTI-C-), lo reviso ahora mismo.';
        return $r;
    }
    if (limite_superado('verificar_certificado', 30, 300)) {
        $r['texto'] = ['Revisaste muchos códigos seguidos. Espera unos minutos y vuelve a intentarlo.'];
        return $r;
    }
    limite_anotar('verificar_certificado');
    $r['fuente'] = 'Busqué el código en la base y comprobé su firma digital (ECDSA P-256 con SHA-256).';
    $c = certificado_publico($codigo);
    if (!$c) {
        $r['tarjeta'] = ['estado' => 'error', 'titulo' => 'No encontré ese certificado', 'filas' => [['Código', $codigo]]];
        $r['texto'] = ['Revisa que esté bien escrito: los códigos no usan el número 0, la letra O, el número 1 ni la letra I.'];
        return $r;
    }
    if (certificado_firma_estado($codigo)['estado'] !== 'valida') {
        $r['tarjeta'] = ['estado' => 'alerta', 'titulo' => 'No podemos confirmarlo', 'filas' => [['Código', $codigo]]];
        $r['texto'] = ['Existe un certificado con ese código, pero sus datos ya no coinciden con su firma digital: pudo ser modificado. No lo consideres válido y escríbenos para revisarlo.'];
        $r['acciones'] = [['Escribir a una persona', 'contacto.php']];
        return $r;
    }
    $r['tarjeta'] = ['estado' => 'ok', 'titulo' => 'Certificado válido', 'filas' => [
        ['Código', $codigo],
        ['Equipo', trim($c['categoria'] . ' ' . ($c['marca_modelo'] ?? ''))],
        ['Borrado el', fecha_cl($c['borrado_en'])],
        ['Método NIST', metodos_borrado()[$c['metodo']][0] ?? $c['metodo']],
        ['Firma digital', 'Válida (ECDSA P-256)'],
    ]];
    $r['texto'] = ['Lo revisé: **el certificado es auténtico** y su firma digital calza con sus datos.'];
    $r['acciones'] = [['Ver el certificado completo', 'verificar.php?codigo=' . $codigo]];
    return $r;
}

/** Verifica un pasaporte digital por su código: firma, anclaje en el registro encadenado y certificado. */
function asistente_h_pasaporte(array $e, array $r): array
{
    $codigo = $e['entidades']['pasaporte'] ?? null;
    if ($codigo === null) {
        $r['texto'][] = 'Si me escribes el código de la etiqueta (empieza con RTI-P-), lo reviso ahora mismo.';
        return $r;
    }
    if (limite_superado('verificar_pasaporte', 30, 300)) {
        $r['texto'] = ['Revisaste muchos códigos seguidos. Espera unos minutos y vuelve a intentarlo.'];
        return $r;
    }
    limite_anotar('verificar_pasaporte');
    $r['fuente'] = 'Busqué el código en la base, comprobé su firma digital (ECDSA P-256) y su anclaje en el registro encadenado (SHA-256).';
    $v = pasaporte_verificar($codigo);
    if ($v['estado'] === 'no_existe') {
        $r['tarjeta'] = ['estado' => 'error', 'titulo' => 'No encontré ese pasaporte', 'filas' => [['Código', $codigo]]];
        $r['texto'] = ['Revisa que esté bien escrito: los códigos no usan el número 0, la letra O, el número 1 ni la letra I.'];
        return $r;
    }
    if ($v['estado'] === 'en_preparacion') {
        $r['tarjeta'] = ['estado' => 'alerta', 'titulo' => 'En preparación', 'filas' => [['Código', $codigo]]];
        $r['texto'] = ['Ese equipo todavía está en RenuevaTI: su pasaporte se firma el día que sale.'];
        return $r;
    }
    if ($v['estado'] !== 'valido') {
        $r['tarjeta'] = ['estado' => 'alerta', 'titulo' => 'No podemos confirmarlo', 'filas' => [['Código', $codigo]]];
        $r['texto'] = ['Ese pasaporte existe, pero algo de su historia ya no coincide con lo que RenuevaTI firmó y ancló. No lo consideres válido y escríbenos para revisarlo.'];
        $r['acciones'] = [['Ver qué no calza', 'pasaporte.php?codigo=' . $codigo], ['Escribir a una persona', 'contacto.php']];
        return $r;
    }
    $p = $v['datos'];
    $r['tarjeta'] = ['estado' => 'ok', 'titulo' => 'Historia verificada', 'filas' => [
        ['Código', $codigo],
        ['Equipo', trim($p['categoria'] . ' ' . ($p['marca_modelo'] ?? ''))],
        ['Datos', match (pasaporte_datos_estado($p)) {
            'borrados' => 'Borrados (' . (metodos_borrado()[$p['borrado_metodo']][0] ?? $p['borrado_metodo']) . ', NIST SP 800-88)',
            'sin_datos' => 'Revisado: no tenía',
            'no_guarda' => 'No guarda datos',
            default => 'Sin información',
        }],
        ['Salida', ucfirst((string) $p['salida']) . ' el ' . fecha_cl($p['salida_en'])],
        ['Firma digital', 'Válida (ECDSA P-256)'],
        ['Registro', isset($v['anclaje']['secuencia']) ? 'Movimiento N° ' . numero_cl($v['anclaje']['secuencia']) . ' de la cadena' : 'Anclándose'],
    ]];
    $r['texto'] = ['Lo revisé: **su historia es auténtica**. La firma digital calza con sus datos y su huella sigue anclada en el registro encadenado.'];
    $r['acciones'] = [['Ver el pasaporte completo', 'pasaporte.php?codigo=' . $codigo]];
    return $r;
}

/** Puntos de acopio: el más cercano a la persona, los de su comuna o el resumen de todos. */
function asistente_h_puntos_acopio(array $e, array $r): array
{
    $puntos = puntos_acopio_activos();
    $r['acciones'] = [['Ver el mapa de puntos', 'puntos-acopio.php']];
    if (!$puntos) {
        $r['texto'] = ['Por ahora no hay puntos de acopio activos. Escríbenos y te contamos cómo entregar tu equipo.'];
        return $r;
    }
    $horario = $e['intencion'] === 'horario';
    $item = fn (array $p, ?float $km = null): array => [
        'titulo' => $p['nombre'],
        'detalle' => $p['direccion'] . ', ' . $p['comuna'],
        'extra' => $p['horario'] . ($km !== null ? ' · a ' . asistente_distancia($km) : ''),
    ];
    $ubicacion = $e['entidades']['ubicacion'] ?? null;
    $comuna = $e['entidades']['comuna'] ?? null;

    if ($ubicacion !== null) {
        foreach ($puntos as &$p) {
            $p['km'] = distancia_km($ubicacion[0], $ubicacion[1], (float) $p['latitud'], (float) $p['longitud']);
        }
        unset($p);
        usort($puntos, fn ($a, $b) => $a['km'] <=> $b['km']);
        $cerca = $puntos[0];
        $r['texto'] = ['El punto más cercano a ti es **' . $cerca['nombre'] . '**, a ' . asistente_distancia($cerca['km']) . ' en línea recta.'
            . ($horario ? ' Su horario es ' . $cerca['horario'] . '.' : '')];
        $r['lista'] = array_map(fn ($p) => $item($p, $p['km']), array_slice($puntos, 0, 2));
        $r['fuente'] = 'Calculé la distancia a los ' . count($puntos) . ' puntos con la fórmula de Haversine (no guardo tu ubicación).';
        return $r;
    }
    if ($comuna !== null) {
        $en_comuna = array_values(array_filter($puntos, fn ($p) => asistente_normalizar($p['comuna']) === asistente_normalizar($comuna)));
        if ($en_comuna) {
            $r['texto'] = [count($en_comuna) === 1
                ? 'En ' . $comuna . ' está **' . $en_comuna[0]['nombre'] . '**' . ($horario ? ', que atiende ' . $en_comuna[0]['horario'] . '.' : '.')
                : 'En ' . $comuna . ' hay ' . count($en_comuna) . ' puntos de acopio:'];
            $r['lista'] = array_map(fn ($p) => $item($p), $en_comuna);
            $r['fuente'] = 'Busqué los puntos de acopio activos de ' . $comuna . '.';
            return $r;
        }
        $centro = asistente_comunas()[$comuna] ?? null;
        if ($centro !== null) {
            foreach ($puntos as &$p) {
                $p['km'] = distancia_km($centro[0], $centro[1], (float) $p['latitud'], (float) $p['longitud']);
            }
            unset($p);
            usort($puntos, fn ($a, $b) => $a['km'] <=> $b['km']);
            $r['texto'] = ['En ' . $comuna . ' todavía no hay un punto de acopio. El más cercano es **' . $puntos[0]['nombre'] . '**, en '
                . $puntos[0]['comuna'] . ', a ' . asistente_distancia($puntos[0]['km']) . '.'];
            $r['lista'] = array_map(fn ($p) => $item($p, $p['km']), array_slice($puntos, 0, 2));
            $r['fuente'] = 'Calculé la distancia desde el centro de ' . $comuna . ' a cada punto con la fórmula de Haversine.';
            return $r;
        }
    }
    $comunas = array_values(array_unique(array_column($puntos, 'comuna')));
    $r['texto'] = ['Tenemos ' . count($puntos) . ' puntos de acopio en ' . asistente_enumerar($comunas) . '.'
        . ($horario ? ' Cada uno tiene su propio horario.' : ''),
        '¿En qué comuna estás? También puedo buscar el más cercano a tu ubicación.'];
    array_unshift($r['acciones'], ['Usar mi ubicación', 'tipo' => 'ubicacion']);
    $r['sugerencias'] = ['Puntos en Maipú', '¿Y en Providencia?'];
    $r['fuente'] = 'Consulté los puntos de acopio activos.';
    return $r;
}

/** Cuántos puntos da un equipo según la tabla de puntos que mantiene el administrador. */
function asistente_h_puntos_equipo(array $e, array $r): array
{
    $categoria = $e['entidades']['categoria'] ?? null;
    $estado = $e['entidades']['estado'] ?? null;
    $eco = eco_parametros();
    $r['fuente'] = 'Consulté la tabla de puntos que mantiene el administrador.';
    if ($categoria === null) {
        $ejemplos = array_map(fn ($f) => $f['nombre'] . ': desde ' . numero_cl((int) $f['maximo']) . ' puntos si funciona', puntos_por_categoria(3));
        $r['texto'] = ['Recibes el **' . $eco['parte'] . ' % de lo que vale** tu equipo, con un mínimo según su tipo y su estado.' . ($ejemplos ? ' Por ejemplo, ' . mb_strtolower(asistente_enumerar($ejemplos)) . '.' : '') . ' Cada punto vale $' . numero_cl($eco['valor_punto']) . '.',
                       '¿Qué equipo quieres entregar? Por ejemplo: un notebook, un celular o una pantalla.'];
        $r['sugerencias'] = ['¿Cuántos puntos por un celular?', '¿Y por una pantalla que no funciona?'];
        return $r;
    }
    $filas = [];
    foreach (bd_filas('SELECT tp.estado_equipo, tp.puntos, tp.por_kg FROM tabla_puntos tp JOIN categoria c ON c.id = tp.categoria_id WHERE c.nombre = ?', [$categoria]) as $f) {
        $filas[$f['estado_equipo']] = $f;
    }
    $nombres = ['Computador' => 'un computador', 'Celular o tablet' => 'un celular o tablet', 'Pantalla' => 'una pantalla',
                'Audio' => 'un equipo de audio', 'Periférico' => 'un periférico', 'Cables' => 'los cables', 'Otro' => 'otro equipo'];
    $nombre = $nombres[$categoria] ?? mb_strtolower($categoria);
    $estados = ['funciona' => 'funciona', 'se_puede_reparar' => 'se puede reparar', 'solo_reciclaje' => 'solo sirve para reciclaje'];
    if (!$filas) {
        $r['texto'] = ['Todavía no hay puntos definidos para ' . $nombre . '.'];
    } elseif (!empty(reset($filas)['por_kg'])) {
        $r['texto'] = [ucfirst($nombre) . ' se pagan por kilo: **' . numero_cl((int) reset($filas)['puntos']) . ' puntos por kilo**.'];
    } elseif ($estado !== null && isset($filas[$estado])) {
        $minimo = (int) $filas[$estado]['puntos'];
        $r['texto'] = [$estado === 'solo_reciclaje'
            ? 'Si ' . $nombre . ' ' . $estados[$estado] . ', suma **' . numero_cl($minimo) . ' puntos** ($' . numero_cl(puntos_a_pesos($minimo)) . ' en recompensas).'
            : 'Si ' . $nombre . ' ' . $estados[$estado] . ', suma **al menos ' . numero_cl($minimo) . ' puntos** ($' . numero_cl(puntos_a_pesos($minimo)) . ' en recompensas). Si vale más, recibes el ' . $eco['parte'] . ' % de su valor: por ejemplo, '
                . numero_cl(max($minimo, puntos_por_valor(150000))) . ' puntos por uno de $150.000.'];
    } else {
        $partes = [];
        foreach ($estados as $clave => $texto) {
            if (isset($filas[$clave])) {
                $partes[] = '**' . numero_cl((int) $filas[$clave]['puntos']) . '** si ' . $texto;
            }
        }
        $r['texto'] = [ucfirst($nombre) . ' suma al menos ' . asistente_enumerar($partes) . '. Si vale más, recibes el ' . $eco['parte'] . ' % de su valor, y cada punto vale $' . numero_cl($eco['valor_punto']) . '.'];
    }
    $r['texto'][] = 'El técnico confirma el estado al revisarlo. Suman solo las personas que eligen «Ganar puntos»: las donaciones y las empresas no suman.';
    $r['sugerencias'] = $estado === null ? ['¿Y si no funciona?', '¿En qué canjeo mis puntos?'] : ['¿En qué canjeo mis puntos?', '¿Cómo gano puntos?'];
    return $r;
}

function asistente_h_recompensas(array $r): array
{
    $recompensas = recompensas_activas(6);
    if ($recompensas) {
        $r['texto'][] = 'Estas son algunas de las que hay ahora:';
        $r['lista'] = array_map(fn ($x) => ['titulo' => $x['nombre'], 'extra' => numero_cl((int) $x['puntos']) . ' puntos'], $recompensas);
        $r['fuente'] = 'Consulté el catálogo de recompensas activas.';
    }
    return $r;
}

function asistente_h_empresa(array $e, array $r): array
{
    $cantidad = $e['entidades']['cantidad'] ?? null;
    $umbral = (int) parametro('umbral_empresa', '20');
    if ($cantidad !== null && $cantidad > 0) {
        $r['texto'] = [$cantidad >= $umbral
            ? 'Con ' . $cantidad . ' equipos **los retiramos en la dirección de tu empresa**: regístrala con su RUT, declara los equipos y propón una fecha de retiro.'
            : 'Con ' . $cantidad . ' equipos puedes llevarlos a cualquier punto de acopio: el retiro en tu dirección es desde ' . $umbral . ' equipos.',
            'Las empresas siempre donan y reciben un certificado de borrado por cada equipo.'];
        $r['fuente'] = 'Comparé la cantidad con el mínimo para retiro que fija el administrador (' . $umbral . ' equipos).';
    }
    return $r;
}

/** Equipos de quien está conectado (solo los suyos). */
function asistente_h_mis_equipos(array $e, array $r): array
{
    $actor = actor();
    if (!$actor || ($actor['tipo'] ?? '') !== 'usuario') {
        $r['texto'] = ['Para contarte cómo va tu equipo necesito que ingreses a tu cuenta: ahí veo tus entregas y te las resumo.'];
        $r['acciones'] = [['Ingresar a mi cuenta', 'cuenta/ingresar.php']];
        return $r;
    }
    $equipos = equipos_de_usuario((int) $actor['id'], 'todas', 50);
    if (isset($e['entidades']['sticker'])) {
        $equipos = array_values(array_filter($equipos, fn ($q) => $q['sticker'] === $e['entidades']['sticker']));
        if (!$equipos) {
            $r['texto'] = ['Ese sticker no está vinculado a ninguno de tus equipos.'];
            $r['acciones'] = [['Ver mis entregas', 'usuario/entregas.php']];
            return $r;
        }
    }
    if (!$equipos) {
        $r['texto'] = ['Todavía no has declarado equipos. Cuando lo hagas, aquí te cuento en qué va cada uno.'];
        $r['acciones'] = [['Declarar un equipo', 'usuario/nueva-entrega.php']];
        return $r;
    }
    $mostrar = array_slice($equipos, 0, 4);
    $r['texto'] = [count($equipos) === 1 ? 'Este es tu equipo:' : 'Estos son tus últimos equipos:'];
    $r['lista'] = array_map(fn ($q) => [
        'titulo' => equipo_nombre($q),
        'detalle' => equipo_estado_texto($q),
        'extra' => $q['certificado'] ? 'Certificado ' . $q['certificado'] : null,
    ], $mostrar);
    $r['acciones'] = [['Ver mis entregas', 'usuario/entregas.php']];
    $r['fuente'] = 'Consulté tus entregas. Solo veo las tuyas porque ingresaste a tu cuenta.';
    return $r;
}

function asistente_h_retiro_tacho(array $r): array
{
    $r['texto'] = [
        'Retiramos cada tacho cuando llega al **{nivel_retiro} %** de su capacidad o cuando pasan **{dias_sin_retiro} días** con equipos esperando, lo que ocurra primero.',
        'Algunos puntos tienen sensores que miden el nivel solos, y el sistema calcula el recorrido más corto del camión. Después de llegar a la planta, puedes seguir tu equipo desde tu cuenta.',
    ];
    $r['fuente'] = 'Usé el nivel y los días de retiro que fija el administrador.';
    return $r;
}

function asistente_h_impacto(array $r): array
{
    $c = impacto_cifras();
    $r['texto'] = ['Hasta hoy hemos recibido **' . numero_cl($c['recibidos']) . ' equipos** (' . numero_cl($c['kilos'], 1) . ' kg), emitido **'
        . numero_cl($c['certificados']) . ' certificados de borrado** y donado **' . numero_cl($c['donados']) . ' equipos**.'];
    $r['fuente'] = 'Conté los equipos, certificados y donaciones registrados en la base.';
    return $r;
}

/**
 * Pedidos de la comunidad que siguen abiertos: los de la comuna que se nombra o los que más lo necesitan. La primera
 * respuesta cambia según quién pregunta: quien quiere dar, quien quiere saber quién necesita, quien sigue su pedido
 * o quien pide (la pregunta frecuente).
 */
function asistente_h_comunidad(array $e, array $r): array
{
    $dijo = fn (string ...$palabras): bool => array_intersect($palabras, $e['palabras']) !== [];
    $propio = preg_match('/\b(mi|mis|nuestra|nuestro|necesitamos|como)\b/', $e['normalizado']) === 1;
    $pedidos = pedidos_lista(['publicado']);
    if ($dijo('sigo', 'seguir', 'seguimiento')) {
        $r['texto'] = ['Abre “Ayuda a la comunidad”, toca “Ya hice un pedido” y escribe el código que te llegó por correo (empieza con RTI-A-). Ahí ves cómo va y confirmas cada entrega.'];
        $r['acciones'] = [['Seguir mi pedido', 'seguir-pedido.php']];
        return $r;
    }
    $da = $dijo('donar', 'dono', 'regalar', 'ayudar', 'aportar', 'punto', 'puntos') || preg_match('/\bmi (equipo|note|compu|notebook|computador|celu|celular|tablet|pantalla|monitor)/', $e['normalizado']);
    if ($da && !$dijo('pedir', 'necesitar')) {
        $r['texto'] = ['Al declarar tu equipo elige **Donar** y a qué organización va. Si ya tienes puntos, también puedes **donarlos**: pagan las reparaciones de ese pedido. Te avisamos cuando llegue.'];
    } elseif ($dijo('necesitar', 'pedir') && !$propio && preg_match('/\b(que|quien|quienes|cual|cuales)\b/', $e['normalizado'])) {
        $r['texto'] = $pedidos ? [] : ['Por ahora no hay pedidos abiertos.'];
    }
    if (!$pedidos) {
        return $r;
    }
    $comuna = $e['entidades']['comuna'] ?? null;
    $categoria = $e['entidades']['categoria'] ?? null;
    $pedidos = array_values(array_filter($pedidos, fn ($p) => $categoria === null || array_filter($p['items'], fn ($i) => $i['categoria'] === $categoria && $i['faltan'] > 0))) ?: $pedidos;   // si nombra un tipo de equipo, quienes lo necesitan
    $en_comuna = $comuna === null ? [] : array_values(array_filter($pedidos, fn ($p) => asistente_normalizar($p['comuna']) === asistente_normalizar($comuna)));
    $r['texto'][] = $en_comuna ? 'Esto se necesita hoy en ' . $comuna . ':' : ($comuna !== null ? 'En ' . $comuna . ' no hay pedidos abiertos. Estos son los que más lo necesitan:' : 'Estos son los que más lo necesitan hoy:');
    $r['lista'] = array_map(fn ($p) => [
        'titulo' => $p['organizacion'],
        'detalle' => $p['comuna'] . ' · ' . ($p['faltan'] > 0 ? ((int) $p['faltan'] === 1 ? 'le falta ' : 'le faltan ') . texto_enumerar(array_map(fn ($i) => categoria_contar($i['categoria'], $i['faltan']), array_filter($p['items'], fn ($i) => $i['faltan'] > 0))) : 'todo en preparación'),
        'extra' => numero_cl($p['personas']) . ($p['personas'] == 1 ? ' persona' : ' personas'),
    ], array_slice($en_comuna ?: $pedidos, 0, 3));
    $r['fuente'] = 'Consulté los pedidos abiertos y cuánto le falta a cada uno.';
    return $r;
}

function asistente_h_metodos(array $r): array
{
    $r['texto'] = ['Usamos los tres métodos del estándar **NIST SP 800-88**. El técnico elige según el equipo y deja registrado cuál usó:'];
    $r['lista'] = array_map(fn ($m) => ['titulo' => $m[0], 'detalle' => $m[1]], array_values(metodos_borrado()));
    return $r;
}

function asistente_h_hora(array $r): array
{
    $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $r['texto'] = ['Son las **' . date('H:i') . '** del ' . $dias[(int) date('w')] . ' ' . date('j') . ' de ' . $meses[(int) date('n') - 1]
        . '. ¿Te ayudo con algo de RenuevaTI?'];
    $r['fuente'] = 'Usé el reloj del servidor (hora de Chile).';
    return $r;
}

/** "menos de 100 m", "unos 350 m", "unos 4,1 km". */
function asistente_distancia(float $km): string
{
    if ($km < 0.1) {
        return 'menos de 100 m';
    }
    return $km < 1 ? 'unos ' . (int) (round($km * 20) * 50) . ' m' : 'unos ' . numero_cl($km, 1) . ' km';
}

/** "a, b y c". */
function asistente_enumerar(array $partes): string
{
    $partes = array_values($partes);
    return count($partes) <= 1 ? (string) ($partes[0] ?? '') : implode(', ', array_slice($partes, 0, -1)) . ' y ' . end($partes);
}

/** Cómo se entendió la pregunta, paso a paso, para mostrarlo bajo la respuesta. */
function asistente_analisis(array $e, ?string $fuente, float $milisegundos): array
{
    $intenciones = asistente_conocimiento()['intenciones'];
    $decimal = fn (float $x): string => number_format($x, 2, ',', '');
    $etiquetas = ['certificado' => 'Certificado', 'pasaporte' => 'Pasaporte', 'sticker' => 'Sticker', 'comuna' => 'Comuna', 'categoria' => 'Equipo',
                  'estado' => 'Estado', 'cantidad' => 'Cantidad', 'ubicacion' => 'Ubicación'];
    $estados = ['funciona' => 'funciona', 'se_puede_reparar' => 'se puede reparar', 'solo_reciclaje' => 'solo reciclaje'];
    $pasos = [['Texto normalizado', $e['normalizado'] !== '' ? $e['normalizado'] : '(vacío)']];
    $pasos[] = ['Palabras clave', $e['palabras'] ? implode(' · ', $e['palabras']) : '(ninguna)'];
    if ($e['correcciones']) {
        $pasos[] = ['Corrección de tipeo', implode(', ', array_map(fn ($c) => $c[0] . ' → ' . $c[1], $e['correcciones']))];
    }
    if ($e['sinonimos']) {
        $pasos[] = ['Sinónimos', implode(', ', array_map(fn ($s) => $s[0] . ' → ' . $s[1], $e['sinonimos']))];
    }
    if ($e['entidades']) {
        $datos = [];
        foreach ($e['entidades'] as $clave => $valor) {
            $datos[] = ($etiquetas[$clave] ?? $clave) . ': ' . match ($clave) {
                'estado' => $estados[$valor] ?? $valor,
                'ubicacion' => 'compartida',
                default => (string) $valor,
            };
        }
        $pasos[] = ['Datos detectados', implode(' · ', $datos)];
    }
    $titulo = $e['intencion'] ? ($intenciones[$e['intencion']]['titulo'] ?? $e['intencion']) : null;
    $pasos[] = ['Intención', $titulo === null ? 'Ninguna se parece lo suficiente (similitud ' . $decimal($e['similitud']) . ')'
        : $titulo . match ($e['origen']) {
            'entidad' => ' (por los datos detectados)',
            'contexto' => ' (sigue el tema anterior)',
            'ubicacion' => ' (con tu ubicación)',
            default => ' (similitud ' . $decimal($e['similitud']) . ')',
        }];
    $otras = array_filter(array_slice($e['ranking'], 1, 3), fn ($x) => $x['similitud'] >= 0.05);
    if ($otras) {
        $pasos[] = ['Otras opciones', implode(' · ', array_map(fn ($x) => ($intenciones[$x['intencion']]['titulo'] ?? $x['intencion'])
            . ' (' . $decimal($x['similitud']) . ')', $otras))];
    }
    if ($fuente) {
        $pasos[] = ['Datos usados', $fuente];
    }
    return ['pasos' => $pasos, 'motor' => ASISTENTE_MOTOR, 'milisegundos' => round($milisegundos, 1)];
}
