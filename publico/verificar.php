<?php
/**
 * Verificación pública de certificado — P02 (RF-12, RNF-07)
 * Muestra datos del certificado sin revelar datos del dueño.
 * Accesible sin login.
 */
require_once __DIR__ . '/../config/bootstrap.php';

$certificado = null;
$error       = null;
$codigo_get  = strtoupper(trim($_GET['codigo'] ?? ''));

// También acepta el código por GET (desde el QR del PDF)
$codigo_buscar = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $codigo_buscar = strtoupper(trim($_POST['codigo'] ?? ''));
} elseif ($codigo_get) {
    $codigo_buscar = $codigo_get;
}

if ($codigo_buscar) {
    if (empty($codigo_buscar)) {
        $error = 'Ingresa el código del certificado.';
    } else {
        $st = $pdo->prepare("
            SELECT c.codigo, c.emitido_en,
                   e.marca_modelo, e.serie_leida, e.serie_declarada,
                   b.metodo, b.tecnica, b.herramienta, b.creado_en AS borrado_en,
                   t.nombre AS tecnico_nombre,
                   cat.nombre AS categoria
              FROM certificado c
              JOIN equipo    e ON e.id = c.equipo_id
              JOIN borrado   b ON b.id = c.borrado_id
              JOIN trabajador t ON t.id = b.tecnico_id
              JOIN categoria cat ON cat.id = e.categoria_id
             WHERE c.codigo = ?
        ");
        $st->execute([$codigo_buscar]);
        $certificado = $st->fetch();
        if (!$certificado) {
            $error = 'No se encontró un certificado con ese código.';
        }
    }
}

// Ocultar serie: muestra •••••••7Q2L (últimos 4 caracteres visibles)
function ocultar_serie(?string $serie): string
{
    if (!$serie) return '—';
    if (strlen($serie) <= 4) return $serie;
    return str_repeat('•', strlen($serie) - 4) . substr($serie, -4);
}

$titulo = 'Verificar certificado';
require_once ROOT . '/includes/header.php';
?>

<div style="max-width:600px;margin:0 auto">

<div class="page-header">
  <div>
    <h1>Verificar certificado</h1>
    <p class="texto-suave texto-sm">Confirma que un dispositivo fue borrado de forma segura.</p>
  </div>
</div>

<!-- Formulario de búsqueda -->
<div class="card" style="margin-bottom:24px">
  <form method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
    <div class="form-grupo" style="margin-bottom:12px">
      <label for="codigo">Código del certificado</label>
      <input type="text" id="codigo" name="codigo" class="campo" required
             placeholder="RTI-C-XXXXXXXX"
             style="text-transform:uppercase;font-family:monospace;font-size:1.1rem;letter-spacing:1px"
             value="<?= h($codigo_buscar) ?>">
    </div>
    <button type="submit" class="btn btn-verde">Verificar</button>
  </form>
</div>

<?php if ($error): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <span><?= h($error) ?></span>
  </div>
<?php endif; ?>

<?php if ($certificado): ?>
  <div class="card" style="border:2px solid var(--verde)">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
      <div style="width:40px;height:40px;border-radius:50%;background:var(--verde);
                  display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.3rem">✓</div>
      <div>
        <div style="font-weight:700;color:var(--verde);font-size:1.1rem">Certificado válido</div>
        <div class="texto-sm texto-suave">Este dispositivo fue borrado de forma segura</div>
      </div>
    </div>

    <dl class="dl-lista">
      <dt>Código</dt>
      <dd><code style="font-size:1rem"><?= h($certificado['codigo']) ?></code></dd>

      <dt>Fecha de borrado</dt>
      <dd><?= h(date('d/m/Y', strtotime($certificado['borrado_en']))) ?></dd>

      <dt>Equipo</dt>
      <dd><?= h($certificado['categoria']) ?><?= $certificado['marca_modelo'] ? ' · ' . h($certificado['marca_modelo']) : '' ?></dd>

      <dt>N° de serie</dt>
      <dd>
        <code><?= h(ocultar_serie($certificado['serie_leida'] ?: $certificado['serie_declarada'])) ?></code>
        <span class="texto-suave texto-sm"> (parcialmente oculta)</span>
      </dd>

      <dt>Método</dt>
      <dd>
        <?= h(ucfirst($certificado['metodo'])) ?>
        <span class="texto-suave texto-sm"> · NIST SP 800-88 Rev. 2</span>
      </dd>

      <dt>Técnica</dt>
      <dd><?= h($certificado['tecnica']) ?></dd>

      <dt>Herramienta</dt>
      <dd><?= h($certificado['herramienta']) ?></dd>

      <dt>Técnico</dt>
      <dd><?= h($certificado['tecnico_nombre']) ?></dd>
    </dl>

    <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--borde)">
      <p class="texto-sm texto-suave">
        No mostramos datos del dueño del dispositivo.
        Los datos personales son privados y están protegidos.
      </p>
    </div>
  </div>
<?php endif; ?>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
