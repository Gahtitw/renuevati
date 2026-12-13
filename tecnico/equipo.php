<?php
// -- La ficha del taller: diagnóstico, borrado de datos y destino del equipo, en tres pasos.
/**
 * TE02 · Ficha del equipo en el taller (CU-26 a CU-30; RF-50 a RF-58).
 * Una sola página con los tres pasos: diagnóstico, borrado y destino con puntos.
 * Se muestra el formulario del paso en que está el equipo; los pasos ya hechos
 * quedan resumidos y los siguientes, bloqueados.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['tecnico']);
$id = (int) (es_post() ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0));
$q = equipo_taller($id);

if (!$q) {
    error_pagina(404, 'No encontramos ese equipo', 'Vuelve a la cola de trabajo y elígelo de la lista.');
}
if (!in_array($q['estado'], [...ESTADOS_TALLER, 'retenido', 'finalizado'], true)) {
    aviso('info', equipo_nombre($q) . ' todavía no llega al taller: falta que el operario lo reciba y lo clasifique.');
    redirigir('interno/equipo.php?id=' . $id);
}

$aqui = 'tecnico/equipo.php?id=' . $id;
$errores = [];
$script = $_SESSION['script_diagnostico'][$id] ?? null;

// Valores de los formularios: lo enviado o, si no, lo que ya se sabe del equipo.
// Si el script no trae modelo o serie (hay equipos con una serie de relleno), se mantiene lo que ya se sabía.
$v_diag = [
    'modelo' => ($script['campos']['modelo'] ?? '') ?: (string) $q['marca_modelo'],
    'serie' => ($script['campos']['serie'] ?? '') ?: (string) ($q['serie_leida'] ?: $q['serie_declarada']),
    'cpu' => $script['campos']['cpu'] ?? '', 'ram' => $script['campos']['ram'] ?? '', 'disco' => $script['campos']['disco'] ?? '',
    'sistema' => $script['campos']['sistema'] ?? '', 'estado_equipo' => '', 'falla' => '', 'tiene_datos' => '', 'cuenta_bloqueada' => 'no',
];
$v_borr = ['metodo' => '', 'tecnica' => $q['cuenta_bloqueada'] ? TECNICA_CUENTA_BLOQUEADA : '', 'herramienta' => '', 'resultado' => ''];
$v_dest = ['estado_equipo' => '', 'tipo' => '', 'precio_estimado' => '', 'costo_reparacion' => '', 'ajuste' => '', 'motivo_ajuste' => '', 'pedido' => '', 'motivo_pedido' => ''];
if ($q['destino'] && $q['estado'] === 'por_definir_destino') {
    // Vuelve de una solicitud rechazada o cancelada: se parte de lo que se había propuesto.
    $v_dest = ['estado_equipo' => $q['destino']['estado_equipo'], 'tipo' => $q['destino']['tipo'], 'precio_estimado' => (string) ($q['destino']['precio_estimado'] ?? ''), 'costo_reparacion' => $q['destino']['costo_reparacion'] ? (string) $q['destino']['costo_reparacion'] : '',
               'ajuste' => $q['destino']['ajuste'] ? (string) $q['destino']['ajuste'] : '', 'motivo_ajuste' => (string) ($q['destino']['motivo_ajuste'] ?? ''), 'pedido' => '', 'motivo_pedido' => ''];
}

// -- Aquí recibo lo que envía el técnico al presionar cada botón (diagnóstico, borrado, destino o salida) y lo guardo.
if (es_post()) {
    csrf_verificar();
    $accion = entrada('accion');

    if ($accion === 'cargar_script') {
        $leido = diagnostico_leer_script($_FILES['script'] ?? []);
        if ($leido['error']) {
            aviso('error', $leido['error']);
        } else {
            $_SESSION['script_diagnostico'] = [$id => ['campos' => $leido['campos'], 'json' => $leido['json']]];
            aviso('exito', 'Datos cargados desde el script. Revisa los campos y completa lo que falta.');
        }
        redirigir($aqui);
    }
    if ($accion === 'quitar_script') {
        unset($_SESSION['script_diagnostico']);
        redirigir($aqui);
    }

    if ($accion === 'diagnosticar') {
        foreach (array_keys($v_diag) as $campo) {
            $v_diag[$campo] = mb_substr(entrada($campo), 0, 300);
        }
        $resultado = diagnostico_guardar($id, $v_diag, $script['json'] ?? null, $actor);
        $errores = $resultado['errores'];
        if (!$errores) {
            unset($_SESSION['script_diagnostico']);
            if ($resultado['reporte']) {
                aviso('error', 'La serie coincide con un equipo reportado. Quedó Retenido y se avisó al supervisor: no lo abras ni lo borres.');
            } else {
                aviso('exito', $resultado['estado'] === 'por_borrar' ? 'Diagnóstico guardado. Sigue el borrado de datos.' : 'Diagnóstico guardado. No tiene datos: pasa directo a definir el destino.');
            }
            redirigir($aqui);
        }
    }

    if ($accion === 'borrar') {
        foreach (array_keys($v_borr) as $campo) {
            $v_borr[$campo] = mb_substr(entrada($campo), 0, 120);
        }
        $resultado = borrado_guardar($id, $v_borr, $actor);
        $errores = $resultado['errores'];
        if (!$errores) {
            if ($resultado['resultado'] === 'completo') {
                aviso('exito', 'Borrado completo. Se emitió el certificado ' . $resultado['certificado'] . ' y se avisó al dueño.');
            } else {
                aviso('alerta', 'El intento quedó registrado como fallido. El equipo sigue Por borrar y desde ahora solo se permite Destruir.');
            }
            redirigir($aqui);
        }
    }

    if ($accion === 'destino') {
        foreach (array_keys($v_dest) as $campo) {
            $v_dest[$campo] = mb_substr(entrada($campo), 0, 300);
        }
        $resultado = destino_confirmar($id, $v_dest, $actor);
        $errores = $resultado['errores'];
        if (!$errores) {
            aviso($resultado['estado'] === 'con_destino' ? 'exito' : 'info', $resultado['estado'] === 'con_destino'
                ? ($resultado['pedido_id'] ? 'Destino confirmado: va a ' . pedido_por_id($resultado['pedido_id'])['organizacion'] . '. Entrégalo con su acta en «Entregas a la comunidad».' : 'Destino confirmado. Cuando el equipo salga del local, marca su salida.')
                : 'Se pidió la aprobación de un supervisor porque ' . match ($resultado['motivo']) {
                    'ajuste'     => 'el ajuste de puntos supera el máximo permitido.',
                    'alto_valor' => 'el precio estimado supera el monto de alto valor.',
                    default      => 'con ese destino RenuevaTI quedaría perdiendo.',
                });
            redirigir($aqui);
        }
    }

    if ($accion === 'cancelar_aprobacion') {
        $error = aprobacion_cancelar($id, $actor);
        aviso($error ? 'error' : 'exito', $error ?? 'Solicitud cancelada. El equipo volvió a Por definir destino.');
        redirigir($aqui);
    }

    if ($accion === 'salida') {
        if (entrada('confirmo') !== '1') {
            aviso('error', 'Marca la casilla para confirmar que el equipo ya salió del local.');
            redirigir($aqui);
        }
        $error = equipo_marcar_salida($id, $actor, 'tecnico');
        if ($error) {
            aviso('error', $error);
            redirigir($aqui);
        }
        $pasaporte = pasaporte_de_equipo($id);
        aviso('exito', equipo_nombre($q) . ' quedó Finalizado y se avisó a su dueño.'
            . ($pasaporte && $pasaporte['emitido_en'] ? ' Su pasaporte digital ' . $pasaporte['codigo'] . ' quedó firmado y anclado en el registro.' : ''));
        redirigir('tecnico/cola.php');
    }

    if (isset($errores['general'])) {
        aviso('error', $errores['general']);
        redirigir($aqui);
    }
}

// -- Aquí junto todo lo que la pantalla necesita mostrar: el paso en que va el equipo, sus datos y la cuenta de RenuevaTI.
// --- Datos para dibujar la ficha ---------------------------------------------
$estado = $q['estado'];
$paso = match ($estado) {
    'por_diagnosticar' => 1, 'por_borrar' => 2, 'finalizado' => 4, 'retenido' => 0, default => 3,
};
$diag = $q['diagnostico'];
$cert = $q['certificado'];
$dest = $q['destino'];
$solicitud = $q['solicitud'];
$metodos = metodos_borrado();
$permitidos_borrado = borrado_metodos_permitidos($q);
$da_puntos = equipo_da_puntos($q);
$estado_destino = destino_estado_equipo($q, $v_dest['estado_equipo']);
// Lo que necesita tecnico.js para mostrar la cuenta mientras se escribe. El servidor la vuelve a hacer al guardar.
$puntos_tabla = [];
$solo_recicla = [];
foreach (array_keys(ESTADOS_EQUIPO) as $e) {
    $puntos_tabla[$e] = puntos_sugeridos($q, $e);
    $solo_recicla[$e] = equipo_solo_se_recicla($q, $e);
}
$eco = eco_parametros();
$economia = ['minimos' => $puntos_tabla, 'soloRecicla' => $solo_recicla, 'guardaDatos' => (bool) $q['guarda_datos'],
    'materiales' => (int) round((float) $q['peso_kg'] * (int) $q['material_kg']), 'iva' => ECO_IVA] + $eco;
$registro = equipo_registro($q);
$modalidad = empty($q['usuario_id']) ? 'Donación anónima (Donar)' : 'Modalidad: ' . ($q['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos');

/** Indicador de pasos de la ficha. $hechos: pasos ya cumplidos; $actual: paso en curso. */
$pasos_html = function () use ($paso, $diag, $cert, $estado): string {
    $nombres = [1 => 'Diagnóstico', 2 => 'Borrado', 3 => 'Destino y puntos'];
    $html = '<ol class="pasos-entrega" aria-label="Pasos del equipo en el taller">';
    foreach ($nombres as $n => $texto) {
        $hecho = $paso > $n || $paso === 4;
        $no_aplica = $hecho && (($n === 1 && !$diag) || ($n === 2 && !$cert));
        $clase = $hecho ? ' class="hecho"' : '';
        $aria = $n === $paso ? ' aria-current="step"' : '';
        $marca = $hecho ? ($no_aplica ? '–' : icono('check-lg')) : (string) $n;
        $html .= "<li{$clase}{$aria}><span>{$marca}</span> " . e($texto) . '</li>';
    }
    return $html . '</ol>';
};

