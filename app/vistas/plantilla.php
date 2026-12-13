<?php
// -- La plantilla de todas las páginas: cabecera, pie, avisos y campos de formulario.
/**
 * Plantilla común de las páginas: cabecera, pie, avisos, campos de
 * formulario y página de error. Aquí solo hay presentación.
 */

/** Dirección de un archivo de assets con su fecha de cambio, para que el navegador no use una copia vieja. */
function asset(string $ruta): string
{
    $archivo = RAIZ . '/assets/' . ltrim($ruta, '/');
    $version = is_file($archivo) ? filemtime($archivo) : 0;
    return url('assets/' . ltrim($ruta, '/')) . '?v=' . $version;
}

/** Scripts de los mapas: Leaflet (copia local) y el fondo con o sin internet. */
function vista_scripts_mapa(): void
{
    ?>
<script src="<?= e(asset('vendor/leaflet/leaflet.js')) ?>" defer></script>
<script src="<?= e(asset('js/mapa-base.js')) ?>" defer></script>
<?php
}

/** Ícono decorativo (Bootstrap Icons). Los lectores de pantalla lo ignoran. */
function icono(string $nombre): string
{
    return '<i class="bi bi-' . e($nombre) . '" aria-hidden="true"></i>';
}

/**
 * Escribe desde <!doctype> hasta </head>. Lo usan las páginas públicas y la
 * zona de usuario, que solo cambian su hoja de estilos ('zona').
 * Opciones: titulo_completo, descripcion, indexar, mapa, zona ('publico' | 'app').
 */
function vista_head(array $op): void
{
    $estilos_zona = match ($op['zona'] ?? 'publico') {
        'app'     => ['css/app.css'],
        'interno' => ['css/app.css', 'css/interno.css'],   // lo interno reutiliza el marco de la zona de usuario
        default   => ['css/publico.css'],
    };
    ?>
<!doctype html>
<html lang="es-CL">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($op['titulo_completo']) ?></title>
<?php if (!empty($op['descripcion'])): ?>
<meta name="description" content="<?= e($op['descripcion']) ?>">
<?php endif; ?>
<?php if (($op['indexar'] ?? true) === false): ?>
<meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<meta name="theme-color" content="#2f7252">
<link rel="icon" type="image/png" href="<?= e(asset('img/logo-marca-sin-fondo.png')) ?>">
<link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
<link rel="apple-touch-icon" href="<?= e(asset('img/icono-180.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/red-hat/red-hat.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
<?php if (!empty($op['mapa'])): ?>
<link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/renuevati.css')) ?>">
<?php foreach ($estilos_zona as $hoja): ?>
<link rel="stylesheet" href="<?= e(asset($hoja)) ?>">
<?php endforeach; ?>
<script src="<?= e(asset('js/temprano.js')) ?>"></script>
</head>
<?php
}

/**
 * Abre la página.
 * Opciones: titulo, descripcion, activa (enlace marcado del menú), cuerpo (clase del body),
 * mapa (carga Leaflet), indexar (false en páginas privadas).
 */
// -- La cabecera de las páginas públicas: el logo y el menú de arriba.
function vista_cabecera(array $op = []): void
{
    $titulo = isset($op['titulo']) ? $op['titulo'] . ' | RenuevaTI' : 'RenuevaTI: segunda vida para tus equipos, con tus datos borrados';
    $descripcion = $op['descripcion'] ?? 'Entrega tu computador o celular en desuso en un punto de acopio. Borramos tus datos con certificado verificable y le damos una segunda vida.';
    $activa = $op['activa'] ?? '';
    $actor = actor();

    $enlaces = [
        'puntos'    => ['Puntos de acopio', url('puntos-acopio.php')],
        'recompensas' => ['Recompensas', url('recompensas.php')],
        'comunidad' => ['Comunidad', url('comunidad.php')],
        'verificar' => ['Verificar certificado', url('verificar.php')],
    ];
    vista_head($op + ['titulo_completo' => $titulo, 'descripcion' => $descripcion]);
    ?>
<body class="<?= e($op['cuerpo'] ?? '') ?>">
<a class="saltar" href="#contenido">Saltar al contenido</a>

<header class="cabecera">
  <div class="contenedor cabecera__fila">
    <a class="cabecera__logo" href="<?= e(url('index.php')) ?>">
      <img src="<?= e(asset('img/logo-completo-sin-fondo.png')) ?>" alt="RenuevaTI, ir al inicio" width="138" height="48">
    </a>
    <button class="cabecera__boton-menu" type="button" aria-expanded="false" aria-controls="menu-principal" data-menu-boton>
      <?= icono('list') ?><span>Menú</span>
    </button>
    <nav class="menu" id="menu-principal" aria-label="Principal" data-menu>
      <ul class="menu__enlaces">
        <?php foreach ($enlaces as $clave => [$texto, $destino]): ?>
        <li><a href="<?= e($destino) ?>"<?= $activa === $clave ? ' aria-current="page"' : '' ?>><?= e($texto) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <div class="menu__acciones">
        <button class="boton-letra" type="button" aria-pressed="false" data-letra-grande title="Agrandar o achicar la letra">
          <?= icono('type') ?><span class="solo-lectores">Letra más grande</span>
        </button>
        <?php if ($actor): ?>
        <a class="boton boton--secundario boton--chico" href="<?= e(url(ruta_inicio_actor($actor))) ?>"><?= icono('person-circle') ?> <?= e(recortar($actor['nombre'], 22)) ?></a>
        <form method="post" action="<?= e(url('cuenta/salir.php')) ?>">
          <?= csrf_campo() ?>
          <button class="boton boton--texto boton--chico" type="submit">Cerrar sesión</button>
        </form>
        <?php else: ?>
        <a class="boton boton--secundario boton--chico" href="<?= e(url('cuenta/ingresar.php')) ?>">Ingresar</a>
        <a class="boton boton--chico" href="<?= e(url('cuenta/crear.php')) ?>">Crear cuenta</a>
        <?php endif; ?>
      </div>
    </nav>
  </div>
</header>

<main id="contenido" tabindex="-1">
<?php
    $avisos = avisos_tomar();
    if ($avisos): ?>
<div class="contenedor avisos">
  <?php foreach ($avisos as $a): ?>
  <?= vista_aviso($a['tipo'], e($a['texto'])) ?>
  <?php endforeach; ?>
</div>
<?php endif;
}

