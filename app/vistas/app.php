<?php
// -- El marco de la zona de la persona y la empresa: el menú y la página.
/**
 * Marco de la zona de usuario (persona y empresa): menú lateral en escritorio
 * y barra inferior en celular. Las páginas de usuario/ abren con
 * vista_app_abrir() y cierran con vista_app_cerrar().
 */

/** Enlaces del menú según el tipo de cuenta. Las empresas no tienen puntos. */
function app_menu(array $actor): array
{
    $menu = [
        'panel'    => ['Mi panel', 'usuario/panel.php', 'house'],
        'nueva'    => ['Nueva entrega', 'usuario/nueva-entrega.php', 'plus-circle'],
        'entregas' => ['Mis entregas', 'usuario/entregas.php', 'box-seam'],
        'puntos'   => ['Mis puntos', 'usuario/puntos.php', 'gift'],
        'cuenta'   => ['Mi cuenta', 'usuario/cuenta.php', 'person'],
        'ayuda'    => ['Ayuda', 'usuario/ayuda.php', 'question-circle'],
    ];
    if ($actor['rol'] === 'empresa') {
        unset($menu['puntos']);
        $menu['nueva'][1] = 'usuario/entrega-empresa.php';
    }
    return $menu;
}

/**
 * Abre una página de la zona de usuario.
 * Opciones: titulo, activa (clave del menú), mapa (carga Leaflet), flujo (true = página
 * angosta para los pasos de una entrega, pensada primero para el celular).
 */
function vista_app_abrir(array $op = []): void
{
    $actor = actor();
    $menu = app_menu($actor);
    $activa = $op['activa'] ?? '';
    $es_persona = $actor['rol'] === 'persona';
    $saldo = $es_persona ? puntos_saldo((int) $actor['id']) : null;

    vista_head([
        'titulo_completo' => ($op['titulo'] ?? 'Mi panel') . ' | RenuevaTI',
        'indexar' => false, 'mapa' => $op['mapa'] ?? false, 'zona' => 'app',
    ]);
    ?>
<body class="zona-app">
<a class="saltar" href="#contenido">Saltar al contenido</a>

<div class="app">
  <aside class="app__lado">
    <a class="app__logo" href="<?= e(url('index.php')) ?>">
      <img src="<?= e(asset('img/logo-completo-sin-fondo.png')) ?>" alt="RenuevaTI, ir al sitio público" width="138" height="48">
    </a>
    <p class="app__rol"><?= $es_persona ? 'Cuenta personal' : 'Cuenta de empresa' ?></p>
    <nav class="app__nav" aria-label="Mi cuenta">
      <?php foreach ($menu as $clave => [$texto, $ruta, $icono]): ?>
      <a href="<?= e(url($ruta)) ?>"<?= $activa === $clave ? ' aria-current="page"' : '' ?>><?= icono($icono) ?> <?= e($texto) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="app__lado-pie">
      <button class="app__letra" type="button" aria-pressed="false" data-letra-grande><?= icono('type') ?> Letra más grande</button>
      <a href="<?= e(url('index.php')) ?>"><?= icono('arrow-left') ?> Ir al sitio público</a>
    </div>
  </aside>

  <div class="app__cuerpo">
    <header class="app__barra">
      <a class="app__logo-chico" href="<?= e(url('usuario/panel.php')) ?>">
        <img src="<?= e(asset('img/logo-marca-sin-fondo.png')) ?>" alt="RenuevaTI, ir a mi panel" width="40" height="38">
      </a>
      <p class="app__quien">
        <strong><?= e(recortar($actor['nombre'], 28)) ?></strong>
        <?php if ($saldo !== null): ?>
        <a class="app__saldo" href="<?= e(url('usuario/puntos.php')) ?>"><?= numero_cl($saldo) ?> pts<span class="solo-lectores"> de saldo, ver mis puntos</span></a>
        <?php endif; ?>
      </p>
      <a class="app__ayuda" href="<?= e(url('usuario/ayuda.php')) ?>"<?= $activa === 'ayuda' ? ' aria-current="page"' : '' ?>><?= icono('question-circle') ?> <span>Ayuda</span></a>
      <form method="post" action="<?= e(url('cuenta/salir.php')) ?>">
        <?= csrf_campo() ?>
        <button class="boton boton--texto boton--chico" type="submit"><?= icono('box-arrow-right') ?> <span>Cerrar sesión</span></button>
      </form>
    </header>

    <main class="app__contenido<?= !empty($op['flujo']) ? ' app__contenido--flujo' : '' ?>" id="contenido" tabindex="-1">
<?php
    foreach (avisos_tomar() as $a) {
        echo vista_aviso($a['tipo'], e($a['texto']));
    }
}