/** Abre un paso: como tarjeta si es el de ahora, o plegado en una línea si ya se hizo. */
$abrir_paso = function (int $n, string $titulo, string $resumen) use ($paso): string {
    $ahora = $paso === $n || ($n === 3 && $paso === 4);
    return $ahora
        ? '<section class="tarjeta' . ($paso === $n ? ' tarjeta--destacada' : '') . '" id="paso-' . $n . '" aria-labelledby="paso-' . $n . '-titulo"><h2 id="paso-' . $n . '-titulo">' . $n . '. ' . e($titulo) . '</h2>'
        : '<details class="plegable" id="paso-' . $n . '"><summary><h2>' . $n . '. ' . e($titulo) . '</h2> <small>' . e($resumen) . '</small></summary><div class="plegable__cuerpo">';
};
$cerrar_paso = fn (int $n): string => $paso === $n || ($n === 3 && $paso === 4) ? '</section>' : '</div></details>';

vista_interno_abrir(['titulo' => equipo_nombre($q), 'activa' => 'cola']);
?>

<div class="titulo-pagina">
  <div>
    <p class="migas"><a href="<?= e(url('tecnico/cola.php')) ?>">Cola de trabajo</a> / <?= e(equipo_nombre($q)) ?></p>
    <h1><?= e(equipo_nombre($q)) ?></h1>
  </div>
  <?= vista_estado_interno($estado) ?>
  <p>Sticker <span class="codigo"><?= e($q['sticker'] ?? 'sin sticker') ?></span> · <?= e($modalidad) ?> · <?= e($q['categoria']) ?><?= $q['peso_kg'] !== null ? ' · ' . e(numero_cl($q['peso_kg'], 2)) . ' kg' : '' ?></p>
</div>

<?= vista_ayuda_interna('tec-ficha') ?>

