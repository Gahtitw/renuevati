<?php
// -- Pantalla que dice «revisa tu correo» después de crear la cuenta.
/**
 * Paso siguiente a crear la cuenta: pedirle a la persona que confirme su correo (RF-03).
 */
require __DIR__ . '/../app/nucleo/arranque.php';

sin_cache();
$correo = $_SESSION['registro_correo'] ?? null;
$tipo = $_SESSION['registro_tipo'] ?? 'persona';
if (!$correo) {
    redirigir('cuenta/crear.php');
}
$horas = (int) config('seguridad.confirmar_horas');

vista_cabecera(['titulo' => 'Revisa tu correo', 'indexar' => false]);
?>

<div class="contenedor">
  <section class="mensaje">
    <span class="mensaje__icono"><?= icono('envelope-check') ?></span>
    <h1>Revisa tu correo</h1>
    <p class="bajada">Enviamos un enlace de confirmación a <strong><?= e($correo) ?></strong>. La cuenta se activa cuando lo abras.</p>
    <ol>
      <li>Abre el correo de RenuevaTI. Si no lo ves, revisa la carpeta de spam.</li>
      <li>Presiona “Confirmar mi correo”. El enlace vence en <?= $horas ?> horas.</li>
      <?php if ($tipo === 'empresa'): ?>
      <li>Revisaremos tu empresa y te responderemos por correo en un plazo de <?= (int) parametro('plazo_empresas_h', '72') ?> horas. Mientras tanto ya puedes ingresar: tu panel te muestra cada paso.</li>
      <?php else: ?>
      <li>Ingresa con tu correo y tu contraseña. Tu panel te guía paso a paso para entregar tu primer equipo.</li>
      <?php endif; ?>
    </ol>
    <div class="fila-botones">
      <a class="boton boton--secundario" href="<?= e(url('cuenta/reenviar.php')) ?>">No me llegó el correo</a>
      <a class="boton boton--texto" href="<?= e(url('index.php')) ?>">Volver al inicio</a>
    </div>
    <?= vista_nota_correo() ?>
  </section>
</div>

<?php vista_pie(['bot' => false]);
