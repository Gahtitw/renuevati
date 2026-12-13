<?php
// -- Las pruebas automáticas: revisan que todo funcione.
/**
 * RenuevaTI · Pruebas automáticas de las reglas principales (RNF-24).
 *
 *     C:\xampp\php\php.exe pruebas\ejecutar.php
 *
 * Revisa las reglas que no dependen de una pantalla: RUT, contraseñas, códigos
 * de sticker y de certificado, la máquina de estados, los destinos permitidos,
 * el cálculo de puntos, la cuenta de RenuevaTI y cuándo hace falta la aprobación de un supervisor.
 * También la innovación técnica: firma digital de los certificados, registro
 * encadenado con SHA-256, predicción del llenado, ruta óptima y llaves de sensores.
 *
 * No deja datos en la base: lo que necesita escribir lo hace dentro de una
 * transacción que al final se deshace.
 */
define('RTI_SIN_ALERTAS', true);   // las pruebas no disparan el detector de alertas
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Las pruebas se ejecutan desde la consola.');
}

$total = 0;
$fallas = [];
/** Compara lo obtenido con lo esperado y anota el resultado. */
function prueba(string $nombre, mixed $obtenido, mixed $esperado): void
{
    global $total, $fallas;
    $total++;
    if ($obtenido !== $esperado) {
        $fallas[] = $nombre . "\n      esperado: " . var_export($esperado, true) . "\n      obtenido: " . var_export($obtenido, true);
    }
}
/** ¿La función lanza una excepción? */
function falla(callable $accion): bool
{
    try {
        $accion();
    } catch (Throwable) {
        return true;
    }
    return false;
}
function grupo(string $titulo): void
{
    echo "· {$titulo}\n";
}

// ---------------------------------------------------------------------------
grupo('RUT');
prueba('dígito verificador de 12.345.678', rut_digito('12345678'), '5');
prueba('RUT válido con puntos y guion', rut_valido('12.345.678-5'), true);
prueba('RUT con dígito equivocado', rut_valido('12.345.678-9'), false);
prueba('RUT con K minúscula', rut_valido(' 6.345.678-k '), rut_digito('6345678') === 'K');
prueba('RUT demasiado corto', rut_valido('123-4'), false);
prueba('formato del RUT', rut_formatear('123456785'), '12.345.678-5');

grupo('Contraseñas');
prueba('contraseña corta', contrasena_problema('corta') !== null, true);
prueba('contraseña conocida', contrasena_problema('contrasena123') !== null, true);
prueba('contraseña repetitiva', contrasena_problema('aaaaaaaaaaaa') !== null, true);
prueba('contraseña con el nombre del dueño', contrasena_problema('Camila-arbol-verde', ['camila@correo.cl']) !== null, true);
prueba('contraseña larga y propia', contrasena_problema('tres arboles junto al rio'), null);
prueba('el hash es Argon2id', str_starts_with(contrasena_hash('tres arboles junto al rio'), '$argon2id$'), true);

grupo('Códigos de sticker y de certificado');
prueba('sticker escrito en minúsculas', sticker_codigo_normalizar('rti-st-7kq4m2xa'), 'RTI-ST-7KQ4M2XA');
prueba('sticker sin guiones', sticker_codigo_normalizar('RTIST7KQ4M2XA'), 'RTI-ST-7KQ4M2XA');
prueba('sticker leído dentro de una dirección', sticker_codigo_normalizar('https://renuevati.cl/s/RTI-IN-4TZP9KMA'), 'RTI-IN-4TZP9KMA');
prueba('sticker con letras que se confunden (O, I)', sticker_codigo_normalizar('RTI-ST-OOOOIIII'), '');
prueba('texto que no es un sticker', sticker_codigo_normalizar('hola'), '');
prueba('certificado solo con los 8 caracteres', certificado_codigo_normalizar('8hwk3tqp'), 'RTI-C-8HWK3TQP');
prueba('certificado con un cero', certificado_codigo_normalizar('RTI-C-8HWK3TQ0'), '');
prueba('los códigos nuevos no usan 0, O, 1 ni I', preg_match('/^[A-HJ-NP-Z2-9]{8}$/', codigo_aleatorio()), 1);

grupo('Series, pesos y textos');
prueba('serie con espacios y minúsculas', serie_normalizar(' 5cd 1234 xyz '), '5CD1234XYZ');
prueba('serie con símbolos', serie_valida('SERIE!!'), false);
prueba('peso con coma', peso_leer('2,15'), 2.15);
prueba('peso cero', peso_leer('0'), null);
prueba('peso sobre el máximo', peso_leer('501'), null);
prueba('peso que no es número', peso_leer('dos kilos'), null);
prueba('la serie pública se oculta', serie_oculta('5CD1234XYZ'), '••••••4XYZ');
prueba('nombre corto', nombre_corto('Diego Soto Rivas'), 'Diego S.');
prueba('las salidas se escapan', e('<script>alert(1)</script>'), '&lt;script&gt;alert(1)&lt;/script&gt;');

grupo('Planillas CSV de ejemplo (database/ejemplos)');
$leer_planilla = fn (string $archivo): array => csv_equipos_leer(RAIZ . '/database/ejemplos/' . $archivo, 0, []);
$r = $leer_planilla('planilla-oficina-22-equipos.csv');
prueba('la planilla de oficina se lee completa', [$r['error'], count($r['filas'] ?? []), count($r['errores'] ?? [])], [null, 22, 0]);
$r = $leer_planilla('planilla-con-errores.csv');
prueba('la planilla con errores marca cada fila mala', [count($r['filas'] ?? []), array_column($r['errores'] ?? [], 'fila')], [1, [3, 4, 5, 6, 7]]);

grupo('Voz natural del bot (Piper)');
prueba('montos en pesos, códigos fuera, horas y abreviaturas', voz_preparar_texto('El certificado RTI-C-8HWK3TQP vale **$12.000**, a 2 km, de 9:00 a 18:30. IA'),
    'El certificado vale 12.000 pesos, a 2 kilómetros, de 9 a 18 y 30. i a');
prueba('sin enlaces ni emojis', voz_preparar_texto('Mira https://renuevati.cl/x 🙂 aquí'), 'Mira aquí');
prueba('una huella inventada no abre archivos', [voz_archivo('../../app/config/config.local'), voz_archivo(str_repeat('z', 40))], [null, null]);
if (voz_disponible()) {
    $huella_voz = voz_sintetizar('Prueba de voz.');
    $audio_voz = $huella_voz ? (string) file_get_contents(voz_archivo($huella_voz), false, null, 0, 12) : '';
    prueba('Piper genera un .wav', str_starts_with($audio_voz, 'RIFF') && substr($audio_voz, 8, 4) === 'WAVE', true);
}

grupo('Máquina de estados: tabla de cambios');
prueba('hay 13 estados', count(ESTADOS_USUARIO), 13);
prueba('los estados finales no tienen salida', array_intersect(ESTADOS_FINALES, array_keys(TRANSICIONES)), []);
prueba('un Retenido no se clasifica ni se borra', array_keys(TRANSICIONES['retenido']), ['liberar', 'entregar_policia']);
prueba('solo el supervisor resuelve un Retenido', TRANSICIONES['retenido']['liberar'][1], ['supervisor']);
prueba('el dueño nunca ve «Retenido»', estado_texto('retenido'), 'En revisión');
prueba('el dueño no ve «Esperando aprobación»', estado_texto('esperando_aprobacion'), 'Por definir destino');
$destinos_validos = true;
foreach (TRANSICIONES as $acciones) {
    foreach ($acciones as [$nuevo]) {
        $destinos_validos = $destinos_validos && isset(ESTADOS_USUARIO[$nuevo]);
    }
}
prueba('todo cambio lleva a un estado que existe', $destinos_validos, true);

