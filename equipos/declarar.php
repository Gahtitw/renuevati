<?php
/**
 * Declarar equipo(s) — pantalla U02a
 * RF-17, RF-18, RF-21, RF-22, RF-23, RF-24, RF-25
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

// Cargar categorías
$categorias = $pdo->query("SELECT id, nombre, guarda_datos FROM categoria ORDER BY id")->fetchAll();
if (empty($categorias)) {
    set_flash('aviso', 'No hay categorías configuradas. El administrador debe crearlas primero.');
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Categorías que requieren la pregunta de cuenta iCloud / Google
$ids_piden_cuenta = [];
foreach ($categorias as $cat) {
    // Celular o tablet y Computador (donde aplique Mac)
    if ($cat['guarda_datos'] && in_array(strtolower($cat['nombre']), ['celular o tablet', 'computador'])) {
        $ids_piden_cuenta[] = (int)$cat['id'];
    }
}

// Modalidad: empresa siempre dona
$es_empresa = isset($_SESSION['user_tipo']) && $_SESSION['user_tipo'] === 'empresa';

$errores  = [];
$enviado  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $equipos_post = $_POST['equipos'] ?? [];
    if (empty($equipos_post)) {
        $errores['general'] = 'Agrega al menos un equipo.';
    }

    // Validar cada equipo
    $equipos_limpios = [];
    foreach ($equipos_post as $i => $eq) {
        $cat_id      = (int)($eq['categoria_id'] ?? 0);
        $marca_modelo = trim($eq['marca_modelo'] ?? '');
        $serie       = trim($eq['serie'] ?? '');
        $modalidad   = $es_empresa ? 'donar' : (trim($eq['modalidad'] ?? 'donar'));
        $quito_cuenta = trim($eq['quito_cuenta'] ?? 'no_aplica');

        if (!$cat_id) {
            $errores["equipos[$i][categoria_id]"] = 'Selecciona una categoría.';
        } else {
            // Verificar que la categoría existe
            $cat_existe = false;
            foreach ($categorias as $c) {
                if ((int)$c['id'] === $cat_id) { $cat_existe = true; break; }
            }
            if (!$cat_existe) $errores["equipos[$i][categoria_id]"] = 'Categoría inválida.';
        }

        if (!$modalidad || !in_array($modalidad, ['donar', 'ganar_puntos'])) {
            $modalidad = $es_empresa ? 'donar' : 'donar';
        }

        if (!in_array($quito_cuenta, ['si', 'no', 'no_aplica'])) {
            $quito_cuenta = 'no_aplica';
        }

        $equipos_limpios[] = [
            'categoria_id'  => $cat_id,
            'marca_modelo'  => $marca_modelo ?: null,
            'serie'         => $serie ?: null,
            'modalidad'     => $modalidad,
            'quito_cuenta'  => $quito_cuenta,
        ];
    }

    if (empty($errores)) {
        try {
            $pdo->beginTransaction();

            // Crear entrega
            $cod_entrega = codigo_unico_entrega($pdo);
            $canal       = $es_empresa ? 'retiro_empresa' : 'tacho';

            $pdo->prepare("INSERT INTO entrega (codigo, usuario_id, canal) VALUES (?, ?, ?)")
                ->execute([$cod_entrega, $_SESSION['user_id'], $canal]);
            $entrega_id = (int)$pdo->lastInsertId();

            // Crear equipos
            $ids_equipos = [];
            foreach ($equipos_limpios as $eq) {
                $pdo->prepare("
                    INSERT INTO equipo (entrega_id, categoria_id, marca_modelo, serie_declarada,
                                        modalidad, quito_cuenta, estado)
                    VALUES (?, ?, ?, ?, ?, ?, 'declarado')
                ")->execute([
                    $entrega_id,
                    $eq['categoria_id'],
                    $eq['marca_modelo'],
                    $eq['serie'],
                    $eq['modalidad'],
                    $eq['quito_cuenta'],
                ]);
                $eq_id = (int)$pdo->lastInsertId();
                $ids_equipos[] = $eq_id;

                // Historial inicial
                $pdo->prepare("
                    INSERT INTO historial_estado (equipo_id, estado_anterior, estado_nuevo, usuario_id)
                    VALUES (?, NULL, 'declarado', ?)
                ")->execute([$eq_id, $_SESSION['user_id']]);

                registrar_actividad(
                    $pdo, 'usuario', $_SESSION['user_id'],
                    'declarar_equipo', 'equipo', (string)$eq_id,
                    null, 'declarado'
                );
            }

            $pdo->commit();

            // Redirigir a vincular sticker, pasando el primer equipo / la entrega
            redirigir(BASE_URL . '/equipos/vincular-sticker.php?entrega=' . $entrega_id);

        } catch (Exception $ex) {
            $pdo->rollBack();
            $errores['general'] = 'Error al guardar. Intenta de nuevo.';
            if (defined('APP_DEBUG') && APP_DEBUG) {
                $errores['general'] .= ' (' . $ex->getMessage() . ')';
            }
        }
    }
}

$titulo = 'Declarar equipos';
require_once ROOT . '/includes/header.php';
?>

<!-- Pasos: 1 Equipo → 2 Sticker → 3 Listo -->
<div class="paso-form-wrapper" style="padding-top:52px">
  <div class="pasos-form" aria-label="Pasos del proceso" style="max-width:420px">
    <div class="paso-form-item activo">
      <div class="paso-form-circulo">1</div>
      <span class="paso-form-etiqueta">Equipo</span>
    </div>
    <div class="paso-form-linea"></div>
    <div class="paso-form-item">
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
    <h1>¿Qué equipos vas a entregar?</h1>
    <p class="subtitulo">Puedes declarar uno o más equipos en la misma entrega.</p>
  </div>
</div>

<?php if (!empty($errores['general'])): ?>
  <div class="alerta alerta-error" role="alert">
    <span class="alerta-icono">✕</span>
    <span><?= h($errores['general']) ?></span>
  </div>
<?php endif; ?>

<form method="post" action="" novalidate id="form-declarar">
  <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">

  <!-- Contenedor de equipos -->
  <div id="equipos-contenedor">

    <?php
    // Número inicial de equipos: 1, o los que venían del POST si hubo error
    $equipos_previos = $_POST['equipos'] ?? [[]];
    foreach ($equipos_previos as $i => $eq_prev):
      $cat_prev  = (int)($eq_prev['categoria_id'] ?? 0);
      $mm_prev   = htmlspecialchars($eq_prev['marca_modelo'] ?? '', ENT_QUOTES);
      $serie_prev = htmlspecialchars($eq_prev['serie'] ?? '', ENT_QUOTES);
      $mod_prev  = $eq_prev['modalidad'] ?? 'donar';
      $qc_prev   = $eq_prev['quito_cuenta'] ?? 'no_aplica';
    ?>
    <div class="equipo-card" data-equipo="<?= $i ?>">
      <div class="equipo-card-cabecera">
        <span class="equipo-num">Equipo <?= $i + 1 ?></span>
        <?php if ($i > 0): ?>
          <button type="button" class="btn btn-borde btn-sm btn-eliminar-equipo" aria-label="Eliminar este equipo">
            Eliminar
          </button>
        <?php endif; ?>
      </div>

      <!-- Categoría -->
      <div class="form-grupo">
        <label>Tipo de equipo <span style="color:var(--color-error)">*</span></label>
        <div class="pill-grupo" role="group" aria-label="Categoría">
          <?php foreach ($categorias as $cat): ?>
            <input type="radio" name="equipos[<?= $i ?>][categoria_id]"
                   id="cat_<?= $i ?>_<?= $cat['id'] ?>"
                   value="<?= $cat['id'] ?>"
                   data-pide-cuenta="<?= in_array((int)$cat['id'], $ids_piden_cuenta) ? '1' : '0' ?>"
                   <?= $cat_prev === (int)$cat['id'] ? 'checked' : '' ?>>
            <label for="cat_<?= $i ?>_<?= $cat['id'] ?>"><?= h($cat['nombre']) ?></label>
          <?php endforeach; ?>
        </div>
        <?php if (isset($errores["equipos[$i][categoria_id]"])): ?>
          <div class="error-texto"><?= h($errores["equipos[$i][categoria_id]"]) ?></div>
        <?php endif; ?>
      </div>

      <!-- Marca y modelo -->
      <div class="form-grupo">
        <label for="mm_<?= $i ?>">Marca y modelo <span class="texto-suave">(opcional)</span></label>
        <input type="text" id="mm_<?= $i ?>" name="equipos[<?= $i ?>][marca_modelo]"
               class="campo" value="<?= $mm_prev ?>"
               placeholder="Ej: Notebook HP Pavilion 14">
      </div>

      <!-- Serie / IMEI -->
      <div class="form-grupo">
        <label for="serie_<?= $i ?>">Serie o IMEI <span class="texto-suave">(opcional)</span></label>
        <input type="text" id="serie_<?= $i ?>" name="equipos[<?= $i ?>][serie]"
               class="campo" value="<?= $serie_prev ?>"
               placeholder="Ej: 5CD1234XYZ o 358240051111110"
               autocomplete="off">
        <p class="ayuda">Ayuda a identificar tu equipo si llega sin sticker.</p>
      </div>

      <!-- Pregunta de cuenta iCloud / Google (solo para ciertas categorías) -->
      <div class="panel-cuenta" id="panel_cuenta_<?= $i ?>"
           style="<?= !in_array($cat_prev, $ids_piden_cuenta) ? 'display:none' : '' ?>">
        <div class="form-grupo"
             style="background:var(--verde-claro);border:1px solid var(--verde-borde);border-radius:var(--radio);padding:16px">
          <label style="margin-bottom:10px;display:block;font-weight:600">
            ¿Quitaste la cuenta de iCloud o Google del dispositivo?
          </label>
          <div class="pill-grupo" role="group" aria-label="¿Quitaste la cuenta?">
            <input type="radio" name="equipos[<?= $i ?>][quito_cuenta]"
                   id="qc_si_<?= $i ?>" value="si"
                   <?= $qc_prev === 'si' ? 'checked' : '' ?>>
            <label for="qc_si_<?= $i ?>">Sí, ya la quité</label>

            <input type="radio" name="equipos[<?= $i ?>][quito_cuenta]"
                   id="qc_no_<?= $i ?>" value="no"
                   <?= $qc_prev === 'no' ? 'checked' : '' ?>>
            <label for="qc_no_<?= $i ?>">Todavía no</label>
          </div>
          <p class="ayuda">Si hay cuenta activa, el equipo se clasificará como "cuenta bloqueada" y solo podrá reciclarse.</p>
        </div>
      </div>

      <!-- Modalidad (solo si no es empresa) -->
      <?php if (!$es_empresa): ?>
      <div class="form-grupo">
        <label>¿Qué quieres hacer con este equipo?</label>
        <div class="pill-grupo" role="group" aria-label="Modalidad">
          <input type="radio" name="equipos[<?= $i ?>][modalidad]"
                 id="mod_donar_<?= $i ?>" value="donar"
                 <?= ($mod_prev !== 'ganar_puntos') ? 'checked' : '' ?>>
          <label for="mod_donar_<?= $i ?>">Donar</label>

          <input type="radio" name="equipos[<?= $i ?>][modalidad]"
                 id="mod_puntos_<?= $i ?>" value="ganar_puntos"
                 <?= ($mod_prev === 'ganar_puntos') ? 'checked' : '' ?>>
          <label for="mod_puntos_<?= $i ?>">Ganar puntos</label>
        </div>
        <p class="ayuda">Los puntos se acreditan cuando el equipo finaliza su proceso.</p>
      </div>
      <?php else: ?>
        <input type="hidden" name="equipos[<?= $i ?>][modalidad]" value="donar">
        <p class="texto-sm texto-suave" style="margin-bottom:12px">
          Las cuentas de empresa siempre donan los equipos.
        </p>
      <?php endif; ?>

    </div><!-- /.equipo-card -->
    <?php endforeach; ?>
  </div><!-- /#equipos-contenedor -->

  <!-- Botón agregar otro equipo -->
  <button type="button" id="btn-agregar-equipo" class="btn btn-borde" style="margin-bottom:24px">
    + Agregar otro equipo
  </button>

  <!-- Template para equipo adicional (oculto, clonado por JS) -->
  <template id="equipo-tpl">
    <div class="equipo-card" data-equipo="0">
      <div class="equipo-card-cabecera">
        <span class="equipo-num" data-idx>Equipo</span>
        <button type="button" class="btn btn-borde btn-sm btn-eliminar-equipo" aria-label="Eliminar este equipo">
          Eliminar
        </button>
      </div>
      <div class="form-grupo">
        <label>Tipo de equipo <span style="color:var(--color-error)">*</span></label>
        <div class="pill-grupo" role="group">
          <?php foreach ($categorias as $cat): ?>
            <input type="radio" name="equipos[0][categoria_id]"
                   id="cat_0_<?= $cat['id'] ?>"
                   value="<?= $cat['id'] ?>"
                   data-pide-cuenta="<?= in_array((int)$cat['id'], $ids_piden_cuenta) ? '1' : '0' ?>">
            <label for="cat_0_<?= $cat['id'] ?>"><?= h($cat['nombre']) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="form-grupo">
        <label>Marca y modelo <span class="texto-suave">(opcional)</span></label>
        <input type="text" name="equipos[0][marca_modelo]" class="campo" placeholder="Ej: Notebook HP Pavilion 14">
      </div>
      <div class="form-grupo">
        <label>Serie o IMEI <span class="texto-suave">(opcional)</span></label>
        <input type="text" name="equipos[0][serie]" class="campo" placeholder="Ej: 5CD1234XYZ" autocomplete="off">
      </div>
      <div class="panel-cuenta" style="display:none">
        <div class="form-grupo" style="background:var(--verde-claro);border:1px solid var(--verde-borde);border-radius:var(--radio);padding:16px">
          <label style="margin-bottom:10px;display:block;font-weight:600">¿Quitaste la cuenta de iCloud o Google?</label>
          <div class="pill-grupo">
            <input type="radio" name="equipos[0][quito_cuenta]" id="qc_si_0" value="si">
            <label for="qc_si_0">Sí, ya la quité</label>
            <input type="radio" name="equipos[0][quito_cuenta]" id="qc_no_0" value="no">
            <label for="qc_no_0">Todavía no</label>
          </div>
          <p class="ayuda">Si hay cuenta activa, el equipo solo podrá reciclarse.</p>
        </div>
      </div>
      <?php if (!$es_empresa): ?>
      <div class="form-grupo">
        <label>¿Qué quieres hacer con este equipo?</label>
        <div class="pill-grupo">
          <input type="radio" name="equipos[0][modalidad]" id="mod_donar_0" value="donar" checked>
          <label for="mod_donar_0">Donar</label>
          <input type="radio" name="equipos[0][modalidad]" id="mod_puntos_0" value="ganar_puntos">
          <label for="mod_puntos_0">Ganar puntos</label>
        </div>
      </div>
      <?php else: ?>
        <input type="hidden" name="equipos[0][modalidad]" value="donar">
      <?php endif; ?>
    </div>
  </template>

  <!-- Acciones principales -->
  <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--borde);margin-top:8px">
    <button type="submit" class="btn btn-verde btn-lg">
      Continuar → Vincular sticker
    </button>
    <a href="<?= BASE_URL ?>/equipos/mis-equipos.php" class="btn btn-borde">
      Cancelar
    </a>
  </div>
</form>

<script>
// Mostrar/ocultar panel de cuenta según categoría seleccionada (dentro de la misma card)
document.addEventListener('change', function(e) {
  if (!e.target.matches('input[name$="[categoria_id]"]')) return;
  const card = e.target.closest('.equipo-card');
  if (!card) return;
  const panel = card.querySelector('.panel-cuenta');
  if (!panel) return;
  panel.style.display = e.target.dataset.pideCuenta === '1' ? '' : 'none';
});
</script>

<?php require_once ROOT . '/includes/footer.php'; ?>
