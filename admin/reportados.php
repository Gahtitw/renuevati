<?php
/**
 * Gestión de equipos reportados — A05 (RF-44)
 * Agregar reportes (serie/IMEI robados) y cerrarlos.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// --- POST: Agregar reporte ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'agregar') {
    validar_csrf();

    $serie      = strtoupper(trim($_POST['serie_imei'] ?? ''));
    $descripcion= trim($_POST['descripcion'] ?? '');
    $n_denuncia = trim($_POST['n_denuncia'] ?? '');
    $origen     = $_POST['origen'] ?? '';
    $origenes   = ['carabineros', 'pdi', 'fiscalia', 'empresa', 'persona'];

    if (!$serie)                             $errores[] = 'La serie o IMEI es obligatoria.';
    if (!in_array($origen, $origenes))       $errores[] = 'Selecciona el origen del reporte.';

    if (empty($errores)) {
        // Verificar que no exista ya vigente
        $dup = $pdo->prepare("SELECT id FROM reporte WHERE serie_imei = ? AND estado = 'vigente'");
        $dup->execute([$serie]);
        if ($dup->fetchColumn()) {
            $errores[] = 'Ya existe un reporte vigente con esa serie/IMEI.';
        }
    }

    if (empty($errores)) {
        $pdo->prepare("
            INSERT INTO reporte (serie_imei, descripcion, n_denuncia, origen, estado)
            VALUES (?, ?, ?, ?, 'vigente')
        ")->execute([$serie, $descripcion ?: null, $n_denuncia ?: null, $origen]);

        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'agregar_reporte', 'reporte', null, null, $serie);
        set_flash('exito', 'Reporte agregado para serie/IMEI: ' . $serie);
        redirigir(BASE_URL . '/admin/reportados.php');
    }
}

// --- POST: Cerrar reporte ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cerrar') {
    validar_csrf();
    $rid = (int)($_POST['reporte_id'] ?? 0);
    if ($rid) {
        $pdo->prepare("UPDATE reporte SET estado = 'cerrado' WHERE id = ?")
            ->execute([$rid]);
        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'cerrar_reporte', 'reporte', (string)$rid);
        set_flash('exito', 'Reporte cerrado.');
    }
    redirigir(BASE_URL . '/admin/reportados.php');
}

// Búsqueda
$buscar = trim($_GET['q'] ?? '');
$where  = $buscar ? "WHERE r.serie_imei LIKE ? OR r.descripcion LIKE ?" : '';
$params = $buscar ? ['%' . $buscar . '%', '%' . $buscar . '%'] : [];

$st = $pdo->prepare("
    SELECT r.*, e.marca_modelo
      FROM reporte r
      LEFT JOIN equipo e ON e.serie_leida = r.serie_imei OR e.serie_declarada = r.serie_imei
     {$where}
     ORDER BY r.estado ASC, r.id DESC
     LIMIT 100
");
$st->execute($params);
$reportes = $st->fetchAll();

$origenes_labels = [
    'carabineros' => 'Carabineros',
    'pdi'         => 'PDI',
    'fiscalia'    => 'Fiscalía',
    'empresa'     => 'Empresa',
    'persona'     => 'Persona',
];

$titulo = 'Equipos reportados';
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

<div class="page-header"><h1>Equipos reportados</h1></div>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Lista de reportes -->
  <div>
    <form method="get" action="" style="margin-bottom:12px;display:flex;gap:8px">
      <input type="text" name="q" class="campo" placeholder="Buscar por serie o IMEI…"
             value="<?= h($buscar) ?>" style="max-width:280px">
      <button type="submit" class="btn btn-verde btn-sm">Buscar</button>
      <?php if ($buscar): ?>
        <a href="?" class="btn btn-borde btn-sm">Limpiar</a>
      <?php endif; ?>
    </form>

    <div class="tabla-wrap">
      <table>
        <thead>
          <tr>
            <th>Serie/IMEI</th><th>Origen</th><th>N° denuncia</th>
            <th>Equipo recibido</th><th>Estado</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportes)): ?>
            <tr><td colspan="6" class="texto-centro texto-suave">Sin resultados.</td></tr>
          <?php endif; ?>
          <?php foreach ($reportes as $r): ?>
            <tr>
              <td><code><?= h($r['serie_imei']) ?></code></td>
              <td class="texto-sm"><?= h($origenes_labels[$r['origen']] ?? $r['origen']) ?></td>
              <td class="texto-sm"><?= h($r['n_denuncia'] ?? '—') ?></td>
              <td class="texto-sm"><?= $r['marca_modelo'] ? h($r['marca_modelo']) : '—' ?></td>
              <td>
                <span class="badge <?= $r['estado'] === 'vigente' ? 'badge-rojo' : '' ?>">
                  <?= h(ucfirst($r['estado'])) ?>
                </span>
              </td>
              <td>
                <?php if ($r['estado'] === 'vigente'): ?>
                  <form method="post" action="">
                    <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
                    <input type="hidden" name="accion" value="cerrar">
                    <input type="hidden" name="reporte_id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn-borde btn-sm"
                            onclick="return confirm('¿Cerrar este reporte?')">Cerrar</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Formulario agregar reporte -->
  <div class="card">
    <h2 style="margin-bottom:16px">Agregar reporte</h2>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="agregar">
      <div class="form-grupo">
        <label for="serie_imei">Serie o IMEI</label>
        <input type="text" id="serie_imei" name="serie_imei" class="campo" required
               style="text-transform:uppercase" placeholder="Ej. IMEI 12345678901234"
               value="<?= h($_POST['serie_imei'] ?? '') ?>">
      </div>
      <div class="form-grupo">
        <label for="origen">Origen del reporte</label>
        <select id="origen" name="origen" class="campo-select" required>
          <option value="">— Seleccionar —</option>
          <?php foreach ($origenes_labels as $ov => $ol): ?>
            <option value="<?= $ov ?>"><?= $ol ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-grupo">
        <label for="n_denuncia">N° de denuncia <span class="form-ayuda">(opcional)</span></label>
        <input type="text" id="n_denuncia" name="n_denuncia" class="campo"
               value="<?= h($_POST['n_denuncia'] ?? '') ?>" placeholder="Ej. 123456">
      </div>
      <div class="form-grupo">
        <label for="descripcion">Descripción <span class="form-ayuda">(opcional)</span></label>
        <input type="text" id="descripcion" name="descripcion" class="campo"
               value="<?= h($_POST['descripcion'] ?? '') ?>" placeholder="Modelo, color, detalles…">
      </div>
      <button type="submit" class="btn btn-verde">Agregar reporte</button>
    </form>
  </div>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
