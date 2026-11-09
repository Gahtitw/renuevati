<?php
require_once __DIR__ . '/../config/bootstrap.php';

$certificado = null;
$error       = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
    if (empty($codigo)) {
        $error = 'Ingresa el código del certificado.';
    } else {
        $st = $pdo->prepare("
            SELECT c.codigo, c.emitido_en,
                   e.marca_modelo, e.serie_leida,
                   b.metodo, b.tecnica, b.herramienta,
                   t.nombre AS tecnico_nombre,
                   cat.nombre AS categoria
              FROM certificado c
              JOIN equipo    e ON e.id = c.equipo_id
              JOIN borrado   b ON b.id = c.borrado_id
              JOIN trabajador t ON t.id = b.tecnico_id
              JOIN categoria cat ON cat.id = e.categoria_id
             WHERE c.codigo = ?
        ");
        $st->execute([$codigo]);
        $certificado = $st->fetch();
        if (!$certificado) {
            $error = 'No se encontró un certificado con ese código.';
        }
    }
}

$titulo = 'Verificar certificado';
require_once ROOT . '/includes/header.php';
?>

<h1>Verificar certificado de borrado</h1>

<div class="card" style="max-width: 560px;">
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
    <div class="campo">
      <label for="codigo">Código del certificado (ej: RTI-C-AB34CD56)</label>
      <input type="text" id="codigo" name="codigo" required
             placeholder="RTI-C-XXXXXXXX" style="text-transform:uppercase"
             value="<?= h($_POST['codigo'] ?? '') ?>">
    </div>
    <button type="submit" class="btn btn-oscuro">Verificar</button>
  </form>
</div>

<?php if ($error): ?>
  <div class="alerta alerta-error" style="max-width:560px; margin-top:16px"><?= h($error) ?></div>
<?php endif; ?>

<?php if ($certificado): ?>
<div class="card" style="max-width:560px; margin-top:20px;">
  <p class="card-titulo" style="color: var(--color-acento)">✔ Certificado válido</p>

  <table>
    <tr><th>Código</th>     <td><?= h($certificado['codigo']) ?></td></tr>
    <tr><th>Emitido el</th> <td><?= h(date('d/m/Y H:i', strtotime($certificado['emitido_en']))) ?></td></tr>
    <tr><th>Equipo</th>     <td><?= h($certificado['categoria']) ?><?= $certificado['marca_modelo'] ? ' · ' . h($certificado['marca_modelo']) : '' ?></td></tr>
    <tr><th>Serie</th>
        <td><?php
          // Ocultar parte de la serie (RNF-07)
          $s = $certificado['serie_leida'] ?? '';
          if (strlen($s) > 4) {
              echo h(str_repeat('*', strlen($s) - 4) . substr($s, -4));
          } else {
              echo $s ? h($s) : '–';
          }
        ?></td></tr>
    <tr><th>Método</th>     <td><?= h(ucfirst($certificado['metodo'])) ?></td></tr>
    <tr><th>Técnica</th>    <td><?= h($certificado['tecnica']) ?></td></tr>
    <tr><th>Herramienta</th><td><?= h($certificado['herramienta']) ?></td></tr>
    <tr><th>Técnico</th>    <td><?= h($certificado['tecnico_nombre']) ?></td></tr>
  </table>
</div>
<?php endif; ?>

<?php require_once ROOT . '/includes/footer.php'; ?>
