<?php
// -- Paso 2 de la entrega: vincular el sticker al equipo.
/**
 * U02b · Nueva entrega, paso 2: vincular el sticker (CU-12, RF-21).
 * El código se lee con la cámara o se escribe a mano. Se valida que exista,
 * esté libre y no esté anulado. El punto de acopio sale del lote del sticker.
 * La foto es opcional y se puede subir después.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);
$equipo = equipo_de_usuario((int) $cuenta['id'], (int) ($_GET['equipo'] ?? 0));

if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Puede que lo hayas eliminado o que la dirección esté mal escrita.');
}
if ($equipo['estado'] !== 'declarado' || $equipo['sticker'] || $equipo['retiro_solicitud']) {
    redirigir('usuario/equipo.php?id=' . (int) $equipo['id']);   // ya está vinculado
}

$codigo = '';
$error = null;

if (es_post()) {
    csrf_verificar();
    // Límite por conexión: evita que alguien pruebe códigos de stickers al azar.
    if (limite_superado('vincular', 30, 600)) {
        error_demasiados_intentos();
    }
    $codigo = mb_substr(entrada('codigo'), 0, 60);

    if ($codigo === '') {
        $error = 'Escanea el sticker o escribe su código.';
    } else {
        $resultado = sticker_vincular($cuenta, (int) $equipo['id'], $codigo);
        if ($resultado['error'] === null) {
            // El sticker ya quedó vinculado. Si la foto falla, se avisa y se puede subir después.
            $error_foto = isset($_FILES['foto']) ? equipo_guardar_foto((int) $cuenta['id'], (int) $equipo['id'], $_FILES['foto']) : null;
            if ($error_foto) {
                aviso('alerta', 'El sticker quedó vinculado, pero la foto no se guardó: ' . $error_foto . ' Puedes subirla después desde el detalle del equipo.');
            }
            redirigir('usuario/listo.php?equipo=' . (int) $equipo['id']);
        }
        limite_anotar('vincular');
        $error = $resultado['error'];
    }
}

// Solo en desarrollo: algunos códigos libres para probar sin tener stickers impresos.
$codigos_prueba = [];
if (en_desarrollo()) {
    $codigos_prueba = array_column(bd_filas(
        "SELECT s.codigo FROM sticker s JOIN lote_sticker l ON l.id = s.lote_id
          WHERE s.estado = 'libre' AND l.tipo = 'punto' AND l.punto_id IS NOT NULL ORDER BY s.id LIMIT 3"
    ), 'codigo');
}

vista_app_abrir(['titulo' => 'Vincular sticker', 'activa' => 'nueva', 'flujo' => true]);
?>

<?= vista_pasos_entrega(2) ?>

<div class="titulo-pagina">
  <h1>Pega y escanea el sticker</h1>
  <p><strong><?= e(equipo_nombre($equipo)) ?></strong>, <?= $equipo['modalidad'] === 'donar' ? 'para donar' : 'para ganar puntos' ?>.</p>
</div>

<ol class="instrucciones">
  <li>Toma un sticker de la cinta que está junto al tacho.</li>
  <li>Pégalo en el equipo, en un lugar visible.</li>
  <li>Escanéalo con la cámara o escribe su código.</li>
</ol>

<?php if ($error): ?><?= vista_aviso('error', e($error)) ?><?php endif; ?>

<form class="formulario" method="post" enctype="multipart/form-data" action="<?= e(url('usuario/sticker.php?equipo=' . (int) $equipo['id'])) ?>" novalidate>
  <?= csrf_campo() ?>

  <div class="lector" data-lector hidden>
    <div class="lector__visor" id="lector-visor" data-lector-visor>Apunta la cámara al código del sticker.</div>
    <button class="boton boton--secundario" type="button" data-lector-boton><?= icono('camera') ?> <span>Abrir cámara</span></button>
    <p class="lector__estado" role="status" data-lector-estado></p>
  </div>

  <div class="campo campo--sticker<?= $error ? ' campo--error' : '' ?>">
    <label for="campo-codigo">Código del sticker</label>
    <input type="text" id="campo-codigo" name="codigo" value="<?= e($codigo) ?>" placeholder="RTI-ST-XXXXXXXX" maxlength="60" required
           autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="campo-codigo-ayuda" data-lector-campo>
    <p class="campo__ayuda" id="campo-codigo-ayuda">Está impreso bajo el código QR. No importa si usas mayúsculas.</p>
  </div>

  <?php if ($codigos_prueba): ?>
  <div class="nota-desarrollo">
    <?= icono('wrench-adjustable') ?> <strong>Modo desarrollo:</strong> stickers libres para probar (toca uno para usarlo).
    <div class="codigos-prueba">
      <?php foreach ($codigos_prueba as $c): ?>
      <button class="boton boton--secundario boton--chico codigo" type="button" data-usar-codigo="<?= e($c) ?>"><?= e($c) ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="campo">
    <label for="campo-foto">Foto del equipo con el sticker <span class="campo__opcional">(opcional)</span></label>
    <div class="foto-subir">
      <div class="foto-subir__vista" data-foto-vista><?= icono('image') ?></div>
      <div>
        <input type="file" id="campo-foto" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" data-foto-campo aria-describedby="campo-foto-ayuda">
        <p id="campo-foto-ayuda">JPG, PNG o WebP de hasta 6 MB. Sirve para reconocer tu equipo si el sticker se despega. Puedes subirla después.</p>
      </div>
    </div>
  </div>

  <div class="acciones-flujo">
    <button class="boton boton--grande boton--ancho" type="submit">Confirmar</button>
    <a class="enlace-centro" href="<?= e(url('usuario/entregas.php')) ?>">Lo haré después, en el punto de acopio</a>
  </div>
</form>

<?php vista_app_cerrar(['activa' => 'nueva', 'bot' => false, 'lector' => true, 'scripts' => ['cuenta.js']]);