/**
 * Cierra la página.
 * Opciones: bot (false oculta RecyclenBot), scripts (archivos extra de assets/js), mapa.
 */
// -- El pie de las páginas públicas, y aquí se agrega el bot.
function vista_pie(array $op = []): void
{
    ?>
</main>

<footer class="pie">
  <div class="contenedor pie__columnas">
    <div class="pie__marca">
      <img src="<?= e(asset('img/logo-completo-sin-fondo.png')) ?>" alt="RenuevaTI" width="138" height="48" loading="lazy">
      <p>Segunda vida para tus equipos, con tus datos borrados. Región Metropolitana, Chile.</p>
    </div>
    <nav aria-label="Sitio">
      <h2>Sitio</h2>
      <ul>
        <li><a href="<?= e(url('index.php')) ?>#como-funciona">Cómo funciona</a></li>
        <li><a href="<?= e(url('puntos-acopio.php')) ?>">Puntos de acopio</a></li>
        <li><a href="<?= e(url('recompensas.php')) ?>">Recompensas</a></li>
        <li><a href="<?= e(url('comunidad.php')) ?>">Ayuda a la comunidad</a></li>
        <li><a href="<?= e(url('empresas.php')) ?>">Empresas</a></li>
        <li><a href="<?= e(url('noticias.php')) ?>">Noticias</a></li>
      </ul>
    </nav>
    <nav aria-label="Cuenta">
      <h2>Tu cuenta</h2>
      <ul>
        <li><a href="<?= e(url('cuenta/ingresar.php')) ?>">Ingresar</a></li>
        <li><a href="<?= e(url('cuenta/crear.php')) ?>">Crear cuenta</a></li>
        <li><a href="<?= e(url('interno/ingresar.php')) ?>">Ingreso interno</a></li>
      </ul>
    </nav>
    <nav aria-label="Ayuda y legal">
      <h2>Ayuda y legal</h2>
      <ul>
        <li><a href="<?= e(url('verificar.php')) ?>">Verificar certificado</a></li>
        <li><a href="<?= e(url('contacto.php')) ?>">Contacto</a></li>
        <li><a href="<?= e(url('privacidad.php')) ?>">Política de privacidad</a></li>
        <li><a href="<?= e(url('terminos.php')) ?>">Términos y condiciones</a></li>
        <li><a href="<?= e(url('accesibilidad.php')) ?>">Accesibilidad</a></li>
      </ul>
    </nav>
  </div>
  <div class="contenedor pie__legal">
    <p>© <?= date('Y') ?> RenuevaTI. Santiago, Chile.</p>
    <p>Borrado de datos según NIST SP 800-88.</p>
    <button class="pie__instalar" type="button" data-instalar hidden><?= icono('phone') ?> Instalar la app</button>
  </div>
</footer>

<?php if (($op['bot'] ?? true) !== false) {
        require RAIZ . '/app/vistas/bot.php';
    } ?>

<?php if (!empty($op['mapa'])) { vista_scripts_mapa(); } ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach ($op['scripts'] ?? [] as $script): ?>
<script src="<?= e(asset('js/' . $script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** Caja de aviso. $html ya debe venir escapado. Tipos: exito, info, alerta, error. */
function vista_aviso(string $tipo, string $html): string
{
    $iconos = ['exito' => 'check-circle-fill', 'info' => 'info-circle-fill',
               'alerta' => 'exclamation-triangle-fill', 'error' => 'x-octagon-fill'];
    $tipo = isset($iconos[$tipo]) ? $tipo : 'info';
    $rol = in_array($tipo, ['error', 'alerta'], true) ? 'alert' : 'status';
    return '<div class="aviso aviso--' . $tipo . '" role="' . $rol . '">' . icono($iconos[$tipo])
         . '<div>' . $html . '</div></div>';
}

/**
 * Campo de formulario con su etiqueta, ayuda y mensaje de error.
 * Opciones: nombre, etiqueta, tipo, valor, error, ayuda, atributos (arreglo), opcional (bool).
 */
function vista_campo(array $c): string
{
    $nombre = $c['nombre'];
    $id = $c['atributos']['id'] ?? 'campo-' . $nombre;
    $tipo = $c['tipo'] ?? 'text';
    $error = $c['error'] ?? null;
    $ayuda = $c['ayuda'] ?? null;

    $describe = [];
    if ($ayuda) { $describe[] = $id . '-ayuda'; }
    if ($error) { $describe[] = $id . '-error'; }

    $atributos = ($c['atributos'] ?? []) + ['id' => $id, 'name' => $nombre, 'type' => $tipo];
    if ($tipo !== 'password') {
        $atributos['value'] = $c['valor'] ?? '';
    }
    if (empty($c['opcional'])) { $atributos['required'] = true; }
    if ($describe) { $atributos['aria-describedby'] = implode(' ', $describe); }
    if ($error) { $atributos['aria-invalid'] = 'true'; }

    $html_atributos = '';
    foreach ($atributos as $clave => $valor) {
        if ($valor === false || $valor === null) { continue; }
        $html_atributos .= $valor === true ? ' ' . e($clave) : ' ' . e($clave) . '="' . e($valor) . '"';
    }

    $html = '<div class="campo' . ($error ? ' campo--error' : '') . '">';
    $html .= '<label for="' . e($id) . '">' . e($c['etiqueta']);
    if (!empty($c['opcional'])) { $html .= ' <span class="campo__opcional">(opcional)</span>'; }
    $html .= '</label>';

    if ($tipo === 'password') {
        $html .= '<div class="campo__clave"><input' . $html_atributos . '>'
              .  '<button type="button" class="campo__ver" data-ver-clave="' . e($id) . '" aria-pressed="false">'
              .  icono('eye') . '<span class="solo-lectores">Mostrar contraseña</span></button></div>';
    } else {
        $html .= '<input' . $html_atributos . '>';
    }
    if ($ayuda) { $html .= '<p class="campo__ayuda" id="' . e($id) . '-ayuda">' . e($ayuda) . '</p>'; }
    if ($error) { $html .= '<p class="campo__error" id="' . e($id) . '-error">' . icono('exclamation-circle-fill') . ' ' . e($error) . '</p>'; }
    return $html . '</div>';
}

/** Resumen de errores al inicio de un formulario (ayuda a quienes usan lector de pantalla). */
function vista_errores(array $errores): string
{
    if (!$errores) {
        return '';
    }
    $n = count($errores);
    $texto = $n === 1 ? 'Hay 1 dato que revisar antes de continuar.' : "Hay {$n} datos que revisar antes de continuar.";
    return vista_aviso('error', '<strong>' . e($texto) . '</strong> Están marcados más abajo.');
}

/** Muestra una página de error completa y termina la ejecución. */
function error_pagina(int $codigo, string $titulo, string $mensaje, string $detalle = ''): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($codigo);
    vista_cabecera(['titulo' => $titulo, 'indexar' => false, 'cuerpo' => 'pagina-estrecha']);
    ?>
<section class="contenedor error-pagina">
  <p class="error-pagina__codigo">Error <?= (int) $codigo ?></p>
  <h1><?= e($titulo) ?></h1>
  <p class="bajada"><?= e($mensaje) ?></p>
  <?php if ($detalle !== ''): ?>
  <pre class="error-pagina__detalle"><?= e($detalle) ?></pre>
  <?php endif; ?>
  <div class="fila-botones">
    <a class="boton" href="<?= e(url('index.php')) ?>">Ir al inicio</a>
    <a class="boton boton--secundario" href="<?= e(url('contacto.php')) ?>">Escribirnos</a>
  </div>
</section>
<?php
    vista_pie(['bot' => false]);
    exit;
}

