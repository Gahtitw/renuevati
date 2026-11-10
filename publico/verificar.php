<?php
/**
 * Verificación pública de certificado — P02 (RF-12, RNF-07)
 * Muestra datos del certificado sin revelar datos del dueño.
 * Accesible sin login. Acepta ?codigo= (desde QR impreso) o POST.
 */
require_once __DIR__ . '/../config/bootstrap.php';

$certificado  = null;
$error        = null;
$codigo_get   = strtoupper(trim($_GET['codigo'] ?? ''));
$codigo_buscar = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $codigo_buscar = strtoupper(trim($_POST['codigo'] ?? ''));
} elseif ($codigo_get) {
    $codigo_buscar = $codigo_get;
}

if ($codigo_buscar) {
    $st = $pdo->prepare("
        SELECT c.codigo, c.emitido_en,
               e.marca_modelo, e.serie_leida, e.serie_declarada,
               b.metodo, b.tecnica, b.herramienta, b.creado_en AS borrado_en,
               t.nombre AS tecnico_nombre,
               cat.nombre AS categoria
          FROM certificado c
          JOIN equipo     e   ON e.id  = c.equipo_id
          JOIN borrado    b   ON b.id  = c.borrado_id
          JOIN trabajador t   ON t.id  = b.tecnico_id
          JOIN categoria  cat ON cat.id = e.categoria_id
         WHERE c.codigo = ?
    ");
    $st->execute([$codigo_buscar]);
    $certificado = $st->fetch();
    if (!$certificado) {
        $error = 'No se encontró un certificado con ese código. Verifica que esté escrito correctamente.';
    }
}

// Ocultar serie: muestra •••••••7Q2L (últimos 4 caracteres visibles) — RNF-07
function ocultar_serie(?string $serie): string
{
    if (!$serie) return '—';
    if (strlen($serie) <= 4) return $serie;
    return str_repeat('•', strlen($serie) - 4) . substr($serie, -4);
}

$hay_logo      = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png') || file_exists(ROOT . '/assets/img/logo-marca.png');
$logo_completo = file_exists(ROOT . '/assets/img/logo-completo-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-completo-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-completo.png';

$metodos_nist = [
    'limpiar' => 'Limpiar (Clear)',
    'purgar'  => 'Purgar (Purge)',
    'destruir'=> 'Destruir (Destroy)',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verificar certificado · RenuevaTI</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilos.css">
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/logo-marca.png" type="image/png">
  <meta name="description" content="Verifica que un dispositivo fue borrado de forma segura con certificado RenuevaTI según NIST SP 800-88.">
</head>
<body>

<!-- ── NAVEGACIÓN ─────────────────────────────────────────── -->
<nav class="publico-nav" aria-label="Navegación principal">
  <a href="<?= BASE_URL ?>/publico/index.php" class="marca" aria-label="RenuevaTI inicio">
    <?php if ($hay_logo): ?>
      <img src="<?= $logo_completo ?>" alt="RenuevaTI" style="height:36px;width:auto">
    <?php else: ?>
      <span class="marca-letra" aria-hidden="true">R</span>
      <span class="marca-nombre">RenuevaTI</span>
    <?php endif; ?>
  </a>
  <div class="publico-nav-links">
    <a href="<?= BASE_URL ?>/publico/index.php">Inicio</a>
    <?php if (usuario_logueado() || trabajador_logueado()): ?>
      <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn-nav-acento">Mi cuenta</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/cuentas/login.php">Ingresar</a>
      <a href="<?= BASE_URL ?>/cuentas/registro.php" class="btn-nav-acento">Crear cuenta</a>
    <?php endif; ?>
  </div>
</nav>

<!-- ── CONTENIDO ──────────────────────────────────────────── -->
<main>
<div class="verificar-wrapper">

  <div class="verificar-intro">
    <h1>Verificar certificado</h1>
    <p>Confirma que un dispositivo fue borrado de forma segura con certificado RenuevaTI.</p>
  </div>

  <!-- Formulario de búsqueda -->
  <div class="verificar-busqueda">
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <div class="form-grupo" style="margin-bottom:12px">
        <label for="codigo">Código del certificado</label>
        <input type="text" id="codigo" name="codigo" class="campo" required
               placeholder="RTI-C-XXXXXXXX"
               style="text-transform:uppercase;font-family:ui-monospace,Consolas,monospace;font-size:1.05rem;letter-spacing:.05em"
               value="<?= h($codigo_buscar) ?>"
               autocomplete="off" spellcheck="false">
        <span class="form-ayuda">El código aparece en el certificado PDF y en el QR del sticker.</span>
      </div>
      <button type="submit" class="btn btn-verde">Verificar</button>
    </form>
  </div>

  <?php if ($error): ?>
    <div class="alerta alerta-error" role="alert">
      <span class="alerta-icono" aria-hidden="true">✕</span>
      <span><?= h($error) ?></span>
    </div>
  <?php endif; ?>

  <?php if ($certificado): ?>
    <div class="cert-valido" role="region" aria-label="Certificado verificado">

      <div class="cert-valido-cabeza">
        <div class="cert-valido-icono" aria-hidden="true">✓</div>
        <div class="cert-valido-titulo">
          <strong>Certificado válido</strong>
          <span>Datos borrados de forma verificable</span>
        </div>
      </div>

      <div class="cert-valido-cuerpo">
        <div class="cert-valido-codigo"><?= h($certificado['codigo']) ?></div>

        <table class="cert-valido-tabla" aria-label="Datos del certificado">
          <tbody>
            <tr>
              <td>Equipo</td>
              <td>
                <?= h($certificado['categoria']) ?>
                <?= $certificado['marca_modelo'] ? ' · ' . h($certificado['marca_modelo']) : '' ?>
              </td>
            </tr>
            <tr>
              <td>N° de serie</td>
              <td>
                <code style="font-family:ui-monospace,Consolas,monospace;letter-spacing:.04em">
                  <?= h(ocultar_serie($certificado['serie_leida'] ?: $certificado['serie_declarada'])) ?>
                </code>
                <span class="texto-sm texto-suave"> (parcialmente oculta)</span>
              </td>
            </tr>
            <tr>
              <td>Fecha de borrado</td>
              <td><?= h(date('d/m/Y', strtotime($certificado['borrado_en']))) ?></td>
            </tr>
            <tr>
              <td>Método</td>
              <td>
                <?= h($metodos_nist[strtolower($certificado['metodo'])] ?? ucfirst($certificado['metodo'])) ?>
                <br><span class="cert-nist-badge">NIST SP 800-88 Rev. 2</span>
              </td>
            </tr>
            <tr>
              <td>Técnica</td>
              <td><?= h($certificado['tecnica']) ?></td>
            </tr>
            <tr>
              <td>Herramienta</td>
              <td><?= h($certificado['herramienta']) ?></td>
            </tr>
            <tr>
              <td>Técnico</td>
              <td><?= h($certificado['tecnico_nombre']) ?></td>
            </tr>
            <tr>
              <td>Certificado emitido</td>
              <td><?= h(date('d/m/Y H:i', strtotime($certificado['emitido_en']))) ?></td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="cert-valido-pie">
        Los datos del dueño del dispositivo son privados y no se muestran en esta verificación.
      </div>

    </div>
  <?php elseif (!$error && !$codigo_buscar): ?>
    <div style="margin-top:32px;text-align:center;color:var(--texto-suave);font-size:.9rem">
      <div style="font-size:2.5rem;margin-bottom:12px">🔍</div>
      Ingresa el código del certificado para verificar el borrado seguro de un dispositivo.
    </div>
  <?php endif; ?>

</div>
</main>

<!-- ── PIE ────────────────────────────────────────────────── -->
<footer class="publico-pie" role="contentinfo">
  <div class="publico-pie-interna">
    <span>RenuevaTI &copy; <?= date('Y') ?> · Región Metropolitana, Chile</span>
    <a href="<?= BASE_URL ?>/publico/index.php">Volver al inicio</a>
  </div>
</footer>

<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
