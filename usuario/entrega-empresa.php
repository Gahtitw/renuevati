<?php
// -- Nueva entrega de una empresa: a mano o con planilla CSV, y pedir el retiro.
/**
 * U02ae · Nueva entrega de una empresa (CU-09, CU-10, CU-11; RF-19, RF-20).
 *
 * La empresa arma una lista de equipos, a mano o con una planilla CSV de hasta
 * 500 filas. Con 20 o más (valor configurable) se pide el retiro en su dirección;
 * con menos, los lleva a un punto de acopio y vincula un sticker por equipo.
 * Las empresas siempre donan.
 *
 * El campo oculto "accion" dice qué formulario se envió:
 * agregar, csv, quitar, vaciar o guardar.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario', ['empresa']);
$cuenta = cuenta_por_id($actor['id']);

if (!cuenta_puede_declarar($cuenta)) {
    aviso('alerta', 'Podrás declarar equipos cuando tu empresa esté aprobada.');
    redirigir('usuario/panel.php');
}

$borrador = borrador_empresa();
$umbral = umbral_retiro();
[$fecha_minima, $fecha_maxima] = retiro_rango_fechas();
$categorias = categorias();
$errores = [];
$accion = '';
$v = ['categoria_id' => 0, 'marca_modelo' => '', 'serie' => '',
      'direccion' => (string) $cuenta['direccion_retiro'], 'fecha_1' => '', 'fecha_2' => '', 'pedido_id' => 0];

// Pedidos de la comunidad que se pueden ayudar. Si viene de un pedido, queda elegido.
$pedidos = pedidos_para_elegir();
$quiere = (int) ($_GET['pedido'] ?? $_SESSION['pedido_ayudar'] ?? 0);
if ($quiere > 0 && in_array($quiere, array_column($pedidos, 'id'), true)) {
    $_SESSION['pedido_ayudar'] = $v['pedido_id'] = $quiere;
} else {
    unset($_SESSION['pedido_ayudar']);
}

if (es_post()) {
    csrf_verificar();
    if (limite_superado('entrega_empresa', 120, 3600)) {
        error_demasiados_intentos();
    }
    limite_anotar('entrega_empresa');
    $accion = entrada('accion');

    switch ($accion) {
        // --- Agregar un equipo a mano ---
        case 'agregar':
            $v['categoria_id'] = (int) ($_POST['categoria_id'] ?? 0);
            $v['marca_modelo'] = mb_substr(entrada('marca_modelo'), 0, 200);
            $v['serie'] = mb_substr(entrada('serie'), 0, 60);

            $nombre_categoria = '';
            foreach ($categorias as $c) {
                if ((int) $c['id'] === $v['categoria_id']) {
                    $nombre_categoria = $c['nombre'];
                }
            }
            $series_vistas = [];
            foreach ($borrador as $equipo) {
                if ($equipo['serie'] !== '') {
                    $series_vistas[$equipo['serie']] = 'otro equipo de esta entrega';
                }
            }
            if (count($borrador) >= BORRADOR_MAXIMO) {
                $errores['marca_modelo'] = 'Una entrega admite hasta ' . BORRADOR_MAXIMO . ' equipos. Guarda esta y empieza otra.';
            } else {
                [$equipo, $error] = equipo_empresa_validar(
                    ['categoria' => $nombre_categoria, 'marca_modelo' => $v['marca_modelo'], 'serie' => $v['serie']],
                    categorias_por_nombre(), $series_vistas, series_activas_de_usuario((int) $cuenta['id'])
                );
                if ($error !== null) {
                    $campo = str_contains($error, 'categoría') ? 'categoria_id' : (str_contains(mb_strtolower($error), 'serie') ? 'serie' : 'marca_modelo');
                    $errores[$campo] = $error . '.';
                } else {
                    $borrador[] = $equipo;
                    borrador_empresa_guardar($borrador);
                    aviso('exito', 'Agregaste “' . $equipo['marca_modelo'] . '” a la entrega.');
                    redirigir('usuario/entrega-empresa.php');
                }
            }
            break;

        // --- Cargar la planilla CSV ---
        case 'csv':
            $archivo = $_FILES['planilla'] ?? null;
            if (!$archivo || $archivo['error'] === UPLOAD_ERR_NO_FILE) {
                $errores['planilla'] = 'Elige el archivo .csv antes de cargarlo.';
            } elseif ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
                $errores['planilla'] = 'No pudimos recibir el archivo. Inténtalo otra vez.';
            } elseif ($archivo['size'] > CSV_MAXIMO_BYTES) {
                $errores['planilla'] = 'El archivo pesa más de 1 MB. Una planilla de 500 equipos pesa mucho menos: revisa que sea la correcta.';
            } elseif (strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION)) !== 'csv') {
                $errores['planilla'] = 'El archivo debe ser .csv. En Excel usa “Guardar como” y elige “CSV (delimitado por comas)”.';
            } else {
                $lectura = csv_equipos_leer($archivo['tmp_name'], (int) $cuenta['id'], $borrador);
                if ($lectura['error'] !== null) {
                    $errores['planilla'] = $lectura['error'];
                } elseif ($lectura['errores']) {
                    // Con errores no se agrega nada: se muestran para corregir el archivo (RF-19).
                    $_SESSION['csv_resultado'] = [
                        'leidas' => $lectura['leidas'], 'validas' => count($lectura['filas']),
                        'errores' => array_slice($lectura['errores'], 0, 100), 'total_errores' => count($lectura['errores']),
                    ];
                    redirigir('usuario/entrega-empresa.php');
                } elseif (count($borrador) + count($lectura['filas']) > BORRADOR_MAXIMO) {
                    $errores['planilla'] = 'Con esta planilla la entrega pasaría de ' . BORRADOR_MAXIMO . ' equipos. Guarda primero la entrega actual.';
                } else {
                    borrador_empresa_guardar(array_merge($borrador, $lectura['filas']));
                    aviso('exito', 'Planilla cargada: ' . count($lectura['filas']) . (count($lectura['filas']) === 1 ? ' equipo agregado.' : ' equipos agregados.'));
                    redirigir('usuario/entrega-empresa.php');
                }
            }
            break;

        // --- Quitar un equipo o vaciar la lista ---
        case 'quitar':
            $posicion = (int) ($_POST['posicion'] ?? -1);
            if (isset($borrador[$posicion])) {
                unset($borrador[$posicion]);
                borrador_empresa_guardar($borrador);
            }
            redirigir('usuario/entrega-empresa.php');

        case 'vaciar':
            borrador_empresa_guardar([]);
            aviso('info', 'Vaciaste la lista de equipos.');
            redirigir('usuario/entrega-empresa.php');

        // --- Guardar la entrega (y pedir retiro si corresponde) ---
        case 'guardar':
            $retiro = null;
            $v['pedido_id'] = (int) ($_POST['pedido_id'] ?? 0);
            if (!$borrador) {
                $errores['general'] = 'Agrega al menos un equipo antes de guardar.';
            } elseif (count($borrador) >= $umbral) {
                $v['direccion'] = texto_limpio(mb_substr(entrada('direccion'), 0, 300));
                $v['fecha_1'] = entrada('fecha_1');
                $v['fecha_2'] = entrada('fecha_2');

                if (mb_strlen($v['direccion']) < 8 || mb_strlen($v['direccion']) > 200) {
                    $errores['direccion'] = 'Escribe la dirección completa: calle, número y comuna.';
                }
                if ($problema = retiro_fecha_problema($v['fecha_1'])) {
                    $errores['fecha_1'] = $problema;
                }
                if ($v['fecha_2'] !== '') {
                    if ($problema = retiro_fecha_problema($v['fecha_2'])) {
                        $errores['fecha_2'] = $problema;
                    } elseif ($v['fecha_2'] === $v['fecha_1']) {
                        $errores['fecha_2'] = 'La segunda fecha tiene que ser distinta de la primera.';
                    }
                }
                $retiro = ['direccion' => $v['direccion'], 'fecha_1' => $v['fecha_1'], 'fecha_2' => $v['fecha_2'] === '' ? null : $v['fecha_2']];
            }

            if ($v['pedido_id'] > 0 && !in_array($v['pedido_id'], array_column($pedidos, 'id'), true)) {
                $errores['pedido_id'] = 'Ese pedido ya no está abierto. Elige otro, o deja que vaya a quien más lo necesite.';
            }

            if (!$errores) {
                $cantidad = count($borrador);
                entrega_empresa_guardar($cuenta, $borrador, !empty($_POST['cuentas_quitadas']), $retiro, $v['pedido_id'] ?: null);
                borrador_empresa_guardar([]);
                unset($_SESSION['pedido_ayudar']);
                if ($retiro) {
                    aviso('exito', 'Enviamos tu solicitud de retiro por ' . $cantidad . ' equipos. Te avisaremos por correo cuando esté programada.');
                    redirigir('usuario/panel.php');
                }
                aviso('exito', 'Declaraste ' . $cantidad . ($cantidad === 1 ? ' equipo.' : ' equipos.') . ' Llévalos a un punto de acopio y vincula un sticker a cada uno.');
                redirigir('usuario/entregas.php');
            }
            break;
    }
}

// Resultado de la última planilla con errores (se muestra una sola vez).
$csv = $_SESSION['csv_resultado'] ?? null;
unset($_SESSION['csv_resultado']);

$cantidad = count($borrador);
$con_retiro = $cantidad >= $umbral;
$mostrados = array_slice($borrador, 0, 50, true);
$hay_cuentas = false;
foreach ($borrador as $equipo) {
    if (equipo_pregunta_cuenta($equipo['categoria'], $equipo['marca_modelo'])) {
        $hay_cuentas = true;
        break;
    }
}

vista_app_abrir(['titulo' => 'Nueva entrega', 'activa' => 'nueva']);
?>

<div class="titulo-pagina">
  <h1>Nueva entrega</h1>
  <span class="estado estado--ok">Las empresas siempre donan</span>
</div>

<?php if (isset($errores['general'])): ?><?= vista_aviso('error', e($errores['general'])) ?><?php endif; ?>

<div class="mitades">
  <section class="tarjeta" aria-labelledby="mano-titulo">
    <h2 id="mano-titulo">Agregar a mano</h2>
    <form class="formulario" method="post" action="<?= e(url('usuario/entrega-empresa.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="agregar">
      <div class="campo<?= isset($errores['categoria_id']) ? ' campo--error' : '' ?>">
        <label for="campo-categoria">Categoría</label>
        <select id="campo-categoria" name="categoria_id" required<?= isset($errores['categoria_id']) ? ' aria-invalid="true" aria-describedby="campo-categoria-error"' : '' ?>>
          <option value="">Elige una opción</option>
          <?php foreach ($categorias as $c): ?>
          <option value="<?= (int) $c['id'] ?>"<?= (int) $v['categoria_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errores['categoria_id'])): ?>
        <p class="campo__error" id="campo-categoria-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['categoria_id']) ?></p>
        <?php endif; ?>
      </div>
      <?= vista_campo(['nombre' => 'marca_modelo', 'etiqueta' => 'Marca y modelo', 'valor' => $v['marca_modelo'], 'error' => $errores['marca_modelo'] ?? null,
          'atributos' => ['maxlength' => 120, 'autocomplete' => 'off', 'placeholder' => 'Ej. Dell Latitude 5490']]) ?>
      <?= vista_campo(['nombre' => 'serie', 'etiqueta' => 'N° de serie o IMEI', 'valor' => $v['serie'], 'error' => $errores['serie'] ?? null, 'opcional' => true,
          'atributos' => ['maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false']]) ?>
      <button class="boton boton--secundario" type="submit"><?= icono('plus-lg') ?> Agregar equipo</button>
    </form>
  </section>

  <section class="tarjeta" aria-labelledby="csv-titulo">
    <h2 id="csv-titulo">Cargar planilla CSV</h2>
    <p>Un equipo por fila, hasta <?= BORRADOR_MAXIMO ?>. Columnas: <span class="codigo">categoria</span>, <span class="codigo">marca_modelo</span> y <span class="codigo">serie</span> (opcional).</p>
    <form class="formulario" method="post" enctype="multipart/form-data" action="<?= e(url('usuario/entrega-empresa.php')) ?>" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="csv">
      <div class="campo<?= isset($errores['planilla']) ? ' campo--error' : '' ?>">
        <label for="campo-planilla">Archivo .csv</label>
        <input class="campo-archivo" type="file" id="campo-planilla" name="planilla" accept=".csv,text/csv" required<?= isset($errores['planilla']) ? ' aria-invalid="true" aria-describedby="campo-planilla-error"' : '' ?>>
        <?php if (isset($errores['planilla'])): ?>
        <p class="campo__error" id="campo-planilla-error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['planilla']) ?></p>
        <?php endif; ?>
      </div>
      <div class="fila-botones">
        <button class="boton boton--secundario" type="submit"><?= icono('upload') ?> Cargar planilla</button>
        <a href="<?= e(url('usuario/plantilla-equipos.php')) ?>"><?= icono('download') ?> Descargar plantilla</a>
      </div>
    </form>
    <p class="nota-chica">Categorías válidas: <?= e(implode(', ', array_column($categorias, 'nombre'))) ?>.</p>

    <?php if ($csv): ?>
    <?= vista_aviso('alerta', '<strong>' . (int) $csv['leidas'] . ' filas leídas: ' . (int) $csv['validas'] . ' válidas, ' . (int) $csv['total_errores'] . ' con errores.</strong> No agregamos ninguna: corrige el archivo y cárgalo de nuevo.') ?>
    <div class="tabla-caja tabla-caja--alta">
      <table class="tabla">
        <thead><tr><th scope="col">Fila</th><th scope="col">Error</th></tr></thead>
        <tbody>
          <?php foreach ($csv['errores'] as $error): ?>
          <tr><td><?= (int) $error['fila'] ?></td><td><?= e($error['mensaje']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($csv['total_errores'] > count($csv['errores'])): ?>
    <p class="nota-chica">Mostrando los primeros <?= count($csv['errores']) ?> errores de <?= (int) $csv['total_errores'] ?>.</p>
    <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<section class="tarjeta" aria-labelledby="lista-titulo">
  <div class="tarjeta__cabeza">
    <h2 id="lista-titulo">Equipos de esta entrega (<?= $cantidad ?>)</h2>
    <?php if ($cantidad > 0): ?>
    <form method="post" action="<?= e(url('usuario/entrega-empresa.php')) ?>">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="vaciar">
      <button class="boton boton--texto boton--chico" type="submit"><?= icono('trash') ?> Vaciar lista</button>
    </form>
    <?php endif; ?>
  </div>

  <?php if ($cantidad === 0): ?>
  <p class="vacio">Todavía no agregas equipos. Usa el formulario de arriba o carga una planilla.</p>
  <?php else: ?>
  <form method="post" action="<?= e(url('usuario/entrega-empresa.php')) ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="quitar">
    <table class="tabla tabla--fichas">
      <thead><tr><th scope="col">Categoría</th><th scope="col">Marca y modelo</th><th scope="col">Serie</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($mostrados as $posicion => $equipo): ?>
        <tr>
          <td data-etiqueta="Categoría"><?= e($equipo['categoria']) ?></td>
          <td class="tabla__principal"><?= e($equipo['marca_modelo']) ?></td>
          <td data-etiqueta="Serie"><?= $equipo['serie'] !== '' ? '<span class="codigo">' . e($equipo['serie']) . '</span>' : 'Sin serie' ?></td>
          <td class="tabla__acciones"><button class="boton-enlace" type="submit" name="posicion" value="<?= (int) $posicion ?>">Quitar<span class="solo-lectores"> <?= e($equipo['marca_modelo']) ?></span></button></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </form>
  <?php if ($cantidad > count($mostrados)): ?>
  <p class="nota-chica">Mostrando <?= count($mostrados) ?> de <?= $cantidad ?>. Los demás también se guardarán.</p>
  <?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($cantidad > 0): ?>
<section class="tarjeta tarjeta--destacada" aria-labelledby="cierre-titulo">
  <?php if ($con_retiro): ?>
  <h2 id="cierre-titulo">Son <?= $umbral ?> o más: retiramos en tu dirección</h2>
  <p>Propón una o dos fechas. Te confirmaremos por correo el día del retiro.</p>
  <?php else: ?>
  <h2 id="cierre-titulo">Con menos de <?= $umbral ?>, los llevas a un punto de acopio</h2>
  <p>Al guardar, los equipos quedan declarados. En el punto de acopio pegas un sticker en cada uno y lo vinculas desde “Mis entregas”.
     Te faltan <?= $umbral - $cantidad ?> para pedir retiro en tu dirección.</p>
  <?php endif; ?>

  <form class="formulario" method="post" action="<?= e(url('usuario/entrega-empresa.php')) ?>" novalidate data-una-vez>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar">

    <?php if ($con_retiro): ?>
    <?= vista_campo(['nombre' => 'direccion', 'etiqueta' => 'Dirección de retiro', 'valor' => $v['direccion'], 'error' => $errores['direccion'] ?? null,
        'atributos' => ['maxlength' => 200, 'autocomplete' => 'street-address']]) ?>
    <div class="formulario__fila">
      <?= vista_campo(['nombre' => 'fecha_1', 'etiqueta' => 'Fecha preferida 1', 'tipo' => 'date', 'valor' => $v['fecha_1'], 'error' => $errores['fecha_1'] ?? null,
          'ayuda' => 'Desde el ' . fecha_cl($fecha_minima) . '. No retiramos los domingos.',
          'atributos' => ['min' => $fecha_minima, 'max' => $fecha_maxima]]) ?>
      <?= vista_campo(['nombre' => 'fecha_2', 'etiqueta' => 'Fecha preferida 2', 'tipo' => 'date', 'valor' => $v['fecha_2'], 'error' => $errores['fecha_2'] ?? null, 'opcional' => true,
          'atributos' => ['min' => $fecha_minima, 'max' => $fecha_maxima]]) ?>
    </div>
    <?php endif; ?>

    <?php if ($pedidos): ?>
    <?= vista_elegir_pedido($pedidos, (int) $v['pedido_id'], $errores['pedido_id'] ?? null) ?>
    <?php endif; ?>

    <?php if ($hay_cuentas): ?>
    <div class="casilla">
      <input type="checkbox" id="cuentas_quitadas" name="cuentas_quitadas" value="1"<?= !empty($_POST['cuentas_quitadas']) ? ' checked' : '' ?>>
      <label for="cuentas_quitadas">Los celulares, tablets y Mac de esta entrega van sin cuentas de iCloud o Google. <span class="campo__opcional">Un equipo con la cuenta activa solo puede ir a reciclaje.</span></label>
    </div>
    <?php endif; ?>

    <button class="boton boton--grande" type="submit"><?= $con_retiro ? 'Enviar solicitud de retiro' : 'Guardar entrega' ?> (<?= $cantidad ?> <?= $cantidad === 1 ? 'equipo' : 'equipos' ?>)</button>
  </form>
</section>
<?php endif; ?>

<?php vista_app_cerrar(['activa' => 'nueva', 'bot' => false]);
