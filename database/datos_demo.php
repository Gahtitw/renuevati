<?php
/**
 * RenuevaTI · Datos de demostración.
 *
 * Carga datos FICTICIOS para probar y mostrar el sitio: puntos de acopio,
 * cuentas, equipos con su recorrido, certificados y noticias. Las personas,
 * empresas y direcciones son inventadas.
 *
 * Uso (desde la carpeta del proyecto):
 *     C:\xampp\php\php.exe database\datos_demo.php
 *
 * Solo agrega filas: no borra ni modifica lo que ya existe. Si ya se cargó
 * una vez, no hace nada.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Este archivo se ejecuta desde la consola.');
}

// Contraseña de TODAS las cuentas que crea este archivo. Solo para pruebas locales.
const CLAVE_DEMO = 'Demo-RenuevaTI-2026';

// --- 0. Puntos y recompensas ------------------------------------------------
// Va primero y con su propia revisión: se carga aunque el resto ya exista.
// Son valores de EJEMPLO: el administrador los ajusta y reemplaza las
// recompensas por las de los comercios aliados reales.
if (!bd_valor('SELECT COUNT(*) FROM tabla_puntos')) {
    $valores = [   // categoría => [funciona, se puede reparar, solo reciclaje, por kilo]
        'Computador'       => [1200, 700, 200, 0],
        'Celular o tablet' => [900, 500, 150, 0],
        'Pantalla'         => [500, 250, 100, 0],
        'Audio'            => [200, 100, 40, 0],
        'Periférico'       => [150, 80, 30, 0],
        'Cables'           => [60, 60, 60, 1],
        'Otro'             => [100, 50, 20, 0],
    ];
    foreach (bd_filas('SELECT id, nombre FROM categoria') as $c) {
        if (!isset($valores[$c['nombre']])) { continue; }
        [$funciona, $reparar, $reciclaje, $por_kg] = $valores[$c['nombre']];
        foreach (['funciona' => $funciona, 'se_puede_reparar' => $reparar, 'solo_reciclaje' => $reciclaje] as $estado => $puntos) {
            bd_consulta('INSERT INTO tabla_puntos (categoria_id, estado_equipo, puntos, por_kg) VALUES (?, ?, ?, ?)',
                [$c['id'], $estado, $puntos, $por_kg]);
        }
    }
    echo "Tabla de puntos de ejemplo cargada.\n";
}
if (!bd_valor('SELECT COUNT(*) FROM recompensa')) {
    foreach ([   // lo que le cuesta cada una a RenuevaTI; los puntos salen de ahí
        ['Carga Bip! de $2.000', 'Para el Metro y los buses de Santiago.', 'Transporte', 2000, 'bus-front'],
        ['Café de grano', 'Un café mediano en cafeterías aliadas.', 'Cafetería', 3000, 'cup-hot'],
        ['Gift card de $5.000', 'Para usar en librerías aliadas.', 'Librería', 5000, 'book'],
        ['Entrada al cine', 'Una entrada general, de lunes a jueves.', 'Entretención', 5500, 'film'],
        ['Árbol nativo plantado', 'Financiamos la plantación de un árbol nativo a tu nombre.', 'Medioambiente', 7000, 'tree'],
        ['Vale de $10.000 en la tienda', 'Descuento en un computador o celular reacondicionado por RenuevaTI.', 'Tienda RenuevaTI', 10000, 'laptop'],
        ['Audífonos reacondicionados', 'Revisados y probados en nuestra planta.', 'Tienda RenuevaTI', 12000, 'headphones'],
    ] as $orden => [$nombre, $descripcion, $categoria_r, $costo, $icono]) {
        bd_consulta('INSERT INTO recompensa (nombre, descripcion, categoria, costo, puntos, icono, orden) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$nombre, $descripcion, $categoria_r, $costo, recompensa_puntos($costo), $icono, $orden + 1]);
    }
    echo "Recompensas de ejemplo cargadas.\n";
}

/**
 * Suma los puntos de los equipos entregados con "Ganar puntos" que ya tienen
 * destino confirmado, con las reglas de economia.php. Solo agrega los que faltan.
 */
function demo_puntos_de_equipos(): int
{
    $filas = bd_filas(
        "SELECT q.id, q.peso_kg, en.usuario_id, d.id AS destino_id, d.confirmado_en, d.precio_estimado, d.costo_reparacion, tp.puntos, tp.por_kg
           FROM equipo q
           JOIN entrega en ON en.id = q.entrega_id
           JOIN destino d ON d.equipo_id = q.id
           JOIN tabla_puntos tp ON tp.categoria_id = q.categoria_id AND tp.estado_equipo = d.estado_equipo
           LEFT JOIN movimiento_puntos m ON m.equipo_id = q.id
          WHERE q.modalidad = 'ganar_puntos' AND en.usuario_id IS NOT NULL
            AND q.estado IN ('con_destino', 'finalizado') AND m.id IS NULL
          ORDER BY d.confirmado_en"
    );
    foreach ($filas as $f) {
        $puntos = $f['por_kg'] ? (int) round($f['puntos'] * (float) $f['peso_kg']) : (int) $f['puntos'];
        if ($f['precio_estimado'] !== null) {
            $puntos = max($puntos, puntos_por_valor((int) $f['precio_estimado'] - (int) $f['costo_reparacion']));
        }
        $bono = puntos_tiene_movimientos((int) $f['usuario_id']) ? 0 : eco_parametros()['bono'];
        bd_consulta("INSERT INTO movimiento_puntos (usuario_id, equipo_id, puntos, bono, estado, creado_en) VALUES (?, ?, ?, ?, 'confirmado', ?)",
            [$f['usuario_id'], $f['id'], $puntos, $bono, $f['confirmado_en'] ?? ahora()]);
        bd_consulta('UPDATE destino SET puntos_sugeridos = ?, puntos_finales = ? WHERE id = ?', [$puntos, $puntos, $f['destino_id']]);
    }
    return count($filas);
}

