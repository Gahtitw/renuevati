<?php
// -- El marco de las pantallas de los trabajadores: el menú de cada rol y la página.
/**
 * Marco de las pantallas internas (operario, técnico, supervisor y administrador).
 * Cada rol ve solo su menú. Arriba va el buscador de equipos (RF-69).
 * Las páginas abren con vista_interno_abrir() y cierran con vista_interno_cerrar().
 */

const ROLES_INTERNOS = [
    'operario' => 'Operario', 'tecnico' => 'Técnico',
    'supervisor' => 'Supervisor', 'administrador' => 'Administrador',
];

/** Menú según el rol: clave => [texto, ruta, ícono, cantidad pendiente (o 0)]. */
// -- Esta es la sección del menú: aquí decido qué opciones ve cada rol (administrador, operario, técnico, supervisor).
function interno_menu(array $actor): array
{
    if ($actor['rol'] === 'administrador') {
        $pendientes = admin_pendientes();
        return [
            'panel'     => ['Panel', 'admin/panel.php', 'graph-up', 0],
            'logistica' => ['Acopio y retiros', 'admin/logistica.php', 'truck', $pendientes['logistica']],
            'comunidad' => ['Ayuda a la comunidad', 'admin/comunidad.php', 'heart', $pendientes['comunidad']],
            'cuentas'   => ['Cuentas', 'admin/empresas.php', 'people', $pendientes['empresas']],
            'puntos'    => ['Puntos y canjes', 'admin/economia.php', 'gift', 0],
            'seguridad' => ['Seguridad', 'supervisor/alertas.php', 'shield-check', alertas_nuevas_total()],
            'noticias'  => ['Noticias', 'admin/noticias.php', 'newspaper', 0],
        ];
    }
    if ($actor['rol'] === 'operario') {
        return [
            'recepcion'   => ['Recepción', 'operario/recepcion.php', 'box-arrow-in-down', lotes_en_traslado_total()],
            'sin-sticker' => ['Llegó sin sticker', 'operario/sin-sticker.php', 'upc-scan', 0],
            'pendientes'  => ['Pendientes de clasificar', 'operario/pendientes.php', 'tags', pendientes_clasificar_total()],
        ];
    }
    if ($actor['rol'] === 'tecnico') {
        return [
            'cola'     => ['Cola de trabajo', 'tecnico/cola.php', 'list-task', array_sum(cola_totales())],
            'entregas' => ['Entregas a la comunidad', 'tecnico/entregas.php', 'truck', entregas_listas_total()],
        ];
    }
    if ($actor['rol'] === 'supervisor') {
        return [
            'aprobaciones' => ['Aprobaciones', 'supervisor/aprobaciones.php', 'check2-square', aprobaciones_pendientes_total()],
            'retenidos'    => ['Equipos retenidos', 'supervisor/retenidos.php', 'shield-exclamation', retenidos_total()],
            'alertas'      => ['Alertas inteligentes', 'supervisor/alertas.php', 'bell', alertas_nuevas_total()],
            'registro'     => ['Registro de actividad', 'admin/registro.php', 'journal-text', 0],
        ];
    }
    return ['inicio' => ['Inicio', 'interno/inicio.php', 'house', 0]];
}

/**
 * Pantallas que comparten una entrada del menú: grupo => clave => [texto, ruta, cantidad por atender]. En cada una se
 * ven arriba, como pestañas. Solo el administrador tiene tantas como para agruparlas.
 */
// -- Las pestañas de arriba: agrupan las pantallas de un mismo tema (por ejemplo, Cuentas tiene Empresas y Trabajadores).
function interno_grupos(array $actor): array
{
    if ($actor['rol'] !== 'administrador') {
        return [];
    }
    return [
        'cuentas'   => ['empresas' => ['Empresas', 'admin/empresas.php', admin_pendientes()['empresas']], 'trabajadores' => ['Trabajadores', 'admin/trabajadores.php']],
        'puntos'    => ['economia' => ['Economía', 'admin/economia.php'], 'recompensas' => ['Recompensas', 'admin/configuracion.php?ver=recompensas'],
                        'canjes' => ['Canjes', 'admin/canjes.php'], 'configuracion' => ['Valores', 'admin/configuracion.php']],
        'seguridad' => ['alertas' => ['Alertas', 'supervisor/alertas.php', alertas_nuevas_total()], 'reportados' => ['Equipos reportados', 'admin/reportados.php'],
                        'registro' => ['Registro de actividad', 'admin/registro.php']],
    ];
}

