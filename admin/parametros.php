<?php
/**
 * Configuración de parámetros y tabla de puntos — A03 (RNF-22)
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// --- POST: Guardar parámetros ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'parametros') {
    validar_csrf();

    $claves = ['umbral_empresa', 'nivel_retiro', 'dias_sin_retiro', 'ajuste_maximo', 'monto_alto_valor', 'plazo_empresas_h'];
    foreach ($claves as $clave) {
        $valor = trim($_POST[$clave] ?? '');
        if ($valor === '' || !is_numeric($valor)) {
            $errores[] = "El campo «{$clave}» debe ser un número.";
            continue;
        }
        $pdo->prepare("UPDATE parametro SET valor = ? WHERE clave = ?")
            ->execute([$valor, $clave]);
        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'editar_parametro', 'parametro', $clave, null, $valor);
    }

    if (empty($errores)) {
        set_flash('exito', 'Parámetros guardados.');
        redirigir(BASE_URL . '/admin/parametros.php');
    }
}

// --- POST: Guardar puntos ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'puntos') {
    validar_csrf();

    $pts_data = $_POST['puntos'] ?? [];
    foreach ($pts_data as $key => $valor) {
        [$cat_id, $estado_eq] = explode('_', $key, 2) + [null, null];
        if (!$cat_id || !$estado_eq) continue;
        $pts = max(0, (int)$valor);
        $pdo->prepare("
            INSERT INTO tabla_puntos (categoria_id, estado_equipo, puntos, actualizado_por)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE puntos = VALUES(puntos), actualizado_por = VALUES(actualizado_por)
        ")->execute([(int)$cat_id, $estado_eq, $pts, $_SESSION['trabajador_id']]);
    }
    set_flash('exito', 'Tabla de puntos actualizada.');
    redirigir(BASE_URL . '/admin/parametros.php');
}

// Cargar parámetros
$params_rows = $pdo->query("SELECT clave, valor, descripcion FROM parametro ORDER BY clave")->fetchAll();
$params = [];
foreach ($params_rows as $p) {
    $params[$p['clave']] = $p;
}

// Cargar tabla de puntos
$categorias = $pdo->query("SELECT id, nombre, guarda_datos FROM categoria WHERE activo = 1 ORDER BY nombre")->fetchAll();
$estados_equipo = ['funciona', 'se_puede_reparar', 'solo_reciclaje'];

$pts_map = [];
$pts_rows = $pdo->query("SELECT categoria_id, estado_equipo, puntos FROM tabla_puntos")->fetchAll();
foreach ($pts_rows as $r) {
    $pts_map[$r['categoria_id']][$r['estado_equipo']] = $r['puntos'];
}

$titulo = 'Parámetros y puntos';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono">✓</span><span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>
<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header"><h1>Parámetros y puntos</h1></div>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Parámetros del sistema -->
  <div class="card">
    <h2 style="margin-bottom:16px">Parámetros del sistema</h2>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="parametros">

      <?php
      $param_labels = [
          'umbral_empresa'    => ['Umbral empresa (%)', 'Porcentaje de equipos usados para aprobar nivel'],
          'nivel_retiro'      => ['Nivel de retiro (%)', 'Llenado del punto que activa retiro automático'],
          'dias_sin_retiro'   => ['Días sin retiro', 'Días antes de enviar aviso al administrador'],
          'ajuste_maximo'     => ['Ajuste máximo (%)', 'Porcentaje máximo de ajuste sin aprobación'],
          'monto_alto_valor'  => ['Monto alto valor (CLP)', 'Precio sobre el que requiere aprobación'],
          'plazo_empresas_h'  => ['Plazo empresas (horas)', 'Horas para que la empresa confirme el retiro'],
      ];
      foreach ($param_labels as $clave => [$label, $ayuda]): ?>
        <div class="form-grupo">
          <label for="p_<?= $clave ?>"><?= $label ?></label>
          <input type="number" id="p_<?= $clave ?>" name="<?= $clave ?>" class="campo"
                 value="<?= h($params[$clave]['valor'] ?? '') ?>" min="0" step="1" required>
          <span class="form-ayuda"><?= $ayuda ?></span>
        </div>
      <?php endforeach; ?>

      <button type="submit" class="btn btn-verde">Guardar parámetros</button>
    </form>
  </div>

  <!-- Tabla de puntos -->
  <div class="card">
    <h2 style="margin-bottom:4px">Tabla de puntos</h2>
    <p class="texto-sm texto-suave" style="margin-bottom:16px">Puntos por categoría y estado del equipo.</p>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="puntos">

      <div class="tabla-wrap">
        <table>
          <thead>
            <tr>
              <th>Categoría</th>
              <?php foreach ($estados_equipo as $ee): ?>
                <th class="texto-sm"><?= h(str_replace('_', ' ', ucfirst($ee))) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categorias as $cat): ?>
              <tr>
                <td class="texto-sm"><?= h($cat['nombre']) ?></td>
                <?php foreach ($estados_equipo as $ee): ?>
                  <td>
                    <input type="number" name="puntos[<?= $cat['id'] ?>_<?= $ee ?>]"
                           class="campo" style="max-width:70px;padding:4px 8px"
                           value="<?= (int)($pts_map[$cat['id']][$ee] ?? 0) ?>"
                           min="0" step="1">
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <button type="submit" class="btn btn-verde" style="margin-top:12px">Guardar tabla</button>
    </form>
  </div>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