/**
 * Pedidos de la comunidad de ejemplo: uno completo, tres abiertos y uno por revisar. Las organizaciones son
 * inventadas. Las entregas usan equipos de demostración que ya habían salido como donación, con las fechas en
 * que salieron; cada acta se firma y se ancla como cualquiera. Solo se carga si no hay ningún pedido.
 */
function demo_comunidad(): int
{
    $admin = (int) bd_valor("SELECT id FROM trabajador WHERE rol = 'administrador' AND activo = 1 ORDER BY id LIMIT 1");
    $tecnico = (int) bd_valor("SELECT id FROM trabajador WHERE rol = 'tecnico' AND activo = 1 ORDER BY id LIMIT 1");
    if (bd_valor('SELECT COUNT(*) FROM pedido') || !$admin || !$tecnico) {
        return 0;
    }
    $categoria = array_column(bd_filas('SELECT id, nombre FROM categoria'), 'id', 'nombre');
    // Equipos de demostración ya donados: los que alguien procesó a mano en el sistema no se tocan.
    $donados = [];
    foreach (bd_filas("SELECT q.id, c.nombre AS categoria, d.salida_en FROM destino d JOIN equipo q ON q.id = d.equipo_id JOIN categoria c ON c.id = q.categoria_id
                         JOIN pasaporte pa ON pa.equipo_id = q.id AND pa.firma IS NOT NULL
                        WHERE d.salida = 'donado' AND d.acta_id IS NULL
                          AND NOT EXISTS (SELECT 1 FROM registro_actividad r WHERE r.entidad = 'equipo' AND r.entidad_id = q.id AND r.accion IN ('marco_salida', 'confirmo_destino'))
                        ORDER BY d.salida_en, q.id") as $q) {
        $donados[$q['categoria']][] = $q;
    }
    $tomar = function (string $cat, int $n) use (&$donados): array { return array_splice($donados[$cat], 0, $n); };
    $donados += ['Computador' => [], 'Celular o tablet' => [], 'Pantalla' => []];
    $hace = fn (int $horas): string => date('Y-m-d H:i:s', time() - $horas * 3600);
    // Un día hábil (ni domingo ni fiestas patrias), a partir de otra fecha y a la hora indicada.
    $dia = function (string $desde, int $dias, string $hora): string {
        $t = strtotime(date('Y-m-d', strtotime($desde)) . " {$dias} days {$hora}");
        while (date('N', $t) === '7' || in_array(date('m-d', $t), ['09-18', '09-19'], true)) {
            $t += 86400;
        }
        return date('Y-m-d H:i:s', $t);
    };

    $pedidos = [
        // [código, organización, tipo, rut, comuna, dirección, contacto, correo, personas, para qué, pide, equipos ya entregados, mensaje]
        ['RTI-A-LECTURA2', 'Biblioteca Comunitaria El Peumo', 'biblioteca', '65104233', 'San Joaquín', 'Pasaje El Peumo 4120', 'Marta Riquelme', 'biblioteca.elpeumo@ejemplo.cl', 90,
            'Los vecinos vienen a hacer trámites y los niños a estudiar, pero teníamos un solo computador. Con estos equipos abrimos un rincón digital para todo el barrio.',
            null, [...$tomar('Computador', 2), ...$tomar('Celular o tablet', 4)], 'Los niños ya hacen sus tareas aquí y los vecinos aprenden a hacer trámites en línea. Gracias por confiar en la biblioteca del barrio.'],
        ['RTI-A-ESCUELA2', 'Escuela Básica Los Boldos', 'escuela', '65087419', 'Cerro Navia', 'Calle Los Boldos 1450', 'Julio Cáceres', 'direccion.losboldos@ejemplo.cl', 120,
            'La sala de computación quedó con equipos que ya no encienden. Queremos que los alumnos de 5° a 8° puedan hacer sus tareas y aprender a programar.',
            ['Computador' => 10, 'Pantalla' => 4], [...$tomar('Computador', 4), ...$tomar('Pantalla', 2)], 'Con estos computadores volvimos a abrir la sala en las tardes. Gracias a cada persona que donó el suyo.'],
        ['RTI-A-ABUELAS2', 'Club de Personas Mayores Años Dorados', 'adulto_mayor', '65150882', 'La Granja', 'Av. Las Parcelas 780', 'Elena Fuentes', 'anosdorados@ejemplo.cl', 25,
            'Nuestro club quiere tablets para un taller donde las personas mayores aprendan a pedir horas médicas y a hablar por video con su familia.',
            ['Celular o tablet' => 4, 'Audio' => 2], [], null],
        ['RTI-A-VECNDAD2', 'Junta de Vecinos Villa El Maitén', 'junta_vecinos', '65063947', 'Renca', 'Pasaje Maitén 305', 'Rosa Maldonado', 'jjvv.elmaiten@ejemplo.cl', 60,
            'En la sede hacemos apoyo escolar dos veces por semana y ayudamos a postular a subsidios. Necesitamos computadores, dos tablets y una impresora para la sede.',
            ['Computador' => 3, 'Celular o tablet' => 2, 'Periférico' => 1], [], null],
        ['RTI-A-JARDNES2', 'Jardín Infantil Semillita', 'jardin', '65121750', 'Quilicura', 'Calle Los Aromos 2210', 'Paulina Ortega', 'jardin.semillita@ejemplo.cl', 48,
            'Las educadoras necesitan tablets para mostrar cuentos y registrar los avances de los niños, y un computador para la oficina del jardín.',
            ['Celular o tablet' => 2, 'Computador' => 1], [], null],
    ];
    $pdo = bd();
    $pdo->beginTransaction();
    $actas = [];
    foreach ($pedidos as $i => [$codigo, $nombre, $tipo, $rut, $comuna, $direccion, $contacto, $correo, $personas, $motivo, $pide, $equipos, $mensaje]) {
        if ($pide === null) {   // el pedido completo pidió justo lo que recibió
            $pide = array_count_values(array_column($equipos, 'categoria'));
            if (!$pide) { continue; }
        }
        usort($equipos, fn ($a, $b) => strcmp($a['salida_en'], $b['salida_en']));   // en el orden en que salieron
        $por_revisar = $codigo === 'RTI-A-JARDNES2';
        $publicado = $equipos ? $dia($equipos[0]['salida_en'], -12, '10:40:12') : $dia($hace(24 * (14 - 2 * $i)), 0, '11:15:40');
        $confirmado = $por_revisar ? $hace(20) : $dia($publicado, -2, '16:05:31');
        $creado = date('Y-m-d H:i:s', strtotime($confirmado) - 1500);
        $completo = $equipos && count($equipos) === array_sum($pide);
        bd_consulta('INSERT INTO pedido (codigo, organizacion, tipo, rut, comuna, direccion, contacto, correo, personas, motivo, estado, acepto_politica_en, creado_en, confirmado_en, decidido_por, decidido_en, terminado_en)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$codigo, $nombre, $tipo, $rut . '-' . rut_digito($rut), $comuna, $direccion, $contacto, $correo, $personas, $motivo, $por_revisar ? 'pendiente' : ($completo ? 'completo' : 'publicado'),
             $creado, $creado, $confirmado, $por_revisar ? null : $admin, $por_revisar ? null : $publicado, null]);
        $pedido_id = (int) $pdo->lastInsertId();
        foreach ($pide as $cat => $cantidad) {
            bd_consulta('INSERT INTO pedido_item (pedido_id, categoria_id, cantidad) VALUES (?, ?, ?)', [$pedido_id, $categoria[$cat], $cantidad]);
        }
        // Las entregas van en dos viajes.
        foreach ($equipos ? array_chunk($equipos, (int) ceil(count($equipos) / 2)) : [] as $n => $viaje) {
            // El acta es del día hábil siguiente a la última salida; si todavía no llega, de esa misma salida.
            $ultima = max(array_column($viaje, 'salida_en'));
            $entregada = min($dia($ultima, 1, $n ? '15:20:45' : '11:32:18'), max($ultima, $hace(1)));
            $recibida = $dia($entregada, 1, '10:12:07');
            do { $codigo_acta = 'RTI-D-' . codigo_aleatorio(); } while (bd_valor('SELECT COUNT(*) FROM acta WHERE codigo = ?', [$codigo_acta]));
            bd_consulta('INSERT INTO acta (codigo, pedido_id, organizacion, comuna, entregada_por, entregada_en, recibida_por, recibida_en, mensaje) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$codigo_acta, $pedido_id, $nombre, $comuna, $tecnico, $entregada, $recibida < ahora() ? $contacto : null, $recibida < ahora() ? $recibida : null, $n === 1 && $recibida < ahora() ? $mensaje : null]);
            $acta_id = (int) $pdo->lastInsertId();
            foreach ($viaje as $q) {
                bd_consulta('UPDATE destino SET pedido_id = ?, acta_id = ? WHERE equipo_id = ?', [$pedido_id, $acta_id, $q['id']]);
            }
            $actas[] = $codigo_acta;
            if ($completo) {
                bd_consulta('UPDATE pedido SET terminado_en = ? WHERE id = ?', [$entregada, $pedido_id]);
            }
        }
        // Puntos que donaron las personas de ejemplo, si les alcanzan.
        foreach (['RTI-A-LECTURA2' => [['ignacio.demo@ejemplo.cl', 100, null]], 'RTI-A-ESCUELA2' => [['maria.demo@ejemplo.cl', 150, 24 * 9], ['carlos.demo@ejemplo.cl', 80, 24 * 4]],
                  'RTI-A-VECNDAD2' => [['valentina.demo@ejemplo.cl', 50, 24 * 3]]][$codigo] ?? [] as [$persona, $puntos, $horas]) {
            $uid = (int) bd_valor('SELECT id FROM usuario WHERE correo = ? AND eliminado_en IS NULL', [$persona]);
            if ($uid && puntos_saldo($uid) >= $puntos) {
                bd_consulta('INSERT INTO aporte (usuario_id, pedido_id, puntos, pesos, creado_en) VALUES (?, ?, ?, ?, ?)', [$uid, $pedido_id, $puntos, puntos_a_pesos($puntos), $horas === null ? $dia($publicado, 4, '19:48:20') : $hace($horas)]);
            }
        }
    }
    foreach ($actas as $codigo_acta) {
        acta_firmar($codigo_acta, ['tipo' => 'sistema', 'id' => null]);
    }
    $n = (int) bd_valor('SELECT COUNT(*) FROM pedido');
    actividad('cargo_datos_demo', 'sistema', null, null, $n . ' pedidos de la comunidad y ' . count($actas) . ' actas de ejemplo', ['tipo' => 'sistema', 'id' => null]);
    $pdo->commit();
    registro_sellar_seguro();
    return $n;
}

if (bd_valor("SELECT COUNT(*) FROM usuario WHERE correo = 'maria.demo@ejemplo.cl'")) {
    $sumados = demo_puntos_de_equipos();
    echo $sumados ? "Puntos sumados a {$sumados} equipos entregados con Ganar puntos.\n" : '';
    $pedidos_demo = demo_comunidad();
    echo $pedidos_demo ? "Pedidos de la comunidad de ejemplo: {$pedidos_demo}.\n" : '';
    exit("El resto de los datos de demostracion ya estaba cargado.\n");
}

mt_srand(2026);   // misma semilla = mismos datos cada vez
$hash_demo = contrasena_hash(CLAVE_DEMO);
$pdo = bd();
$pdo->beginTransaction();

/** Código sin 0, O, 1 ni I (RNF-11). */
function demo_codigo(int $largo = 8): string
{
    $letras = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $codigo = '';
    for ($i = 0; $i < $largo; $i++) {
        $codigo .= $letras[mt_rand(0, strlen($letras) - 1)];
    }
    return $codigo;
}
function demo_elegir(array $opciones): mixed
{
    return $opciones[mt_rand(0, count($opciones) - 1)];
}
function demo_insertar(string $tabla, array $datos): int
{
    $columnas = implode(', ', array_keys($datos));
    $marcas = implode(', ', array_fill(0, count($datos), '?'));
    bd_consulta("INSERT INTO {$tabla} ({$columnas}) VALUES ({$marcas})", array_values($datos));
    return (int) bd()->lastInsertId();
}
function demo_fecha(int $t): string
{
    return date('Y-m-d H:i:s', $t);
}

// --- 1. Trabajadores -------------------------------------------------------
$trabajador = function (string $nombre, string $correo, string $rol) use ($hash_demo): int {
    $id = bd_valor('SELECT id FROM trabajador WHERE correo = ?', [$correo]);
    return $id ? (int) $id : demo_insertar('trabajador', [
        'nombre' => $nombre, 'correo' => $correo, 'hash_contrasena' => $hash_demo, 'rol' => $rol,
    ]);
};
$admin    = $trabajador('Administrador Demo', 'admin@renuevati.cl', 'administrador');
$operario = $trabajador('Operario Demo', 'operario@renuevati.cl', 'operario');
$trabajador('Supervisor Demo', 'supervisor@renuevati.cl', 'supervisor');
$tecnicos = [
    $trabajador('Diego Soto Rivas', 'diego.soto@renuevati.cl', 'tecnico'),
    $trabajador('Camila Paredes Lagos', 'camila.paredes@renuevati.cl', 'tecnico'),
];

// --- 2. Puntos de acopio ---------------------------------------------------
$puntos = [];
foreach ([
    ['Centro comunitario Maipú', 'Maipú', 'Av. Pajaritos 2077', -33.510600, -70.757300, 'Lunes a viernes 8:30–17:30'],
    ['Supermercado Quilicura', 'Quilicura', 'Av. Manuel Antonio Matta 1150', -33.365600, -70.729000, 'Lunes a domingo 9:00–21:00'],
    ['Biblioteca vecinal Providencia', 'Providencia', 'Av. Providencia 1590', -33.426300, -70.614000, 'Lunes a sábado 10:00–19:00'],
    ['Casa de la cultura Ñuñoa', 'Ñuñoa', 'Av. Irarrázaval 4055', -33.455000, -70.584000, 'Martes a domingo 10:00–18:00'],
    ['Centro comercial La Florida', 'La Florida', 'Av. Vicuña Mackenna 6100', -33.519000, -70.599000, 'Lunes a domingo 10:00–21:00'],
    ['Delegación municipal Puente Alto', 'Puente Alto', 'Av. Concha y Toro 461', -33.610000, -70.575500, 'Lunes a viernes 8:30–14:00'],
    ['Centro vecinal Las Condes', 'Las Condes', 'Av. Apoquindo 3400', -33.416800, -70.598500, 'Lunes a viernes 9:00–18:00'],
    ['Mercado Estación Central', 'Estación Central', 'Av. Libertador Bernardo O’Higgins 3470', -33.452000, -70.679000, 'Lunes a sábado 9:00–20:00'],
] as [$nombre, $comuna, $direccion, $lat, $lng, $horario]) {
    $id = bd_valor('SELECT id FROM punto_acopio WHERE nombre = ?', [$nombre]);
    $puntos[] = [
        'id' => $id ? (int) $id : demo_insertar('punto_acopio', [
            'nombre' => $nombre, 'comuna' => $comuna, 'direccion' => $direccion,
            'latitud' => $lat, 'longitud' => $lng, 'horario' => $horario, 'nivel_pct' => mt_rand(10, 70),
        ]),
        'comuna' => $comuna,
    ];
}

// Un lote de stickers por punto; los códigos se crean a medida que se usan.
$lotes = [];
foreach ($puntos as $p) {
    $lotes[$p['id']] = demo_insertar('lote_sticker', ['tipo' => 'punto', 'punto_id' => $p['id'], 'cantidad' => 40, 'creado_por' => $admin]);
}

// --- 3. Cuentas de personas y empresas -------------------------------------
$hace = fn (int $dias): string => demo_fecha(time() - $dias * 86400);

$duenos = [];   // [usuario_id, es_empresa]
foreach ([['María', 'Fernández Soto', 'maria.demo@ejemplo.cl'], ['Carlos', 'Muñoz Vera', 'carlos.demo@ejemplo.cl'],
          ['Valentina', 'Rojas Pinto', 'valentina.demo@ejemplo.cl'], ['Ignacio', 'Araya Díaz', 'ignacio.demo@ejemplo.cl']] as [$n, $a, $c]) {
    $duenos[] = [demo_insertar('usuario', [
        'tipo' => 'persona', 'nombres' => $n, 'apellidos' => $a, 'correo' => $c, 'hash_contrasena' => $hash_demo,
        'estado' => 'activa', 'correo_confirmado_en' => $hace(88), 'acepto_politica_en' => $hace(88), 'creado_en' => $hace(88),
    ]), false];
}

$empresas = [];   // razón social => usuario_id
foreach ([
    ['Andes Sur Logística SpA', 76412380, 'Paula Contreras', 'contacto.andessur@ejemplo.cl', 'Av. Américo Vespucio 1501, Quilicura', 'activa', 1],
    ['Estudio Contable Mapocho Ltda.', 77105642, 'Rodrigo Salinas', 'contacto.mapocho@ejemplo.cl', 'Huérfanos 1055, of. 402, Santiago', 'activa', 1],
    ['Colegio Los Aromos', 65238417, 'Marcela Tapia', 'contacto.losaromos@ejemplo.cl', 'Av. Tobalaba 9300, La Florida', 'activa', 1],
    ['Ferretería El Roble SpA', 76893025, 'Héctor Navarro', 'contacto.elroble@ejemplo.cl', 'Av. Pajaritos 3920, Maipú', 'activa', 0],
    ['Imprenta Tres Puntas Ltda.', 77560914, 'Daniela Cortés', 'contacto.trespuntas@ejemplo.cl', 'San Diego 890, Santiago', 'pendiente', 1],
] as [$razon, $numero, $contacto, $correo, $direccion, $estado, $aparece]) {
    $uid = demo_insertar('usuario', [
        'tipo' => 'empresa', 'nombres' => $contacto, 'correo' => $correo, 'hash_contrasena' => $hash_demo,
        'estado' => $estado, 'correo_confirmado_en' => $hace(85), 'acepto_politica_en' => $hace(86), 'creado_en' => $hace(86),
    ]);
    demo_insertar('empresa', [
        'usuario_id' => $uid, 'razon_social' => $razon, 'rut' => $numero . '-' . rut_digito((string) $numero),
        'direccion_retiro' => $direccion, 'aparece_en_lista' => $aparece,
        'decidida_por' => $estado === 'activa' ? $admin : null, 'decidida_en' => $estado === 'activa' ? $hace(84) : null,
    ]);
    $empresas[$razon] = $uid;
    if ($estado === 'activa') {
        $duenos[] = [$uid, true];
    }
}

// --- 4. Equipos con su recorrido -------------------------------------------
$categoria = [];
foreach (bd_filas('SELECT id, nombre, guarda_datos FROM categoria') as $c) {
    $categoria[$c['nombre']] = $c;
}
$catalogo = [   // categoría => [modelos, kilos mínimo, kilos máximo]
    'Computador'       => [['Notebook HP ProBook 440', 'Notebook Lenovo ThinkPad T480', 'Notebook Dell Latitude 5490', 'Notebook Acer Aspire 5',
                            'PC HP EliteDesk 800', 'PC Dell OptiPlex 3050', 'MacBook Air 2015', 'Notebook Asus VivoBook 15'], 1.3, 7.5],
    'Celular o tablet' => [['Samsung Galaxy A12', 'Samsung Galaxy S9', 'iPhone 7', 'iPhone 8 Plus', 'Motorola Moto G7', 'Xiaomi Redmi Note 8',
                            'Huawei P20 Lite', 'iPad Air 2', 'Samsung Galaxy Tab A'], 0.14, 0.55],
    'Pantalla'         => [['Monitor LG 22"', 'Monitor Samsung 24"', 'Monitor Dell 19"'], 2.8, 5.2],
    'Audio'            => [['Parlante Bluetooth JBL', 'Audífonos Sony', 'Parlantes Genius'], 0.2, 1.4],
    'Periférico'       => [['Teclado Logitech K120', 'Mouse Microsoft', 'Cámara web Logitech C270', 'Impresora HP DeskJet'], 0.1, 4.5],
    'Cables'           => [['Caja de cables y cargadores'], 0.4, 2.5],
];
$pesos_categoria = ['Computador' => 34, 'Celular o tablet' => 32, 'Pantalla' => 10, 'Audio' => 6, 'Periférico' => 12, 'Cables' => 6];
$tecnicas = [
    'limpiar'  => [['Sobrescritura de un pase', 'ShredOS 2024'], ['Restablecimiento de fábrica', 'Menú de recuperación del equipo']],
    'purgar'   => [['Borrado criptográfico', 'Herramienta del fabricante'], ['ATA Secure Erase', 'Parted Magic'], ['Sobrescritura de tres pases', 'ShredOS 2024']],
    'destruir' => [['Trituración del disco', 'Trituradora de planta']],
];

$flujo_datos  = ['declarado', 'en_punto_acopio', 'en_traslado', 'recibido', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'con_destino', 'finalizado'];
$flujo_simple = ['declarado', 'en_punto_acopio', 'en_traslado', 'recibido', 'por_definir_destino', 'con_destino', 'finalizado'];
// Horas mínimas y máximas que tarda en llegar a cada estado desde el anterior.
$demora = ['en_punto_acopio' => [3, 40], 'en_traslado' => [48, 200], 'recibido' => [3, 26], 'por_diagnosticar' => [1, 20],
           'por_borrar' => [4, 48], 'por_definir_destino' => [2, 30], 'con_destino' => [3, 40], 'finalizado' => [24, 160]];

$siguiente_entrega = (int) bd_valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo, 3) AS UNSIGNED)), 0) FROM entrega") + 1;
$retiros = [];
$n_retiro = (int) bd_valor('SELECT COUNT(*) FROM retiro') + 1;
$certificado_fijo = true;   // el primer certificado usa el código del ejemplo de la portada
$total = 0;

