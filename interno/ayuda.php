<?php
// -- Guía de mi rol: qué le toca a cada trabajador.
/**
 * Guía del rol: cómo viaja un equipo por RenuevaTI, qué le toca a cada rol y
 * cómo se usa cada pantalla. Pensada para que un trabajador nuevo aprenda solo.
 * Los textos de las pantallas salen de app/config/ayuda_interna.php.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('trabajador');
$rol = $actor['rol'];
$nombres_rol = ['operario' => 'del operario', 'tecnico' => 'del técnico', 'supervisor' => 'del supervisor', 'administrador' => 'del administrador'];

$umbral = (int) parametro('umbral_empresa', '20');

// Recorrido de un equipo: [estado, rol que actúa, qué se hace, pantalla]
$recorrido = [
    ['declarado', 'usuario', 'El dueño declara el equipo en la web y, en un punto de acopio, le vincula un sticker y lo deja en el tacho.', ''],
    ['declarado', 'administrador', "Si es una empresa con {$umbral} equipos o más, se programa el retiro en su dirección y se confirma cuando pasa el camión.", 'admin/logistica.php'],
    ['en_punto_acopio', 'administrador', 'Se programa el retiro del punto de acopio y se confirma el día que pasa el camión.', 'admin/logistica.php'],
    ['en_traslado', 'operario', 'Al bajar del camión, se lee el sticker y se anotan la serie y el peso.', 'operario/recepcion.php'],
    ['recibido', 'operario', 'Se confirma la categoría del equipo.', 'operario/pendientes.php'],
    ['retenido', 'supervisor', 'Si coincide con un reporte o algo no calza, se decide si se entrega a la policía o se libera.', 'supervisor/retenidos.php'],
    ['por_diagnosticar', 'tecnico', 'Se revisa el equipo y se registra el diagnóstico.', 'tecnico/cola.php'],
    ['por_borrar', 'tecnico', 'Se borran los datos. Con el borrado completo se emite el certificado.', 'tecnico/cola.php'],
    ['por_definir_destino', 'tecnico', 'Se elige el destino y, si corresponde, los puntos del dueño.', 'tecnico/cola.php'],
    ['esperando_aprobacion', 'supervisor', 'Si el ajuste de puntos o el precio son altos, se aprueba o se rechaza.', 'supervisor/aprobaciones.php'],
    ['con_destino', 'tecnico', 'Se marca la salida cuando el equipo deja el local.', 'tecnico/cola.php'],
    ['finalizado', '', 'Fin del recorrido. El dueño ve el destino y descarga su certificado.', ''],
];
$quien = ['usuario' => 'Dueño', 'operario' => 'Operario', 'tecnico' => 'Técnico', 'supervisor' => 'Supervisor', 'administrador' => 'Administrador', '' => 'Nadie'];

// Pantallas de este rol (el administrador ve las suyas).
$pantallas = array_filter(ayuda_interna(), fn ($a) => in_array($rol, $a['roles'], true) && (llaves_activas() || $a['ruta'] !== 'interno/llaves.php'));
uasort($pantallas, fn ($a, $b) => ($a['roles'][0] !== $rol) <=> ($b['roles'][0] !== $rol));   // primero las propias del rol

vista_interno_abrir(['titulo' => 'Guía de mi rol', 'activa' => 'ayuda']);
?>

<div class="titulo-pagina">
  <h1>Guía <?= e($nombres_rol[$rol] ?? 'del rol') ?></h1>
</div>

<div class="plegables">
<details class="plegable">
  <summary><h2>Cómo viaja un equipo por RenuevaTI</h2> <small>Las filas marcadas son tu parte</small></summary>
  <div class="plegable__cuerpo">
  <div class="tabla-caja">
    <table class="tabla tabla--densa tabla--fichas recorrido-interno">
      <thead><tr><th scope="col">Estado</th><th scope="col">Quién actúa</th><th scope="col">Qué se hace</th><th scope="col">Dónde</th></tr></thead>
      <tbody>
        <?php foreach ($recorrido as [$estado, $rol_paso, $que, $ruta]): $mia = $rol_paso === $rol; ?>
        <tr<?= $mia ? ' class="recorrido-interno__mia"' : '' ?>>
          <td><?= vista_estado_interno($estado) ?></td>
          <td data-etiqueta="Quién actúa"><?= $mia ? '<strong>Tú</strong>' : e($quien[$rol_paso]) ?></td>
          <td data-etiqueta="Qué se hace"><?= e($que) ?></td>
          <?php if ($ruta && $mia): ?><td data-etiqueta="Dónde"><a href="<?= e(url($ruta)) ?>">Abrir la pantalla</a></td><?php else: ?><td class="recorrido-interno__vacia"></td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </div>
</details>
<details class="plegable">
  <summary><h2>Para todos los roles</h2></summary>
  <div class="plegable__cuerpo">
  <ul class="ayuda-pantalla__notas">
    <li><span>Con el buscador de arriba encuentras cualquier equipo por su sticker, su serie o el RUT de una empresa.</span></li>
    <li><span>Tu sesión se cierra sola tras <?= (int) config('seguridad.sesion_interna_min') ?> minutos sin uso. Al volver a ingresar te pedimos un código que llega a tu correo de trabajo.</span></li>
    <li><span>Cada acción queda registrada con tu nombre en el registro de actividad, que nadie puede editar ni borrar.</span></li>
    <li><span>Los datos del dueño (nombre completo, correo, RUT) solo los ven el supervisor y el administrador. Nunca le digas a un dueño que su equipo coincidió con un reporte.</span></li>
  </ul>
  </div>
</details>
</div>

<h2 class="titulo-seccion">Tus pantallas</h2>
<div class="plegables">
  <?php foreach ($pantallas as $a): ?>
  <details class="plegable">
    <summary><h3><?= e($a['titulo']) ?></h3> <small><?= e($a['para']) ?></small></summary>
    <div class="plegable__cuerpo ayuda-rol">
      <?= vista_ayuda_contenido(array_merge(ayuda_escapada($a), ['para' => ''])) ?>
      <?php if ($a['ruta'] && !str_contains($a['ruta'], 'equipo.php')): ?><p><a href="<?= e(url($a['ruta'])) ?>">Abrir la pantalla</a></p><?php endif; ?>
    </div>
  </details>
  <?php endforeach; ?>
</div>

<?php vista_interno_cerrar();