/**
 * Abre una página interna.
 * Opciones: titulo, activa (clave del menú), mapa (carga los estilos de Leaflet).
 */
// -- Aquí se dibuja el marco de cada pantalla interna: el menú de la izquierda, la barra de arriba y el título.
function vista_interno_abrir(array $op = []): void
{
    $actor = actor();
    $menu = interno_menu($actor) + ['ayuda' => ['Guía de mi rol', 'interno/ayuda.php', 'question-circle', 0]];
    $activa = $op['activa'] ?? '';
    $pestanas = '';
    foreach (interno_grupos($actor) as $grupo => $paginas) {
        if (isset($paginas[$activa])) {
            $pestanas = vista_pestanas($menu[$grupo][0], array_map(fn ($x) => [$x[0], url($x[1]), $x[2] ?? 0], $paginas), $activa);
            $activa = $grupo;
            break;
        }
    }

    vista_head(['titulo_completo' => ($op['titulo'] ?? 'Interno') . ' | RenuevaTI interno', 'indexar' => false, 'zona' => 'interno',
        'mapa' => !empty($op['mapa'])]);
    ?>
<body class="zona-app zona-interna">
<a class="saltar" href="#contenido">Saltar al contenido</a>

<div class="app">
  <aside class="app__lado">
    <a class="app__logo" href="<?= e(url(ruta_inicio_actor($actor))) ?>">
      <img src="<?= e(asset('img/logo-completo-sin-fondo.png')) ?>" alt="RenuevaTI, ir al inicio interno" width="138" height="48">
    </a>
    <p class="app__rol"><?= e(ROLES_INTERNOS[$actor['rol']] ?? $actor['rol']) ?></p>
    <nav class="app__nav" aria-label="Menú interno">
      <?php foreach ($menu as $clave => [$texto, $ruta, $icono, $cantidad]): ?>
      <a href="<?= e(url($ruta)) ?>"<?= $activa === $clave ? ' aria-current="page"' : '' ?>><?= icono($icono) ?> <span><?= e($texto) ?></span><?php if ($cantidad > 0): ?><span class="insignia"><?= (int) $cantidad ?><span class="solo-lectores"> pendientes</span></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="app__lado-pie">
      <button class="app__letra" type="button" aria-pressed="false" data-letra-grande><?= icono('type') ?> Letra más grande</button>
      <?php if (llaves_activas()): ?><a href="<?= e(url('interno/llaves.php')) ?>"<?= $activa === 'llaves' ? ' aria-current="page"' : '' ?>><?= icono('fingerprint') ?> Mis llaves de acceso</a><?php endif; ?>
      <a href="<?= e(url('index.php')) ?>"><?= icono('arrow-left') ?> Ir al sitio público</a>
    </div>
  </aside>

  <div class="app__cuerpo">
    <header class="app__barra app__barra--interna">
      <form class="buscador" role="search" method="get" action="<?= e(url('interno/buscar.php')) ?>">
        <label for="buscar-equipo" class="solo-lectores">Buscar equipo por sticker, serie o RUT</label>
        <input type="search" id="buscar-equipo" name="q" placeholder="Buscar equipo: sticker, serie o RUT" maxlength="60" autocomplete="off" value="<?= e($op['busqueda'] ?? '') ?>">
        <button type="submit"><?= icono('search') ?><span class="solo-lectores">Buscar</span></button>
      </form>
      <p class="app__quien"><strong><?= e(recortar($actor['nombre'], 26)) ?></strong></p>
      <form method="post" action="<?= e(url('cuenta/salir.php')) ?>">
        <?= csrf_campo() ?>
        <button class="boton boton--texto boton--chico" type="submit"><?= icono('box-arrow-right') ?> <span>Cerrar sesión</span></button>
      </form>
    </header>

    <nav class="interno__tira" aria-label="Menú interno (celular)">
      <?php foreach ($menu as $clave => [$texto, $ruta, $icono, $cantidad]): ?>
      <a href="<?= e(url($ruta)) ?>"<?= $activa === $clave ? ' aria-current="page"' : '' ?>><?= e($texto) ?><?= $cantidad > 0 ? ' (' . (int) $cantidad . ')' : '' ?></a>
      <?php endforeach; ?>
    </nav>

    <main class="app__contenido app__contenido--ancho" id="contenido" tabindex="-1">
<?php
    echo $pestanas;
    foreach (avisos_tomar() as $a) {
        echo vista_aviso($a['tipo'], e($a['texto']));
    }
}