for ($i = 0; $i < 96; $i++) {
    // Dueño: 55 % persona, 30 % empresa, 15 % anónimo
    $azar = mt_rand(1, 100);
    $anonimo = $azar > 85;
    $dueno = $anonimo ? null : demo_elegir(array_values(array_filter($duenos, fn ($d) => $d[1] === ($azar > 55))));

    // Categoría según su peso
    $tiro = mt_rand(1, 100);
    foreach ($pesos_categoria as $nombre_cat => $peso) {
        if (($tiro -= $peso) <= 0) { break; }
    }
    $cat = $categoria[$nombre_cat];
    [$modelos, $kg_min, $kg_max] = $catalogo[$nombre_cat];
    $flujo = $cat['guarda_datos'] ? $flujo_datos : $flujo_simple;

    // Hasta dónde llega este equipo (los anónimos siempre parten ya recibidos)
    $meta_azar = mt_rand(1, 100);
    $meta = match (true) {
        $meta_azar <= 8  => 'declarado',
        $meta_azar <= 18 => 'en_punto_acopio',
        $meta_azar <= 22 => 'en_traslado',
        $meta_azar <= 30 => $cat['guarda_datos'] ? 'por_diagnosticar' : 'recibido',
        $meta_azar <= 36 => $cat['guarda_datos'] ? 'por_borrar' : 'por_definir_destino',
        $meta_azar <= 44 => 'por_definir_destino',
        $meta_azar <= 54 => 'con_destino',
        default          => 'finalizado',
    };
    if ($anonimo && array_search($meta, $flujo) < 3) {
        $meta = 'finalizado';
    }

    $t = time() - mt_rand(3, 80) * 86400 - mt_rand(0, 36000);
    // Lo que sigue en el tacho o en el camión es de estos días: nadie espera dos meses ahí.
    if ($meta === 'en_punto_acopio' || $meta === 'en_traslado') {
        $t = max($t, time() - ($meta === 'en_traslado' ? 11 + $i % 4 : 3 + $i % 6) * 86400);
    }
    $punto = demo_elegir($puntos);
    $modalidad = (!$anonimo && !$dueno[1] && mt_rand(1, 100) <= 45) ? 'ganar_puntos' : 'donar';
    $serie = $cat['guarda_datos'] ? demo_codigo(mt_rand(10, 12)) : null;

    $entrega_id = demo_insertar('entrega', [
        'codigo' => 'E-' . str_pad((string) $siguiente_entrega++, 5, '0', STR_PAD_LEFT),
        'usuario_id' => $dueno[0] ?? null, 'canal' => $anonimo ? 'anonima' : 'tacho', 'creada_en' => demo_fecha($t),
    ]);
    $equipo_id = demo_insertar('equipo', [
        'entrega_id' => $entrega_id, 'categoria_id' => $cat['id'], 'marca_modelo' => demo_elegir($modelos),
        'serie_declarada' => (!$anonimo && $serie && mt_rand(0, 1)) ? $serie : null,
        'modalidad' => $modalidad,
        'quito_cuenta' => $nombre_cat === 'Celular o tablet' && !$anonimo ? 'si' : 'no_aplica',
        'estado' => 'declarado', 'creado_en' => demo_fecha($t), 'actualizado_en' => demo_fecha($t),
    ]);
    demo_insertar('historial_estado', ['equipo_id' => $equipo_id, 'estado_anterior' => null, 'estado_nuevo' => 'declarado',
        'usuario_id' => $dueno[0] ?? null, 'creado_en' => demo_fecha($t)]);

    $estado = 'declarado';
    $tecnico = demo_elegir($tecnicos);
    $estado_equipo = demo_elegir(['funciona', 'funciona', 'se_puede_reparar', 'se_puede_reparar', 'solo_reciclaje']);
    $cambios = [];   // columnas de equipo que se actualizan al final

    foreach (array_slice($flujo, 1) as $nuevo) {
        if ($estado === $meta) { break; }
        $siguiente = $t + mt_rand($demora[$nuevo][0], $demora[$nuevo][1]) * 3600 + mt_rand(0, 3500);
        if ($siguiente > time() - 1800) { break; }   // todavía no ocurre
        $t = $siguiente;

        switch ($nuevo) {
            case 'en_punto_acopio':
                $cambios['sticker_id'] = demo_insertar('sticker', ['codigo' => 'RTI-ST-' . demo_codigo(), 'lote_id' => $lotes[$punto['id']],
                    'estado' => 'vinculado', 'creado_en' => demo_fecha($t - 86400 * 5)]);
                $cambios['punto_id'] = $punto['id'];
                break;

            case 'en_traslado':   // el camión retira el tacho: un retiro por punto y semana
                $clave = $punto['id'] . '-' . date('oW', $t);
                if (!isset($retiros[$clave])) {
                    $retiros[$clave] = demo_insertar('retiro', [
                        'codigo' => 'L-' . str_pad((string) $n_retiro++, 4, '0', STR_PAD_LEFT), 'tipo' => 'punto', 'punto_id' => $punto['id'],
                        'fecha_programada' => date('Y-m-d', $t), 'programado_por' => $admin, 'confirmado_por' => $admin,
                        'confirmado_en' => demo_fecha($t), 'recepcion_cerrada_por' => $operario, 'recepcion_cerrada_en' => demo_fecha($t + 30 * 3600),
                    ]);
                }
                $cambios['retiro_id'] = $retiros[$clave];
                break;

            case 'recibido':
                $cambios['peso_kg'] = round($kg_min + ($kg_max - $kg_min) * mt_rand(0, 100) / 100, 2);
                $cambios['serie_leida'] = $serie;
                break;

            case 'por_borrar':
                demo_insertar('diagnostico', ['equipo_id' => $equipo_id, 'tecnico_id' => $tecnico, 'origen' => 'manual',
                    'modelo' => null, 'estado_equipo' => $estado_equipo, 'tiene_datos' => 1, 'creado_en' => demo_fecha($t)]);
                break;

            case 'por_definir_destino':
                if ($cat['guarda_datos']) {   // borrado completo + certificado: sin esto el equipo no avanza
                    $metodo = $estado_equipo === 'solo_reciclaje' ? demo_elegir(['purgar', 'destruir']) : demo_elegir(['limpiar', 'purgar', 'purgar']);
                    [$tecnica, $herramienta] = demo_elegir($tecnicas[$metodo]);
                    $codigo = 'RTI-C-' . demo_codigo();
                    if ($certificado_fijo && $nombre_cat === 'Celular o tablet') {
                        $codigo = 'RTI-C-8HWK3TQP';
                        [$metodo, $tecnica, $herramienta] = ['purgar', 'Borrado criptográfico', 'Herramienta del fabricante'];
                        $certificado_fijo = false;
                    }
                    $borrado_id = demo_insertar('borrado', ['equipo_id' => $equipo_id, 'tecnico_id' => $tecnico, 'metodo' => $metodo,
                        'tecnica' => $tecnica, 'herramienta' => $herramienta, 'resultado' => 'completo', 'creado_en' => demo_fecha($t)]);
                    demo_insertar('certificado', ['codigo' => $codigo, 'equipo_id' => $equipo_id, 'borrado_id' => $borrado_id,
                        'pdf_ruta' => 'storage/certificados/' . $codigo . '.pdf', 'emitido_en' => demo_fecha($t)]);
                } else {
                    demo_insertar('diagnostico', ['equipo_id' => $equipo_id, 'tecnico_id' => $tecnico, 'origen' => 'manual',
                        'estado_equipo' => $estado_equipo, 'tiene_datos' => 0, 'creado_en' => demo_fecha($t)]);
                }
                break;

            case 'con_destino':   // lo donado no se vende; lo que no sirve se recicla
                $tipo = $estado_equipo === 'solo_reciclaje' ? 'reciclar' : ($modalidad === 'donar' ? 'reacondicionar_donar' : 'vender');
                demo_insertar('destino', ['equipo_id' => $equipo_id, 'tipo' => $tipo, 'estado_equipo' => $estado_equipo,
                    'precio_estimado' => $tipo === 'vender' ? mt_rand(4, 18) * 10000 : null,
                    'costo_reparacion' => $tipo === 'vender' ? ($estado_equipo === 'se_puede_reparar' ? 10000 + $equipo_id % 3 * 5000 : 0) : null,
                    'confirmado_por' => $tecnico, 'confirmado_en' => demo_fecha($t)]);
                break;

            case 'finalizado':
                $tipo = bd_valor('SELECT tipo FROM destino WHERE equipo_id = ?', [$equipo_id]);
                bd_consulta('UPDATE destino SET salida = ?, salida_en = ? WHERE equipo_id = ?',
                    [['reacondicionar_donar' => 'donado', 'vender' => 'vendido', 'reciclar' => 'reciclado'][$tipo], demo_fecha($t), $equipo_id]);
                break;
        }

        demo_insertar('historial_estado', ['equipo_id' => $equipo_id, 'estado_anterior' => $estado, 'estado_nuevo' => $nuevo,
            'usuario_id' => $nuevo === 'en_punto_acopio' ? ($dueno[0] ?? null) : null,
            'trabajador_id' => match ($nuevo) { 'en_punto_acopio' => null, 'en_traslado' => $admin, 'recibido', 'por_diagnosticar' => $operario, default => $tecnico },
            'creado_en' => demo_fecha($t)]);
        $estado = $nuevo;
    }

    $cambios += ['estado' => $estado, 'actualizado_en' => demo_fecha($t)];
    $sets = implode(', ', array_map(fn ($c) => "{$c} = ?", array_keys($cambios)));
    bd_consulta("UPDATE equipo SET {$sets} WHERE id = ?", [...array_values($cambios), $equipo_id]);
    $total++;
}

