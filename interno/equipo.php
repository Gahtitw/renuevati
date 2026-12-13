<?php
// -- Ficha interna de un equipo, con todo su historial.
/**
 * Ficha interna de un equipo (RF-69): datos, estado real e historial completo.
 * Es de solo lectura. Los datos del dueño los ven únicamente el supervisor y
 * el administrador: cada rol ve solo lo que le corresponde.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador');
$id = (int) ($_GET['id'] ?? 0);

$equipo = bd_fila(
    "SELECT q.*, cat.nombre AS categoria, cat.guarda_datos, s.codigo AS sticker, en.codigo AS entrega, en.canal, en.usuario_id,
            p.nombre AS punto, p.comuna AS punto_comuna, r.codigo AS retiro,
            u.tipo AS dueno_tipo, u.nombres, u.apellidos, u.correo, e.razon_social, e.rut,
            d.tipo AS destino, d.salida, d.precio_estimado, d.puntos_finales, c.codigo AS certificado, c.emitido_en AS certificado_en,
            pq.organizacion AS elegido, pd.organizacion AS pedido, pd.comuna AS pedido_comuna, a.codigo AS acta
       FROM equipo q
       JOIN entrega en ON en.id = q.entrega_id
       JOIN categoria cat ON cat.id = q.categoria_id
       LEFT JOIN sticker s ON s.id = q.sticker_id
       LEFT JOIN punto_acopio p ON p.id = q.punto_id
       LEFT JOIN retiro r ON r.id = q.retiro_id
       LEFT JOIN usuario u ON u.id = en.usuario_id
       LEFT JOIN empresa e ON e.usuario_id = u.id
       LEFT JOIN destino d ON d.equipo_id = q.id
       LEFT JOIN certificado c ON c.equipo_id = q.id
       LEFT JOIN pedido pq ON pq.id = q.pedido_id
       LEFT JOIN pedido pd ON pd.id = d.pedido_id
       LEFT JOIN acta a ON a.id = d.acta_id
      WHERE q.id = ?",
    [$id]
);
if (!$equipo) {
    error_pagina(404, 'No encontramos ese equipo', 'Puede que se haya eliminado antes de entregarse.');
}

$historial = bd_filas(
    'SELECT h.estado_anterior, h.estado_nuevo, h.creado_en, t.nombre AS trabajador, t.rol, h.usuario_id
       FROM historial_estado h LEFT JOIN trabajador t ON t.id = h.trabajador_id
      WHERE h.equipo_id = ? ORDER BY h.id',
    [$id]
);
$ve_dueno = in_array($actor['rol'], ['supervisor', 'administrador'], true);
$destinos = ['reacondicionar_donar' => 'Reacondicionar y donar', 'vender' => 'Vender reacondicionado', 'reciclar' => 'Reciclar'];
$nombre = $equipo['marca_modelo'] ?: $equipo['categoria'];

vista_interno_abrir(['titulo' => $nombre]);
?>

<div class="titulo-pagina">
  <h1><?= e($nombre) ?></h1>
  <?= vista_estado_interno($equipo['estado']) ?>
  <p><?= e($equipo['categoria']) ?>, entrega <?= e($equipo['entrega']) ?>. <?= $equipo['sticker'] ? 'Sticker <span class="codigo">' . e($equipo['sticker']) . '</span>.' : 'Sin sticker.' ?></p>
</div>

<?php if ($actor['rol'] === 'tecnico' && in_array($equipo['estado'], [...ESTADOS_TALLER, 'finalizado'], true)): ?>
<p class="fila-botones">
  <a class="boton boton--chico" href="<?= e(url('tecnico/equipo.php?id=' . $id)) ?>">Abrir en el taller</a>
</p>
<?php endif; ?>
<?php if ($actor['rol'] === 'supervisor' && ($caso_abierto = bd_valor('SELECT id FROM caso_retencion WHERE equipo_id = ? AND decision IS NULL ORDER BY id DESC LIMIT 1', [$id]))): ?>
<p class="fila-botones">
  <a class="boton boton--chico" href="<?= e(url('supervisor/retenidos.php?caso=' . (int) $caso_abierto)) ?>">Resolver la retención</a>
</p>
<?php endif; ?>
<?php if (in_array($actor['rol'], ['supervisor', 'administrador'], true) && $equipo['certificado']): ?>
<p class="fila-botones">
  <a class="boton boton--secundario boton--chico" href="<?= e(url('tecnico/certificado-pdf.php?equipo=' . $id)) ?>" target="_blank" rel="noopener"><?= icono('file-earmark-pdf') ?> Certificado en PDF</a>
</p>
<?php endif; ?>

<?php if ($actor['rol'] === 'operario' && in_array($equipo['estado'], ['recibido', 'retenido'], true)): ?>
<p class="fila-botones">
  <?php if ($equipo['estado'] === 'recibido'): ?>
  <a class="boton boton--chico" href="<?= e(url('operario/clasificar.php?id=' . $id)) ?>">Clasificar</a>
  <a class="boton boton--secundario boton--chico" href="<?= e(url('operario/retener.php?id=' . $id)) ?>">Retener</a>
  <?php else: ?>
  <a class="boton boton--secundario boton--chico" href="<?= e(url('operario/retener.php?id=' . $id)) ?>">Ver retención y ubicación</a>
  <?php endif; ?>
</p>
<?php endif; ?>

<?= vista_alertas_equipo($id) ?>

<div class="dos-columnas dos-columnas--iguales">
  <section class="tarjeta" aria-labelledby="datos-titulo">
    <h2 id="datos-titulo">Datos del equipo</h2>
    <dl class="ficha">
      <div><dt>Serie declarada</dt><dd><?= $equipo['serie_declarada'] ? '<span class="codigo">' . e($equipo['serie_declarada']) . '</span>' : 'No declarada' ?></dd></div>
      <div><dt>Serie leída en planta</dt><dd><?= $equipo['serie_leida'] ? '<span class="codigo">' . e($equipo['serie_leida']) . '</span>' : 'Aún no se lee' ?></dd></div>
      <div><dt>Modalidad</dt><dd><?= $equipo['modalidad'] === 'donar' ? 'Donar' : 'Ganar puntos' ?></dd></div>
      <div><dt>Guarda datos</dt><dd><?= $equipo['guarda_datos'] ? 'Sí: pasa por diagnóstico y borrado' : 'No' ?></dd></div>
      <div><dt>¿Quitó la cuenta?</dt><dd><?= ['si' => 'Sí', 'no' => 'No', 'no_aplica' => 'No aplica'][$equipo['quito_cuenta']] ?><?= $equipo['cuenta_bloqueada'] ? ' · Cuenta bloqueada confirmada' : '' ?></dd></div>
      <div><dt>Peso</dt><dd><?= $equipo['peso_kg'] !== null ? numero_cl($equipo['peso_kg'], 2) . ' kg' : 'Sin pesar' ?></dd></div>
      <div><dt>Origen</dt><dd><?= $equipo['canal'] === 'retiro_empresa' ? 'Retiro en empresa' : ($equipo['canal'] === 'anonima' ? 'Donación anónima' : ($equipo['punto'] ? e($equipo['punto']) . ', ' . e($equipo['punto_comuna']) : 'Aún sin punto de acopio')) ?></dd></div>
      <div><dt>Lote del camión</dt><dd><?= $equipo['retiro'] ? '<span class="codigo">' . e($equipo['retiro']) . '</span>' : 'Sin lote' ?></dd></div>
      <?php if ($equipo['ubicacion_bodega']): ?><div><dt>Ubicación en bodega</dt><dd><?= e($equipo['ubicacion_bodega']) ?></dd></div><?php endif; ?>
      <?php if ($equipo['certificado']): ?><div><dt>Certificado</dt><dd><a class="codigo" href="<?= e(url('verificar.php?codigo=' . $equipo['certificado'])) ?>"><?= e($equipo['certificado']) ?></a></dd></div><?php endif; ?>
      <?php if ($equipo['destino']): ?><div><dt>Destino</dt><dd><?= e($destinos[$equipo['destino']] ?? $equipo['destino']) ?><?= $equipo['salida'] ? ' · salió: ' . e($equipo['salida']) : '' ?></dd></div><?php endif; ?>
      <?php if ($equipo['pedido']): ?><div><dt><?= $equipo['acta'] ? 'Entregado a' : 'Va a' ?></dt><dd><?= e($equipo['pedido']) ?>, <?= e($equipo['pedido_comuna']) ?><?php if ($equipo['acta']): ?> · acta <a class="codigo" href="<?= e(acta_url($equipo['acta'])) ?>"><?= e($equipo['acta']) ?></a><?php endif; ?></dd></div>
      <?php elseif ($equipo['elegido']): ?><div><dt>Quien lo donó quiere ayudar a</dt><dd><?= e($equipo['elegido']) ?></dd></div><?php endif; ?>
      <?php if ($pasaporte = pasaporte_de_equipo($id)): ?>
      <div><dt>Pasaporte digital</dt><dd><a class="codigo" href="<?= e(pasaporte_url($pasaporte['codigo'])) ?>"><?= e($pasaporte['codigo']) ?></a> · <?= $pasaporte['emitido_en'] ? 'firmado el ' . e(fecha_cl($pasaporte['emitido_en'])) : 'etiqueta impresa, se firma al salir' ?></dd></div>
      <?php endif; ?>
    </dl>

    <h3>Dueño</h3>
    <?php if (!$equipo['usuario_id']): ?>
    <p>Donación anónima: no tiene dueño registrado.</p>
    <?php elseif ($ve_dueno): ?>
    <dl class="ficha">
      <div><dt><?= $equipo['dueno_tipo'] === 'empresa' ? 'Empresa' : 'Persona' ?></dt><dd><?= e($equipo['dueno_tipo'] === 'empresa' ? $equipo['razon_social'] : trim($equipo['nombres'] . ' ' . $equipo['apellidos'])) ?></dd></div>
      <?php if ($equipo['dueno_tipo'] === 'empresa'): ?><div><dt>RUT</dt><dd><?= e(rut_formatear((string) $equipo['rut'])) ?></dd></div><?php endif; ?>
      <div><dt>Correo</dt><dd><?= e($equipo['correo']) ?></dd></div>
    </dl>
    <?php else: ?>
    <p>Cuenta de <?= $equipo['dueno_tipo'] === 'empresa' ? 'empresa' : 'persona' ?>. Los datos del dueño los ven el supervisor y el administrador.</p>
    <?php endif; ?>
  </section>

  <section class="tarjeta" aria-labelledby="historial-titulo">
    <h2 id="historial-titulo">Historial de estados</h2>
    <ol class="historial">
      <?php foreach ($historial as $h): ?>
      <li>
        <time datetime="<?= e(date('c', strtotime($h['creado_en']))) ?>"><?= e(fecha_hora_cl($h['creado_en'])) ?></time>
        <div><?= vista_estado_interno($h['estado_nuevo']) ?>
          <small><?= $h['trabajador'] ? e(nombre_corto($h['trabajador'])) . ' (' . e(ROLES_INTERNOS[$h['rol']] ?? '') . ')' : ($h['usuario_id'] ? 'El dueño' : 'Sistema') ?></small></div>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
</div>

<?php vista_interno_cerrar();
