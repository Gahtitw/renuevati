<?php
/**
 * Gestión de trabajadores — admin
 * Crear y listar operarios, técnicos, supervisores y administradores.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_ADMINISTRADOR]);

$errores = [];

// --- POST: Crear trabajador ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear') {
    validar_csrf();

    $nombre   = trim($_POST['nombre'] ?? '');
    $correo   = strtolower(trim($_POST['correo'] ?? ''));
    $rol      = $_POST['rol'] ?? '';
    $password = $_POST['password'] ?? '';

    $roles_validos = ['operario', 'tecnico', 'supervisor', 'administrador'];
    if (!$nombre)                                   $errores[] = 'El nombre es obligatorio.';
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) $errores[] = 'Correo inválido.';
    if (!in_array($rol, $roles_validos))             $errores[] = 'Rol no válido.';
    if (strlen($password) < 8)                       $errores[] = 'La contraseña debe tener al menos 8 caracteres.';

    if (empty($errores)) {
        // Verificar correo único
        $dup = $pdo->prepare("SELECT id FROM trabajador WHERE correo = ?");
        $dup->execute([$correo]);
        if ($dup->fetchColumn()) {
            $errores[] = 'Ya existe un trabajador con ese correo.';
        }
    }

    if (empty($errores)) {
        $hash = password_hash($password, PASSWORD_ARGON2ID);
        $pdo->prepare("
            INSERT INTO trabajador (nombre, correo, password_hash, rol, activo)
            VALUES (?, ?, ?, ?, 1)
        ")->execute([$nombre, $correo, $hash, $rol]);

        registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
            'crear_trabajador', 'trabajador', null, null, $nombre . ' (' . $rol . ')');
        set_flash('exito', 'Trabajador "' . $nombre . '" creado correctamente.');
        redirigir(BASE_URL . '/admin/trabajadores.php');
    }
}

// --- POST: Desactivar/activar trabajador ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'toggle') {
    validar_csrf();
    $tid = (int)($_POST['trabajador_id'] ?? 0);
    if ($tid && $tid !== (int)$_SESSION['trabajador_id']) {
        $actual = $pdo->prepare("SELECT activo FROM trabajador WHERE id = ?");
        $actual->execute([$tid]);
        $activo = (bool)$actual->fetchColumn();
        $pdo->prepare("UPDATE trabajador SET activo = ? WHERE id = ?")
            ->execute([(int)!$activo, $tid]);
        set_flash('exito', 'Trabajador ' . ($activo ? 'desactivado' : 'activado') . '.');
    }
    redirigir(BASE_URL . '/admin/trabajadores.php');
}

// Listar trabajadores
$trabajadores = $pdo->query("
    SELECT id, nombre, correo, rol, activo, creado_en
      FROM trabajador
     ORDER BY rol, nombre
")->fetchAll();

$roles_etiquetas = [
    'operario'      => 'Operario',
    'tecnico'       => 'Técnico',
    'supervisor'    => 'Supervisor',
    'administrador' => 'Administrador',
];

$titulo = 'Trabajadores';
require_once ROOT . '/includes/header.php';
?>

<?php $flash = flash(); if ($flash): ?>
  <div class="alerta alerta-<?= h($flash['tipo']) ?>">
    <span class="alerta-icono"><?= $flash['tipo'] === 'exito' ? '✓' : '⚠' ?></span>
    <span><?= h($flash['mensaje']) ?></span>
  </div>
<?php endif; ?>

<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header">
  <h1>Trabajadores</h1>
</div>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Formulario nuevo trabajador -->
  <div class="card">
    <h2 style="margin-bottom:16px">Nuevo trabajador</h2>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="accion" value="crear">

      <div class="form-grupo">
        <label for="nombre">Nombre completo</label>
        <input type="text" id="nombre" name="nombre" class="campo" required
               value="<?= h($_POST['nombre'] ?? '') ?>">
      </div>
      <div class="form-grupo">
        <label for="correo">Correo</label>
        <input type="email" id="correo" name="correo" class="campo" required
               value="<?= h($_POST['correo'] ?? '') ?>">
      </div>
      <div class="form-grupo">
        <label for="rol">Rol</label>
        <select id="rol" name="rol" class="campo-select" required>
          <option value="">— Seleccionar —</option>
          <?php foreach ($roles_etiquetas as $rv => $rl): ?>
            <option value="<?= $rv ?>" <?= (($_POST['rol'] ?? '') === $rv) ? 'selected' : '' ?>>
              <?= $rl ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-grupo">
        <label for="password">Contraseña <span class="form-ayuda">(mínimo 8 caracteres)</span></label>
        <input type="password" id="password" name="password" class="campo" required minlength="8"
               autocomplete="new-password">
      </div>
      <button type="submit" class="btn btn-verde">Crear trabajador</button>
    </form>
  </div>

  <!-- Lista de trabajadores -->
  <div>
    <div class="tabla-wrap">
      <table>
        <thead>
          <tr>
            <th>Nombre</th>
            <th>Correo</th>
            <th>Rol</th>
            <th>Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($trabajadores)): ?>
            <tr><td colspan="5" class="texto-centro texto-suave">Sin trabajadores.</td></tr>
          <?php endif; ?>
          <?php foreach ($trabajadores as $t): ?>
            <tr>
              <td><?= h($t['nombre']) ?></td>
              <td class="texto-sm"><?= h($t['correo']) ?></td>
              <td>
                <span class="badge badge-verde"><?= h($roles_etiquetas[$t['rol']] ?? $t['rol']) ?></span>
              </td>
              <td>
                <span class="badge <?= $t['activo'] ? 'badge-verde' : '' ?>">
                  <?= $t['activo'] ? 'Activo' : 'Inactivo' ?>
                </span>
              </td>
              <td>
                <?php if ((int)$t['id'] !== (int)$_SESSION['trabajador_id']): ?>
                  <form method="post" action="" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
                    <input type="hidden" name="accion" value="toggle">
                    <input type="hidden" name="trabajador_id" value="<?= $t['id'] ?>">
                    <button type="submit" class="btn btn-borde btn-sm"
                            onclick="return confirm('¿<?= $t['activo'] ? 'Desactivar' : 'Activar' ?> este trabajador?')">
                      <?= $t['activo'] ? 'Desactivar' : 'Activar' ?>
                    </button>
                  </form>
                <?php else: ?>
                  <span class="texto-suave texto-sm">(tú)</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