// --- 5. Noticias -----------------------------------------------------------
$noticias = [
    [3, 'Andes Sur Logística donó sus notebooks y ya están en manos de estudiantes',
        'La empresa renovó los equipos de su oficina de Quilicura. Después del borrado certificado, los notebooks reacondicionados llegaron a estudiantes de la zona norte de Santiago.',
        "Andes Sur Logística SpA renovó los computadores de su oficina de Quilicura y decidió que los antiguos no terminaran en una bodega. Los entregó a RenuevaTI como donación.\n\nCada notebook pasó por diagnóstico y borrado de datos. La empresa recibió un certificado por equipo, con el método aplicado según el estándar NIST SP 800-88, que respalda que la información de sus clientes y trabajadores fue eliminada.\n\nLos equipos que estaban en buen estado se reacondicionaron y se donaron a estudiantes. Los que no se podían reparar se reciclaron con un gestor autorizado, que recuperó sus piezas y materiales.\n\nSi tu empresa está renovando equipos, puede registrarse en RenuevaTI. Con 20 equipos o más, los retiramos en su dirección.",
        'Andes Sur Logística SpA'],
    [11, 'Nuevo punto de acopio en Ñuñoa',
        'Desde esta semana puedes dejar tus equipos en la Casa de la cultura de Ñuñoa, de martes a domingo.',
        "Sumamos un nuevo punto de acopio en Av. Irarrázaval 4055, Ñuñoa. Funciona de martes a domingo, de 10:00 a 18:00 horas.\n\nComo en todos los puntos, junto al tacho hay una cinta de stickers. Declara tu equipo desde el celular, pega un sticker, escanéalo con la cámara y deja el equipo en el tacho. Desde ese momento puedes seguir su recorrido en tu cuenta.\n\nEl tacho se retira cuando se llena o cuando pasan 14 días desde el último retiro, lo que ocurra primero.",
        null],
    [24, 'Cómo borramos tus datos, paso a paso',
        'Te contamos qué pasa con tu computador o celular desde que llega a la planta hasta que recibes el certificado de borrado.',
        "La pregunta que más nos hacen es qué pasa con los datos. Esta es la respuesta completa.\n\nCuando tu equipo llega a la planta, un operario escanea su sticker y el sistema lo marca como recibido. Si es un equipo que guarda datos (un computador, un celular o una tablet), pasa a un técnico.\n\nEl técnico hace un diagnóstico y después borra los datos con una herramienta especializada. Según el estado del equipo, aplica uno de los tres métodos del estándar NIST SP 800-88: limpiar, purgar o destruir. En el sistema queda registrado el método, la técnica y la herramienta que usó.\n\nCon ese registro, el sistema genera un certificado con un código único y un QR, y te avisa por correo. Cualquier persona puede verificar el certificado en esta web sin ver tus datos.\n\nHay una regla que el sistema hace cumplir siempre: ningún equipo avanza a donación, venta o reciclaje sin su certificado de borrado.",
        null],
    [38, 'Qué hacer antes de entregar tu celular',
        'Tres pasos que toman cinco minutos y evitan que tu equipo termine en reciclaje cuando todavía podría servirle a alguien.',
        "Un celular con la cuenta de su dueño todavía activa queda bloqueado y no se puede reutilizar: solo puede ir a reciclaje. Para que el tuyo tenga una segunda vida, haz esto antes de entregarlo.\n\nPrimero, respalda tus fotos y contactos. Después del borrado no se pueden recuperar.\n\nSegundo, cierra tu cuenta de Google o de iCloud desde los ajustes del teléfono y desactiva la función \"Buscar mi dispositivo\".\n\nTercero, saca la tarjeta SIM y la tarjeta de memoria si las tiene.\n\nNo necesitas borrar el teléfono por tu cuenta: de eso nos encargamos nosotros, con certificado.",
        null],
];
foreach ($noticias as [$dias, $titulo, $resumen, $texto, $empresa]) {
    demo_insertar('noticia', ['titulo' => $titulo, 'resumen' => $resumen, 'texto' => $texto,
        'empresa_id' => $empresa ? $empresas[$empresa] : null, 'estado' => 'publicada',
        'publicada_en' => $hace($dias), 'creado_por' => $admin]);
}