/** En desarrollo los correos se guardan en archivos: esta nota dice dónde leerlos. */
function vista_nota_correo(): string
{
    if (!correo_simulado()) {
        return '';
    }
    return '<p class="nota-desarrollo">' . icono('wrench-adjustable') . ' <strong>Modo desarrollo:</strong> los correos no se envían de verdad. '
         . 'Ábrelos en la <a href="' . e(url('herramientas/correos.php')) . '" target="_blank" rel="noopener">bandeja de pruebas</a>.</p>';
}

// ---------------------------------------------------------------------------
// Piezas para ordenar una pantalla: ayuda plegada, pestañas y páginas
// ---------------------------------------------------------------------------

/**
 * "¿Para qué sirve y cómo se usa?": parte cerrada, como un enlace bajo el título, para no estorbar a quien ya conoce
 * la pantalla. Dice primero para qué sirve y qué hace el sistema al usarla; después, cómo se usa.
 *
 * @param array  $ayuda  para y hace (texto), pasos y notas (listas); todo con el HTML ya escapado
 * @param string $guia   enlace a la guía completa (opcional)
 */
function vista_ayuda_pantalla(array $ayuda, string $guia = '', string $titulo = '¿Para qué sirve y cómo se usa?'): string
{
    $html = '<details class="ayuda-pantalla"><summary>' . icono('question-circle') . ' <span>' . e($titulo) . '</span></summary>';
    $html .= '<div class="ayuda-pantalla__cuerpo">' . vista_ayuda_contenido($ayuda);
    if ($guia !== '') {
        $html .= '<p class="ayuda-pantalla__guia"><a href="' . e($guia) . '">' . icono('book') . ' Ver la guía completa</a></p>';
    }
    return $html . '</div></details>';
}

