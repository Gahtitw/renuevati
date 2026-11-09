<?php
/**
 * Detalle del equipo con recorrido / timeline — pantalla U04
 * RF-23, RF-24, RF-25, RF-26
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

$equipo_id = (int)($_GET['id'] ?? 0);
if (!$equipo_id) {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Cargar equipo (solo si pertenece al usuario)
$st = $pdo->prepare("
    SELECT eq.id, eq.estado, eq.marca_modelo, eq.serie_declarada, eq.modalidad,
           eq.quito_cuenta, eq.cuenta_bloqueada, eq.foto_usuario, eq.creado_en,
           cat.nombre AS categoria, cat.guarda_datos,
           s.codigo AS sticker_codigo,
           en.codigo AS entrega_codigo, en.id AS entrega_id,
           p.nombre AS punto_nombre, p.direccion AS punto_dir, p.comuna AS punto_comuna,
           cert.codigo_verificacion, cert.pdf_ruta
      FROM equipo eq
      JOIN entrega en ON en.id = eq.entrega_id
      JOIN categoria cat ON cat.id = eq.categoria_id
      LEFT JOIN sticker s ON s.id = eq.sticker_id
      LEFT JOIN punto_acopio p ON p.id = eq.punto_id
      LEFT JOIN certificado_borrado cert ON cert.equipo_id = eq.id
     WHERE eq.id = ? AND en.usuario_id = ?
");
$st->execute([$equipo_id, $_SESSION['user_id']]);
$equipo = $st->fetch();

if (!$equipo) {
    set_flash('error', 'Equipo no encontrado.');
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Cargar historial de estados
$hist_st = $pdo->prepare("
    SELECT estado_nuevo, creado_en
      FROM historial_estado
     WHERE equipo_id = ?
     ORDER BY creado_en ASC
");
$hist_st->execute([$equipo_id]);
$historial = $hist_st->fetchAll();

// Construir mapa de estados completados
$estados_completados = array_column($historial, 'creado_en', 'estado_nuevo');

// Secuencia de estados visibles al usuario (en orden lógico)
$secuencia_estados = [
    'declarado'            => 'Declarado',
    'en_punto_acopio'      => 'En punto de acopio',
    'en_traslado'          => 'En traslado al centro',
    'recibido'             => 'Recibido en el centro',
    'por_diagnosticar'     => 'En diagnóstico',
    'por_borrar'           => 'Borrando datos',
    'por_definir_destino'  => 'Definiendo destino',
    'con_destino'          => 'Con destino asignado',
    'finalizado'           => 'Finalizado',
];

// Estados especiales (renombrar para el usuario)
$texto_especial = [
    'retenido'             => 'En revisión',
    'entregado_policia'    => 'Proceso cerrado',
    'no_recibido'          => 'No recibido',
    'esperando_aprobacion' => 'Definiendo destino',
];

$estado_actual = $equipo['estado'];
$es_estado_especial = isset($texto_especial[$estado_actual]);

$nombre_estado_usuario = text_estado_usuario_detalle($estado_actual);

function text_estado_usuario_detalle(string $estado): string {
    $map = [
        'declarado'            => 'Declarado',
        'en_punto_acopio'      => 'En punto de acopio',
        'en_traslado'          => 'En traslado',
        'no_recibido'          => 'No recibido',
        'recibido'             => 'Recibido',
        'retenido'             => 'En revisión',
        'entregado_policia'    => 'Proceso cerrado',
        'por_diagnosticar'     => 'En diagnóstico',
        'por_borrar'           => 'Borrando datos',
        'por_definir_destino'  => 'Definiendo destino',
        'esperando_aprobacion' => 'Definiendo destino',
        'con_destino'          => 'Con destino',
        'finalizado'           => 'Finalizado',
    ];
    return $map[$estado] ?? $estado;
}

$color_badge = match(true) {
    in_array($estado_actual, ['finalizado', 'con_destino', 'en_punto_acopio']) => 'badge-verde',
    in_array($estado_actual, ['declarado', 'en_traslado', 'recibido', 'por_diagnosticar', 'por_borrar', 'por_definir_destino', 'esperando_aprobacion']) => 'badge-azul',
    in_array($estado_actual, ['retenido', 'entregado_policia']) => 'badge-naranja',
    $estado_actual === 'no_recibido' => 'badge-rojo',
    default => 'badge-gris',
};

$titulo = $equipo['marca_modelo'] ?: $equipo['categoria'];
require_once ROOT . '/includes/header.php';
?>

<!-- Breadcrumb -->
<nav class="breadcrumb" aria-label="Ruta de navegación">
  <a href="<?= BASE_URL ?>/equipos/mis-equipos.php">Mis entregas</a>
  <span class="breadcrumb-sep" aria-hidden="true"></span>
  <span><?= h($titulo) ?></span>
</nav>

<div class="page-header">
  <div>
    <h1 style="margin-bottom:4px"><?= h($titulo) ?></h1>
    <p class="subtitulo">
      <?= h($equipo['categoria']) ?> ·
      Entrega <code><?= h($equipo['entrega_codigo']) ?></code> ·
      <?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?>
    </p>
  </div>
  <span class="badge <?= $color_badge ?>" style="font-size:.9rem;padding:6px 14px">
    <?= h(text_estado_usuario_detalle($estado_actual)) ?>
  </span>
</div>

<?php if ($estado_actual === 'declarado' && !$equipo['sticker_codigo']): ?>
  <div class="alerta alerta-aviso" role="alert">
    <span class="alerta-icono">⚠</span>
    <div>
      <strong>Sticker pendiente.</strong>
      Este equipo aún no tiene sticker vinculado.
      <a href="<?= BASE_URL ?>/equipos/vincular-sticker.php?entrega=<?= $equipo['entrega_id'] ?>&equipo=<?= $equipo['id'] ?>">
        Vincular sticker
      </a>
    </div>
  </div>
<?php endif; ?>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Columna izquierda: recorrido / timeline -->
  <div class="card">
    <h2 style="margin-bottom:20px">Recorrido del equipo</h2>

    <?php if ($es_estado_especial && $estado_actual === 'retenido'): ?>
      <div class="alerta alerta-aviso" style="margin-bottom:16px">
        <span class="alerta-icono">ℹ</span>
        <span>Este equipo está siendo revisado. Te notificaremos cuando el proceso continúe.</span>
      </div>
    <?php elseif ($estado_actual === 'entregado_policia'): ?>
      <div class="alerta alerta-info" style="margin-bottom:16px">
        <span class="alerta-icono">ℹ</span>
        <span>Este equipo fue entregado a Carabineros o PDI. El proceso está cerrado.</span>
      </div>
    <?php endif; ?>

    <ul class="timeline" aria-label="Estados del equipo">
      <?php
      // Si está retenido, mostrar "En revisión" en lugar de los estados internos
      if ($es_estado_especial) {
          // Mostrar estados previos al estado especial
          foreach ($secuencia_estados as $cod => $etiqueta) {
              if (!isset($estados_completados[$cod])) continue;
              $clase = 'completado';
              $fecha = $estados_completados[$cod];
              ?>
              <li class="timeline-item <?= $clase ?>">
                <div class="timeline-punto" aria-hidden="true">✓</div>
                <div class="timeline-cuerpo">
                  <div class="timeline-estado"><?= h($etiqueta) ?></div>
                  <div class="timeline-fecha"><?= h(date('d/m/Y H:i', strtotime($fecha))) ?></div>
                </div>
              </li>
              <?php
          }
          // Estado especial actual
          ?>
          <li class="timeline-item actual">
            <div class="timeline-punto" aria-hidden="true">●</div>
            <div class="timeline-cuerpo">
              <div class="timeline-estado"><?= h($texto_especial[$estado_actual]) ?></div>
              <div class="timeline-fecha">En proceso</div>
            </div>
          </li>
          <?php
      } else {
          // Flujo normal
          $ya_paso  = true;
          foreach ($secuencia_estados as $cod => $etiqueta) {
              $completado = isset($estados_completados[$cod]);
              $es_actual  = $cod === $estado_actual;

              if ($es_actual) {
                  $clase  = 'actual';
                  $ya_paso = false;
              } elseif ($completado) {
                  $clase = 'completado';
              } else {
                  $clase = 'pendiente';
              }

              $fecha = $completado ? date('d/m/Y H:i', strtotime($estados_completados[$cod])) : '';
              ?>
              <li class="timeline-item <?= $clase ?>">
                <div class="timeline-punto" aria-hidden="true">
                  <?= $clase === 'completado' ? '✓' : ($clase === 'actual' ? '●' : '') ?>
                </div>
                <div class="timeline-cuerpo">
                  <div class="timeline-estado"><?= h($etiqueta) ?></div>
                  <?php if ($fecha): ?>
                    <div class="timeline-fecha"><?= $fecha ?></div>
                  <?php elseif ($clase === 'actual'): ?>
                    <div class="timeline-fecha">En proceso</div>
                  <?php endif; ?>
                </div>
              </li>
              <?php
          }
      }
      ?>
    </ul>
  </div>

  <!-- Columna derecha: datos del equipo + certificado -->
  <div>
    <div class="card mb-24">
      <h2 style="margin-bottom:16px">Datos del equipo</h2>

      <?php if ($equipo['foto_usuario']): ?>
        <div style="margin-bottom:16px;border-radius:var(--radio);overflow:hidden;border:1px solid var(--borde)">
          <img src="<?= h(BASE_URL . '/' . $equipo['foto_usuario']) ?>" alt="Foto del equipo"
               style="width:100%;aspect-ratio:4/3;object-fit:cover">
        </div>
      <?php else: ?>
        <div style="margin-bottom:16px;background:var(--fondo);border-radius:var(--radio);
                    aspect-ratio:4/3;max-height:160px;display:flex;align-items:center;
                    justify-content:center;color:var(--texto-pálido);font-size:var(--tam-sm);
                    border:1px dashed var(--borde)">
          Sin foto
        </div>
      <?php endif; ?>

      <dl style="display:grid;grid-template-columns:auto 1fr;gap:6px 16px;font-size:var(--tam-sm)">
        <?php if ($equipo['serie_declarada']): ?>
          <dt class="texto-suave">Serie</dt>
          <dd><code><?= h($equipo['serie_declarada']) ?></code></dd>
        <?php endif; ?>

        <?php if ($equipo['sticker_codigo']): ?>
          <dt class="texto-suave">Sticker</dt>
          <dd><code><?= h($equipo['sticker_codigo']) ?></code></dd>
        <?php endif; ?>

        <?php if ($equipo['punto_nombre']): ?>
          <dt class="texto-suave">Punto de entrega</dt>
          <dd>
            <?= h($equipo['punto_nombre']) ?><br>
            <span class="texto-suave"><?= h($equipo['punto_dir']) ?>, <?= h($equipo['punto_comuna']) ?></span>
          </dd>
        <?php endif; ?>

        <dt class="texto-suave">Modalidad</dt>
        <dd><?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></dd>

        <dt class="texto-suave">Declarado el</dt>
        <dd><?= h(date('d/m/Y H:i', strtotime($equipo['creado_en']))) ?></dd>
      </dl>
    </div>

    <!-- Certificado de borrado -->
    <div class="card">
      <h2 style="margin-bottom:12px">Certificado de borrado</h2>
      <?php if ($equipo['codigo_verificacion']): ?>
        <p class="texto-sm texto-suave" style="margin-bottom:12px">
          Código: <code><?= h($equipo['codigo_verificacion']) ?></code>
        </p>
        <div style="display:flex;flex-direction:column;gap:8px">
          <?php if ($equipo['pdf_ruta']): ?>
            <a href="<?= BASE_URL . '/' . h($equipo['pdf_ruta']) ?>"
               class="btn btn-verde btn-block" target="_blank" download>
              Descargar certificado PDF
            </a>
          <?php endif; ?>
          <a href="<?= BASE_URL ?>/publico/verificar.php?codigo=<?= urlencode($equipo['codigo_verificacion']) ?>"
             class="btn btn-borde btn-block" target="_blank">
            Verificar en línea
          </a>
        </div>
      <?php elseif ($equipo['guarda_datos']): ?>
        <p class="texto-sm texto-suave">
          El certificado se generará cuando se borren los datos de este equipo.
          Te avisaremos por correo.
        </p>
        <div style="margin-top:12px;padding:12px;background:var(--fondo);border-radius:var(--radio);font-size:.8rem;color:var(--texto-suave)">
          Estándar: NIST SP 800-88 Rev. 2
        </div>
      <?php else: ?>
        <p class="texto-sm texto-suave">
          Este equipo no guarda datos, por lo que no se emite certificado de borrado.
          Se recuperarán sus materiales.
        </p>
      <?php endif; ?>
    </div>

    <!-- Acciones -->
    <?php if ($estado_actual === 'declarado' && !$equipo['sticker_codigo']): ?>
      <div class="card" style="margin-top:16px">
        <h2 style="margin-bottom:12px">Acciones</h2>
        <div style="display:flex;flex-direction:column;gap:8px">
          <a href="<?= BASE_URL ?>/equipos/vincular-sticker.php?entrega=<?= $equipo['entrega_id'] ?>&equipo=<?= $equipo['id'] ?>"
             class="btn btn-verde btn-block">
            Vincular sticker
          </a>
          <form method="post"
                action="<?= BASE_URL ?>/equipos/eliminar.php"
                onsubmit="return confirm('¿Eliminar este equipo? No se puede deshacer.')">
            <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
            <input type="hidden" name="equipo_id" value="<?= $equipo['id'] ?>">
            <button type="submit" class="btn btn-borde btn-block" style="color:var(--color-error)">
              Eliminar equipo
            </button>
          </form>
        </div>
      </div>
    <?php endif; ?>

  </div>
</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
