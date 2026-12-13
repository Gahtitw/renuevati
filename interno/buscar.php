<?php
// -- Buscador de equipos por sticker, serie o RUT.
/**
 * Buscar un equipo por sticker, serie o RUT de la empresa (RF-69).
 * Disponible para todos los trabajadores.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador');
$q = mb_substr(entrada('q'), 0, 60);
$resultados = [];
$criterio = '';

if ($q !== '') {
    $base = "SELECT q.id, q.marca_modelo, q.estado, q.serie_declarada, q.serie_leida, q.creado_en, cat.nombre AS categoria,
                    s.codigo AS sticker, en.codigo AS entrega, e.razon_social
               FROM equipo q
               JOIN entrega en ON en.id = q.entrega_id
               JOIN categoria cat ON cat.id = q.categoria_id
               LEFT JOIN sticker s ON s.id = q.sticker_id
               LEFT JOIN empresa e ON e.usuario_id = en.usuario_id";

    $sticker = sticker_codigo_normalizar($q);
    $rut = rut_valido($q) ? rut_normalizar($q) : '';
    $serie = strtoupper(preg_replace('/\s+/', '', $q) ?? '');

    if ($sticker !== '') {
        $criterio = 'sticker ' . $sticker;
        $resultados = bd_filas($base . ' WHERE s.codigo = ? LIMIT 50', [$sticker]);
    }
    if (!$resultados && $rut !== '') {
        $criterio = 'RUT ' . rut_formatear($rut);
        $resultados = bd_filas($base . ' WHERE e.rut = ? ORDER BY q.id DESC LIMIT 100', [$rut]);
    }
    if (!$resultados && preg_match('/^[A-Z0-9\-\/]{3,40}$/', $serie)) {
        $criterio = 'serie ' . $serie;
        $comodin = addcslashes($serie, '%_\\') . '%';
        $resultados = bd_filas($base . ' WHERE q.serie_leida LIKE ? OR q.serie_declarada LIKE ? ORDER BY q.id DESC LIMIT 50', [$comodin, $comodin]);
    }
    // Un solo resultado: se va directo a su ficha.
    if (count($resultados) === 1) {
        redirigir('interno/equipo.php?id=' . (int) $resultados[0]['id']);
    }
}

vista_interno_abrir(['titulo' => 'Buscar equipo', 'busqueda' => $q]);
?>

<div class="titulo-pagina">
  <h1>Buscar equipo</h1>
</div>

<?php if ($q === ''): ?>
<p class="vacio">Escribe arriba el código del sticker (RTI-ST-XXXXXXXX), el número de serie o IMEI, o el RUT de una empresa.</p>

<?php elseif (!$resultados): ?>
<p class="vacio">No encontramos equipos para “<?= e($q) ?>”. Revisa que el código esté completo: los stickers no usan 0, O, 1 ni I.</p>

<?php else: ?>
<section class="tarjeta">
  <h2><?= count($resultados) ?> equipos para <?= e($criterio) ?></h2>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Equipo</th><th scope="col">Sticker</th><th scope="col">Serie</th><th scope="col">Estado</th><th scope="col">Declarado</th><th scope="col"><span class="solo-lectores">Acciones</span></th></tr></thead>
      <tbody>
        <?php foreach ($resultados as $r): ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('interno/equipo.php?id=' . (int) $r['id'])) ?>"><?= e($r['marca_modelo'] ?: $r['categoria']) ?></a><small><?= e($r['categoria']) ?><?= $r['razon_social'] ? ', ' . e($r['razon_social']) : '' ?></small></td>
          <td data-etiqueta="Sticker"><?= $r['sticker'] ? '<span class="codigo">' . e($r['sticker']) . '</span>' : 'Sin sticker' ?></td>
          <td data-etiqueta="Serie"><?= ($r['serie_leida'] ?: $r['serie_declarada']) ? '<span class="codigo">' . e($r['serie_leida'] ?: $r['serie_declarada']) . '</span>' : 'No registrada' ?></td>
          <td><?= vista_estado_interno($r['estado']) ?></td>
          <td data-etiqueta="Declarado"><?= e(fecha_cl($r['creado_en'])) ?></td>
          <td class="tabla__acciones"><a href="<?= e(url('interno/equipo.php?id=' . (int) $r['id'])) ?>">Ver ficha</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php vista_interno_cerrar();
