<?php
/**
 * Footer de la aplicación.
 * Cierra el <main> y el layout según el tipo de sesión.
 */

$es_trabajador = trabajador_logueado();
$es_usuario    = !$es_trabajador && usuario_logueado();
$sin_layout    = $sin_layout ?? false;
$anio          = date('Y');
?>

    </main><!-- /contenido-principal -->

    <footer>
      <span>RenuevaTI &copy; <?= $anio ?> · Región Metropolitana, Chile</span>
      <span>
        <a href="<?= BASE_URL ?>/publico/verificar.php">Verificar certificado</a>
      </span>
    </footer>

  </div><!-- /.contenido -->
</div><!-- /.layout -->

<?php if (!$sin_layout): ?>
<div id="sidebar-overlay" class="sidebar-overlay" onclick="cerrarSidebar()"></div>
<?php endif; ?>

<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