grupo('Máquina de estados: cambios reales (se deshacen al final)');
$pdo = bd();
$pdo->beginTransaction();
try {
    bd_consulta("INSERT INTO entrega (codigo, usuario_id, canal, creada_en) VALUES ('E-PRUEBA', NULL, 'anonima', ?)", [ahora()]);
    $entrega = (int) $pdo->lastInsertId();
    bd_consulta("INSERT INTO equipo (entrega_id, categoria_id, marca_modelo, modalidad, quito_cuenta, estado, creado_en, actualizado_en)
                 VALUES (?, 1, 'Equipo de la prueba automática', 'donar', 'no_aplica', 'en_traslado', ?, ?)", [$entrega, ahora(), ahora()]);
    $equipo = (int) $pdo->lastInsertId();
    $operario = ['tipo' => 'trabajador', 'id' => (int) bd_valor('SELECT id FROM trabajador ORDER BY id LIMIT 1')];

    prueba('un técnico no puede recibir en planta', falla(fn () => equipo_cambiar_estado($equipo, 'escanear_sticker', 'tecnico', $operario)), true);
    prueba('no se puede borrar un equipo En traslado', falla(fn () => equipo_cambiar_estado($equipo, 'borrado_completo', 'tecnico', $operario)), true);
    prueba('el operario lo recibe', equipo_cambiar_estado($equipo, 'escanear_sticker', 'operario', $operario), 'recibido');
    prueba('no se recibe dos veces', falla(fn () => equipo_cambiar_estado($equipo, 'escanear_sticker', 'operario', $operario)), true);
    prueba('el sistema lo retiene', equipo_cambiar_estado($equipo, 'retener', 'sistema', null), 'retenido');
    prueba('retenido no se clasifica', falla(fn () => equipo_cambiar_estado($equipo, 'clasificar_con_datos', 'operario', $operario)), true);
    prueba('el operario no puede liberarlo', falla(fn () => equipo_cambiar_estado($equipo, 'liberar', 'operario', $operario)), true);
    prueba('el supervisor lo libera', equipo_cambiar_estado($equipo, 'liberar', 'supervisor', $operario), 'recibido');
    prueba('se clasifica con datos', equipo_cambiar_estado($equipo, 'clasificar_con_datos', 'operario', $operario), 'por_diagnosticar');
    prueba('no se define destino sin borrar', falla(fn () => equipo_cambiar_estado($equipo, 'confirmar_destino', 'tecnico', $operario)), true);
    prueba('cada cambio queda en el historial', (int) bd_valor('SELECT COUNT(*) FROM historial_estado WHERE equipo_id = ?', [$equipo]), 4);
    prueba('un equipo que no existe', falla(fn () => equipo_cambiar_estado(0, 'retener', 'sistema', null)), true);
} finally {
    $pdo->rollBack();
}
prueba('la prueba no dejó datos', (int) bd_valor("SELECT COUNT(*) FROM entrega WHERE codigo = 'E-PRUEBA'"), 0);

grupo('Borrado y destinos permitidos');
$base = ['modalidad' => 'ganar_puntos', 'cuenta_bloqueada' => 0, 'certificado' => null, 'borrado_fallo' => false,
         'usuario_id' => 1, 'dueno_tipo' => 'persona', 'categoria_id' => 1, 'peso_kg' => 2.0];
prueba('sin problemas se permiten los tres métodos', borrado_metodos_permitidos($base), ['limpiar', 'purgar', 'destruir']);
prueba('si un borrado falló, solo Destruir', borrado_metodos_permitidos(['borrado_fallo' => true] + $base), ['destruir']);
prueba('con la cuenta bloqueada no se puede Purgar', borrado_metodos_permitidos(['cuenta_bloqueada' => 1] + $base), ['limpiar', 'destruir']);
prueba('Ganar puntos y funciona: se puede vender', destinos_permitidos($base, 'funciona')['vender'], null);
prueba('una donación nunca se vende', destinos_permitidos(['modalidad' => 'donar'] + $base, 'funciona')['vender'] !== null, true);
prueba('una donación sí se reacondiciona', destinos_permitidos(['modalidad' => 'donar'] + $base, 'funciona')['reacondicionar_donar'], null);
prueba('cuenta bloqueada: solo Reciclar', array_keys(array_filter(destinos_permitidos(['cuenta_bloqueada' => 1] + $base, 'funciona'), fn ($x) => $x === null)), ['reciclar']);
prueba('disco destruido: solo Reciclar', array_keys(array_filter(destinos_permitidos(['certificado' => ['metodo' => 'destruir']] + $base, 'funciona'), fn ($x) => $x === null)), ['reciclar']);
prueba('solo reciclaje: solo Reciclar', array_keys(array_filter(destinos_permitidos($base, 'solo_reciclaje'), fn ($x) => $x === null)), ['reciclar']);
prueba('recomendación si funciona y gana puntos', destino_recomendado($base, 'funciona')[0], 'vender');
prueba('recomendación si es donación', destino_recomendado(['modalidad' => 'donar'] + $base, 'funciona')[0], 'reacondicionar_donar');
prueba('recomendación con la cuenta bloqueada', destino_recomendado(['cuenta_bloqueada' => 1] + $base, 'funciona')[0], 'reciclar');

grupo('Puntos y aprobación del supervisor');
$tabla = (int) bd_valor("SELECT puntos FROM tabla_puntos WHERE categoria_id = 1 AND estado_equipo = 'funciona'");
prueba('los puntos salen de la tabla', puntos_sugeridos($base, 'funciona'), $tabla);
prueba('una donación da 0 puntos', puntos_sugeridos(['modalidad' => 'donar'] + $base, 'funciona'), 0);
prueba('una empresa da 0 puntos', puntos_sugeridos(['dueno_tipo' => 'empresa'] + $base, 'funciona'), 0);
prueba('una donación anónima da 0 puntos', puntos_sugeridos(['usuario_id' => null] + $base, 'funciona'), 0);
$cables = bd_fila("SELECT tp.categoria_id, tp.puntos FROM tabla_puntos tp WHERE tp.por_kg = 1 AND tp.estado_equipo = 'funciona' LIMIT 1");
if ($cables) {
    prueba('los cables se pagan por kilo', puntos_sugeridos(['categoria_id' => (int) $cables['categoria_id'], 'peso_kg' => 2.5] + $base, 'funciona'), (int) round($cables['puntos'] * 2.5));
}
$maximo = (int) parametro('ajuste_maximo', '20');
$alto = (int) parametro('monto_alto_valor', '300000');
prueba('sin ajuste no hace falta aprobación', destino_requiere_aprobacion(1000, 0, 'reciclar', null), null);
prueba('ajuste justo en el máximo: no hace falta', destino_requiere_aprobacion(1000, $maximo * 10, 'reciclar', null), null);
prueba('ajuste sobre el máximo: aprobación', destino_requiere_aprobacion(1000, $maximo * 10 + 1, 'reciclar', null), 'ajuste');
prueba('ajuste negativo sobre el máximo: aprobación', destino_requiere_aprobacion(1000, -($maximo * 10 + 1), 'reciclar', null), 'ajuste');
prueba('precio justo en el monto de alto valor: no hace falta', destino_requiere_aprobacion(1000, 0, 'vender', $alto), null);
prueba('precio sobre el monto de alto valor: aprobación', destino_requiere_aprobacion(1000, 0, 'vender', $alto + 1), 'alto_valor');
prueba('el precio solo importa si se vende', destino_requiere_aprobacion(1000, 0, 'reciclar', $alto + 1), null);
prueba('si RenuevaTI pierde: aprobación', destino_requiere_aprobacion(1000, 0, 'vender', 20000, -1), 'perdida');
prueba('si queda justo en cero: no hace falta', destino_requiere_aprobacion(1000, 0, 'vender', 20000, 0), null);

// ---------------------------------------------------------------------------
grupo('Economía de los puntos');
$eco = ['valor_punto' => 10, 'parte' => 25, 'bono' => 100, 'costo_equipo' => 2500, 'costo_borrado' => 5000, 'costo_venta' => 10];
prueba('25 % de $150.000 son 3.750 puntos', puntos_por_valor(150000, $eco), 3750);
prueba('se redondea a la decena', puntos_por_valor(85000, $eco), 2130);
prueba('sin valor no hay puntos', puntos_por_valor(0, $eco), 0);
$c = eco_cuenta(['tipo' => 'vender', 'precio' => 100000, 'reparacion' => 10000, 'puntos' => 2250, 'guarda_datos' => 1], $eco);
prueba('la cuenta de una venta: IVA', $c['iva'], 15966);
prueba('la cuenta de una venta: costos', $c['costos'], 10000 + 2500 + 5000 + 10000);
prueba('la cuenta de una venta: lo que queda', $c['queda'], 100000 - 15966 - 27500 - 22500);
prueba('al reciclar entra el material', eco_cuenta(['tipo' => 'reciclar', 'puntos' => 200, 'guarda_datos' => 1, 'peso_kg' => 4, 'material_kg' => 700], $eco)['queda'], 2800 - 2500 - 5000 - 2000);
prueba('al donar no entra nada', eco_cuenta(['tipo' => 'reacondicionar_donar', 'puntos' => 0, 'guarda_datos' => 0], $eco)['queda'], -2500);
foreach ([[1200, true, 0], [500, false, 0], [700, true, 25000], [0, true, 0]] as [$min, $datos, $rep]) {
    $desde = eco_precio_minimo($min, $datos, $rep, $eco);
    $queda = fn (int $precio): int => eco_cuenta(['tipo' => 'vender', 'precio' => $precio, 'reparacion' => $rep, 'guarda_datos' => $datos,
        'puntos' => max($min, puntos_por_valor(max(0, $precio - $rep), $eco))], $eco)['queda'];
    prueba("desde $$desde ya no se pierde (mínimo $min, reparación $rep)", $queda($desde + 500) >= 0 && $queda($desde - 2500) < 0, true);
}
prueba('se entiende lo ofrecido', puntos_ofrecidos(['puntos_ofrecidos' => '1:1200/700/200', 'categoria_id' => 1]), ['funciona' => 1200, 'se_puede_reparar' => 700, 'solo_reciclaje' => 200]);
prueba('lo ofrecido no vale si se corrigió la categoría', puntos_ofrecidos(['puntos_ofrecidos' => '1:1200/700/200', 'categoria_id' => 2]), []);
prueba('lo ofrecido mal escrito se ignora', puntos_ofrecidos(['puntos_ofrecidos' => 'x', 'categoria_id' => 1]), []);
prueba('lo ofrecido se respeta aunque la tabla baje', puntos_minimo(['puntos_ofrecidos' => '1:99999/1/1'] + $base, 'funciona'), 99999);
prueba('con la cuenta bloqueada se pagan los puntos de reciclaje', puntos_calcular(['cuenta_bloqueada' => 1] + $base, 'funciona', 200000)['regla'], 'reciclaje');
prueba('si el disco falló y se destruyó, también', puntos_calcular(['certificado' => ['metodo' => 'destruir'], 'borrado_fallo' => true] + $base, 'funciona', 200000)['regla'], 'reciclaje');
prueba('si se destruyó sin haber fallado, no pierde la persona', puntos_calcular(['certificado' => ['metodo' => 'destruir']] + $base, 'funciona')['regla'], 'minimo');
prueba('un equipo caro se paga por su valor', puntos_calcular($base, 'funciona', 1000000)['regla'], 'valor');
prueba('uno barato, con el mínimo', puntos_calcular($base, 'funciona', 1000)['regla'], 'minimo');
prueba('una donación no se calcula', puntos_calcular(['modalidad' => 'donar'] + $base, 'funciona', 100000)['puntos'], 0);
prueba('lo que se repara para ganar puntos se recomienda vender', destino_recomendado($base, 'se_puede_reparar')[0], 'vender');
prueba('lo que se repara para donar se recomienda donar', destino_recomendado(['modalidad' => 'donar'] + $base, 'se_puede_reparar')[0], 'reacondicionar_donar');
prueba('ninguna recompensa visible es injusta', array_filter(recompensas_todas(), fn ($r) => $r['activo'] && recompensa_justicia((int) $r['costo'], (int) $r['puntos']) !== 'justa'), []);
prueba('una recompensa regalada hace perder a la empresa', recompensa_justicia(7000, 400), 'pierde_empresa');
prueba('una recompensa cara hace perder a la persona', recompensa_justicia(5000, 1100), 'pierde_persona');
prueba('el código de canje se entiende sin guiones', canje_codigo_normalizar('rti k 8bctkrnh'), 'RTI-K-8BCTKRNH');
prueba('y solo con su final', canje_codigo_normalizar('8BCTKRNH'), 'RTI-K-8BCTKRNH');
prueba('un código con letras que no se usan no sirve', canje_codigo_normalizar('RTI-K-OI01OI01'), '');

// ---------------------------------------------------------------------------
grupo('Firma digital de los certificados (ECDSA P-256)');
$c = ['codigo' => 'RTI-C-PRUEBA22', 'equipo_id' => 1, 'emitido_en' => '2026-11-22 10:00:00', 'borrado_en' => '2026-11-22 09:58:00',
      'metodo' => 'purgar', 'tecnica' => 'Borrado criptográfico', 'herramienta' => 'Herramienta del fabricante', 'tecnico_id' => 5,
      'categoria' => 'Computador', 'marca_modelo' => 'Equipo de la prueba', 'serie' => 'ABC123XYZ'];
$contenido = certificado_contenido($c);
$firma = '';
openssl_sign($contenido, $firma, firma_clave_privada(), OPENSSL_ALGO_SHA256);
$calza = fn (string $texto, string $f): bool => @openssl_verify($texto, $f, firma_clave_publica(), OPENSSL_ALGO_SHA256) === 1;
prueba('la firma calza con su contenido', $calza($contenido, $firma), true);
prueba('si cambia el método, la firma deja de calzar', $calza(certificado_contenido(['metodo' => 'destruir'] + $c), $firma), false);
prueba('si cambia la serie, la firma deja de calzar', $calza(certificado_contenido(['serie' => 'ABC123XYZ9'] + $c), $firma), false);
prueba('si cambia la fecha del borrado, la firma deja de calzar', $calza(certificado_contenido(['borrado_en' => '2026-11-21 09:58:00'] + $c), $firma), false);
prueba('una firma inventada no calza', $calza($contenido, random_bytes(72)), false);
prueba('el contenido publicado no revela la serie', str_contains($contenido, 'ABC123XYZ'), false);
prueba('la serie se compara sin importar mayúsculas ni espacios', certificado_serie_huella($c['codigo'], ' abc123xyz ') === certificado_serie_huella($c['codigo'], 'ABC123XYZ'), true);
firma_vaciar_errores();
$no_validos = 0;
foreach (bd_filas('SELECT codigo FROM certificado') as $fila) {
    $no_validos += certificado_firma_estado($fila['codigo'])['estado'] === 'valida' ? 0 : 1;
}
prueba('todos los certificados guardados tienen su firma válida', $no_validos, 0);

grupo('Registro de actividad encadenado (SHA-256)');
$cadena = [];
$anterior = REGISTRO_GENESIS;
for ($i = 1; $i <= 5; $i++) {
    $fila = ['id' => 900 + $i, 'actor_tipo' => 'sistema', 'actor_id' => null, 'accion' => 'prueba', 'entidad' => 'sistema', 'entidad_id' => null,
             'antes' => null, 'despues' => "movimiento {$i}", 'ip' => null, 'creado_en' => "2026-11-22 10:0{$i}:00", 'secuencia' => $i];
    $fila['hash'] = $anterior = registro_hash($anterior, $i, $fila);
    $cadena[] = $fila;
}
prueba('una cadena intacta está íntegra', registro_revisar_cadena($cadena)['roto'], null);
$modificada = $cadena;
$modificada[2]['despues'] = 'movimiento cambiado';
prueba('un movimiento modificado se detecta en su lugar', registro_revisar_cadena($modificada)['roto']['secuencia'] ?? null, 3);
$sin_uno = $cadena;
unset($sin_uno[2]);
prueba('un movimiento borrado se detecta', [registro_revisar_cadena($sin_uno)['roto']['motivo'] ?? null, registro_revisar_cadena($sin_uno)['roto']['secuencia'] ?? null], ['falta', 3]);
prueba('la huella cambia con cualquier dato', registro_hash(REGISTRO_GENESIS, 1, ['ip' => '1.1.1.1'] + $cadena[0]) !== $cadena[0]['hash'], true);
prueba('el registro guardado en la base está íntegro', registro_verificar()['roto'], null);

grupo('Predicción del llenado (regresión lineal)');
$t0 = strtotime('2026-11-01 00:00:00');
$lecturas = [];
for ($k = 0; $k <= 6; $k++) {   // cada 12 horas, de 20 % a 50 %: 10 % por día
    $lecturas[] = ['nivel' => 20 + 5 * $k, 'origen' => 'sensor', 'creado_en' => date('Y-m-d H:i:s', $t0 + $k * 43200)];
}
$p = prediccion_llenado($lecturas, 80, $t0 + 3 * 86400);
prueba('el ritmo es la pendiente de la recta', $p['ritmo'] ?? null, 10.0);
prueba('estima el día en que llega al nivel de retiro', $p['fecha'] ?? null, '2026-11-07 00:00:00');
prueba('cuenta los días que faltan', $p['dias'] ?? null, 3.0);
prueba('una recta perfecta calza al 100 %', $p['r2'] ?? null, 1.0);
$con_retiro = array_merge($lecturas, [
    ['nivel' => 0, 'origen' => 'retiro', 'creado_en' => '2026-11-04 12:00:00'],
    ['nivel' => 10, 'origen' => 'sensor', 'creado_en' => '2026-11-05 00:00:00'],
    ['nivel' => 20, 'origen' => 'sensor', 'creado_en' => '2026-11-05 12:00:00'],
]);
prueba('un retiro reinicia la serie', prediccion_llenado($con_retiro, 80)['ritmo'] ?? null, 20.0);
$con_caida = $con_retiro;
$con_caida[7]['origen'] = 'sensor';
$con_caida[7]['nivel'] = 2;
prueba('una caída brusca del nivel también la reinicia', (prediccion_llenado($con_caida, 80)['lecturas'] ?? null), 3);
prueba('si el nivel no sube, no hay predicción', prediccion_llenado(array_map(fn ($l) => ['nivel' => 40] + $l, $lecturas), 80), null);
prueba('con menos de 3 lecturas, no hay predicción', prediccion_llenado(array_slice($lecturas, 0, 2), 80), null);

grupo('Ruta óptima del camión');
$km = distancia_km(-33.4378, -70.6505, -33.0389, -71.6289);
prueba('Santiago–Valparaíso en línea recta: unos 101 km', $km > 98 && $km < 104, true);
prueba('la distancia a uno mismo es cero', distancia_km(-33.45, -70.66, -33.45, -70.66), 0.0);
/** Todas las formas de ordenar una lista (para comparar con la fuerza bruta). */
function permutaciones(array $lista): Generator
{
    if (count($lista) <= 1) {
        yield $lista;
        return;
    }
    foreach ($lista as $i => $x) {
        $resto = $lista;
        unset($resto[$i]);
        foreach (permutaciones(array_values($resto)) as $p) {
            yield array_merge([$x], $p);
        }
    }
}
mt_srand(11);
$optimas = 0;
$casos = 25;
$completa = true;
for ($caso = 0; $caso < $casos; $caso++) {
    $lugares = [['lat' => -33.4425, 'lng' => -70.7460]];
    for ($i = 0; $i < 6; $i++) {
        $lugares[] = ['lat' => -33.35 - mt_rand(0, 2600) / 10000, 'lng' => -70.55 - mt_rand(0, 2400) / 10000];
    }
    $d = ruta_matriz($lugares);
    $ruta = ruta_optima($lugares);
    $intermedias = array_slice($ruta, 1, -1);
    sort($intermedias);
    $completa = $completa && $ruta[0] === 0 && end($ruta) === 0 && $intermedias === range(1, 6);
    $mejor = INF;
    foreach (permutaciones(range(1, 6)) as $orden) {
        $mejor = min($mejor, ruta_largo(array_merge([0], $orden, [0]), $d));
    }
    $optimas += abs(ruta_largo($ruta, $d) - $mejor) < 1e-6 ? 1 : 0;
}
prueba('la ruta sale de la planta, visita cada parada una vez y vuelve', $completa, true);
prueba("la ruta exacta es la óptima ({$casos} casos contra fuerza bruta)", $optimas, $casos);
$muchas = [['lat' => -33.4425, 'lng' => -70.7460]];
for ($i = 0; $i < RUTA_EXACTA_MAX + 4; $i++) {
    $muchas[] = ['lat' => -33.35 - mt_rand(0, 2600) / 10000, 'lng' => -70.55 - mt_rand(0, 2400) / 10000];
}
$d = ruta_matriz($muchas);
prueba('con muchas paradas (2-opt) es más corta que el orden de la lista',
    ruta_largo(ruta_optima($muchas), $d) < ruta_largo(array_merge(range(0, count($muchas) - 1), [0]), $d), true);

grupo('Fecha de los retiros');
$hoy = date('Y-m-d');
$ya_no = 'Ese retiro ya se confirmó o se canceló.';
prueba('se puede programar para hoy', retiro_fecha_admin_problema($hoy), null);
prueba('y hasta 90 días más', retiro_fecha_admin_problema(date('Y-m-d', strtotime('+90 days'))), null);
prueba('no para más adelante', retiro_fecha_admin_problema(date('Y-m-d', strtotime('+91 days'))) !== null, true);
prueba('ni para un día que ya pasó', retiro_reprogramar(0, date('Y-m-d', strtotime('-1 day'))), 'La fecha del retiro no puede ser anterior a hoy.');
prueba('una fecha que no existe', retiro_reprogramar(0, '2026-02-30'), 'Elige una fecha válida.');
prueba('un retiro que no existe', retiro_reprogramar(0, $hoy), $ya_no);
$retiro_confirmado = (int) bd_valor('SELECT id FROM retiro WHERE confirmado_en IS NOT NULL ORDER BY id LIMIT 1');
if ($retiro_confirmado) {
    prueba('un retiro confirmado no cambia de fecha', retiro_reprogramar($retiro_confirmado, $hoy), $ya_no);
}

grupo('Llaves de los sensores (se deshacen al final)');
prueba('una llave con otro formato no sirve', sensor_punto_de_llave('rti_s_123'), null);
prueba('una llave que no existe no sirve', sensor_punto_de_llave(SENSOR_PREFIJO . str_repeat('a', 40)), null);
$punto_prueba = (int) bd_valor('SELECT id FROM punto_acopio WHERE activo = 1 ORDER BY id DESC LIMIT 1');
if ($punto_prueba) {
    $pdo->beginTransaction();
    try {
        $llave = sensor_llave_crear($punto_prueba);
        prueba('la llave nueva tiene el formato esperado', (bool) preg_match('/^rti_s_[a-f0-9]{40}$/', (string) $llave), true);
        prueba('en la base solo queda su SHA-256', bd_valor('SELECT sensor_llave FROM punto_acopio WHERE id = ?', [$punto_prueba]), hash('sha256', (string) $llave));
        prueba('la llave identifica a su punto', (int) (sensor_punto_de_llave((string) $llave)['id'] ?? 0), $punto_prueba);
    } finally {
        $pdo->rollBack();
    }
}

grupo('Series con foto');
prueba('detecta que se parece a un reporte (se deshace)', (function () use ($pdo): array {
    $pdo->beginTransaction();
    try {
        $quien = (int) bd_valor('SELECT id FROM trabajador ORDER BY id LIMIT 1');
        bd_consulta("INSERT INTO reporte (serie_imei, origen, n_denuncia, fecha, creado_por) VALUES ('5CD8123XYZ', 'prueba', 'P-0', CURDATE(), ?)", [$quien]);
        return [reporte_parecido('5CD8I23XYZ')['serie_imei'] ?? null, reporte_parecido('5CD8123XYZ'), reporte_parecido('9ZZ7777QQQ')];
    } finally {
        $pdo->rollBack();
    }
})(), ['5CD8123XYZ', null, null]);

grupo('Llaves de acceso (passkeys, WebAuthn)');
/** Codificador CBOR mínimo, para armar respuestas como las de un dispositivo. */
function cbor_armar(mixed $v): string
{
    $cabeza = fn (int $tipo, int $n): string => $n < 24 ? chr($tipo << 5 | $n) : ($n < 256 ? chr($tipo << 5 | 24) . chr($n) : chr($tipo << 5 | 25) . pack('n', $n));
    if (is_int($v)) {
        return $v >= 0 ? $cabeza(0, $v) : $cabeza(1, -1 - $v);
    }
    if ($v instanceof stdClass) {   // bytes
        return $cabeza(2, strlen($v->b)) . $v->b;
    }
    if (is_string($v)) {
        return $cabeza(3, strlen($v)) . $v;
    }
    $s = $cabeza(5, count($v));
    foreach ($v as $k => $x) {
        $s .= cbor_armar($k) . cbor_armar($x);
    }
    return $s;
}
$bytes = fn (string $b): stdClass => (object) ['b' => $b];
$sitio = 'https://renuevati.cl';
$dominio = 'renuevati.cl';
$cnf = array_values(array_filter(firma_configuraciones_openssl()))[0] ?? null;
$opciones_ec = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] + ($cnf ? ['config' => $cnf] : []);
$opciones_rsa = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048] + ($cnf ? ['config' => $cnf] : []);
foreach (['ECDSA P-256' => $opciones_ec, 'RSA (Windows Hello)' => $opciones_rsa] as $nombre_alg => $opciones) {
    $privada = openssl_pkey_new($opciones);
    $detalle = openssl_pkey_get_details($privada);
    $cose = isset($detalle['ec'])
        ? [1 => 2, 3 => -7, -1 => 1, -2 => $bytes(str_pad($detalle['ec']['x'], 32, "\0", STR_PAD_LEFT)), -3 => $bytes(str_pad($detalle['ec']['y'], 32, "\0", STR_PAD_LEFT))]
        : [1 => 3, 3 => -257, -1 => $bytes($detalle['rsa']['n']), -2 => $bytes($detalle['rsa']['e'])];
    $id_credencial = random_bytes(32);
    $autenticador = fn (int $marcas, int $contador, string $rp, bool $con_llave): string => hash('sha256', $rp, true) . chr($marcas) . pack('N', $contador)
        . ($con_llave ? str_repeat("\0", 16) . pack('n', 32) . $id_credencial . cbor_armar($cose) : '');
    $cliente = fn (string $tipo, string $desafio, string $origen): string => json_encode(['type' => $tipo, 'challenge' => $desafio, 'origin' => $origen, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    $desafio = b64u_codificar(random_bytes(32));
    $registro = fn (int $marcas = 0x45, string $rp = 'renuevati.cl', ?string $de = null, string $or = 'https://renuevati.cl', string $tipo = 'webauthn.create'): array => [
        'id' => b64u_codificar($id_credencial),
        'clientDataJSON' => b64u_codificar($cliente($tipo, $de ?? $desafio, $or)),
        'attestationObject' => b64u_codificar(cbor_armar(['fmt' => 'none', 'attStmt' => [], 'authData' => $bytes($autenticador($marcas, 0, $rp, true))])),
    ];
    $llave = webauthn_comprobar_registro($registro(), $desafio, $sitio, $dominio);
    prueba("{$nombre_alg}: registra la llave y guarda su clave pública", [$llave['credencial'], str_contains($llave['clave_publica'], 'BEGIN PUBLIC KEY')], [b64u_codificar($id_credencial), true]);
    $firmar = function (int $marcas, int $contador, string $rp, string $de, string $or) use ($autenticador, $cliente, $privada, $id_credencial): array {
        $datos = $autenticador($marcas, $contador, $rp, false);
        $c = $cliente('webauthn.get', $de, $or);
        openssl_sign($datos . hash('sha256', $c, true), $firma, $privada, OPENSSL_ALGO_SHA256);
        return ['id' => b64u_codificar($id_credencial), 'clientDataJSON' => b64u_codificar($c), 'authenticatorData' => b64u_codificar($datos), 'signature' => b64u_codificar($firma)];
    };
    $buena = $firmar(0x05, 7, $dominio, $desafio, $sitio);
    prueba("{$nombre_alg}: un ingreso bien firmado sirve", webauthn_comprobar_ingreso($buena, $llave, $desafio, $sitio, $dominio), 7);
    $rechaza = fn (array $r, array $l = [], ?string $de = null): bool => falla(fn () => webauthn_comprobar_ingreso($r, $l + $llave, $de ?? $desafio, $sitio, $dominio));
    prueba("{$nombre_alg}: rechaza otra firma, otro desafío, otro sitio y otro dominio", [
        $rechaza(['signature' => b64u_codificar(random_bytes(70))] + $buena),
        $rechaza($buena, [], b64u_codificar(random_bytes(32))),
        $rechaza($firmar(0x05, 8, $dominio, $desafio, 'https://renuevati.cl.sitio-falso.com')),
        $rechaza($firmar(0x05, 8, 'sitio-falso.com', $desafio, $sitio)),
    ], [true, true, true, true]);
    prueba("{$nombre_alg}: exige verificar a la persona (huella, rostro o PIN)", $rechaza($firmar(0x01, 8, $dominio, $desafio, $sitio)), true);
    prueba("{$nombre_alg}: si el contador retrocede, la rechaza (puede ser una copia)", [$rechaza($buena, ['contador' => 9]), $rechaza($buena, ['contador' => 7])], [true, true]);
    prueba("{$nombre_alg}: rechaza un registro de otro sitio, de otro dominio o sin verificación", [
        falla(fn () => webauthn_comprobar_registro($registro(0x45, 'renuevati.cl', null, 'https://otro.cl'), $desafio, $sitio, $dominio)),
        falla(fn () => webauthn_comprobar_registro($registro(0x45, 'otro.cl'), $desafio, $sitio, $dominio)),
        falla(fn () => webauthn_comprobar_registro($registro(0x41), $desafio, $sitio, $dominio)),
        falla(fn () => webauthn_comprobar_registro($registro(0x45, 'renuevati.cl', null, 'https://renuevati.cl', 'webauthn.get'), $desafio, $sitio, $dominio)),
    ], [true, true, true, true]);
}
$_SESSION['webauthn'] = null;
$d1 = webauthn_desafio_crear('ingreso');
prueba('un desafío es de un solo uso', [webauthn_desafio_tomar('ingreso') === $d1, falla(fn () => webauthn_desafio_tomar('ingreso'))], [true, true]);
webauthn_desafio_crear('registro');
prueba('un desafío de registro no sirve para ingresar', falla(fn () => webauthn_desafio_tomar('ingreso')), true);
prueba('CBOR: enteros, texto, bytes y mapas anidados', (function () use ($bytes): array { $p = 0; return cbor_leer(cbor_armar(['a' => 300, 'b' => [-1 => $bytes('xyz')]]), $p); })(), ['a' => 300, 'b' => [-1 => 'xyz']]);
prueba('CBOR cortado o hostil no pasa', [falla(function () { $p = 0; cbor_leer("\x5a\xff\xff\xff\xff", $p); }), falla(function () { $p = 0; cbor_leer(str_repeat("\x81", 40), $p); })], [true, true]);

grupo('Alertas inteligentes');
prueba('cola de la t de Student (tabla: t = 2,086 con 20 gl)', round(estad_t_cola(2.086, 20), 4), 0.025);
prueba('cuantil de la t (tabla: 1 % con 5 gl)', round(estad_t_cuantil(0.01, 5), 3), 3.365);
prueba('cola binomial: 8 o más de 10 caras', round(estad_binomial_cola(8, 10, 0.5), 4), 0.0547);
prueba('puntaje según la rareza', [estad_puntaje(0.01), estad_puntaje(0.001), estad_puntaje(0.00001), estad_puntaje(0.5)], [50, 75, 99, 8]);
$pesos = [];
foreach ([0.28, 0.30, 0.31, 0.33, 0.35, 0.29, 0.36, 0.40, 0.25, 0.32] as $i => $kg) {
    $pesos[$i + 1] = ['valor' => $kg, 'ensena' => true, 'fija' => false];
}
$con_raro = $pesos + [99 => ['valor' => 3.0, 'ensena' => true, 'fija' => false]];
$m = alertas_aprender($con_raro, 0.28, 1.6);
prueba('un celular de 3 kg es rarísimo y no enseña', [$m['p'][99] < 0.0001, $m['n']], [true, 10]);
prueba('los normales no se marcan', min(array_diff_key($m['p'], [99 => 0])) > ALERTA_P, true);
$dos = alertas_aprender($con_raro + [100 => ['valor' => 2.9, 'ensena' => true, 'fija' => false]], 0.28, 1.6);
prueba('dos errores juntos no se tapan entre sí', [$dos['p'][99] < 0.0001, $dos['p'][100] < 0.0001], [true, true]);
$fija = alertas_aprender(array_replace($con_raro, [99 => ['valor' => 3.0, 'ensena' => true, 'fija' => true]]), 0.28, 1.6);
prueba('lo que el supervisor marca como normal sí enseña', [$fija['n'], $fija['maximo'] > $m['maximo']], [11, true]);
prueba('sin datos manda el conocimiento previo', round(alertas_aprender([], 0.28, 1.6)['tipico'], 2), 0.28);
prueba('si se corrió la coma, propone el peso', [alertas_peso_corregido(3.0, 0.16, 0.73), alertas_peso_corregido(0.02, 0.91, 16.7), alertas_peso_corregido(90, 0.1, 0.2)], [0.3, 2.0, null]);
prueba('un IMEI válido y uno con un dígito cambiado (Luhn)', [imei_valido('490154203237518'), imei_valido('490154203237519'), imei_mal_escrito('490154203237519')], [true, false, true]);
prueba('confundir 0 con O pesa la mitad', serie_distancia('5CD1230', '5CD123O'), 0.5);
prueba('dos caracteres intercambiados es un solo error', serie_distancia('5CD1234', '5CD1324'), 1.0);
prueba('iguales o muy distintas no son parecidas', [serie_parecida('5CD1234X', '5cd 1234x'), serie_parecida('5CD1234X', '8GH7761Y')], [null, null]);
prueba('dos IMEI válidos nunca son el mismo mal escrito', serie_parecida('490154203237518', '490154203237526'), null);
prueba('el detector escucha el registro de actividad', in_array('recibio_equipo', ALERTA_ACCIONES, true) && !empty($GLOBALS['rti_oyentes']), true);
$trabajadores = array_column(bd_filas("SELECT id FROM trabajador WHERE activo = 1 AND rol IN ('tecnico', 'supervisor') ORDER BY id LIMIT 2"), 'id');
if (count($trabajadores) === 2) {
    $pdo->beginTransaction();
    try {
        bd_consulta("INSERT INTO alerta (tipo, clave, puntaje, trabajador_id, explicacion, creado_en) VALUES ('ajuste', 'prueba-1', 80, ?, 'Prueba', ?)", [$trabajadores[0], ahora()]);
        $id_prueba = (int) $pdo->lastInsertId();
        prueba('nadie revisa una alerta sobre lo que hizo él mismo', alerta_revisar($id_prueba, 'normal', '', ['id' => $trabajadores[0]]) !== null, true);
        prueba('otra persona sí, y queda anotado', [alerta_revisar($id_prueba, 'confirmada', 'nota', ['id' => $trabajadores[1]]), bd_valor('SELECT estado FROM alerta WHERE id = ?', [$id_prueba])], [null, 'confirmada']);
        prueba('una alerta ya revisada no se revisa de nuevo', alerta_revisar($id_prueba, 'normal', '', ['id' => $trabajadores[1]]) !== null, true);
    } finally {
        $pdo->rollBack();
    }
}

grupo('Pasaporte digital (se deshace al final)');
prueba('pasaporte escrito en minúsculas', pasaporte_codigo_normalizar('rti-p-7qlzdfws'), 'RTI-P-7QLZDFWS');
prueba('pasaporte sin guiones', pasaporte_codigo_normalizar('RTIP7QLZDFWS'), 'RTI-P-7QLZDFWS');
prueba('pasaporte con una letra O', pasaporte_codigo_normalizar('RTI-P-7QLZDFWO'), '');
prueba('lo que se recicla no lleva pasaporte', [pasaporte_corresponde('reacondicionar_donar'), pasaporte_corresponde('vender'), pasaporte_corresponde('reciclar')], [true, true, false]);
// Un equipo con destino Reacondicionar y donar, certificado y serie, que aún no sale: se simula su salida.
$candidato = bd_fila(
    "SELECT d.equipo_id, COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) AS serie
       FROM destino d JOIN equipo q ON q.id = d.equipo_id JOIN certificado c ON c.equipo_id = d.equipo_id
       LEFT JOIN pasaporte pa ON pa.equipo_id = d.equipo_id
      WHERE d.tipo = 'reacondicionar_donar' AND d.confirmado_en IS NOT NULL AND d.salida IS NULL AND pa.firma IS NULL
        AND COALESCE(NULLIF(q.serie_leida, ''), q.serie_declarada) <> ''
      ORDER BY d.equipo_id LIMIT 1"
);
if ($candidato) {
    $equipo_prueba = (int) $candidato['equipo_id'];
    $pdo->beginTransaction();
    try {
        $codigo = pasaporte_reservar($equipo_prueba);
        prueba('el código reservado tiene el formato esperado', (bool) preg_match('/^RTI-P-[A-HJ-NP-Z2-9]{8}$/', $codigo), true);
        prueba('reservar de nuevo (reimprimir) da el mismo código', pasaporte_reservar($equipo_prueba), $codigo);
        prueba('antes de salir, el pasaporte está en preparación', pasaporte_verificar($codigo)['estado'], 'en_preparacion');
        bd_consulta("UPDATE destino SET salida = 'donado', salida_en = ? WHERE equipo_id = ?", [ahora(), $equipo_prueba]);
        pasaporte_emitir($equipo_prueba, ['tipo' => 'sistema', 'id' => null]);
        $v = pasaporte_verificar($codigo);
        prueba('al salir se firma: firma y certificado válidos', [$v['estado'], $v['firma_valida'], $v['certificado']], ['valido', true, 'valida']);
        prueba('su huella queda en el registro (se sella al confirmarse)', [$v['anclaje']['estado'], (bool) bd_valor("SELECT COUNT(*) FROM registro_actividad WHERE entidad = 'pasaporte' AND entidad_id = ? AND despues = ?", [$codigo, 'sha256:' . $v['huella']])], ['pendiente', true]);
        prueba('la historia llega hasta el pasaporte', array_slice(array_column(pasaporte_hitos($v['datos']), 'clave'), -3), ['destino', 'salida', 'pasaporte']);
        $serie = serie_normalizar((string) $candidato['serie']);
        prueba('ni el contenido firmado ni el JSON muestran la serie',
            [str_contains($v['contenido'], $serie), str_contains(json_encode(pasaporte_json($v), JSON_UNESCAPED_UNICODE), $serie)], [false, false]);
        prueba('la serie del equipo coincide; otra no', [pasaporte_serie_coincide($codigo, (string) $candidato['serie']), pasaporte_serie_coincide($codigo, 'OTRA12345')], [true, false]);
        bd_consulta("UPDATE equipo SET marca_modelo = CONCAT(COALESCE(marca_modelo, ''), ' (cambiado)') WHERE id = ?", [$equipo_prueba]);
        prueba('si alguien cambia un dato en la base, la firma lo detecta', pasaporte_verificar($codigo)['estado'], 'alterado');
    } finally {
        $pdo->rollBack();
    }
    prueba('la prueba no dejó pasaporte', pasaporte_de_equipo($equipo_prueba)['firma'] ?? null, null);
}
$sellado = bd_fila('SELECT ' . implode(', ', REGISTRO_CAMPOS_SELLO) . ', secuencia, hash FROM registro_actividad WHERE secuencia IS NOT NULL ORDER BY secuencia DESC LIMIT 1');
if ($sellado) {
    prueba('un eslabón guardado calza con el anterior', registro_eslabon_integro($sellado), true);
    prueba('un eslabón con un dato cambiado no calza', registro_eslabon_integro(['accion' => 'otra_accion'] + $sellado), false);
}

grupo('Ayuda a la comunidad: reparto justo');
$cand = fn (int $id, int $personas, int $tiene, int $cantidad, string $desde = '2026-01-01') => ['id' => $id, 'organizacion' => "Pedido {$id}", 'personas' => $personas, 'tiene' => $tiene, 'cantidad' => $cantidad, 'desde' => $desde];
$ids = fn (array $orden): array => array_column($orden, 'id');
prueba('va donde más personas comparten cada equipo', $ids(reparto_ordenar([$cand(1, 60, 1, 9), $cand(2, 120, 4, 9), $cand(3, 100, 2, 9)])), [3, 1, 2]);   // 60÷2 = 30, 120÷5 = 24, 100÷3 = 33,3
prueba('quien no recibe ninguno va antes, aunque sean pocas personas', $ids(reparto_ordenar([$cand(1, 500, 1, 9), $cand(2, 20, 0, 2)])), [2, 1]);
prueba('quien ya recibió todo lo que pidió queda fuera', $ids(reparto_ordenar([$cand(1, 500, 4, 4), $cand(2, 20, 1, 2)])), [2]);
prueba('en un empate va el pedido más antiguo', $ids(reparto_ordenar([$cand(1, 80, 1, 9, '2026-03-01'), $cand(2, 120, 2, 9, '2026-02-01')])), [2, 1]);   // 80÷2 = 120÷3 = 40
prueba('y lo explica', str_contains(reparto_elegir([$cand(1, 80, 1, 9, '2026-03-01'), $cand(2, 120, 2, 9, '2026-02-01')])['texto'], 'Empata con Pedido 1'), true);
prueba('manda quien dona, si ese pedido todavía lo necesita', [reparto_elegir([$cand(1, 500, 0, 9), $cand(2, 20, 1, 2)], 2)['id'], reparto_elegir([$cand(1, 500, 0, 9), $cand(2, 20, 2, 2)], 2)['id']], [2, 1]);
prueba('sin pedidos que lo necesiten no va a nadie', reparto_elegir([$cand(1, 500, 4, 4)]), null);
$equipo_r = fn (int $id, ?int $preferido = null) => ['id' => $id, 'categoria_id' => 1, 'preferido' => $preferido, 'desde' => '2026-01-0' . $id];
$sim = reparto_simular(array_map(fn ($n) => $equipo_r($n), range(1, 8)), [1 => [$cand(1, 120, 0, 10), $cand(2, 60, 0, 10), $cand(3, 30, 0, 10)]]);
$cuenta = array_count_values(array_map(fn ($r) => $r[1]['id'], $sim));
prueba('8 equipos entre 120, 60 y 30 personas: D\'Hondt da 5, 2 y 1', [$cuenta[1], $cuenta[2], $cuenta[3]], [5, 2, 1]);
prueba('los tres primeros van uno a cada pedido', $ids(array_column(array_slice($sim, 0, 3), 1)), [1, 2, 3]);
$sim = reparto_simular([$equipo_r(1), $equipo_r(2, 3)], [1 => [$cand(1, 120, 0, 1), $cand(3, 30, 0, 1)]]);
prueba('lo que su dueño destinó se reparte primero', [$sim[0][0]['id'], $sim[0][1]['id'], $sim[1][1]['id']], [2, 3, 1]);
prueba('nadie recibe más de lo que pidió', array_map(fn ($r) => $r[1]['id'] ?? null, reparto_simular(array_map(fn ($n) => $equipo_r($n), range(1, 4)), [1 => [$cand(1, 500, 0, 2), $cand(2, 10, 0, 1)]])), [1, 2, 1, null]);
prueba('el cociente se escribe como en Chile', [reparto_cociente(40.0), reparto_cociente(100 / 3)], ['40', '33,3']);

grupo('Ayuda a la comunidad: pedidos, puntos y actas (se deshace al final)');
prueba('códigos de seguimiento y de acta', [pedido_codigo_normalizar('rti-a-escuela2'), pedido_codigo_normalizar('RTIAESCUELA2'), pedido_codigo_normalizar('RTI-A-ESCUELA0'), acta_codigo_normalizar('rti-d-7qlzdfws'), acta_codigo_normalizar('RTI-C-7QLZDFWS')],
    ['RTI-A-ESCUELA2', 'RTI-A-ESCUELA2', '', 'RTI-D-7QLZDFWS', '']);
prueba('el texto público no admite correos, celulares ni RUT', array_map('texto_con_datos_personales', ['escríbeme a ana@correo.cl', 'llámame al +56 9 8765 4321', 'mi RUT es 12.345.678-5', 'somos 120 alumnos de 5° a 8° y 30 vecinos']), [true, true, true, false]);
prueba('se cuenta en singular y en plural', [categoria_contar('Computador', 1), categoria_contar('Pantalla', 4), texto_enumerar(['a', 'b', 'c'])], ['1 computador', '4 pantallas', 'a, b y c']);
$bueno = ['organizacion' => 'Escuela de la prueba', 'tipo' => 'escuela', 'rut' => '65999123' . rut_digito('65999123'), 'comuna' => 'Renca', 'direccion' => 'Calle de prueba 123', 'contacto' => 'Ana Prueba',
          'correo' => 'prueba@ejemplo.cl', 'personas' => '50', 'motivo' => 'Necesitamos equipos para que los alumnos hagan sus tareas en la escuela.', 'items' => ['1' => '2', '3' => '1']];
prueba('un pedido bien escrito no tiene errores', pedido_validar($bueno)[1], []);
$errores_de = fn (array $cambio): array => array_keys(pedido_validar($cambio + $bueno)[1]);
prueba('revisa cada campo', [$errores_de(['rut' => '12345678' . rut_digito('12345678')]), $errores_de(['comuna' => 'Valparaíso']), $errores_de(['personas' => '0']), $errores_de(['items' => ['1' => '31']]), $errores_de(['items' => ['6' => '2']]), $errores_de(['items' => ['1' => '-2']]), $errores_de(['tipo' => 'empresa'])],
    [['rut'], ['comuna'], ['personas'], ['items'], ['items'], ['items'], ['tipo']]);
$admin_p = bd_fila("SELECT id, nombre FROM trabajador WHERE rol = 'administrador' AND activo = 1 ORDER BY id LIMIT 1");
$tecnico_p = bd_fila("SELECT id, nombre FROM trabajador WHERE rol = 'tecnico' AND activo = 1 ORDER BY id LIMIT 1");
$persona_p = bd_fila("SELECT * FROM usuario WHERE tipo = 'persona' AND estado = 'activa' AND eliminado_en IS NULL ORDER BY id LIMIT 1");
if ($admin_p && $tecnico_p && $persona_p) {
    $pdo->beginTransaction();
    try {
        bd_consulta("INSERT INTO pedido (codigo, organizacion, tipo, rut, comuna, direccion, contacto, correo, personas, motivo, estado, acepto_politica_en, creado_en, confirmado_en, decidido_por, decidido_en)
                     VALUES ('RTI-A-PRUEBA22', 'Escuela de la prueba', 'escuela', ?, 'Renca', 'Calle de prueba 123', 'Ana Prueba', 'prueba@ejemplo.cl', 5000, ?, 'publicado', ?, ?, ?, ?, ?)",
            [rut_normalizar($bueno['rut']), $bueno['motivo'], ahora(), ahora(), ahora(), $admin_p['id'], ahora()]);
        $pedido_p = (int) $pdo->lastInsertId();
        bd_consulta('INSERT INTO pedido_item (pedido_id, categoria_id, cantidad) VALUES (?, 1, 2), (?, 3, 1)', [$pedido_p, $pedido_p]);
        prueba('una organización tiene un pedido en curso a la vez', $errores_de([]), ['rut']);
        prueba('el pedido acepta solo lo que pidió', [pedido_acepta($pedido_p, 1), pedido_acepta($pedido_p, 2)], [true, false]);
        prueba('lo público no incluye contacto, RUT ni dirección', array_intersect(['rut', 'direccion', 'contacto', 'correo', 'codigo'], array_keys(pedido_publico($pedido_p))), []);

        $saldo_p = puntos_saldo((int) $persona_p['id']);
        $ganados_p = (int) bd_valor("SELECT COALESCE(SUM(puntos), 0) FROM movimiento_puntos WHERE usuario_id = ?", [$persona_p['id']]);
        bd_consulta('INSERT INTO aporte (usuario_id, pedido_id, puntos, pesos, creado_en) VALUES (?, ?, 120, ?, ?)', [$persona_p['id'], $pedido_p, puntos_a_pesos(120), ahora()]);
        prueba('donar puntos los descuenta del saldo y los suma al fondo', [puntos_saldo((int) $persona_p['id']), fondo_pedido($pedido_p)['saldo']], [$saldo_p - 120, puntos_a_pesos(120)]);
        prueba('aparece en el historial de la persona', (int) (array_values(array_filter(puntos_historial((int) $persona_p['id']), fn ($m) => $m['tipo'] === 'aporte' && (int) $m['nota'] === $pedido_p))[0]['puntos'] ?? 0), -120);
        $ayuda_p = fn (): array => array_values(array_filter(ayuda_de_usuario((int) $persona_p['id']), fn ($a) => (int) $a['id'] === $pedido_p))[0] ?? [];
        prueba('quien donó puntos todavía no ve una entrega', [$ayuda_p()['puntos'] ?? null, $ayuda_p()['recibida_en'] ?? null], [120, null]);
        bd_consulta("INSERT INTO acta (codigo, pedido_id, organizacion, comuna, entregada_por, entregada_en, recibida_por, recibida_en, mensaje)
                     VALUES ('RTI-D-PRUEBA22', ?, 'Escuela de la prueba', 'Renca', ?, ?, 'Ana Prueba', ?, 'Gracias por ayudar.'),
                            ('RTI-D-PRUEBA23', ?, 'Escuela de la prueba', 'Renca', ?, ?, 'Ana Prueba', ?, 'Esto fue antes.')",
            [$pedido_p, $tecnico_p['id'], ahora(), ahora(), $pedido_p, $tecnico_p['id'], '2020-01-01 10:00:00', ahora()]);
        prueba('cuando la organización confirma, lo ve con su mensaje (no las entregas de antes)', [$ayuda_p()['equipos'] ?? null, ($ayuda_p()['recibida_en'] ?? null) !== null, $ayuda_p()['mensaje'] ?? null], [0, true, 'Gracias por ayudar.']);
        bd_consulta("UPDATE acta SET mensaje_oculto = 1 WHERE codigo = 'RTI-D-PRUEBA22'");
        prueba('si el administrador ocultó el mensaje, no se muestra', $ayuda_p()['mensaje'] ?? null, null);
        bd_consulta("DELETE FROM acta WHERE codigo IN ('RTI-D-PRUEBA22', 'RTI-D-PRUEBA23')");
        $comun_p = fondo_comun();
        prueba('el fondo paga hasta donde alcanza, y después lo que sobró de otros', fondo_cubre($pedido_p, puntos_a_pesos(120) + 500), ['pedido' => puntos_a_pesos(120), 'comun' => min(500, $comun_p)]);

        // Dos computadores ya listos para donar: se entregan con un acta.
        bd_consulta("INSERT INTO entrega (codigo, usuario_id, canal, creada_en) VALUES ('E-PRUEBA2', NULL, 'anonima', ?)", [ahora()]);
        $entrega_p = (int) $pdo->lastInsertId();
        $listos_p = [];
        foreach (['Notebook de prueba uno', 'Notebook de prueba dos', 'Monitor de prueba'] as $i => $modelo) {
            bd_consulta("INSERT INTO equipo (entrega_id, categoria_id, marca_modelo, modalidad, quito_cuenta, estado, creado_en, actualizado_en) VALUES (?, ?, ?, 'donar', 'no_aplica', 'con_destino', ?, ?)", [$entrega_p, $i === 2 ? 3 : 1, $modelo, ahora(), ahora()]);
            $listos_p[] = (int) $pdo->lastInsertId();
            bd_consulta("INSERT INTO destino (equipo_id, tipo, estado_equipo, pedido_id, confirmado_por, confirmado_en) VALUES (?, 'reacondicionar_donar', 'funciona', ?, ?, ?)", [end($listos_p), $pedido_p, $tecnico_p['id'], ahora()]);
        }
        $avance_p = pedidos_avance([$pedido_p])[$pedido_p];
        prueba('el avance cuenta lo que está en preparación', [$avance_p['preparacion'], $avance_p['entregados'], $avance_p['faltan']], [3, 0, 0]);
        prueba('completo el cupo, ya no acepta más', pedido_acepta($pedido_p, 1), false);
        prueba('sin equipos marcados no hay entrega', acta_emitir($pedido_p, [], $tecnico_p)['error'] !== null, true);
        pedido_soltar_equipo($listos_p[0]);
        prueba('si el supervisor rechaza el destino, el cupo queda libre', pedido_acepta($pedido_p, 1), true);
    } finally {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
$acta_p = bd_valor('SELECT codigo FROM acta WHERE firma IS NOT NULL ORDER BY id LIMIT 1');
if ($acta_p) {
    prueba('un acta emitida es válida y está anclada', [acta_verificar($acta_p)['estado'], acta_verificar($acta_p)['anclaje']['estado']], ['valida', 'integro']);
    $pdo->beginTransaction();
    try {
        bd_consulta('UPDATE equipo q JOIN destino d ON d.equipo_id = q.id JOIN acta a ON a.id = d.acta_id SET q.marca_modelo = ? WHERE a.codigo = ?', ['Equipo cambiado', $acta_p]);
        prueba('si alguien cambia uno de sus equipos, el acta lo delata', acta_verificar($acta_p)['estado'], 'alterada');
    } finally {
        $pdo->rollBack();
    }
    prueba('el acta no contiene a quién donó ni a quién recibió', preg_match('/@|\b\d{7,8}-[\dk]\b|RTI-A-/i', (string) acta_contenido($acta_p)), 0);
}

grupo('Ayuda de las pantallas internas');
$ayudas = ayuda_interna();
prueba('cada pantalla dice para qué sirve, qué hace, cómo se usa y quién la ve', array_keys(array_filter($ayudas, fn ($a) => trim($a['para'] ?? '') === '' || trim($a['hace'] ?? '') === '' || !$a['pasos'] || !$a['roles'])), []);
prueba('lo que dice «para qué sirve» es breve: una o dos frases', array_keys(array_filter($ayudas, fn ($a) => mb_strlen($a['para']) > 160)), []);
$usadas = [];
foreach (array_merge(glob(RAIZ . '/*/*.php') ?: [], glob(RAIZ . '/*.php') ?: []) as $archivo) {
    if (preg_match_all("/vista_ayuda_interna\\((?:\\$[a-z_]+ \\? )?'([a-z-]+)'(?: : '([a-z-]+)')?\\)/", (string) file_get_contents($archivo), $m, PREG_SET_ORDER)) {
        foreach ($m as $x) { $usadas[] = $x[1]; if (!empty($x[2])) { $usadas[] = $x[2]; } }
    }
}
prueba('toda pantalla que muestra la ayuda la tiene escrita (' . count(array_unique($usadas)) . ' pantallas)', array_values(array_diff($usadas, array_keys($ayudas))), []);
prueba('no quedan valores sin reemplazar en la ayuda', preg_match('/\{[a-z_]+\}/', json_encode($ayudas, JSON_UNESCAPED_UNICODE)), 0);

grupo('Asistente con IA (procesamiento de lenguaje natural)');
prueba('normaliza: minúsculas, sin tildes ni signos', asistente_normalizar('¿Dónde DEJO mi celu?'), 'donde dejo mi celu');
$e = asistente_entender('certifcado falso');
prueba('corrige errores de tipeo', $e['correcciones'][0] ?? null, ['certifcado', 'certificado']);
$e = asistente_entender('reciben laptops?');
prueba('entiende sinónimos y detecta el tipo de equipo', [$e['intencion'], $e['entidades']['categoria'] ?? null], ['reciben', 'Computador']);
$e = asistente_entender('hay algún punto en la reina?');
prueba('detecta la comuna y la reemplaza por su tipo', [$e['entidades']['comuna'] ?? null, in_array('comuna', $e['palabras'], true)], ['La Reina', true]);
prueba('lee un código de certificado escrito de corrido', asistente_entender('el codigo rtic8hwk3tqp es valido?')['entidades']['certificado'] ?? null, 'RTI-C-8HWK3TQP');
prueba('"no prende" es un equipo para reparar', asistente_entender('puntos por un notebook que no prende')['entidades']['estado'] ?? null, 'se_puede_reparar');
prueba('"chatarra" es solo reciclaje', asistente_entender('cuantos puntos por un celular chatarra')['entidades']['estado'] ?? null, 'solo_reciclaje');
$e = asistente_entender('¿y en Maipú?', ['intencion' => 'donde', 'entidades' => []]);
prueba('sigue el tema anterior: "¿y en Maipú?"', [$e['intencion'], $e['origen'], $e['entidades']['comuna'] ?? null], ['donde', 'contexto', 'Maipú']);
$e = asistente_entender('¿y si no funciona?', ['intencion' => 'cuantos_puntos', 'entidades' => ['categoria' => 'Computador']]);
prueba('sigue el tema anterior: "¿y si no funciona?"', [$e['intencion'], $e['entidades']['categoria'] ?? null, $e['entidades']['estado'] ?? null],
    ['cuantos_puntos', 'Computador', 'se_puede_reparar']);
prueba('no inventa respuestas fuera de tema', asistente_entender('cual es la capital de francia')['intencion'], null);
prueba('reconoce marcas de celular y de notebook', [asistente_entender('cuantos puntos por un samsung')['entidades']['categoria'] ?? null,
    asistente_entender('cuantos puntos por un lenovo')['entidades']['categoria'] ?? null], ['Celular o tablet', 'Computador']);
prueba('fuera de tema dice que no sabe (sin inventar)', [asistente_entender('cuentame un chiste')['intencion'], asistente_entender('cuentame un chiste')['origen']], [null, 'fuera_de_tema']);
$_SESSION = [];
prueba('explica un estado con las palabras de la Ayuda', str_contains(implode(' ', asistente_responder('que significa en traslado')['texto']), 'Va en el camión'), true);
$_SESSION = [];
prueba('no promete dinero: habla de puntos y de su valor', str_contains(implode(' ', asistente_responder('me pagan en plata?')['texto']), '$' . parametro('valor_punto', '10')), true);
$bateria = require RAIZ . '/pruebas/asistente-bateria.php';
foreach (['ajuste' => 95, 'validacion' => 80, 'ajuste2' => 95, 'validacion2' => 90, 'validacion3' => 90] as $grupo => $minimo) {
    $aciertos = count(array_filter($bateria[$grupo], fn ($p) => asistente_entender($p[0])['intencion'] === $p[1]));
    $porcentaje = round($aciertos / count($bateria[$grupo]) * 100, 1);
    prueba("acierta al menos el {$minimo} % de la batería de {$grupo} (hoy {$porcentaje} %)", $porcentaje >= $minimo, true);
}
$_SESSION = [];
$tabla = (int) bd_valor("SELECT tp.puntos FROM tabla_puntos tp JOIN categoria c ON c.id = tp.categoria_id WHERE c.nombre = 'Computador' AND tp.estado_equipo = 'funciona'");
$r = asistente_responder('cuántos puntos me dan por un notebook que funciona');
prueba('responde con el dato real de la tabla de puntos', str_contains(implode(' ', $r['texto']), numero_cl($tabla)), true);
prueba('explica cómo entendió la pregunta', count($r['analisis']['pasos']) >= 4, true);
$primera = function (string $pregunta): string { $_SESSION = []; return implode(' ', asistente_responder($pregunta)['texto']); };
prueba('comunidad: quien quiere dar, quien pide y quien sigue su pedido reciben respuestas distintas',
    [str_contains($primera('puedo donar mis puntos a una escuela'), 'elige **Donar**'), str_contains($primera('mi escuela necesita notebooks, como pido'), 'toca “Pedir equipos”'), str_contains($primera('como sigo el pedido de mi organizacion'), 'RTI-A-')],
    [true, true, true]);
prueba('no guarda en la sesión lo que escribió la persona', str_contains(json_encode($_SESSION), 'notebook'), false);
$codigo = bd_valor('SELECT codigo FROM certificado ORDER BY id LIMIT 1');
if ($codigo) {
    $pdo->beginTransaction();   // la consulta anota un intento en el límite por conexión: se deshace
    try {
        prueba('verifica un certificado real desde el chat', asistente_responder('verifica ' . $codigo)['tarjeta']['estado'] ?? null, 'ok');
    } finally {
        $pdo->rollBack();
    }
}
$codigo = bd_valor('SELECT codigo FROM pasaporte WHERE firma IS NOT NULL ORDER BY id LIMIT 1');
if ($codigo) {
    $pdo->beginTransaction();   // igual que arriba: se deshace el intento que se anota
    try {
        prueba('verifica un pasaporte real desde el chat', asistente_responder('revisa el pasaporte ' . $codigo)['tarjeta']['titulo'] ?? null, 'Historia verificada');
    } finally {
        $pdo->rollBack();
    }
}
prueba('explica qué es el pasaporte digital', asistente_entender('qué es el pasaporte digital')['intencion'], 'pasaporte');
$_SESSION = [];

// ---------------------------------------------------------------------------
echo "\n", $fallas ? 'FALLARON ' . count($fallas) . " de {$total} pruebas:\n  - " . implode("\n  - ", $fallas) . "\n" : "Pasaron las {$total} pruebas.\n";
exit($fallas ? 1 : 0);
