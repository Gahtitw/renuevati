<?php
// -- Aprobar o rechazar las empresas nuevas.
/**
 * A07 · Empresas (CU-36, RF-64).
 * Aprobar o rechazar las empresas que confirmaron su correo, dentro del plazo
 * de respuesta. El rechazo lleva un motivo que se envía por correo.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador', ['administrador']);
$plazo = (int) parametro('plazo_empresas_h', '72');
$error = null;
$error_id = 0;

if (es_post()) {
    csrf_verificar();
    $id = (int) ($_POST['id'] ?? 0);
    $aprobar = entrada('accion') === 'aprobar';
    $error = empresa_decidir($id, $aprobar, entrada('motivo'), $actor);
    if ($error === null) {
        aviso('exito', $aprobar ? 'Empresa aprobada. Ya puede declarar equipos y le avisamos por correo.' : 'Empresa rechazada. Le enviamos el motivo por correo.');
        redirigir('admin/empresas.php');
    }
    $error_id = $id;
}

$pendientes = empresas_pendientes();
$decididas = empresas_decididas();

vista_interno_abrir(['titulo' => 'Empresas', 'activa' => 'empresas']);
?>

<div class="titulo-pagina">
  <h1>Empresas</h1>
</div>

<?= vista_ayuda_interna('adm-empresas') ?>

<?php if ($error): ?><?= vista_aviso('error', e($error)) ?><?php endif; ?>

<section class="tarjeta" aria-labelledby="pendientes-titulo">
  <h2 id="pendientes-titulo">Pendientes de revisión</h2>
  <?php if (!$pendientes): ?>
  <p class="tabla__vacia">No hay empresas esperando revisión.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--fichas">
      <thead><tr><th scope="col">Razón social</th><th scope="col">RUT</th><th scope="col">Contacto</th><th scope="col">Confirmó su correo</th><th scope="col">Esperando</th><th scope="col">Decisión</th></tr></thead>
      <tbody>
        <?php foreach ($pendientes as $p): $horas = (int) $p['horas']; ?>
        <tr>
          <td class="tabla__principal"><?= e($p['razon_social']) ?><small><?= e($p['direccion_retiro']) ?></small></td>
          <td data-etiqueta="RUT"><span class="codigo"><?= e(rut_formatear($p['rut'])) ?></span></td>
          <td data-etiqueta="Contacto"><?= e($p['contacto']) ?><br><small><?= e($p['correo']) ?></small></td>
          <td data-etiqueta="Confirmó su correo"><?= e(fecha_hora_cl($p['correo_confirmado_en'] ?? $p['creado_en'])) ?></td>
          <td><span class="estado estado--<?= $horas >= $plazo ? 'error' : 'alerta' ?>"><?= $horas ?> h<?= $horas >= $plazo ? ' · fuera de plazo' : '' ?></span></td>
          <td>
            <form class="acciones" method="post" action="<?= e(url('admin/empresas.php')) ?>">
              <?= csrf_campo() ?>
              <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <label class="solo-lectores" for="motivo-<?= (int) $p['id'] ?>">Motivo del rechazo de <?= e($p['razon_social']) ?></label>
              <input class="campo-chico" type="text" id="motivo-<?= (int) $p['id'] ?>" name="motivo" maxlength="255" placeholder="Motivo si rechazas"
                     value="<?= $error_id === (int) $p['id'] ? e(entrada('motivo')) : '' ?>">
              <button class="boton boton--chico" type="submit" name="accion" value="aprobar">Aprobar</button>
              <button class="boton boton--secundario boton--chico" type="submit" name="accion" value="rechazar">Rechazar</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <p class="nota-chica">Revisa el RUT fuera del sistema (por ejemplo, en el sitio del SII). Plazo de respuesta: <?= $plazo ?> horas. Solo aparecen las empresas que ya confirmaron su correo. El motivo del rechazo se envía a la empresa.</p>
</section>

<section class="tarjeta" aria-labelledby="decididas-titulo">
  <h2 id="decididas-titulo">Empresas revisadas</h2>
  <?php if (!$decididas): ?>
  <p class="tabla__vacia">Todavía no hay empresas aprobadas ni rechazadas.</p>
  <?php else: ?>
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas">
      <thead><tr><th scope="col">Razón social</th><th scope="col">RUT</th><th scope="col">Estado</th><th scope="col">Equipos recibidos</th><th scope="col">Aparece en la web</th></tr></thead>
      <tbody>
        <?php foreach ($decididas as $d): ?>
        <tr>
          <td class="tabla__principal"><?= e($d['razon_social']) ?><small><?= e($d['correo']) ?></small></td>
          <td data-etiqueta="RUT"><span class="codigo"><?= e(rut_formatear($d['rut'])) ?></span></td>
          <td><?= $d['estado'] === 'activa' ? '<span class="estado estado--ok">Aprobada</span>' : '<span class="estado estado--error">Rechazada</span>' ?>
            <?php if ($d['motivo_rechazo']): ?><br><small><?= e($d['motivo_rechazo']) ?></small><?php endif; ?></td>
          <td data-etiqueta="Equipos recibidos"><?= (int) $d['equipos'] ?></td>
          <td data-etiqueta="Aparece en la web"><?= $d['aparece_en_lista'] ? 'Sí' : 'No' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<?php vista_interno_cerrar();
