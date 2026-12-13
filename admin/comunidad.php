<?php
// -- El administrador revisa y publica los pedidos de la comunidad.
/**
 * Ayuda a la comunidad, para el administrador: revisar los pedidos que confirmaron su correo, publicarlos o no,
 * ver cómo avanzan, cerrarlos y moderar los mensajes que dejan las organizaciones.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$plazo = (int) parametro('plazo_empresas_h', '72');
$errores = [];
$con_error = 0;

if (es_post()) {
    csrf_verificar();
    $id = (int) ($_POST['id'] ?? 0);
    switch (entrada('accion')) {
        case 'publicar':
        case 'rechazar':
            $publicar = entrada('accion') === 'publicar';
            $errores = pedido_decidir($id, $publicar, ['motivo' => mb_substr(entrada('motivo'), 0, 1200), 'razon' => mb_substr(entrada('razon'), 0, 400), 'items' => (array) ($_POST['items'] ?? [])], $actor);
            if (!$errores) {
                aviso('exito', $publicar ? 'Pedido publicado. Ya aparece en la página de la comunidad y le avisamos a la organización.' : 'Pedido no publicado. Le enviamos el motivo a la organización.');
                redirigir('admin/comunidad.php');
            }
            $con_error = $id;
            break;

        case 'cerrar':
            $error = pedido_cerrar($id, mb_substr(entrada('razon'), 0, 400), $actor);
            aviso($error ? 'error' : 'exito', $error ?? 'Pedido cerrado. Le avisamos a la organización y sus equipos en preparación quedan para otros pedidos.');
            redirigir('admin/comunidad.php');

        case 'reenviar':
            $p = pedido_por_id($id);
            if ($p && $p['estado'] !== 'sin_confirmar') {
                pedido_enviar_seguimiento($p);
                actividad('reenvio_seguimiento', 'pedido', $id);
                aviso('exito', 'Reenviamos el enlace de seguimiento al correo de ' . $p['organizacion'] . '.');
            }
            redirigir('admin/comunidad.php');

        case 'ocultar':
        case 'mostrar':
            $mostrar = entrada('accion') === 'mostrar';
            acta_mensaje_mostrar((int) ($_POST['acta'] ?? 0), $mostrar, $actor);
            aviso('exito', $mostrar ? 'El mensaje vuelve a verse.' : 'El mensaje ya no se ve en el sitio.');
            redirigir('admin/comunidad.php#mensajes-titulo');
    }
}

$pendientes = pedidos_lista(['pendiente']);
$abiertos = pedidos_lista(['publicado']);
$terminados = pedidos_lista(['completo', 'cerrado', 'rechazado'], 40);
$sin_confirmar = (int) bd_valor("SELECT COUNT(*) FROM pedido WHERE estado = 'sin_confirmar'");
$mensajes = bd_filas('SELECT a.id, a.codigo, a.organizacion, a.recibida_en, a.mensaje, a.mensaje_oculto FROM acta a WHERE a.mensaje IS NOT NULL ORDER BY a.recibida_en DESC LIMIT 20');
$cifras = comunidad_cifras();
$categorias = pedido_categorias();

vista_interno_abrir(['titulo' => 'Ayuda a la comunidad', 'activa' => 'comunidad']);
?>

<div class="titulo-pagina">
  <h1>Ayuda a la comunidad</h1>
  <p><a href="<?= e(url('comunidad.php')) ?>">Ver la página pública</a>: <?= numero_cl($cifras['equipos']) ?> equipos entregados, que usan <?= numero_cl($cifras['personas']) ?> personas.</p>
</div>

<?= vista_ayuda_interna('adm-comunidad') ?>

<section class="tarjeta" aria-labelledby="revisar-titulo">
  <h2 id="revisar-titulo">Por revisar</h2>
  <?php if (!$pendientes): ?>
  <p class="tabla__vacia">No hay pedidos esperando revisión.<?= $sin_confirmar ? ' ' . ($sin_confirmar === 1 ? 'Hay 1 que todavía no confirma su correo.' : 'Hay ' . $sin_confirmar . ' que todavía no confirman su correo.') : '' ?></p>
  <?php else: ?>
  <ul class="solicitudes">
    <?php foreach ($pendientes as $p): $aqui = $con_error === (int) $p['id']; $horas = (int) floor((time() - strtotime($p['confirmado_en'])) / 3600); ?>
    <li>
      <div class="solicitudes__datos">
        <h3><?= e($p['organizacion']) ?> <span class="estado estado--<?= $horas >= $plazo ? 'error' : 'alerta' ?>"><?= $horas ?> h<?= $horas >= $plazo ? ' · fuera de plazo' : '' ?></span></h3>
        <p class="solicitudes__pedido"><?= e(mb_strtoupper(mb_substr(pedido_resumen((int) $p['id']), 0, 1)) . mb_substr(pedido_resumen((int) $p['id']), 1)) ?> para <?= $p['personas'] == 1 ? '1 persona' : numero_cl($p['personas']) . ' personas' ?></p>
        <dl class="ficha">
          <div><dt>Qué es</dt><dd><?= e(PEDIDO_TIPOS[$p['tipo']][0]) ?></dd></div>
          <div><dt>RUT</dt><dd><span class="codigo"><?= e(rut_formatear($p['rut'])) ?></span></dd></div>
          <div><dt>Dirección</dt><dd><?= e($p['direccion']) ?>, <?= e($p['comuna']) ?></dd></div>
          <div><dt>Responde</dt><dd><?= e($p['contacto']) ?><br><small><?= e($p['correo']) ?> · correo confirmado</small></dd></div>
          <div><dt>Confirmó</dt><dd><?= e(fecha_hora_cl($p['confirmado_en'])) ?></dd></div>
        </dl>
      </div>
      <div class="solicitudes__decision">
        <?php if ($aqui && isset($errores['general'])): ?><?= vista_aviso('error', e($errores['general'])) ?><?php endif; ?>
        <form class="formulario" method="post" action="<?= e(url('admin/comunidad.php')) ?>" novalidate>
          <?= csrf_campo() ?>
          <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
          <div class="campo<?= $aqui && isset($errores['motivo']) ? ' campo--error' : '' ?>">
            <label for="motivo-<?= (int) $p['id'] ?>">Texto que se publica</label>
            <textarea id="motivo-<?= (int) $p['id'] ?>" name="motivo" rows="5" maxlength="<?= PEDIDO_MOTIVO_MAX ?>"><?= e($aqui ? entrada('motivo') : $p['motivo']) ?></textarea>
            <?php if ($aqui && isset($errores['motivo'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['motivo']) ?></p><?php endif; ?>
          </div>
          <fieldset class="grupo cantidades">
            <legend>Cantidades que se publican</legend>
            <?php $pide = array_column($p['items'], 'cantidad', 'categoria_id'); foreach ($categorias as $c): $valor = $aqui ? ($_POST['items'][$c['id']] ?? '') : ($pide[(int) $c['id']] ?? ''); ?>
            <label><span><?= e(categoria_plural($c['nombre'])) ?></span><input class="campo-chico campo-chico--corto" type="number" name="items[<?= (int) $c['id'] ?>]" min="0" max="<?= pedido_maximo() ?>" value="<?= e(is_string($valor) ? $valor : (string) $valor) ?>" placeholder="0"></label>
            <?php endforeach; ?>
            <?php if ($aqui && isset($errores['items'])): ?><p class="campo__error"><?= icono('exclamation-circle-fill') ?> <?= e($errores['items']) ?></p><?php endif; ?>
          </fieldset>
          <button class="boton boton--chico" type="submit" name="accion" value="publicar"><?= icono('megaphone') ?> Publicar el pedido</button>
        </form>
        <details<?= $aqui && isset($errores['razon']) ? ' open' : '' ?>>
          <summary>No publicar</summary>
          <form class="formulario" method="post" action="<?= e(url('admin/comunidad.php')) ?>" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <?= vista_campo(['nombre' => 'razon', 'etiqueta' => 'Por qué', 'valor' => $aqui ? entrada('razon') : '', 'error' => $aqui ? ($errores['razon'] ?? null) : null,
                'ayuda' => 'Se le envía a la organización.', 'atributos' => ['id' => 'razon-' . (int) $p['id'], 'maxlength' => 255, 'autocomplete' => 'off']]) ?>
            <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="rechazar">No publicar</button>
          </form>
        </details>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if ($pendientes): ?><p class="nota-chica">Comprueba fuera del sistema que la organización exista y quita del texto lo que no deba ser público. Plazo: <?= $plazo ?> horas.</p><?php endif; ?>
</section>

<section class="tarjeta" aria-labelledby="abiertos-titulo">
  <h2 id="abiertos-titulo">Abiertos</h2>
  <?php if (!$abiertos): ?>
  <p class="tabla__vacia">No hay pedidos publicados.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--fichas">
      <thead><tr><th scope="col">Organización</th><th scope="col">Avance</th><th scope="col">Fondo en puntos</th><th scope="col">Publicado</th><th scope="col">Acciones</th></tr></thead>
      <tbody>
        <?php foreach ($abiertos as $p): $fondo = fondo_pedido((int) $p['id']); ?>
        <tr>
          <td class="tabla__principal"><a href="<?= e(url('comunidad.php?pedido=' . (int) $p['id'])) ?>"><?= e($p['organizacion']) ?></a><small><?= e($p['comuna']) ?> · <?= numero_cl($p['personas']) ?> personas · responde <?= e($p['contacto']) ?></small></td>
          <td data-etiqueta="Avance"><?= vista_avance_total($p) ?><small><?= ($f = pedido_faltan($p)) !== '' ? 'Faltan ' . e($f) : 'Todo en preparación' ?></small></td>
          <td class="sin-corte" data-etiqueta="Fondo">$<?= numero_cl($fondo['saldo']) ?><small> de $<?= numero_cl($fondo['aportado']) ?></small></td>
          <td class="sin-corte" data-etiqueta="Publicado"><?= e(fecha_cl($p['decidido_en'])) ?></td>
          <td>
            <div class="acciones acciones--columna">
              <form method="post" action="<?= e(url('admin/comunidad.php')) ?>"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="boton boton--secundario boton--chico" type="submit" name="accion" value="reenviar">Reenviar enlace<span class="solo-lectores"> a <?= e($p['organizacion']) ?></span></button></form>
              <details class="cambiar-fecha">
                <summary>Cerrar</summary>
                <form method="post" action="<?= e(url('admin/comunidad.php')) ?>">
                  <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <label class="solo-lectores" for="cerrar-<?= (int) $p['id'] ?>">Por qué se cierra el pedido de <?= e($p['organizacion']) ?></label>
                  <input class="campo-chico" type="text" id="cerrar-<?= (int) $p['id'] ?>" name="razon" maxlength="255" placeholder="Por qué se cierra" required>
                  <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="cerrar">Cerrar el pedido</button>
                </form>
              </details>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <p class="nota-chica">Lo que sobró de pedidos que ya terminaron: $<?= numero_cl(fondo_comun()) ?>. Se usa solo, cuando el fondo de un pedido no alcanza para una reparación.</p>
</section>

<div class="plegables">
<?php if ($mensajes): ?>
<details class="plegable">
  <summary><h2>Mensajes de las organizaciones</h2> <small><?= count($mensajes) ?></small></summary>
  <div class="plegable__cuerpo" id="mensajes-titulo">
  <p>Se publican al confirmar una entrega. Si uno no corresponde, ocúltalo.</p>
  <ul class="mensajes-comunidad">
    <?php foreach ($mensajes as $m): ?>
    <li<?= $m['mensaje_oculto'] ? ' class="oculto"' : '' ?>>
      <div><p><?= e($m['mensaje']) ?></p><small><?= e($m['organizacion']) ?> · <a class="codigo" href="<?= e(acta_url($m['codigo'])) ?>"><?= e($m['codigo']) ?></a> · <?= e(fecha_hora_cl($m['recibida_en'])) ?><?= $m['mensaje_oculto'] ? ' · oculto' : '' ?></small></div>
      <form method="post" action="<?= e(url('admin/comunidad.php')) ?>"><?= csrf_campo() ?><input type="hidden" name="acta" value="<?= (int) $m['id'] ?>">
        <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="<?= $m['mensaje_oculto'] ? 'mostrar' : 'ocultar' ?>"><?= $m['mensaje_oculto'] ? 'Volver a mostrar' : 'Ocultar' ?></button></form>
    </li>
    <?php endforeach; ?>
  </ul>
  </div>
</details>
<?php endif; ?>
<details class="plegable">
  <summary><h2>Terminados</h2> <small><?= count($terminados) ?></small></summary>
  <div class="plegable__cuerpo">
  <?php if (!$terminados): ?>
  <p class="tabla__vacia">Todavía no termina ningún pedido.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Organización</th><th scope="col">Estado</th><th scope="col">Recibió</th><th scope="col">Fecha</th><th scope="col">Revisó</th></tr></thead>
      <tbody>
        <?php foreach ($terminados as $p): ?>
        <tr>
          <td class="tabla__principal"><?php if ($p['estado'] === 'completo'): ?><a href="<?= e(url('comunidad.php?pedido=' . (int) $p['id'])) ?>"><?= e($p['organizacion']) ?></a><?php else: ?><?= e($p['organizacion']) ?><?php endif; ?><small><?= e($p['comuna']) ?></small></td>
          <td><?= vista_pedido_estado($p['estado']) ?><?php if ($p['motivo_decision']): ?><br><small><?= e($p['motivo_decision']) ?></small><?php endif; ?></td>
          <td data-etiqueta="Recibió"><?= (int) $p['entregados'] ?> de <?= (int) $p['pide'] ?></td>
          <td data-etiqueta="Fecha"><?= e(fecha_cl($p['terminado_en'] ?? $p['decidido_en'])) ?></td>
          <td data-etiqueta="Revisó"><?= $p['decidido_por_nombre'] ? e(nombre_corto($p['decidido_por_nombre'])) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  </div>
</details>
</div>

<?php vista_interno_cerrar();
