<?php
/**
 * Datos de prueba para RenuevaTI.
 * Uso: php scripts/cargar_demo.php
 *
 * Crea: punto de acopio, trabajadores por rol, usuario persona,
 *       categorías, parámetros y un lote de stickers de prueba.
 */

define('ROOT', dirname(__DIR__));
$env = require ROOT . '/config/.env.php';
require ROOT . '/config/constantes.php';
require ROOT . '/includes/funciones.php';

try {
    $pdo = new PDO(
        "mysql:host={$env['DB_HOST']};dbname={$env['DB_NAME']};charset=utf8mb4",
        $env['DB_USER'],
        $env['DB_PASS'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage() . "\n");
}

echo "=== Cargando datos de prueba RenuevaTI ===\n\n";

// ---- 1. Parámetros del sistema ----
$parametros = [
    ['umbral_empresa',  '20',    'Mínimo de equipos para retiro en empresa'],
    ['nivel_retiro',    '80',    'Nivel de llenado (%) que activa la alerta de retiro'],
    ['dias_sin_retiro', '14',    'Días sin retiro para marcar punto como urgente'],
    ['ajuste_maximo',   '20',    'Ajuste máximo de precio (%) que puede hacer un técnico sin aprobación'],
    ['monto_alto_valor','300000','Precio sobre el cual se requiere aprobación del supervisor (CLP)'],
    ['plazo_empresas_h','72',    'Horas para que el administrador apruebe una empresa'],
];

$existe_params = $pdo->query("SELECT COUNT(*) FROM parametro")->fetchColumn();
if (!$existe_params) {
    foreach ($parametros as [$clave, $valor, $desc]) {
        $pdo->prepare("INSERT INTO parametro (clave, valor, descripcion) VALUES (?, ?, ?)")
            ->execute([$clave, $valor, $desc]);
    }
    echo "✔ Parámetros creados\n";
} else {
    echo "– Parámetros ya existen\n";
}

// ---- 2. Categorías ----
$categorias = [
    ['Computador',      true,  'Computadores de escritorio, notebooks, Mac'],
    ['Celular o tablet',true,  'Smartphones, tablets, iPads'],
    ['Pantalla',        false, 'Monitores, televisores'],
    ['Audio',           false, 'Audífonos, parlantes, micrófonos'],
    ['Periférico',      false, 'Teclados, ratones, cámaras USB'],
    ['Cables',          false, 'Cables, cargadores, adaptadores'],
    ['Otro',            false, 'Otros equipos tecnológicos'],
];

$existe_cats = $pdo->query("SELECT COUNT(*) FROM categoria")->fetchColumn();
if (!$existe_cats) {
    foreach ($categorias as [$nombre, $guarda, $desc]) {
        $pdo->prepare("INSERT INTO categoria (nombre, guarda_datos) VALUES (?, ?)")
            ->execute([$nombre, $guarda ? 1 : 0]);
    }
    echo "✔ Categorías creadas (" . count($categorias) . ")\n";
} else {
    echo "– Categorías ya existen\n";
}

// ---- 3. Punto de acopio ----
$existe_punto = $pdo->query("SELECT COUNT(*) FROM punto_acopio")->fetchColumn();
if (!$existe_punto) {
    $pdo->prepare("
        INSERT INTO punto_acopio (nombre, comuna, direccion, latitud, longitud, horario)
        VALUES (?, ?, ?, ?, ?, ?)
    ")->execute([
        'Municipalidad de Santiago', 'Santiago',
        'Plaza de Armas 1, Santiago',
        -33.437573, -70.650460,
        'Lunes a viernes 9:00–18:00',
    ]);
    $punto_id = (int)$pdo->lastInsertId();
    echo "✔ Punto de acopio creado (id={$punto_id})\n";
} else {
    $punto_id = (int)$pdo->query("SELECT id FROM punto_acopio LIMIT 1")->fetchColumn();
    echo "– Punto de acopio ya existe (id={$punto_id})\n";
}