/** Alertas sin revisar de un equipo, como avisos para su ficha (con enlace si quien mira puede revisarlas). */
function vista_alertas_equipo(int $equipo_id): string
{
    $puede = in_array(actor()['rol'] ?? '', ['supervisor', 'administrador'], true);
    $html = '';
    foreach (alertas_de_equipo($equipo_id) as $a) {
        $html .= vista_aviso('alerta', '<strong>' . e(ALERTA_TIPOS[$a['tipo']][0] ?? 'Alerta') . '.</strong> ' . e($a['explicacion'])
            . ($puede ? ' <a href="' . e(url('supervisor/alertas.php')) . '">Revisar la alerta</a>' : ''));
    }
    return $html;
}

/** Cierra una página interna. Opciones: scripts (archivos de assets/js), mapa (carga Leaflet). */
function vista_interno_cerrar(array $op = []): void
{
    ?>
    </main>
  </div>
</div>

<?php if (!empty($op['mapa'])) { vista_scripts_mapa(); } ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach ($op['scripts'] ?? [] as $script): ?>
<script src="<?= e(asset('js/' . $script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** Etiqueta con el estado REAL de un equipo (los trabajadores sí ven "Retenido"). */
function vista_estado_interno(string $estado): string
{
    $nombres = [
        'declarado' => 'Declarado', 'en_punto_acopio' => 'En punto de acopio', 'en_traslado' => 'En traslado',
        'no_recibido' => 'No recibido', 'recibido' => 'Recibido', 'retenido' => 'Retenido',
        'entregado_policia' => 'Entregado a la policía', 'por_diagnosticar' => 'Por diagnosticar',
        'por_borrar' => 'Por borrar', 'por_definir_destino' => 'Por definir destino',
        'esperando_aprobacion' => 'Esperando aprobación', 'con_destino' => 'Con destino', 'finalizado' => 'Finalizado',
    ];
    $tipo = match ($estado) {
        'retenido', 'no_recibido' => 'error',
        'declarado', 'esperando_aprobacion' => 'alerta',
        'con_destino', 'finalizado' => 'ok',
        'entregado_policia' => 'neutro',
        default => 'proceso',
    };
    return '<span class="estado estado--' . $tipo . '">' . e($nombres[$estado] ?? $estado) . '</span>';
}

/**
 * Ayuda de las pantallas internas (app/config/ayuda_interna.php) con los
 * valores de negocio vigentes. Sin clave, devuelve todas.
 */
function ayuda_interna(?string $clave = null): array
{
    static $todo = null;
    if ($todo === null) {
        $todo = require RAIZ . '/app/config/ayuda_interna.php';
        $valores = [
            '{umbral_empresa}'   => parametro('umbral_empresa', '20'),
            '{ajuste_maximo}'    => parametro('ajuste_maximo', '20'),
            '{monto_alto_valor}' => numero_cl((int) parametro('monto_alto_valor', '300000')),
            '{plazo_empresas_h}' => parametro('plazo_empresas_h', '72'),
            '{parte_persona}'    => parametro('parte_persona', '25'),
            '{valor_punto}'      => parametro('valor_punto', '10'),
        ];
        foreach ($todo as &$ayuda) {
            $ayuda['para'] = strtr($ayuda['para'] ?? '', $valores);
            $ayuda['hace'] = strtr($ayuda['hace'] ?? '', $valores);
            $ayuda['pasos'] = array_map(fn ($t) => strtr($t, $valores), $ayuda['pasos']);
            $ayuda['notas'] = array_map(fn ($t) => strtr($t, $valores), $ayuda['notas']);
        }
        unset($ayuda);
    }
    return $clave === null ? $todo : ($todo[$clave] ?? []);
}

/** Recuadro "¿Para qué sirve y cómo se usa?" de una pantalla interna, con el texto ya escapado. */
function vista_ayuda_interna(string $clave): string
{
    $ayuda = ayuda_interna($clave);
    if (!$ayuda) {
        return '';
    }
    return vista_ayuda_pantalla(ayuda_escapada($ayuda), url('interno/ayuda.php'));
}

/** La ayuda de una pantalla lista para mostrar: cada texto escapado. */
function ayuda_escapada(array $ayuda): array
{
    return ['para' => e($ayuda['para'] ?? ''), 'hace' => e($ayuda['hace'] ?? ''),
            'pasos' => array_map('e', $ayuda['pasos'] ?? []), 'notas' => array_map('e', $ayuda['notas'] ?? [])];
}