demo_puntos_de_equipos();
actividad('cargo_datos_demo', 'sistema', null, null, "{$total} equipos");
$pdo->commit();

echo "Datos de demostracion cargados: " . count($puntos) . " puntos de acopio, {$total} equipos, " . count($noticias) . " noticias.\n";
// Los lotes con equipos En traslado siguen abiertos: su recepción la cierra el operario.
bd_consulta("UPDATE retiro r SET r.recepcion_cerrada_por = NULL, r.recepcion_cerrada_en = NULL
              WHERE EXISTS (SELECT 1 FROM equipo q WHERE q.retiro_id = r.id AND q.estado = 'en_traslado')");
// Los certificados de demostración quedan firmados como cualquier certificado real.
certificados_firmar_pendientes();
// Y los equipos de demostración que ya salieron (donados o vendidos) reciben su pasaporte digital.
pasaportes_emitir_pendientes();
// Historial de llenado de prueba para que se vean la predicción y la ruta sugerida.
lecturas_simular();
// Pedidos de la comunidad, con entregas hechas con algunos de esos equipos.
echo 'Pedidos de la comunidad de ejemplo: ', demo_comunidad(), ".\n";

echo "Las cuentas creadas (correos terminados en .demo@ejemplo.cl y @renuevati.cl) usan la clave indicada en CLAVE_DEMO de este archivo.\n";