<?= vista_alertas_equipo($id) ?>

<?php if ($estado === 'retenido'): ?>
<?= vista_aviso('error', '<strong>Este equipo está Retenido.</strong> No se diagnostica, no se abre ni se borra hasta que un supervisor resuelva el caso.') ?>
<?php else: ?>
<?= $pasos_html() ?>
<?php endif; ?>

<?= vista_errores($errores) ?>

<div class="dos-columnas">
  <div class="columna">

    <?php // -- Paso 1, diagnóstico: el técnico revisa si funciona y si tiene datos (o carga el archivo del script). ?>
    <?php /* ===================== 1. Diagnóstico ===================== */ ?>
    <?= $abrir_paso(1, 'Diagnóstico', $diag ? ESTADOS_EQUIPO[$diag['estado_equipo']] . ' · ' . nombre_corto($diag['tecnico']) : 'No aplica') ?>

      <?php if ($paso === 1): ?>
      <form class="cargar-script" method="post" action="<?= e(url('tecnico/equipo.php')) ?>" enctype="multipart/form-data" data-cargar-script>
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="cargar_script">
        <label for="campo-script">Llenar con el script de diagnóstico <span class="campo__opcional">(opcional)</span></label>
        <ol class="cargar-script__pasos">
          <li>Descarga el <a href="<?= e(asset('descargas/renuevati-diagnostico.ps1')) ?>" download>script de diagnóstico</a> y ejecútalo en el equipo (clic derecho › «Ejecutar con PowerShell»). Deja un archivo <span class="codigo">diagnostico-….json</span> en el Escritorio.</li>
          <li>Elige ese archivo aquí: los campos de abajo se llenan solos.</li>
        </ol>
        <div class="cargar-script__fila">
          <input type="file" id="campo-script" name="script" accept=".json,application/json" required>
          <button class="boton boton--secundario boton--chico" type="submit" data-cargar-boton>Cargar</button>
        </div>
        <p class="nota-chica" role="status" data-cargar-estado></p>
      </form>
      <?php if ($script): ?>
      <form method="post" action="<?= e(url('tecnico/equipo.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="quitar_script">
        <?= vista_aviso('info', 'Los campos de abajo vienen del script. <button class="boton-enlace" type="submit">Quitar y completar a mano</button>') ?>
      </form>
      <?php endif; ?>

      <form class="formulario" method="post" action="<?= e(url('tecnico/equipo.php')) ?>" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="diagnosticar">

        <div class="rejilla-auto">
          <?= vista_campo(['nombre' => 'modelo', 'etiqueta' => 'Modelo', 'valor' => $v_diag['modelo'], 'error' => $errores['modelo'] ?? null, 'opcional' => true, 'atributos' => ['maxlength' => 120, 'autocomplete' => 'off']]) ?>
          <?= vista_campo(['nombre' => 'serie', 'etiqueta' => 'N° de serie o IMEI', 'valor' => $v_diag['serie'], 'error' => $errores['serie'] ?? null, 'opcional' => true,
              'atributos' => ['maxlength' => 40, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false']]) ?>
          <?= vista_campo(['nombre' => 'cpu', 'etiqueta' => 'Procesador', 'valor' => $v_diag['cpu'], 'error' => $errores['cpu'] ?? null, 'opcional' => true, 'atributos' => ['maxlength' => 80, 'autocomplete' => 'off']]) ?>
          <?= vista_campo(['nombre' => 'ram', 'etiqueta' => 'RAM', 'valor' => $v_diag['ram'], 'error' => $errores['ram'] ?? null, 'opcional' => true, 'atributos' => ['maxlength' => 20, 'placeholder' => '8 GB', 'autocomplete' => 'off']]) ?>
          <?= vista_campo(['nombre' => 'disco', 'etiqueta' => 'Disco o almacenamiento', 'valor' => $v_diag['disco'], 'error' => $errores['disco'] ?? null, 'opcional' => true, 'atributos' => ['maxlength' => 40, 'placeholder' => 'SSD 256 GB', 'autocomplete' => 'off']]) ?>
          <?= vista_campo(['nombre' => 'sistema', 'etiqueta' => 'Sistema', 'valor' => $v_diag['sistema'], 'error' => $errores['sistema'] ?? null, 'opcional' => true, 'atributos' => ['maxlength' => 40, 'placeholder' => 'Windows 10', 'autocomplete' => 'off']]) ?>
        </div>

        <fieldset class="grupo<?= isset($errores['estado_equipo']) ? ' grupo--error' : '' ?>">
          <legend>Estado del equipo</legend>
          <div class="chips">
            <?php foreach (ESTADOS_EQUIPO as $clave => $texto): ?>
            <label><input type="radio" name="estado_equipo" value="<?= $clave ?>"<?= $v_diag['estado_equipo'] === $clave ? ' checked' : '' ?> required><span><?= e($texto) ?></span></label>
            <?php endforeach; ?>
          </div>
          <?php if (isset($errores['estado_equipo'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['estado_equipo']) ?></p><?php endif; ?>
        </fieldset>

        <?= vista_campo(['nombre' => 'falla', 'etiqueta' => 'Falla observada', 'valor' => $v_diag['falla'], 'error' => $errores['falla'] ?? null, 'opcional' => true,
            'ayuda' => 'Obligatoria si no funciona: qué falla y qué se probó.', 'atributos' => ['maxlength' => 255, 'autocomplete' => 'off']]) ?>

        <fieldset class="grupo<?= isset($errores['tiene_datos']) ? ' grupo--error' : '' ?>">
          <legend>¿Tiene un disco o una memoria con datos?</legend>
          <div class="chips">
            <label><input type="radio" name="tiene_datos" value="si"<?= $v_diag['tiene_datos'] === 'si' ? ' checked' : '' ?> required><span>Sí: pasa a borrado</span></label>
            <label><input type="radio" name="tiene_datos" value="no"<?= $v_diag['tiene_datos'] === 'no' ? ' checked' : '' ?>><span>No: se salta el borrado</span></label>
          </div>
          <?php if (isset($errores['tiene_datos'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['tiene_datos']) ?></p><?php endif; ?>
        </fieldset>

        <fieldset class="grupo<?= isset($errores['cuenta_bloqueada']) ? ' grupo--error' : '' ?>">
          <legend>¿Tiene la cuenta bloqueada (iCloud o Google)?</legend>
          <div class="chips">
            <label><input type="radio" name="cuenta_bloqueada" value="no"<?= $v_diag['cuenta_bloqueada'] !== 'si' ? ' checked' : '' ?>><span>No</span></label>
            <label><input type="radio" name="cuenta_bloqueada" value="si"<?= $v_diag['cuenta_bloqueada'] === 'si' ? ' checked' : '' ?>><span>Sí</span></label>
          </div>
          <p class="nota-chica">Si es Sí: la técnica de borrado será restablecimiento de fábrica y el único destino posible, Reciclar.<?= $q['quito_cuenta'] !== 'no_aplica' ? ' El dueño declaró que ' . ($q['quito_cuenta'] === 'si' ? 'sí' : 'no') . ' quitó su cuenta.' : '' ?></p>
        </fieldset>

        <div class="fila-botones">
          <button class="boton" type="submit">Guardar diagnóstico</button>
          <a class="boton boton--secundario" href="<?= e(url('tecnico/retener.php?id=' . $id)) ?>">Retener equipo</a>
        </div>
        <p class="nota-chica">Al guardar, la serie se vuelve a comparar con la lista de equipos reportados.</p>
      </form>

      <?php elseif ($diag): ?>
      <dl class="ficha">
        <div><dt>Estado</dt><dd><?= e(ESTADOS_EQUIPO[$diag['estado_equipo']]) ?><?= $diag['falla'] ? ' · ' . e($diag['falla']) : '' ?></dd></div>
        <?php if ($diag['modelo']): ?><div><dt>Modelo</dt><dd><?= e($diag['modelo']) ?></dd></div><?php endif; ?>
        <?php $partes = array_filter([$diag['cpu'], $diag['ram'], $diag['disco'], $diag['sistema']]); if ($partes): ?>
        <div><dt>Características</dt><dd><?= e(implode(' · ', $partes)) ?></dd></div>
        <?php endif; ?>
        <div><dt>Datos</dt><dd><?= $diag['tiene_datos'] ? 'Tiene disco o memoria con datos' : 'No tiene datos' ?><?= $q['cuenta_bloqueada'] ? ' · Cuenta bloqueada' : '' ?></dd></div>
        <div><dt>Diagnosticado</dt><dd><?= e(nombre_corto($diag['tecnico'])) ?> · <?= e(fecha_hora_cl($diag['creado_en'])) ?> · <?= $diag['origen'] === 'script' ? 'con el script' : 'a mano' ?></dd></div>
      </dl>
      <?php else: ?>
      <p class="paso-bloqueado"><?= $estado === 'retenido' ? 'Sin diagnóstico.' : 'No aplica: ' . e($q['categoria']) . ' no guarda datos.' ?></p>
      <?php endif; ?>
    <?= $cerrar_paso(1) ?>

    <?php // -- Paso 2, borrado: se elige el método NIST (Limpiar, Purgar o Destruir) y, si sale completo, se emite el certificado firmado. ?>
    <?php /* ===================== 2. Borrado ===================== */ ?>
    <?php if ($paso !== 1): ?>
    <?= $abrir_paso(2, 'Borrado de datos (NIST SP 800-88)', $cert ? $metodos[$cert['metodo']][0] . ' · certificado ' . $cert['codigo'] : 'No aplica') ?>

      <?php if ($paso === 2): ?>
      <?php if ($q['borrado_fallo']): ?>
      <?= vista_aviso('alerta', '<strong>Un intento anterior falló.</strong> Los datos no se pueden dar por borrados: solo se permite Destruir el disco o la memoria.') ?>
      <?php elseif ($q['cuenta_bloqueada']): ?>
      <?= vista_aviso('info', 'La cuenta está bloqueada: solo sirve el restablecimiento de fábrica (Limpiar) o Destruir.') ?>
      <?php endif; ?>

      <form class="formulario" method="post" action="<?= e(url('tecnico/equipo.php')) ?>" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="borrar">

        <fieldset class="grupo<?= isset($errores['metodo']) ? ' grupo--error' : '' ?>">
          <legend>Método</legend>
          <div class="opciones">
            <?php foreach ($metodos as $clave => [$nombre, $descripcion]): $ok = in_array($clave, $permitidos_borrado, true); ?>
            <label<?= $ok ? '' : ' class="opcion--bloqueada"' ?>>
              <input type="radio" name="metodo" value="<?= $clave ?>"<?= $v_borr['metodo'] === $clave || count($permitidos_borrado) === 1 && $ok ? ' checked' : '' ?><?= $ok ? '' : ' disabled' ?> required>
              <strong><?= e($nombre) ?></strong>
              <span><?= e($descripcion) ?><?= $clave === 'destruir' ? ' El destino será solo Reciclar.' : '' ?></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php if (isset($errores['metodo'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['metodo']) ?></p><?php endif; ?>
        </fieldset>

        <div class="rejilla-auto">
          <?= vista_campo(['nombre' => 'tecnica', 'etiqueta' => 'Técnica', 'valor' => $v_borr['tecnica'], 'error' => $errores['tecnica'] ?? null,
              'ayuda' => 'Por ejemplo: sobrescritura, borrado criptográfico, trituración.', 'atributos' => ['maxlength' => 80, 'list' => 'tecnicas', 'autocomplete' => 'off']]) ?>
          <?= vista_campo(['nombre' => 'herramienta', 'etiqueta' => 'Herramienta', 'valor' => $v_borr['herramienta'], 'error' => $errores['herramienta'] ?? null,
              'ayuda' => 'El programa o equipo usado, con su versión.', 'atributos' => ['maxlength' => 80, 'autocomplete' => 'off']]) ?>
        </div>
        <datalist id="tecnicas">
          <?php foreach (TECNICAS_BORRADO as $lista): foreach ($lista as $t): ?><option value="<?= e($t) ?>"></option><?php endforeach; endforeach; ?>
        </datalist>

        <fieldset class="grupo<?= isset($errores['resultado']) ? ' grupo--error' : '' ?>">
          <legend>Resultado</legend>
          <div class="chips">
            <label><input type="radio" name="resultado" value="completo"<?= $v_borr['resultado'] === 'completo' ? ' checked' : '' ?> required><span>Completo</span></label>
            <label><input type="radio" name="resultado" value="fallo"<?= $v_borr['resultado'] === 'fallo' ? ' checked' : '' ?>><span>Falló</span></label>
          </div>
          <?php if (isset($errores['resultado'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['resultado']) ?></p><?php endif; ?>
          <p class="nota-chica">Si falla, el equipo sigue Por borrar y solo se permite Destruir.</p>
        </fieldset>

        <div class="fila-botones">
          <button class="boton" type="submit">Guardar y generar certificado</button>
        </div>
        <p class="nota-chica">Con resultado Completo se emite el certificado con su código y su QR, y se avisa al dueño por correo. No se puede deshacer.</p>
      </form>

      <?php elseif ($cert): ?>
      <dl class="ficha">
        <div><dt>Método</dt><dd><?= e($metodos[$cert['metodo']][0]) ?> · <?= e($cert['tecnica']) ?></dd></div>
        <div><dt>Herramienta</dt><dd><?= e($cert['herramienta']) ?></dd></div>
        <div><dt>Certificado</dt><dd><span class="codigo"><?= e($cert['codigo']) ?></span> · <?= e(fecha_hora_cl($cert['emitido_en'])) ?></dd></div>
      </dl>
      <p class="fila-botones">
        <a class="boton boton--secundario boton--chico" href="<?= e(url('tecnico/certificado-pdf.php?equipo=' . $id)) ?>" target="_blank" rel="noopener"><?= icono('file-earmark-pdf') ?> Ver certificado en PDF</a>
        <a href="<?= e(url('verificar.php?codigo=' . $cert['codigo'])) ?>" target="_blank" rel="noopener">Verificación pública</a>
      </p>
      <?php else: ?>
      <p class="paso-bloqueado"><?= $estado === 'retenido' ? 'Sin borrado.' : 'No aplica. Este equipo no guarda datos, así que no tiene certificado.' ?></p>
      <?php endif; ?>

      <?php if ($paso === 2 && $q['borrados']): ?>
      <h3>Intentos anteriores</h3>
      <ul class="lista-faltantes">
        <?php foreach ($q['borrados'] as $b): ?>
        <li><?= e(fecha_hora_cl($b['creado_en'])) ?> · <?= e($metodos[$b['metodo']][0]) ?> · <?= e($b['tecnica']) ?> · <strong><?= $b['resultado'] === 'completo' ? 'Completo' : 'Falló' ?></strong> · <?= e(nombre_corto($b['tecnico'])) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    <?= $cerrar_paso(2) ?>
    <?php endif; ?>

    <?php // -- Paso 3, destino: donar, vender o reciclar; aquí se calculan los puntos del dueño y lo que le queda a RenuevaTI. ?>
    <?php /* ===================== 3. Destino y puntos ===================== */ ?>
    <?php if ($paso !== 1 && $paso !== 2): ?>
    <?= $abrir_paso(3, 'Destino y puntos', $dest ? DESTINOS[$dest['tipo']][0] : 'Sin destino') ?>

      <?php if ($estado === 'por_definir_destino'): ?>
      <?php if ($solicitud && $solicitud['estado'] === 'rechazada'): ?>
      <?= vista_aviso('alerta', '<strong>El supervisor rechazó la solicitud anterior.</strong> ' . ($solicitud['comentario'] ? 'Comentario: ' . e($solicitud['comentario']) : 'No dejó comentario.')) ?>
      <?php endif; ?>

      <form class="formulario" method="post" action="<?= e(url('tecnico/equipo.php')) ?>" novalidate data-destino data-da-puntos="<?= $da_puntos ? 1 : 0 ?>" data-economia="<?= e(json_encode($economia)) ?>" data-estado="<?= e($diag ? $diag['estado_equipo'] : '') ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="destino">

        <?php if (!$diag): ?>
        <fieldset class="grupo<?= isset($errores['estado_equipo']) ? ' grupo--error' : '' ?>">
          <legend>Estado del equipo</legend>
          <div class="chips">
            <?php foreach (ESTADOS_EQUIPO as $clave => $texto): ?>
            <label><input type="radio" name="estado_equipo" value="<?= $clave ?>"<?= $v_dest['estado_equipo'] === $clave ? ' checked' : '' ?> required><span><?= e($texto) ?></span></label>
            <?php endforeach; ?>
          </div>
          <p class="nota-chica">Se pide aquí porque este equipo no pasó por diagnóstico.</p>
          <?php if (isset($errores['estado_equipo'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['estado_equipo']) ?></p><?php endif; ?>
        </fieldset>
        <?php endif; ?>

        <?php if ($estado_destino !== ''): [$recomendado, $porque] = destino_recomendado($q, $estado_destino); $permitidos = destinos_permitidos($q, $estado_destino); ?>
        <?= vista_aviso('info', '<strong>Recomendado: ' . e(mb_strtolower(DESTINOS[$recomendado][0])) . '.</strong> ' . e($porque)) ?>
        <?php else: $recomendado = ''; $permitidos = destinos_permitidos($q, 'funciona'); endif; ?>

        <fieldset class="grupo<?= isset($errores['tipo']) ? ' grupo--error' : '' ?>">
          <legend>Destino</legend>
          <div class="opciones">
            <?php foreach (DESTINOS as $clave => [$nombre, $descripcion]): $impide = $permitidos[$clave]; ?>
            <label<?= $impide ? ' class="opcion--bloqueada"' : '' ?>>
              <input type="radio" name="tipo" value="<?= $clave ?>"<?= ($v_dest['tipo'] === $clave || ($v_dest['tipo'] === '' && $recomendado === $clave)) && !$impide ? ' checked' : '' ?><?= $impide ? ' disabled' : '' ?> required>
              <strong><?= e($nombre) ?></strong>
              <span><?= e($impide ? 'No disponible. ' . $impide . '.' : $descripcion) ?></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php if (isset($errores['tipo'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['tipo']) ?></p><?php endif; ?>
        </fieldset>

        <?php if ($permitidos['reacondicionar_donar'] === null): $reparto = reparto_para_equipo($q); ?>
        <div class="reparto-caja" data-para-donar>
          <h3><?= icono('box2-heart') ?> Si se dona, a quién va</h3>
          <?php if (!$reparto): ?>
          <p>Ningún pedido abierto necesita <?= e(categoria_contar($q['categoria'], 1)) ?>. Queda disponible para el próximo.</p>
          <?php else: ?>
          <p><strong><?= e($reparto['organizacion']) ?></strong>. <?= e($reparto['texto']) ?></p>
          <details<?= isset($errores['pedido']) || isset($errores['motivo_pedido']) ? ' open' : '' ?>>
            <summary>Ver el cálculo o elegir otro</summary>
            <?= vista_reparto_tabla($reparto['orden'], $reparto['id']) ?>
            <div class="campo<?= isset($errores['pedido']) ? ' campo--error' : '' ?>">
              <label for="campo-pedido">Pedido</label>
              <select id="campo-pedido" name="pedido">
                <?php foreach ($reparto['orden'] as $c): ?><option value="<?= (int) $c['id'] ?>"<?= ($v_dest['pedido'] === '' ? $c['id'] === $reparto['id'] : (int) $v_dest['pedido'] === $c['id']) ? ' selected' : '' ?>><?= e($c['organizacion'] . ($c['id'] === $reparto['id'] ? ' (el que propone el reparto)' : '')) ?></option><?php endforeach; ?>
                <option value="0"<?= $v_dest['pedido'] === '0' ? ' selected' : '' ?>>Dejarlo sin pedido por ahora</option>
              </select>
              <?php if (isset($errores['pedido'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['pedido']) ?></p><?php endif; ?>
            </div>
            <?= vista_campo(['nombre' => 'motivo_pedido', 'etiqueta' => 'Por qué otro', 'valor' => $v_dest['motivo_pedido'], 'error' => $errores['motivo_pedido'] ?? null, 'opcional' => true,
                'ayuda' => 'Obligatorio si no es el que propone el reparto. Queda en el registro.', 'atributos' => ['maxlength' => 255, 'autocomplete' => 'off']]) ?>
          </details>
          <?php endif; ?>
          <?php if ($permitidos['vender'] !== null): $fondo = $reparto ? fondo_pedido($reparto['id'])['saldo'] : 0; $comun = $reparto ? fondo_comun() : 0; ?>
          <?= vista_campo(['nombre' => 'costo_reparacion', 'etiqueta' => 'Costo de repararlo (CLP)', 'valor' => $v_dest['costo_reparacion'], 'error' => $errores['costo_reparacion'] ?? null, 'opcional' => true,
              'ayuda' => 'Repuestos y mano de obra.' . ($reparto ? ($fondo + $comun > 0 ? ' Lo pagan los puntos que donó la gente: hay $' . numero_cl($fondo) . ' para este pedido' . ($comun ? ' y $' . numero_cl($comun) . ' que sobraron de otros' : '') . '.' : ' Nadie ha donado puntos para este pedido: lo paga RenuevaTI.') : ''),
              'atributos' => ['inputmode' => 'numeric', 'maxlength' => 9, 'placeholder' => '0', 'autocomplete' => 'off']]) ?>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($permitidos['vender'] === null): $tipico = eco_precios_tipicos()[(int) $q['categoria_id']][$estado_destino] ?? null; ?>
        <div class="rejilla-auto" data-venta>
          <?= vista_campo(['nombre' => 'precio_estimado', 'etiqueta' => 'A cuánto se vendería (CLP)', 'valor' => $v_dest['precio_estimado'], 'error' => $errores['precio_estimado'] ?? null,
              'ayuda' => 'De aquí salen los puntos de su dueño.'
                  . ($tipico ? ' Equipos así: ' . ($tipico['cantidad'] === 1 ? '$' . numero_cl($tipico['precio']) : 'entre $' . numero_cl($tipico['menor']) . ' y $' . numero_cl($tipico['mayor'])) . ' (' . ($tipico['cantidad'] === 1 ? '1 equipo' : $tipico['cantidad'] . ' equipos') . ').' : ''),
              'atributos' => ['inputmode' => 'numeric', 'maxlength' => 10, 'placeholder' => '120000', 'autocomplete' => 'off', 'data-precio' => true]]) ?>
          <?= vista_campo(['nombre' => 'costo_reparacion', 'etiqueta' => 'Costo de repararlo (CLP)', 'valor' => $v_dest['costo_reparacion'], 'error' => $errores['costo_reparacion'] ?? null, 'opcional' => true,
              'ayuda' => 'Se descuenta de lo que vale.',
              'atributos' => ['inputmode' => 'numeric', 'maxlength' => 10, 'placeholder' => '0', 'autocomplete' => 'off', 'data-reparacion' => true]]) ?>
        </div>
        <?php endif; ?>

        <?php if ($da_puntos): ?>
        <div class="puntos-caja">
          <p><span>Puntos sugeridos</span>
            <strong data-puntos-sugeridos><?= $estado_destino !== '' ? e(numero_cl($puntos_tabla[$estado_destino])) : '—' ?></strong>
            <small data-puntos-porque><?= $estado_destino !== '' && $solo_recicla[$estado_destino] ? 'Puntos de reciclaje de la tabla.' : 'El ' . (int) $eco['parte'] . ' % de lo que vale, con un mínimo de la tabla.' ?></small>
          </p>
          <div class="cuenta-equipo" data-cuenta hidden>
            <p class="cuenta-equipo__titulo">La cuenta de RenuevaTI con este equipo</p>
            <dl data-cuenta-filas></dl>
            <p class="cuenta-equipo__queda" data-cuenta-queda></p>
          </div>
          <details class="ajuste-puntos"<?= $v_dest['ajuste'] !== '' || isset($errores['ajuste']) || isset($errores['motivo_ajuste']) ? ' open' : '' ?>>
          <summary>Ajustar los puntos</summary>
          <div class="rejilla-auto">
            <?= vista_campo(['nombre' => 'ajuste', 'etiqueta' => 'Ajuste de puntos', 'valor' => $v_dest['ajuste'], 'error' => $errores['ajuste'] ?? null, 'opcional' => true,
                'ayuda' => 'Positivo o negativo, por ejemplo 200 o -150. Vacío si no hay ajuste.', 'atributos' => ['inputmode' => 'text', 'maxlength' => 8, 'autocomplete' => 'off', 'data-ajuste' => true]]) ?>
            <?= vista_campo(['nombre' => 'motivo_ajuste', 'etiqueta' => 'Motivo del ajuste', 'valor' => $v_dest['motivo_ajuste'], 'error' => $errores['motivo_ajuste'] ?? null, 'opcional' => true,
                'ayuda' => 'Obligatorio si hay ajuste.', 'atributos' => ['maxlength' => 255, 'autocomplete' => 'off']]) ?>
          </div>
          <p class="nota-chica">Sobre ±<?= (int) parametro('ajuste_maximo', '20') ?> % lo aprueba un supervisor.</p>
          </details>
          <p class="puntos-caja__final" data-puntos-finales hidden></p>
        </div>
        <?php else: ?>
        <div class="puntos-caja">
          <p><span>Puntos</span> <strong>0</strong> <small><?= empty($q['usuario_id']) ? 'Donación anónima' : ($q['dueno_tipo'] === 'empresa' ? 'Entrega de empresa' : 'Donación') ?>: 0 puntos, sin ajuste.</small></p>
        </div>
        <?php endif; ?>

        <div class="fila-botones">
          <button class="boton" type="submit">Confirmar destino</button>
        </div>
      </form>

      <?php else: /* esperando aprobación, con destino o finalizado */ ?>
      <?php if ($estado === 'esperando_aprobacion' && $solicitud): ?>
      <?= vista_aviso('alerta', '<strong>Esperando aprobación.</strong> Pedida por ' . e(nombre_corto($solicitud['pedida_por_nombre'])) . ' el ' . e(fecha_hora_cl($solicitud['pedida_en'])) . ': '
          . ($solicitud['motivo'] === 'ajuste'
              ? 'ajuste de ' . ($dest['ajuste'] > 0 ? '+' : '') . ($dest['puntos_sugeridos'] > 0 ? (int) round($dest['ajuste'] / $dest['puntos_sugeridos'] * 100) . ' %' : e(numero_cl($dest['ajuste'])) . ' puntos') . ' sobre lo sugerido.'
              : ($solicitud['motivo'] === 'perdida' ? 'con ese destino RenuevaTI quedaría perdiendo.' : 'precio estimado sobre el monto de alto valor.'))) ?>
      <?php endif; ?>

      <?php if ($dest): ?>
      <dl class="ficha">
        <div><dt>Destino</dt><dd><?= e(DESTINOS[$dest['tipo']][0]) ?><?= $dest['precio_estimado'] ? ' · ' . ($dest['tipo'] === 'vender' ? 'precio estimado' : 'se vendería en') . ' $' . e(numero_cl($dest['precio_estimado'])) . ($dest['costo_reparacion'] ? ', repararlo cuesta $' . e(numero_cl($dest['costo_reparacion'])) : '') : '' ?></dd></div>
        <div><dt>Estado del equipo</dt><dd><?= e(ESTADOS_EQUIPO[$dest['estado_equipo']]) ?></dd></div>
        <?php if ($da_puntos): ?>
        <div><dt>Puntos sugeridos</dt><dd><?= e(numero_cl($dest['puntos_sugeridos'])) ?></dd></div>
        <?php if ($dest['ajuste']): ?><div><dt>Ajuste</dt><dd><?= $dest['ajuste'] > 0 ? '+' : '' ?><?= e(numero_cl($dest['ajuste'])) ?> · <?= e((string) $dest['motivo_ajuste']) ?></dd></div><?php endif; ?>
        <div><dt>Puntos finales</dt><dd><?= e(numero_cl($dest['puntos_finales'])) ?><?= $dest['confirmado_en'] ? ' · sumados al dueño' : ' · se suman al aprobar' ?></dd></div>
        <?php else: ?>
        <div><dt>Puntos</dt><dd>0 · no da puntos</dd></div>
        <?php endif; ?>
        <?php if ($dest['pedido_id']): $pedido = pedido_por_id((int) $dest['pedido_id']); ?>
        <div><dt><?= $dest['acta_id'] ? 'Entregado a' : 'Va a' ?></dt><dd><?= e($pedido['organizacion']) ?>, <?= e($pedido['comuna']) ?><?= $dest['motivo_pedido'] ? '<small class="ficha__nota">No era el del reparto: ' . e($dest['motivo_pedido']) . '</small>' : '' ?></dd></div>
        <?php endif; ?>
        <?php if ($dest['tipo'] === 'reacondicionar_donar' && $dest['costo_reparacion']): $pagan = (int) $dest['fondo_pedido'] + (int) $dest['fondo_comun']; ?>
        <div><dt>Reparación</dt><dd>$<?= e(numero_cl($dest['costo_reparacion'])) ?><?= $pagan ? ' · los puntos donados pagan $' . e(numero_cl($pagan)) : '' ?></dd></div>
        <?php endif; ?>
        <?php if ($dest['confirmado_en']): ?><div><dt>Confirmado</dt><dd><?= e(nombre_corto((string) $dest['confirmado_por_nombre'])) ?> · <?= e(fecha_hora_cl($dest['confirmado_en'])) ?></dd></div><?php endif; ?>
        <?php if ($dest['salida']): ?><div><dt>Salida</dt><dd><?= e(ucfirst($dest['salida'])) ?> · <?= e(fecha_hora_cl($dest['salida_en'])) ?></dd></div><?php endif; ?>
      </dl>
      <?php endif; ?>

      <?php if ($dest && $dest['confirmado_en'] && pasaporte_corresponde($dest['tipo']) && in_array($estado, ['con_destino', 'finalizado'], true)): ?>
      <?php $pasaporte = pasaporte_de_equipo($id); ?>
      <div class="certificado-caja">
        <h3><?= icono('qr-code') ?> Pasaporte digital</h3>
        <?php if ($pasaporte && $pasaporte['emitido_en']): ?>
        <p><a class="codigo" href="<?= e(pasaporte_url($pasaporte['codigo'])) ?>" target="_blank" rel="noopener"><?= e($pasaporte['codigo']) ?></a>: firmado y anclado en el registro el <?= e(fecha_hora_cl($pasaporte['emitido_en'])) ?>. Quien tenga el equipo ve su historia al escanear la etiqueta.</p>
        <?php else: ?>
        <p>Antes de que el equipo salga, imprime su etiqueta y pégala en un lugar visible. Quien lo reciba escaneará el QR y verá su historia verificada, sin datos del dueño. El pasaporte se firma al marcar la salida.</p>
        <?php endif; ?>
        <div class="fila-botones">
          <a class="boton boton--secundario boton--chico" href="<?= e(url('tecnico/pasaporte-pdf.php?equipo=' . $id)) ?>" target="_blank" rel="noopener"><?= icono('printer') ?> <?= $pasaporte ? 'Reimprimir etiqueta' : 'Imprimir etiqueta' ?></a>
          <?php if ($pasaporte && $pasaporte['emitido_en']): ?>
          <a class="boton boton--secundario boton--chico" href="<?= e(pasaporte_url($pasaporte['codigo'])) ?>" target="_blank" rel="noopener"><?= icono('box-arrow-up-right') ?> Ver el pasaporte</a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($estado === 'esperando_aprobacion'): ?>
      <form method="post" action="<?= e(url('tecnico/equipo.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="cancelar_aprobacion">
        <div class="fila-botones">
          <button class="boton boton--secundario" type="submit">Cancelar solicitud</button>
        </div>
        <p class="nota-chica">Al cancelar, el equipo vuelve a Por definir destino para corregir la propuesta. Si el supervisor rechaza, también vuelve, con su comentario.</p>
      </form>

      <?php elseif ($estado === 'con_destino' && $dest && $dest['pedido_id']): ?>
      <div class="fila-botones"><a class="boton" href="<?= e(url('tecnico/entregas.php')) ?>"><?= icono('truck') ?> Ir a Entregas a la comunidad</a></div>
      <p class="nota-chica">Sale junto con los demás equipos de ese pedido, con un acta firmada.</p>

      <?php elseif ($estado === 'con_destino' && $dest): ?>
      <?php if ($dest['tipo'] === 'reacondicionar_donar' && reparto_para_equipo($q)): ?>
      <?= vista_aviso('info', '<strong>Hay un pedido que lo necesita.</strong> Repártelo en <a href="' . e(url('tecnico/entregas.php')) . '">Entregas a la comunidad</a> para que quede registrado a quién llegó.') ?>
      <?php endif; ?>
      <h3>Cuando el equipo salga del local</h3>
      <form class="formulario" method="post" action="<?= e(url('tecnico/equipo.php')) ?>">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="accion" value="salida">
        <div class="casilla">
          <input type="checkbox" id="campo-confirmo" name="confirmo" value="1" required>
          <label for="campo-confirmo">El equipo ya salió del local: <?= e(mb_strtolower(DESTINOS[$dest['tipo']][3])) ?>.</label>
        </div>
        <div class="fila-botones">
          <button class="boton" type="submit">Marcar salida: <?= e(DESTINOS[$dest['tipo']][3]) ?></button>
        </div>
        <p class="nota-chica">Queda Finalizado, se avisa al dueño y ya no se puede cambiar.</p>
      </form>
      <?php endif; ?>
      <?php endif; ?>
    <?= $cerrar_paso(3) ?>
    <?php endif; ?>
  </div>

  <div class="columna">
    <details class="plegable">
      <summary><h2>Registro</h2> <small><?= count($registro) ?> movimientos</small></summary>
      <div class="plegable__cuerpo">
      <ol class="historial historial--angosto">
        <?php foreach ($registro as $r): ?>
        <li>
          <time datetime="<?= e(date('c', strtotime($r['fecha']))) ?>"><?= e(fecha_hora_cl($r['fecha'])) ?></time>
          <div><?= e($r['texto']) ?><small><?= e($r['quien']) ?></small></div>
        </li>
        <?php endforeach; ?>
      </ol>
      </div>
    </details>

    <section class="tarjeta" aria-labelledby="datos-titulo">
      <h2 id="datos-titulo">Datos de la entrega</h2>
      <dl class="ficha">
        <div><dt>Entrega</dt><dd><?= e($q['entrega']) ?> · <?= e(dueno_corto($q)) ?></dd></div>
        <?php $declarada = equipo_categoria_declarada($id); ?>
        <div><dt>Categoría</dt><dd><?= e($q['categoria']) ?><?= $declarada ? ' · <span class="estado estado--alerta">corregida</span> se declaró como ' . e($declarada) : ' · verificada en recepción' ?></dd></div>
        <div><dt>Serie declarada</dt><dd><?= $q['serie_declarada'] ? '<span class="codigo">' . e($q['serie_declarada']) . '</span>' : 'No la declaró' ?></dd></div>
        <div><dt>Serie leída</dt><dd><?= $q['serie_leida'] ? '<span class="codigo">' . e($q['serie_leida']) . '</span>' : 'No se anotó' ?></dd></div>
        <?php if ($q['quito_cuenta'] !== 'no_aplica'): ?><div><dt>¿Quitó su cuenta?</dt><dd><?= $q['quito_cuenta'] === 'si' ? 'Dijo que sí' : 'Dijo que no' ?></dd></div><?php endif; ?>
      </dl>
      <?php if ($q['serie_leida'] && $q['serie_declarada'] && $q['serie_leida'] !== $q['serie_declarada']): ?>
      <?= vista_aviso('alerta', 'La serie leída en planta es distinta de la que declaró el dueño.') ?>
      <?php endif; ?>
      <?php foreach (['usuario' => 'Foto que subió la persona', 'recepcion' => 'Foto tomada en recepción'] as $cual => $texto): if ($q['foto_' . $cual]): ?>
      <figure class="foto-ficha">
        <img class="foto-equipo" src="<?= e(url('interno/foto.php?equipo=' . $id . '&cual=' . $cual)) ?>" alt="<?= e($texto) ?>" loading="lazy">
        <figcaption><?= e($texto) ?></figcaption>
      </figure>
      <?php endif; endforeach; ?>
    </section>
  </div>
</div>

<?php vista_interno_cerrar(['scripts' => ['tecnico.js']]);