/** Lo que dice la ayuda de una pantalla, en orden. Lo usan el recuadro de cada pantalla y la guía del rol. */
function vista_ayuda_contenido(array $ayuda): string
{
    $html = '';
    if (!empty($ayuda['para']) || !empty($ayuda['hace'])) {
        $html .= '<dl class="ayuda-pantalla__que">';
        if (!empty($ayuda['para'])) {
            $html .= '<div><dt>Para qué sirve</dt><dd>' . $ayuda['para'] . '</dd></div>';
        }
        if (!empty($ayuda['hace'])) {
            $html .= '<div><dt>Qué hace</dt><dd>' . $ayuda['hace'] . '</dd></div>';
        }
        $html .= '</dl>';
    }
    if (!empty($ayuda['pasos'])) {
        $html .= '<p class="ayuda-pantalla__rotulo">Cómo se usa</p><ol class="ayuda-pantalla__pasos">';
        foreach ($ayuda['pasos'] as $paso) {
            $html .= '<li>' . $paso . '</li>';
        }
        $html .= '</ol>';
    }
    if (!empty($ayuda['notas'])) {
        $html .= '<p class="ayuda-pantalla__rotulo">Ten en cuenta</p><ul class="ayuda-pantalla__notas">';
        foreach ($ayuda['notas'] as $nota) {
            $html .= '<li>' . $nota . '</li>';
        }
        $html .= '</ul>';
    }
    return $html;
}

/**
 * Pestañas: enlaces a las vistas de una pantalla, o a las pantallas de un mismo grupo. Son enlaces de verdad (sin
 * JavaScript), así cada vista tiene su dirección y el botón Atrás funciona.
 *
 * @param array $items  clave => [texto, dirección, cantidad por atender (opcional)]
 */
function vista_pestanas(string $etiqueta, array $items, string $activa): string
{
    $html = '<nav class="pestanas" aria-label="' . e($etiqueta) . '"><ul>';
    foreach ($items as $clave => $item) {
        $cantidad = (int) ($item[2] ?? 0);
        $html .= '<li><a href="' . e($item[1]) . '"' . ($clave === $activa ? ' aria-current="page"' : '') . '>' . e($item[0])
            . ($cantidad > 0 ? ' <span class="insignia">' . $cantidad . '<span class="solo-lectores"> por atender</span></span>' : '') . '</a></li>';
    }
    return $html . '</ul></nav>';
}

/** Anterior y siguiente de una lista larga. $base es la dirección sin el número de página (termina en «pagina=»). */
function vista_paginas(int $pagina, int $paginas, string $base, string $etiqueta): string
{
    if ($paginas <= 1) {
        return '';
    }
    return '<nav class="paginacion" aria-label="' . e($etiqueta) . '">'
        . ($pagina > 1 ? '<a class="boton boton--secundario boton--chico" href="' . e($base . ($pagina - 1)) . '">' . icono('arrow-left') . ' Anterior</a>' : '<span></span>')
        . '<span class="paginacion__donde">Página ' . $pagina . ' de ' . $paginas . '</span>'
        . ($pagina < $paginas ? '<a class="boton boton--secundario boton--chico" href="' . e($base . ($pagina + 1)) . '">Siguiente ' . icono('arrow-right') . '</a>' : '<span></span>')
        . '</nav>';
}
