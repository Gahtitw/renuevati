<?php
/**
 * Registrar equipo sin sticker — RF-42, RF-39
 * El equipo llegó sin el sticker QR. Se busca por serie:
 *  - Si coincide con uno declarado → se asocia a esa entrega, se anula el sticker anterior.
 *  - Si no coincide → se crea como donación anónima (sin dueño, sin correos).
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_rol([ROL_OPERARIO]);

$errores = [];
$lote_id = (int)($_GET['lote'] ?? 0);
$coincidencia = null;
$sticker_interno = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $categoria_id = (int)($_POST['categoria_id'] ?? 0);
    $marca_modelo = trim($_POST['marca_modelo'] ?? '');
    $serie        = trim($_POST['serie'] ?? '');
    $peso_kg      = trim($_POST['peso_kg'] ?? '');
    $lote_id      = (int)($_POST['lote_id'] ?? 0);

    if (!$categoria_id) {
        $errores[] = 'Selecciona una categoría.';
    }

    if (empty($errores)) {
        $peso_val = $peso_kg !== '' ? (float)str_replace(',', '.', $peso_kg) : null;

        // Buscar si la serie coincide con un equipo declarado/en_traslado (RF-42)
        if ($serie) {
            $st = $pdo->prepare("
                SELECT e.id, e.estado, e.sticker_id, e.entrega_id,
                       e.marca_modelo, s.id AS sid
                  FROM equipo e
                  LEFT JOIN sticker s ON s.id = e.sticker_id
                 WHERE e.serie_declarada = ?
                   AND e.estado IN ('declarado', 'en_punto_acopio', 'en_traslado')
                 LIMIT 1
            ");
            $st->execute([$serie]);
            $coincidencia = $st->fetch();
        }

        $pdo->beginTransaction();
        try {
            if ($coincidencia) {
                // Anular sticker anterior si tenía uno
                if ($coincidencia['sticker_id']) {
                    $pdo->prepare("UPDATE sticker SET estado = 'anulado' WHERE id = ?")
                        ->execute([$coincidencia['sticker_id']]);
                }

                // Generar sticker interno
                $cod_interno = codigo_unico_sticker($pdo, PREFIJO_INTERNO);
                $pdo->prepare("INSERT INTO sticker (codigo) VALUES (?)")
                    ->execute([$cod_interno]);
                $nuevo_sticker_id = (int)$pdo->lastInsertId();

                $pdo->prepare("UPDATE sticker SET estado = 'vinculado' WHERE id = ?")
                    ->execute([$nuevo_sticker_id]);

                // Actualizar el equipo con el nuevo sticker y datos físicos
                $pdo->prepare("
                    UPDATE equipo
                       SET sticker_id   = ?,
                           serie_leida  = ?,
                           peso_kg      = ?,
                           retiro_id    = COALESCE(retiro_id, ?)
                     WHERE id = ?
                ")->execute([$nuevo_sticker_id, $serie ?: null, $peso_val,
                              $lote_id ?: null, $coincidencia['id']]);

                $equipo_id = $coincidencia['id'];
                $sticker_interno = $cod_interno;

                // Transición de estado
                $accion = match($coincidencia['estado']) {
                    'en_traslado'      => 'escanear_sticker',
                    'declarado',
                    'en_punto_acopio'  => 'recibir_sin_sticker',
                    default            => 'recibir_sin_sticker',
                };
                $pdo->commit();
                cambiar_estado($pdo, $equipo_id, $accion,
                    'trabajador', $_SESSION['trabajador_id']);

                registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
                    'recibir_sin_sticker_coincidencia', 'equipo', (string)$equipo_id);

                set_flash('exito', "Equipo asociado a entrega existente. Sticker interno: {$cod_interno}");

            } else {
                // Sin coincidencia: donación anónima
                $cod_entrega = codigo_unico_entrega($pdo);
                $pdo->prepare("
                    INSERT INTO entrega (codigo, usuario_id, canal)
                    VALUES (?, NULL, 'anonima')
                ")->execute([$cod_entrega]);
                $entrega_id = (int)$pdo->lastInsertId();

                // Sticker interno
                $cod_interno = codigo_unico_sticker($pdo, PREFIJO_INTERNO);
                $pdo->prepare("INSERT INTO sticker (codigo) VALUES (?)")
                    ->execute([$cod_interno]);
                $nuevo_sticker_id = (int)$pdo->lastInsertId();
                $pdo->prepare("UPDATE sticker SET estado = 'vinculado' WHERE id = ?")
                    ->execute([$nuevo_sticker_id]);

                // Crear equipo
                $pdo->prepare("
                    INSERT INTO equipo
                           (entrega_id, sticker_id, categoria_id, marca_modelo,
                            serie_leida, modalidad, peso_kg, retiro_id, estado)
                    VALUES (?, ?, ?, ?, ?, 'donar', ?, ?, 'recibido')
                ")->execute([
                    $entrega_id, $nuevo_sticker_id, $categoria_id,
                    $marca_modelo ?: null, $serie ?: null,
                    $peso_val, $lote_id ?: null,
                ]);
                $equipo_id = (int)$pdo->lastInsertId();

                // Registrar historial
                $pdo->prepare("
                    INSERT INTO historial_estado
                           (equipo_id, estado_anterior, estado_nuevo, trabajador_id)
                    VALUES (?, NULL, 'recibido', ?)
                ")->execute([$equipo_id, $_SESSION['trabajador_id']]);

                $sticker_interno = $cod_interno;
                registrar_actividad($pdo, 'trabajador', $_SESSION['trabajador_id'],
                    'recibir_sin_sticker_anonimo', 'equipo', (string)$equipo_id);

                $pdo->commit();
                set_flash('exito', "Equipo registrado como donación anónima. Sticker interno: {$cod_interno}");
            }

            redirigir(BASE_URL . '/recepcion/clasificar.php?equipo=' . $equipo_id . '&lote=' . $lote_id);

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = 'Error al guardar: ' . $e->getMessage();
        }
    }
}

// Datos para el formulario
$categorias = $pdo->query("SELECT id, nombre, guarda_datos FROM categoria ORDER BY nombre")->fetchAll();

$titulo = 'Equipo sin sticker';
require_once ROOT . '/includes/header.php';
?>

<?php if (!empty($errores)): ?>
  <div class="alerta alerta-error">
    <span class="alerta-icono">✕</span>
    <div><?php foreach ($errores as $e) echo h($e) . '<br>'; ?></div>
  </div>
<?php endif; ?>

<div class="page-header">
  <div>
    <a href="<?= BASE_URL ?>/recepcion/recibir.php<?= $lote_id ? '?lote='.$lote_id : '' ?>"
       class="breadcrumb-link">← Volver a recepción</a>
    <h1>Equipo sin sticker</h1>
  </div>
</div>

<div class="grid-2" style="gap:24px;align-items:start">

  <div class="card">
    <h2 style="margin-bottom:16px">Registrar el equipo</h2>

    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">
      <input type="hidden" name="lote_id" value="<?= $lote_id ?>">

      <div class="form-grupo">
        <label>Categoría</label>
        <div class="pill-grupo" role="group" aria-label="Categoría">
          <?php foreach ($categorias as $cat): ?>
            <input type="radio" name="categoria_id" id="cat_<?= $cat['id'] ?>"
                   value="<?= $cat['id'] ?>" required class="pill-radio">
            <label for="cat_<?= $cat['id'] ?>" class="pill"><?= h($cat['nombre']) ?></label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="grid-2">
        <div class="form-grupo">
          <label for="marca_modelo">Marca y modelo <span class="form-ayuda">(si se ve)</span></label>
          <input type="text" id="marca_modelo" name="marca_modelo" class="campo"
                 placeholder="Ej. JBL Go">
        </div>
        <div class="form-grupo">
          <label for="serie">N° de serie o IMEI <span class="form-ayuda">(si se ve)</span></label>
          <input type="text" id="serie" name="serie" class="campo"
                 placeholder="Si tiene, escríbela">
        </div>
      </div>

      <div class="form-grupo" style="max-width:200px">
        <label for="peso_kg">Peso (kg)</label>
        <input type="text" id="peso_kg" name="peso_kg" class="campo" placeholder="Ej. 0,3">
      </div>

      <div class="alerta alerta-info" style="margin-top:4px">
        <span class="alerta-icono">ℹ</span>
        <div class="texto-sm">
          <strong>Con serie que coincide:</strong> se asociará a la entrega del dueño y el sticker anterior se anulará.<br>
          <strong>Sin coincidencia:</strong> quedará como donación anónima, sin dueño ni correos.
        </div>
      </div>

      <button type="submit" class="btn btn-verde" style="margin-top:8px">
        Guardar y generar sticker interno
      </button>
    </form>
  </div>

  <div class="card">
    <h3 style="margin-bottom:12px">Sticker interno</h3>
    <p class="texto-sm texto-suave">
      Se generará automáticamente un código interno (RTI-IN-…) al guardar.
      Pégalo en el equipo para seguirlo en el sistema.
    </p>
    <div class="card" style="background:var(--fondo);text-align:center;padding:24px;margin-top:12px">
      <p class="texto-sm texto-suave">El código aparecerá aquí después de guardar</p>
    </div>
  </div>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
