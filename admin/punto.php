<?php
// -- Crear o editar un punto de acopio, y la llave de su sensor.
/**
 * Crear o editar un punto de acopio (CU-38, RF-31).
 * Los puntos no se eliminan: se desactivan, y así dejan de verse en el mapa.
 *
 * En un punto que ya existe se puede conectar un sensor de llenado: se crea una
 * llave que se muestra una sola vez y con la que el sensor envía su nivel a
 * api/sensor.php. Del lado del servidor solo queda su SHA-256.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$id = (int) ($_GET['id'] ?? 0);
$punto = $id ? punto_por_id($id) : null;

if ($id && !$punto) {
    error_pagina(404, 'No encontramos ese punto de acopio', 'Vuelve a la lista y elige otro.');
}

$v = $punto ?? ['nombre' => '', 'comuna' => '', 'direccion' => '', 'latitud' => '', 'longitud' => '', 'horario' => '', 'activo' => 1];
$errores = [];

if (es_post()) {
    csrf_verificar();
    $accion = entrada('accion');
    if ($id && $accion === 'sensor_conectar') {
        // La llave se guarda en la sesión solo hasta mostrarla una vez, sin pasar por la dirección.
        $_SESSION['sensor_llave_nueva'] = ['punto' => $id, 'llave' => sensor_llave_crear($id)];
        aviso('exito', $punto['sensor_llave'] ? 'Creaste una llave nueva: la anterior dejó de funcionar.' : 'Sensor conectado. Copia su llave ahora.');
        redirigir('admin/punto.php?id=' . $id . '#sensor-titulo');
    }
    if ($id && $accion === 'sensor_desconectar') {
        sensor_desconectar($id);
        aviso('exito', 'Desconectaste el sensor: su llave ya no funciona. El nivel se vuelve a anotar a mano.');
        redirigir('admin/punto.php?id=' . $id . '#sensor-titulo');
    }
    if ($id && $accion === 'sensor_probar') {
        $nivel = filter_var(entrada('nivel'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        if ($nivel === false) {
            aviso('error', 'El nivel de prueba es un número entre 0 y 100.');
        } else {
            $r = sensor_recibir($punto, $nivel, 'simulado');
            aviso('exito', 'Lectura de prueba recibida: ' . $nivel . ' %.' . ($r['requiere_retiro'] ? ' El punto llegó al nivel de retiro.' : '') . ' Mírala aparecer sola en «Ahora mismo», en el Panel de impacto.');
        }
        redirigir('admin/punto.php?id=' . $id . '#sensor-titulo');
    }
    foreach (['nombre', 'comuna', 'direccion', 'latitud', 'longitud', 'horario'] as $campo) {
        $v[$campo] = mb_substr(entrada($campo), 0, 250);
    }
    $v['activo'] = !empty($_POST['activo']) ? 1 : 0;
    $errores = punto_guardar($id ?: null, $v);
    if (!$errores) {
        aviso('exito', $id ? 'Guardaste los cambios de ' . $v['nombre'] . '.' : 'Creaste el punto ' . $v['nombre'] . '. Genera un lote de stickers para dejarlo operativo.');
        redirigir('admin/logistica.php');
    }
}

// La llave recién creada se muestra una sola vez.
$llave_nueva = null;
if ($id && ($_SESSION['sensor_llave_nueva']['punto'] ?? null) === $id) {
    $llave_nueva = $_SESSION['sensor_llave_nueva']['llave'];
}
unset($_SESSION['sensor_llave_nueva']);

$lecturas = $id ? lecturas_recientes($id) : [];
$prediccion = $id ? (puntos_prediccion([$id])[$id] ?? null) : null;
$api = url_absoluta('api/sensor.php');

vista_interno_abrir(['titulo' => $id ? 'Editar punto de acopio' : 'Nuevo punto de acopio', 'activa' => 'logistica']);
?>

<p class="migas"><a href="<?= e(url('admin/logistica.php')) ?>"><?= icono('arrow-left') ?> Acopio y retiros</a></p>

<div class="titulo-pagina">
  <h1><?= $id ? 'Editar punto de acopio' : 'Nuevo punto de acopio' ?></h1>
</div>

<?= vista_errores($errores) ?>

<section class="tarjeta">
  <form class="formulario" method="post" action="<?= e(url('admin/punto.php' . ($id ? '?id=' . $id : ''))) ?>" novalidate>
    <?= csrf_campo() ?>
    <div class="rejilla-campos rejilla-campos--dos">
      <?= vista_campo(['nombre' => 'nombre', 'etiqueta' => 'Nombre del punto', 'valor' => $v['nombre'], 'error' => $errores['nombre'] ?? null,
          'ayuda' => 'Como lo conoce la gente: "Supermercado Quilicura".', 'atributos' => ['maxlength' => 100]]) ?>
      <?= vista_campo(['nombre' => 'comuna', 'etiqueta' => 'Comuna', 'valor' => $v['comuna'], 'error' => $errores['comuna'] ?? null, 'atributos' => ['maxlength' => 60]]) ?>
      <?= vista_campo(['nombre' => 'direccion', 'etiqueta' => 'Dirección', 'valor' => $v['direccion'], 'error' => $errores['direccion'] ?? null,
          'ayuda' => 'Calle y número. La comuna va aparte.', 'atributos' => ['maxlength' => 200]]) ?>
      <?= vista_campo(['nombre' => 'horario', 'etiqueta' => 'Horario', 'valor' => $v['horario'], 'error' => $errores['horario'] ?? null,
          'atributos' => ['maxlength' => 120, 'placeholder' => 'Lunes a viernes 9:00–18:00']]) ?>
      <?= vista_campo(['nombre' => 'latitud', 'etiqueta' => 'Latitud', 'valor' => (string) $v['latitud'], 'error' => $errores['latitud'] ?? null,
          'atributos' => ['maxlength' => 12, 'inputmode' => 'decimal', 'placeholder' => '-33.448900']]) ?>
      <?= vista_campo(['nombre' => 'longitud', 'etiqueta' => 'Longitud', 'valor' => (string) $v['longitud'], 'error' => $errores['longitud'] ?? null,
          'atributos' => ['maxlength' => 12, 'inputmode' => 'decimal', 'placeholder' => '-70.669300']]) ?>
    </div>
    <p class="nota-chica">Para obtener las coordenadas, busca la dirección en un mapa en línea, haz clic derecho sobre el lugar y copia los dos números (latitud, longitud).</p>
    <div class="casilla">
      <input type="checkbox" id="activo" name="activo" value="1"<?= $v['activo'] ? ' checked' : '' ?>>
      <label for="activo">Punto activo: aparece en el mapa público y se le pueden generar stickers</label>
    </div>
    <div class="fila-botones">
      <button class="boton" type="submit"><?= $id ? 'Guardar cambios' : 'Crear punto' ?></button>
      <a class="boton boton--secundario" href="<?= e(url('admin/logistica.php')) ?>">Cancelar</a>
    </div>
  </form>
</section>

<?php if ($id): ?>
<section class="tarjeta" aria-labelledby="sensor-titulo">
  <h2 id="sensor-titulo"><?= icono('broadcast') ?> Sensor de llenado</h2>

  <?php if ($llave_nueva): ?>
  <p><strong>Llave del sensor.</strong> Cópiala ahora y cárgala en el sensor: por seguridad no se vuelve a mostrar (solo guardamos su huella SHA-256).</p>
  <div class="llave">
    <span class="codigo" id="llave-sensor"><?= e($llave_nueva) ?></span>
    <button class="boton boton--secundario boton--chico" type="button" data-copiar="#llave-sensor">Copiar</button>
  </div>
  <p>Para probarla, envía una lectura desde este computador con PowerShell:</p>
  <pre class="comando"><code>Invoke-RestMethod -Method Post -Uri '<?= e($api) ?>' -Headers @{ Authorization = 'Bearer <?= e($llave_nueva) ?>' } -ContentType 'application/json' -Body '{"nivel": 72}'</code></pre>
  <p class="nota-chica">En Mac o Linux: <span class="codigo">curl -X POST <?= e($api) ?> -H "Authorization: Bearer <?= e($llave_nueva) ?>" -H "Content-Type: application/json" -d '{"nivel": 72}'</span></p>
  <?php endif; ?>

  <?php if ($punto['sensor_llave'] || $llave_nueva): ?>
  <p>Conectado. El sensor mide el tacho y envía su nivel a <span class="codigo">api/sensor.php</span> con su llave; el nivel del punto se actualiza solo.</p>
  <?php else: ?>
  <p>Este punto no tiene sensor: su nivel se anota a mano en la lista de puntos. Con un sensor (por ejemplo, un ESP32 con un sensor ultrasónico en la tapa del tacho), el nivel se actualiza solo y se anticipa cuándo se llenará.</p>
  <?php endif; ?>

  <?php if ($lecturas): ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa">
      <caption class="solo-lectores">Últimas lecturas del nivel</caption>
      <thead><tr><th scope="col">Nivel</th><th scope="col">Origen</th><th scope="col">Cuándo</th></tr></thead>
      <tbody>
        <?php foreach ($lecturas as $l): ?>
        <tr><td><?= (int) $l['nivel'] ?> %</td><td><?= e(LECTURA_ORIGENES[$l['origen']] ?? $l['origen']) ?></td><td><?= e(fecha_hora_cl($l['creado_en'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (isset($prediccion['fecha'])): ?>
  <p><?= icono('graph-up-arrow') ?> Al ritmo de las últimas lecturas (+<?= e(numero_cl($prediccion['ritmo'], 1)) ?> % por día): <?= e(mb_strtolower(prediccion_texto($prediccion))) ?>.</p>
  <?php endif; ?>
  <?php endif; ?>

  <form class="formulario formulario--linea" method="post" action="<?= e(url('admin/punto.php?id=' . $id)) ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="sensor_probar">
    <?= vista_campo(['nombre' => 'nivel', 'etiqueta' => 'Probar sin sensor: nivel (%)', 'tipo' => 'number', 'valor' => '', 'ayuda' => 'Sigue el mismo camino que una lectura real y queda marcada como simulada.', 'atributos' => ['id' => 'campo-nivel-prueba', 'min' => 0, 'max' => 100, 'placeholder' => '85']]) ?>
    <button class="boton boton--secundario" type="submit"><?= icono('broadcast') ?> Enviar lectura de prueba</button>
  </form>

  <div class="fila-botones">
    <form method="post" action="<?= e(url('admin/punto.php?id=' . $id)) ?>">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="sensor_conectar">
      <button class="boton<?= $punto['sensor_llave'] ? ' boton--secundario' : '' ?> boton--chico" type="submit"><?= $punto['sensor_llave'] ? 'Crear una llave nueva' : 'Conectar un sensor' ?></button>
    </form>
    <?php if ($punto['sensor_llave']): ?>
    <form method="post" action="<?= e(url('admin/punto.php?id=' . $id)) ?>">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="sensor_desconectar">
      <button class="boton boton--secundario boton--chico" type="submit">Desconectar</button>
    </form>
    <?php endif; ?>
    <a href="<?= e(asset('descargas/sensor-nivel-esp32.ino')) ?>" download><?= icono('download') ?> Programa de ejemplo para ESP32</a>
  </div>
</section>
<?php endif; ?>

<?php vista_interno_cerrar();