// ---- 4. Trabajadores ----
$trabajadores = [
    ['Administrador Demo', 'admin@renuevati.cl',       'Admin123!',  'administrador'],
    ['Supervisor Demo',    'supervisor@renuevati.cl',   'Super123!',  'supervisor'],
    ['Técnico Demo',       'tecnico@renuevati.cl',      'Tecni123!',  'tecnico'],
    ['Operario Demo',      'operario@renuevati.cl',     'Opera123!',  'operario'],
];

foreach ($trabajadores as [$nombre, $correo, $clave, $rol]) {
    $existe = $pdo->prepare("SELECT id FROM trabajador WHERE correo = ?");
    $existe->execute([$correo]);
    if ($existe->fetchColumn()) {
        echo "– Trabajador {$correo} ya existe\n";
        continue;
    }
    $hash = password_hash($clave, PASSWORD_ARGON2ID);
    $pdo->prepare("INSERT INTO trabajador (nombre, correo, hash_contrasena, rol) VALUES (?, ?, ?, ?)")
        ->execute([$nombre, $correo, $hash, $rol]);
    echo "✔ Trabajador: {$correo} ({$rol}) / clave: {$clave}\n";
}

// ---- 5. Usuario persona ----
$correo_u = 'juan@ejemplo.cl';
$existe_u = $pdo->prepare("SELECT id FROM usuario WHERE correo = ?");
$existe_u->execute([$correo_u]);
if (!$existe_u->fetchColumn()) {
    $hash = password_hash('Juan123!', PASSWORD_ARGON2ID);
    $pdo->prepare("
        INSERT INTO usuario (tipo, nombres, apellidos, correo, hash_contrasena,
                             estado, acepto_politica_en, correo_confirmado_en)
        VALUES ('persona', 'Juan', 'Demo', ?, ?, 'activa', NOW(), NOW())
    ")->execute([$correo_u, $hash]);
    $user_id = (int)$pdo->lastInsertId();
    echo "✔ Usuario creado: {$correo_u} / clave: Juan123!\n";
} else {
    $user_id = (int)$pdo->prepare("SELECT id FROM usuario WHERE correo = ?")->execute([$correo_u]) ? : 0;
    $user_id = (int)$pdo->query("SELECT id FROM usuario WHERE correo = '$correo_u'")->fetchColumn();
    echo "– Usuario {$correo_u} ya existe (id={$user_id})\n";
}

// ---- 6. Lote de stickers de prueba ----
$existe_lote = $pdo->query("SELECT COUNT(*) FROM lote_sticker")->fetchColumn();
if (!$existe_lote) {
    $admin_id = $pdo->query("SELECT id FROM trabajador WHERE rol = 'administrador' LIMIT 1")->fetchColumn();
    $pdo->prepare("
        INSERT INTO lote_sticker (tipo, punto_id, cantidad, creado_por)
        VALUES ('punto', ?, 30, ?)
    ")->execute([$punto_id, $admin_id]);
    $lote_id = (int)$pdo->lastInsertId();

    for ($i = 0; $i < 30; $i++) {
        $codigo = codigo_unico_sticker($pdo);
        $pdo->prepare("INSERT INTO sticker (codigo, lote_id) VALUES (?, ?)")
            ->execute([$codigo, $lote_id]);
    }

    echo "✔ Lote de stickers creado (id={$lote_id}, 30 stickers)\n";
} else {
    echo "– Lote de stickers ya existe\n";
}

echo "\n=== ¡Listo! ===\n";
echo "Ingresa en: {$env['APP_URL']}/publico/index.php\n\n";
echo "Credenciales de prueba:\n";
echo "  Persona:        juan@ejemplo.cl / Juan123!\n";
echo "  Operario:       operario@renuevati.cl / Opera123!\n";
echo "  Técnico:        tecnico@renuevati.cl / Tecni123!\n";
echo "  Supervisor:     supervisor@renuevati.cl / Super123!\n";
echo "  Administrador:  admin@renuevati.cl / Admin123!\n";
