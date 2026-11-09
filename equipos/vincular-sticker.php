<?php
/**
 * Vincular sticker a equipo — pantalla U02b
 * RF-21, RF-22, RF-24, RF-25
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

// Leer la entrega desde GET
$entrega_id = (int)($_GET['entrega'] ?? 0);
if (!$entrega_id) {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Cargar entrega y validar que pertenece al usuario
$st = $pdo->prepare("
    SELECT e.id, e.codigo, COUNT(eq.id) AS total_equipos
      FROM entrega e
      JOIN equipo eq ON eq.entrega_id = e.id
     WHERE e.id = ? AND e.usuario_id = ?
     GROUP BY e.id
");
$st->execute([$entrega_id, $_SESSION['user_id']]);
$entrega = $st->fetch();

if (!$entrega) {
    set_flash('error', 'Entrega no encontrada.');
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Cargar equipos de la entrega que están en 'declarado' (aún sin sticker)
$equipos_st = $pdo->prepare("
    SELECT eq.id, eq.marca_modelo, cat.nombre AS categoria, eq.modalidad, eq.estado
      FROM equipo eq
      JOIN categoria cat ON cat.id = eq.categoria_id
     WHERE eq.entrega_id = ?
     ORDER BY eq.id
");
$equipos_st->execute([$entrega_id]);
$equipos = $equipos_st->fetchAll();

if (empty($equipos)) {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Equipo seleccionado (el primero en 'declarado', o el que viene por GET)
$equipo_actual_id = (int)($_GET['equipo'] ?? 0);
$equipo_actual    = null;
$equipos_declarados = [];
$equipos_vinculados = [];

foreach ($equipos as $eq) {
    if ($eq['estado'] === 'declarado') {
        $equipos_declarados[] = $eq;
    } else {
        $equipos_vinculados[] = $eq;
    }
}

// Si ya todos están vinculados, ir a la confirmación
if (empty($equipos_declarados)) {
    redirigir(BASE_URL . '/equipos/declarar-listo.php?entrega=' . $entrega_id);
}

// Usar el equipo indicado o el primero declarado
if ($equipo_actual_id) {
    foreach ($equipos_declarados as $eq) {
        if ($eq['id'] === $equipo_actual_id) { $equipo_actual = $eq; break; }
    }
}
if (!$equipo_actual) $equipo_actual = $equipos_declarados[0];

$errores = [];
$ok_codigo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $eq_id = (int)($_POST['equipo_id'] ?? 0);
    $sufijo = strtoupper(trim($_POST['codigo_sticker'] ?? ''));

    // Aceptar con o sin el prefijo RTI-ST-
    $codigo_completo = str_starts_with($sufijo, 'RTI-ST-') ? $sufijo : 'RTI-ST-' . $sufijo;

    if (!$eq_id) {
        $errores['general'] = 'Equipo no indicado.';
    } elseif (!$sufijo) {
        $errores['codigo_sticker'] = 'Escribe o escanea el código del sticker.';
    } else {
        // Buscar sticker libre
        $st_stkr = $pdo->prepare("SELECT * FROM sticker WHERE codigo = ?");
        $st_stkr->execute([$codigo_completo]);
        $sticker = $st_stkr->fetch();

        if (!$sticker) {
            $errores['codigo_sticker'] = 'Ese código no existe. Revisa el sticker.';
        } elseif ($sticker['estado'] !== 'libre') {
            $errores['codigo_sticker'] = 'Ese código ya fue usado. Toma otro sticker.';
        } else {
            // Verificar que el equipo es de esta entrega y del usuario
            $st_eq = $pdo->prepare("
                SELECT eq.id, eq.estado
                  FROM equipo eq
                  JOIN entrega en ON en.id = eq.entrega_id
                 WHERE eq.id = ? AND en.usuario_id = ? AND eq.entrega_id = ?
            ");
            $st_eq->execute([$eq_id, $_SESSION['user_id'], $entrega_id]);
            $equipo_db = $st_eq->fetch();

            if (!$equipo_db || $equipo_db['estado'] !== 'declarado') {
                $errores['general'] = 'No se puede vincular ese equipo.';
            } else {
                try {
                    $pdo->beginTransaction();

                    // Marcar sticker como vinculado y obtener punto del lote
                    $pdo->prepare("UPDATE sticker SET estado = 'vinculado' WHERE id = ?")
                        ->execute([$sticker['id']]);

                    // Leer punto del lote del sticker
                    $punto_id = null;
                    if ($sticker['lote_id']) {
                        $lote = $pdo->prepare("SELECT punto_id FROM lote_sticker WHERE id = ?");
                        $lote->execute([$sticker['lote_id']]);
                        $lote_row = $lote->fetch();
                        $punto_id = $lote_row['punto_id'] ?? null;
                    }

                    // Actualizar equipo con sticker y punto
                    $pdo->prepare("UPDATE equipo SET sticker_id = ?, punto_id = ? WHERE id = ?")
                        ->execute([$sticker['id'], $punto_id, $eq_id]);

                    // Cambiar estado: declarado → en_punto_acopio
                    cambiar_estado($pdo, $eq_id, 'vincular_sticker', 'usuario', $_SESSION['user_id']);

                    $pdo->commit();

                    // Siguiente equipo declarado o pantalla final
                    $siguiente = null;
                    foreach ($equipos_declarados as $eq) {
                        if ($eq['id'] !== $eq_id) { $siguiente = $eq; break; }
                    }

                    if ($siguiente) {
                        redirigir(BASE_URL . '/equipos/vincular-sticker.php?entrega=' . $entrega_id . '&equipo=' . $siguiente['id'] . '&vinculado=1');
                    } else {
                        redirigir(BASE_URL . '/equipos/declarar-listo.php?entrega=' . $entrega_id);
                    }

                } catch (Exception $ex) {
                    $pdo->rollBack();
                    $errores['general'] = 'Error al vincular el sticker. Intenta de nuevo.';
                }
            }
        }
    }
}

$vinculado_recien = (bool)($_GET['vinculado'] ?? false);

$titulo    = 'Vincular sticker';
require_once ROOT . '/includes/header.php';
?>

<!-- Pasos: paso 2 activo -->
<div class="paso-form-wrapper" style="padding-top:52px">
  <div class="pasos-form" aria-label="Pasos del proceso" style="max-width:420px">
    <div class="paso-form-item completado">
      <div class="paso-form-circulo">✓</div>
      <span class="paso-form-etiqueta">Equipo</span>
    </div>
    <div class="paso-form-linea completado"></div>
    <div class="paso-form-item activo">
      <div class="paso-form-circulo">2</div>
      <span class="paso-form-etiqueta">Sticker</span>
    </div>
    <div class="paso-form-linea"></div>
    <div class="paso-form-item">
      <div class="paso-form-circulo">3</div>
      <span class="paso-form-etiqueta">Listo</span>
    </div>
  </div>
</div>

<div class="page-header" style="margin-top:16px">
  <div>
    <h1>Pega el sticker en el equipo</h1>
    <p class="subtitulo">
      Entrega: <code><?= h($entrega['codigo']) ?></code> ·
      <?= count($equipos_vinculados) ?> de <?= count($equipos) ?> vinculados
    </p>
  </div>
</div>

<?php if ($vinculado_recien): ?>
  <div class="alerta alerta-exito" role="alert">
    <span class="alerta-icono">✓</span>
    <span>Sticker vinculado. Ahora vincula el siguiente equipo.</span>
  </div>
<?php endif; ?>

<?php if (!empty($errores['general'])): ?>
  <div class="alerta alerta-error" role="alert">
    <span class="alerta-icono">✕</span>
    <span><?= h($errores['general']) ?></span>
  </div>
<?php endif; ?>

<div class="grid-2" style="gap:24px;align-items:start">

  <!-- Panel izquierdo: equipo actual + formulario -->
  <div>
    <div class="card mb-24">
      <div class="card-titulo">Equipo a vincular</div>
      <div style="font-size:1.1rem;font-weight:700;margin-bottom:4px">
        <?= h($equipo_actual['marca_modelo'] ?: 'Equipo sin nombre') ?>
      </div>
      <div class="texto-sm texto-suave">
        <?= h($equipo_actual['categoria']) ?> ·
        <?= $equipo_actual['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?>
      </div>
    </div>

    <div class="card">
      <h2 style="margin-bottom:4px">Instrucciones</h2>
      <ol style="margin:0 0 20px;padding-left:20px;font-size:var(--tam-sm);color:var(--texto-suave)">
        <li>Toma un sticker del tacho de RenuevaTI.</li>
        <li>Pégalo en el equipo en un lugar visible.</li>
        <li>Escanéalo con la cámara o escribe el código.</li>
      </ol>

      <form method="post" action="" novalidate id="form-sticker">
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
        <input type="hidden" name="equipo_id" value="<?= $equipo_actual['id'] ?>">

        <!-- Lector de cámara -->
        <div class="form-grupo">
          <div class="qr-reader-wrap" id="reader-container">
            <div class="qr-placeholder" id="reader-placeholder">
              <div style="font-size:2rem;margin-bottom:8px">📷</div>
              Presiona "Abrir cámara" para escanear el sticker
            </div>
            <div id="reader" style="display:none"></div>
          </div>
          <button type="button" id="btn-camara" class="btn btn-borde btn-block" style="margin-top:8px">
            Abrir cámara
          </button>
        </div>

        <!-- O escribir el código -->
        <div class="form-grupo">
          <label for="codigo_sticker">O escribe el código del sticker</label>
          <div class="campo-con-prefijo">
            <span class="campo-prefijo">RTI-ST-</span>
            <input type="text" id="codigo_sticker" name="codigo_sticker"
                   class="campo <?= !empty($errores['codigo_sticker']) ? 'campo-error' : '' ?>"
                   placeholder="XXXXXXXX"
                   autocomplete="off"
                   style="text-transform:uppercase;letter-spacing:.08em"
                   value="<?= h(str_replace('RTI-ST-', '', $_POST['codigo_sticker'] ?? '')) ?>">
          </div>
          <?php if (!empty($errores['codigo_sticker'])): ?>
            <div class="error-texto"><?= h($errores['codigo_sticker']) ?></div>
          <?php endif; ?>
          <p class="ayuda">El código está impreso bajo el código de barras del sticker.</p>
        </div>

        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <button type="submit" class="btn btn-verde btn-lg">
            Confirmar sticker
          </button>
          <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn btn-borde">
            Lo haré después
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- Panel derecho: progreso de equipos en la entrega -->
  <div>
    <div class="card">
      <h2 style="margin-bottom:16px">Equipos en esta entrega</h2>
      <ul style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px">
        <?php foreach ($equipos as $eq):
          $activo   = $eq['id'] === $equipo_actual['id'];
          $vinculado = $eq['estado'] !== 'declarado';
        ?>
          <li style="display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:var(--radio);
                     background:<?= $activo ? 'var(--verde-claro)' : 'var(--fondo)' ?>;
                     border:1.5px solid <?= $activo ? 'var(--verde-borde)' : 'var(--borde)' ?>">
            <span style="width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;
                         font-size:.85rem;font-weight:700;flex-shrink:0;
                         background:<?= $vinculado ? 'var(--verde)' : ($activo ? 'var(--verde)' : 'var(--borde)') ?>;
                         color:<?= ($vinculado || $activo) ? '#fff' : 'var(--texto-suave)' ?>">
              <?= $vinculado ? '✓' : '' ?>
            </span>
            <div style="flex:1;min-width:0">
              <div style="font-size:var(--tam-sm);font-weight:<?= $activo ? '700' : '500' ?>;color:<?= $activo ? 'var(--verde)' : 'var(--texto)' ?>;
                          white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                <?= h($eq['marca_modelo'] ?: $eq['categoria']) ?>
              </div>
              <div style="font-size:.8rem;color:var(--texto-suave)">
                <?= $vinculado ? 'Sticker vinculado' : ($activo ? 'Vinculando ahora' : 'Pendiente') ?>
              </div>
            </div>
            <?php if (!$vinculado && !$activo): ?>
              <a href="?entrega=<?= $entrega_id ?>&equipo=<?= $eq['id'] ?>"
                 class="btn btn-borde btn-sm" style="flex-shrink:0">
                Vincular
              </a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php if (!empty($equipos_vinculados)): ?>
        <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--borde)">
          <a href="<?= BASE_URL ?>/equipos/declarar-listo.php?entrega=<?= $entrega_id ?>"
             class="btn btn-borde btn-block">
            Finalizar sin vincular los restantes →
          </a>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Librería QR (copia local en assets/js/) -->
<script src="<?= BASE_URL ?>/assets/js/html5-qrcode.min.js"></script>
<script>
(function () {
  const btnCamara   = document.getElementById('btn-camara');
  const contenedor  = document.getElementById('reader');
  const placeholder = document.getElementById('reader-placeholder');
  const inputCodigo = document.getElementById('codigo_sticker');
  let scanner = null;
  let abierta = false;

  if (!btnCamara) return;

  btnCamara.addEventListener('click', function () {
    if (abierta) {
      cerrarCamara();
    } else {
      abrirCamara();
    }
  });

  function abrirCamara() {
    if (!window.Html5QrcodeScanner) {
      alert('El lector de cámara no está disponible. Escribe el código a mano.');
      return;
    }
    contenedor.style.display = 'block';
    placeholder.style.display = 'none';
    btnCamara.textContent = 'Cerrar cámara';
    abierta = true;

    scanner = new Html5QrcodeScanner('reader', {
      fps: 10,
      qrbox: { width: 220, height: 220 },
      rememberLastUsedCamera: true,
    });

    scanner.render(function (codigo) {
      cerrarCamara();
      // Limpiar prefijo si viene completo
      const sufijo = codigo.replace('RTI-ST-', '').trim().toUpperCase();
      inputCodigo.value = sufijo;
      inputCodigo.focus();
    }, function (err) {
      // error silencioso de escaneo — normal mientras busca
    });
  }

  function cerrarCamara() {
    if (scanner) {
      scanner.clear().catch(() => {});
      scanner = null;
    }
    contenedor.style.display = 'none';
    placeholder.style.display = 'flex';
    btnCamara.textContent = 'Abrir cámara';
    abierta = false;
  }

  // Auto-mayúsculas en el input
  inputCodigo.addEventListener('input', function () {
    const pos = this.selectionStart;
    this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    this.setSelectionRange(pos, pos);
  });
})();
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