/**
 * Cierra una página de la zona de usuario.
 * Opciones: bot (false oculta RecyclenBot), mapa, scripts (archivos de assets/js),
 * lector (true carga la librería que lee códigos con la cámara).
 */
function vista_app_cerrar(array $op = []): void
{
    $actor = actor();
    $menu = app_menu($actor);
    $activa = $op['activa'] ?? '';
    $cortos = ['panel' => 'Panel', 'nueva' => 'Entregar', 'entregas' => 'Entregas', 'puntos' => 'Puntos', 'cuenta' => 'Cuenta'];
    ?>
    </main>
  </div>
</div>

<nav class="app__tabs" aria-label="Mi cuenta (celular)">
  <?php foreach ($menu as $clave => [$texto, $ruta, $icono]): if (!isset($cortos[$clave])) { continue; } ?>
  <a href="<?= e(url($ruta)) ?>"<?= $activa === $clave ? ' aria-current="page"' : '' ?>><?= icono($icono . ($activa === $clave ? '-fill' : '')) ?><span><?= e($cortos[$clave]) ?></span></a>
  <?php endforeach; ?>
</nav>

<?php if (($op['bot'] ?? true) !== false) {
        require RAIZ . '/app/vistas/bot.php';
    } ?>

<?php if (!empty($op['mapa'])) { vista_scripts_mapa(); } ?>
<?php if (!empty($op['lector'])): ?>
<script src="<?= e(asset('vendor/html5-qrcode/html5-qrcode.min.js')) ?>" defer></script>
<?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach ($op['scripts'] ?? [] as $script): ?>
<script src="<?= e(asset('js/' . $script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** Etiqueta de estado de un equipo, con color según el tipo (nunca solo color: siempre lleva texto). */
function vista_estado(array $equipo): string
{
    $tipo = equipo_se_puede_eliminar($equipo) ? 'alerta' : ($equipo['estado'] === 'declarado' ? 'proceso' : estado_tipo($equipo['estado']));
    return '<span class="estado estado--' . e($tipo) . '">' . e(equipo_estado_texto($equipo)) . '</span>';
}

/** Indicador de los 3 pasos de una entrega. $actual = 1, 2 o 3. */
function vista_pasos_entrega(int $actual): string
{
    $pasos = [1 => 'Equipo', 2 => 'Sticker', 3 => 'Listo'];
    $html = '<ol class="pasos-entrega" aria-label="Pasos de la entrega">';
    foreach ($pasos as $n => $texto) {
        $clase = $n < $actual ? ' class="hecho"' : '';
        $aria = $n === $actual ? ' aria-current="step"' : '';
        $marca = $n < $actual ? icono('check-lg') : (string) $n;
        $html .= "<li{$clase}{$aria}><span>{$marca}</span> " . e($texto) . '</li>';
    }
    return $html . '</ol>';
}

/**
 * Solo en desarrollo: dice quién tiene que actuar ahora para que el equipo avance.
 * En un sitio real el camión y la planta existen; al probar en un computador hay
 * que entrar con cada rol, y esta nota indica con cuál. El dueño real nunca la ve.
 */
function vista_nota_prueba(array $equipo): string
{
    if (!en_desarrollo()) {
        return '';
    }
    $espera_retiro = $equipo['estado'] === 'declarado' && !empty($equipo['retiro_solicitud']);
    $siguiente = match (true) {
        $espera_retiro => 'entra como <strong>administrador</strong>, abre «Acopio y retiros», pestaña «Retiros», programa el retiro de la empresa para hoy y confírmalo: eso equivale a que pasó el camión',
        $equipo['estado'] === 'declarado' => 'vincula un sticker a este equipo (botón «Vincular sticker»)',
        $equipo['estado'] === 'en_punto_acopio' => 'entra como <strong>administrador</strong>, abre «Acopio y retiros», programa el retiro de ese punto para hoy y confírmalo en la pestaña «Retiros»: eso equivale a que pasó el camión',
        $equipo['estado'] === 'en_traslado' => 'entra como <strong>operario</strong>, abre «Recepción» y lee el sticker ' . e((string) ($equipo['sticker'] ?? '')),
        $equipo['estado'] === 'recibido' => 'entra como <strong>operario</strong> y clasifícalo en «Pendientes de clasificar»',
        $equipo['estado'] === 'retenido' => 'entra como <strong>supervisor</strong> y resuelve el caso en «Equipos retenidos»',
        in_array($equipo['estado'], ['por_diagnosticar', 'por_borrar', 'por_definir_destino'], true) => 'entra como <strong>técnico</strong> y ábrelo desde la «Cola de trabajo»',
        $equipo['estado'] === 'esperando_aprobacion' => 'entra como <strong>supervisor</strong> y responde la solicitud en «Aprobaciones»',
        $equipo['estado'] === 'con_destino' && !empty($equipo['pedido_id']) => 'entra como <strong>técnico</strong> y entrégalo con su acta en «Entregas a la comunidad»',
        $equipo['estado'] === 'con_destino' => 'entra como <strong>técnico</strong> y marca la salida del equipo',
        default => '',
    };
    if ($siguiente === '') {
        return '';
    }
    return '<p class="nota-desarrollo">' . icono('wrench-adjustable') . ' <strong>Modo desarrollo, siguiente paso:</strong> ' . $siguiente
         . '. Las cuentas de cada rol están en <span class="codigo">database/cuentas_demo.md</span>.</p>';
}

// ---------------------------------------------------------------------------
// Guía de primeros pasos (persona y empresa)
// ---------------------------------------------------------------------------

/**
 * Pasos de la primera entrega según lo que ya hizo la cuenta. Devuelve null
 * cuando ya no hace falta: su primer equipo terminó el recorrido, o la empresa
 * fue rechazada. Cada paso: titulo, texto, quien ('tu' | 'nosotros'),
 * estado ('hecho' | 'actual' | 'pendiente') y accion ([texto, ruta] o null).
 */
function guia_usuario(array $cuenta): ?array
{
    if ($cuenta['estado'] === 'rechazada') {
        return null;
    }
    $id = (int) $cuenta['id'];
    $planta = "'recibido','retenido','entregado_policia','por_diagnosticar','por_borrar','por_definir_destino','esperando_aprobacion','con_destino','finalizado'";
    $f = bd_fila(
        "SELECT COUNT(DISTINCT q.id) AS total,
                COUNT(DISTINCT CASE WHEN q.estado <> 'declarado' THEN q.id END) AS entregados,
                COUNT(DISTINCT CASE WHEN q.estado IN ({$planta}) THEN q.id END) AS en_planta,
                COUNT(DISTINCT CASE WHEN q.estado IN ('por_definir_destino','esperando_aprobacion','con_destino','finalizado') THEN q.id END) AS borrados,
                COUNT(DISTINCT CASE WHEN q.estado = 'finalizado' THEN q.id END) AS finalizados,
                MIN(CASE WHEN q.estado = 'declarado' AND q.sticker_id IS NULL AND sr.id IS NULL THEN q.id END) AS sin_sticker,
                COUNT(DISTINCT CASE WHEN sr.estado = 'pendiente' THEN sr.id END) AS retiro_pendiente,
                MIN(CASE WHEN sr.estado = 'programada' THEN r.fecha_programada END) AS retiro_fecha
           FROM equipo q
           JOIN entrega en ON en.id = q.entrega_id
           LEFT JOIN solicitud_retiro sr ON sr.entrega_id = en.id AND sr.estado IN ('pendiente', 'programada')
           LEFT JOIN retiro r ON r.solicitud_id = sr.id AND r.confirmado_en IS NULL
          WHERE en.usuario_id = ?",
        [$id]
    ) ?? [];
    if ((int) ($f['finalizados'] ?? 0) > 0) {
        return null;
    }
    $total = (int) ($f['total'] ?? 0);
    $entregados = (int) ($f['entregados'] ?? 0);
    $borrados = (int) ($f['borrados'] ?? 0);
    $sin_sticker = (int) ($f['sin_sticker'] ?? 0);
    $retiro_pendiente = (int) ($f['retiro_pendiente'] ?? 0);
    $retiro_fecha = $f['retiro_fecha'] ?? null;

    // El equipo más avanzado que sigue en camino: a ese lleva "Ver dónde va".
    $en_camino = bd_valor(
        "SELECT q.id FROM equipo q JOIN entrega en ON en.id = q.entrega_id
          WHERE en.usuario_id = ? AND q.estado NOT IN ('declarado', 'no_recibido', 'finalizado')
          ORDER BY q.actualizado_en DESC, q.id DESC LIMIT 1",
        [$id]
    );
    $ver = $en_camino ? ['Ver dónde va mi equipo', 'usuario/equipo.php?id=' . (int) $en_camino] : ['Ver mis entregas', 'usuario/entregas.php'];

    if ($cuenta['tipo'] === 'persona') {
        $pasos = [
            ['Crea tu cuenta', 'Tu cuenta está activa.', 'tu', true, null],
            ['Declara tu equipo',
             'Cuéntanos qué equipo es y elige si lo donas o si quieres ganar puntos. Toma un minuto y se hace desde el celular.',
             'tu', $total > 0, ['Declarar mi equipo', 'usuario/nueva-entrega.php?nueva=1']],
            ['Pega un sticker y deja el equipo en el tacho',
             'Lleva el equipo a un punto de acopio (están en el mapa de esta página). Junto al tacho hay una cinta con stickers: pega uno en el equipo, escanéalo con «Vincular sticker» y deja el equipo en el tacho.',
             'tu', $entregados > 0, $sin_sticker ? ['Vincular sticker', 'usuario/sticker.php?equipo=' . $sin_sticker] : null],
            ['Lo retiramos y borramos tus datos',
             'Un camión lleva el tacho a nuestra planta. Un técnico revisa el equipo y borra tus datos; el certificado te llega por correo. No tienes que hacer nada.',
             'nosotros', $borrados > 0, $ver],
            ['Le damos un destino',
             'Se dona, se vende reacondicionado o se recicla. Si elegiste «Ganar puntos», los puntos aparecen en Mis puntos y puedes canjearlos.',
             'nosotros', false, $ver],
        ];
    } else {
        $activa = $cuenta['estado'] === 'activa';
        $limite = strtotime((string) ($cuenta['correo_confirmado_en'] ?? $cuenta['creado_en'])) + (int) parametro('plazo_empresas_h', '72') * 3600;
        $umbral = umbral_retiro();
        $texto_retiro = 'Te confirmamos la fecha por correo y pasamos a buscarlos. En la planta revisamos cada equipo y borramos sus datos: recibes un certificado por cada uno.';
        if ($retiro_pendiente > 0) {
            $texto_retiro = 'Tu solicitud de retiro está pendiente: te avisaremos la fecha por correo. Después, en la planta, revisamos cada equipo y borramos sus datos: recibes un certificado por cada uno.';
        } elseif ($retiro_fecha) {
            $texto_retiro = 'Retiro programado para el ' . fecha_cl($retiro_fecha) . '. Ten los equipos listos en la dirección indicada. En la planta borramos sus datos y recibes un certificado por cada equipo.';
        }
        $pasos = [
            ['Registra tu empresa', 'Registro recibido y correo confirmado.', 'tu', true, null],
            ['Verificamos tu empresa',
             $activa ? 'Tu empresa está verificada.'
                     : 'Revisamos el RUT y los datos de la empresa. Te respondemos por correo antes del ' . date('d-m-Y', $limite) . ' a las ' . date('H:i', $limite) . '. Mientras tanto no puedes declarar equipos.',
             'nosotros', $activa, null],
            ['Declara tus equipos',
             'Uno a uno o con una planilla (puedes descargar la plantilla). Los equipos de empresa siempre van como donación.',
             'tu', $total > 0, ['Declarar equipos', 'usuario/entrega-empresa.php']],
            ['Coordina la entrega',
             "Con {$umbral} equipos o más en una entrega, pides el retiro y propones fechas: pasamos a buscarlos. Con menos, llévalos a un punto de acopio y vincula un sticker a cada uno.",
             'tu', $entregados > 0 || $retiro_pendiente > 0 || $retiro_fecha, $sin_sticker ? ['Vincular stickers', 'usuario/entregas.php'] : null],
            ['Retiramos los equipos y borramos sus datos', $texto_retiro, 'nosotros', $borrados > 0, $ver],
            ['Cada equipo recibe su destino',
             'Se dona o se recicla, nunca se vende. Con tu primer equipo recibido en la planta se activa tu sello de empresa donante.',
             'nosotros', false, $ver],
        ];
    }

    $resultado = [];
    $actual = null;
    foreach ($pasos as $i => [$titulo, $texto, $quien, $hecho, $accion]) {
        $estado = $hecho ? 'hecho' : ($actual === null ? 'actual' : 'pendiente');
        if ($estado === 'actual') {
            $actual = $i;
        }
        $resultado[] = compact('titulo', 'texto', 'quien', 'estado', 'accion');
    }
    return ['pasos' => $resultado, 'actual' => $actual ?? count($resultado) - 1];
}

/** Guía de primeros pasos para el panel. Si la persona la ocultó, deja solo un aviso para volver a mostrarla. */
function vista_guia_usuario(array $cuenta): string
{
    $guia = guia_usuario($cuenta);
    if ($guia === null) {
        return '';
    }
    $cookie = 'rti_guia_' . (int) $cuenta['id'];
    $ruta = e(URL_BASE . '/');
    $oculta = isset($_COOKIE[$cookie]);
    $pasos = $guia['pasos'];
    $actual = $pasos[$guia['actual']];
    $n = $guia['actual'] + 1;

    $aviso = '<p class="guia-oculta"' . ($oculta ? '' : ' hidden') . ' data-guia-oculta>' . icono('signpost-split')
           . '<span>La guía de primeros pasos está oculta. '
           . '<button class="boton-enlace boton-enlace--normal" type="button" data-guia-mostrar="' . e($cookie) . '" data-ruta="' . $ruta . '" hidden>Mostrarla otra vez</button> '
           . '<a href="' . e(url('usuario/ayuda.php')) . '">Ver la ayuda</a></span></p>';
    if ($oculta) {
        return $aviso;
    }

    $html = '<section class="guia" aria-labelledby="guia-titulo" data-guia>';
    $html .= '<div class="guia__cabeza"><div><h2 id="guia-titulo">Tus primeros pasos</h2>'
           . '<p>Paso ' . $n . ' de ' . count($pasos) . '. Así llega tu primer equipo a su segunda vida.</p></div>'
           . '<button class="boton boton--texto boton--chico" type="button" data-guia-ocultar="' . e($cookie) . '" data-ruta="' . $ruta . '" hidden>'
           . icono('eye-slash') . ' Ocultar la guía</button></div>';

    $html .= '<div class="guia__cuerpo"><ol class="guia__pasos">';
    foreach ($pasos as $i => $p) {
        $marca = $p['estado'] === 'hecho' ? icono('check-lg') : (string) ($i + 1);
        $html .= '<li class="guia__paso guia__paso--' . $p['estado'] . '"' . ($p['estado'] === 'actual' ? ' aria-current="step"' : '') . '>'
               . '<span class="guia__marca">' . $marca . '</span>'
               . '<span class="guia__texto">' . e($p['titulo']) . '<small>' . ($p['quien'] === 'tu' ? 'Lo haces tú' : 'Lo hacemos nosotros') . '</small></span></li>';
    }
    $html .= '</ol>';

    $html .= '<div class="guia__ahora guia__ahora--' . $actual['quien'] . '">';
    $html .= '<p class="guia__quien">' . ($actual['quien'] === 'tu' ? icono('hand-index') . ' Ahora te toca a ti' : icono('hourglass-split') . ' Ahora nos toca a nosotros') . '</p>';
    $html .= '<h3>' . e($actual['titulo']) . '</h3><p>' . e($actual['texto']) . '</p>';
    if ($actual['accion']) {
        $html .= '<a class="boton' . ($actual['quien'] === 'tu' ? '' : ' boton--secundario') . '" href="' . e(url($actual['accion'][1])) . '">' . e($actual['accion'][0]) . '</a>';
    }
    if ($actual['quien'] === 'nosotros' && $guia['actual'] > 1) {
        $html .= '<p class="guia__nota">Te avisaremos por correo cada avance. Mientras tanto puedes declarar otro equipo.</p>';
    }
    $html .= '</div></div></section>';
    return $aviso . $html;
}
