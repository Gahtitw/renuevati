<?php
require_once __DIR__ . '/../config/bootstrap.php';

if (usuario_logueado() || trabajador_logueado()) {
    redirigir(BASE_URL . '/publico/index.php');
}

$errores = [];
$datos   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $tipo            = $_POST['tipo']            ?? 'persona';
    $correo          = trim($_POST['correo']     ?? '');
    $contrasena      = $_POST['contrasena']      ?? '';
    $confirmar       = $_POST['confirmar']       ?? '';
    $nombres         = trim($_POST['nombres']    ?? '');
    $apellidos       = trim($_POST['apellidos']  ?? '');
    $acepto_politica = !empty($_POST['acepto_politica']);

    // Empresa
    $razon_social    = trim($_POST['razon_social']    ?? '');
    $rut             = trim($_POST['rut']              ?? '');
    $dir_retiro      = trim($_POST['dir_retiro']       ?? '');

    $datos = compact('tipo','correo','nombres','apellidos','razon_social','rut','dir_retiro');

    // Validaciones comunes
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'El correo electrónico no es válido.';
    }
    if (strlen($contrasena) < 8) {
        $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
    }
    if ($contrasena !== $confirmar) {
        $errores[] = 'Las contraseñas no coinciden.';
    }
    if (!$nombres) {
        $errores[] = 'El nombre es obligatorio.';
    }
    if (!$acepto_politica) {
        $errores[] = 'Debes aceptar la política de privacidad.';
    }

    // Validaciones persona
    if ($tipo === 'persona' && !$apellidos) {
        $errores[] = 'Los apellidos son obligatorios.';
    }

    // Validaciones empresa
    if ($tipo === 'empresa') {
        if (!$razon_social) {
            $errores[] = 'La razón social es obligatoria.';
        }
        if (!$rut) {
            $errores[] = 'El RUT es obligatorio.';
        } elseif (!validar_rut($rut)) {
            $errores[] = 'El RUT no es válido. Verifica el dígito verificador.';
        }
        if (!$dir_retiro) {
            $errores[] = 'La dirección de retiro es obligatoria.';
        }
    }

    // Verificar que el correo no esté ya registrado
    if (!$errores) {
        $existe = $pdo->prepare("SELECT id FROM usuario WHERE correo = ?");
        $existe->execute([$correo]);
        if ($existe->fetchColumn()) {
            $errores[] = 'Ese correo ya está registrado. ¿Querés <a href="' . BASE_URL . '/cuentas/login.php">ingresar</a>?';
        }
    }

    if (!$errores) {
        $hash = password_hash($contrasena, PASSWORD_ARGON2ID);

        $pdo->beginTransaction();
        try {
            // Estado inicial: sin_confirmar (persona y empresa) hasta confirmar el correo.
            // Tras confirmar: persona → activa, empresa → pendiente (RF-04).
            $pdo->prepare("
                INSERT INTO usuario (tipo, nombres, apellidos, correo, hash_contrasena,
                                     estado, acepto_politica_en)
                VALUES (?, ?, ?, ?, ?, 'sin_confirmar', NOW())
            ")->execute([
                $tipo,
                $nombres,
                $tipo === 'persona' ? $apellidos : null,
                $correo,
                $hash,
            ]);
            $usuario_id = (int) $pdo->lastInsertId();

            // Si es empresa, guardar datos extra
            if ($tipo === 'empresa') {
                $pdo->prepare("
                    INSERT INTO empresa (usuario_id, razon_social, rut, direccion_retiro)
                    VALUES (?, ?, ?, ?)
                ")->execute([$usuario_id, $razon_social, formatear_rut($rut), $dir_retiro]);
            }

            // Crear token de confirmación (válido 24 horas)
            $token_raw  = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token_raw);
            $vence_en   = date('Y-m-d H:i:s', strtotime('+24 hours'));
            $pdo->prepare("
                INSERT INTO token (tipo, usuario_id, token_hash, vence_en)
                VALUES ('confirmar_correo', ?, ?, ?)
            ")->execute([$usuario_id, $token_hash, $vence_en]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        // "Enviar" correo (en desarrollo: guardar en log y mostrar en pantalla)
        $link = BASE_URL . '/cuentas/confirmar.php?token=' . $token_raw;
        correo_dev(
            $correo,
            'Confirma tu cuenta en RenuevaTI',
            "Hola {$nombres},\n\nConfirma tu cuenta haciendo clic en el siguiente enlace:\n{$link}\n\nEste enlace vence en 24 horas."
        );

        registrar_actividad($pdo, 'usuario', $usuario_id, 'registro', 'usuario', (string) $usuario_id);

        // En desarrollo mostramos el link directamente en pantalla
        $_SESSION['reg_link_dev'] = $link;
        $_SESSION['reg_correo']   = $correo;
        redirigir(BASE_URL . '/cuentas/registro-exitoso.php');
    }
}

$hay_logo = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png') || file_exists(ROOT . '/assets/img/logo-marca.png');
$logo_src = file_exists(ROOT . '/assets/img/logo-marca-sin-fondo.png')
    ? BASE_URL . '/assets/img/logo-marca-sin-fondo.png'
    : BASE_URL . '/assets/img/logo-marca.png';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Crear cuenta · RenuevaTI</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilos.css">
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/logo-marca.png" type="image/png">
</head>
<body>
<div class="auth-wrapper">

  <!-- Panel lateral de marca -->
  <div class="auth-lateral" aria-hidden="true">
    <?php if ($hay_logo): ?>
      <img src="<?= $logo_src ?>" alt="Logo RenuevaTI" class="logo-auth">
    <?php else: ?>
      <div class="logo-letra">R</div>
    <?php endif; ?>
    <h2>RenuevaTI</h2>
    <p>Registra tus equipos dados de baja y recibe un certificado de borrado seguro.</p>
    <div style="margin-top:32px;display:flex;flex-direction:column;gap:12px;text-align:left;width:100%;max-width:280px">
      <div style="display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.7);font-size:.88rem">
        <span style="color:#74c89a;font-size:1rem">✓</span> Seguimiento de tu equipo en cada etapa
      </div>
      <div style="display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.7);font-size:.88rem">
        <span style="color:#74c89a;font-size:1rem">✓</span> Certificado NIST SP 800-88 descargable
      </div>
      <div style="display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.7);font-size:.88rem">
        <span style="color:#74c89a;font-size:1rem">✓</span> Nada se bota — donamos, vendemos o reciclamos
      </div>
    </div>
  </div>

  <!-- Panel del formulario -->
  <div class="auth-form-panel">
    <div class="auth-box">
      <div style="margin-bottom:24px">
        <h1>Crear cuenta</h1>
        <p class="subtitulo">Es gratis. Solo necesitas un correo electrónico.</p>
      </div>

      <?php if ($errores): ?>
        <div class="alerta alerta-error" role="alert">
          <span class="alerta-icono" aria-hidden="true">✕</span>
          <div>
            <?php foreach ($errores as $e): ?>
              <div><?= $e /* puede contener HTML de enlace, revisado arriba */ ?></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <form method="post" id="formRegistro" novalidate>
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">

        <!-- Selector de tipo de cuenta -->
        <div class="tipo-selector" style="margin-bottom:20px">
          <?php foreach (['persona' => ['🧑', 'Persona'], 'empresa' => ['🏢', 'Empresa']] as $val => [$icono, $label]): ?>
            <label class="tipo-opcion">
              <input type="radio" name="tipo" value="<?= $val ?>"
                     <?= ($datos['tipo'] ?? 'persona') === $val ? 'checked' : '' ?>
                     onchange="toggleTipo(this.value)">
              <span class="tipo-opcion-label">
                <strong><?= $icono ?></strong><?= $label ?>
              </span>
            </label>
          <?php endforeach; ?>
        </div>

        <!-- Campos de persona -->
        <div id="secPersona">
          <div class="form-grupo">
            <label for="nombres">Nombre(s)</label>
            <input type="text" id="nombres" name="nombres" class="campo" autocomplete="given-name"
                   value="<?= h($datos['nombres'] ?? '') ?>" placeholder="Juan">
          </div>
          <div class="form-grupo">
            <label for="apellidos">Apellidos</label>
            <input type="text" id="apellidos" name="apellidos" class="campo" autocomplete="family-name"
                   value="<?= h($datos['apellidos'] ?? '') ?>" placeholder="Pérez González">
          </div>
        </div>

        <!-- Campos de empresa -->
        <div id="secEmpresa" style="display:none">
          <div class="form-grupo">
            <label for="nombres_empresa">Nombre del contacto</label>
            <input type="text" id="nombres_empresa" name="nombres" class="campo"
                   value="<?= h($datos['nombres'] ?? '') ?>" placeholder="Juan Pérez">
          </div>
          <div class="form-grupo">
            <label for="razon_social">Razón social</label>
            <input type="text" id="razon_social" name="razon_social" class="campo"
                   value="<?= h($datos['razon_social'] ?? '') ?>" placeholder="Empresa S.A.">
          </div>
          <div class="form-grupo">
            <label for="rut">RUT de la empresa</label>
            <input type="text" id="rut" name="rut" class="campo" placeholder="76.123.456-7"
                   value="<?= h($datos['rut'] ?? '') ?>">
          </div>
          <div class="form-grupo">
            <label for="dir_retiro">Dirección de retiro</label>
            <input type="text" id="dir_retiro" name="dir_retiro" class="campo"
                   value="<?= h($datos['dir_retiro'] ?? '') ?>" placeholder="Av. Ejemplo 1234, Santiago">
            <span class="form-ayuda">Para retiros de 20 o más equipos.</span>
          </div>
        </div>

        <!-- Correo y contraseña (comunes) -->
        <div class="form-grupo">
          <label for="correo">Correo electrónico</label>
          <input type="email" id="correo" name="correo" class="campo" required autocomplete="email"
                 value="<?= h($datos['correo'] ?? '') ?>" placeholder="tu@correo.cl">
        </div>
        <div class="form-grupo">
          <label for="contrasena">Contraseña</label>
          <input type="password" id="contrasena" name="contrasena" class="campo"
                 required autocomplete="new-password" placeholder="Mínimo 8 caracteres">
        </div>
        <div class="form-grupo">
          <label for="confirmar">Confirmar contraseña</label>
          <input type="password" id="confirmar" name="confirmar" class="campo"
                 required autocomplete="new-password" placeholder="Repite tu contraseña">
        </div>

        <div class="form-grupo">
          <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-weight:400">
            <input type="checkbox" name="acepto_politica" value="1" style="margin-top:2px;accent-color:var(--verde)">
            <span class="texto-sm">Acepto la <a href="<?= BASE_URL ?>/publico/privacidad.php" target="_blank">política de privacidad</a></span>
          </label>
        </div>

        <div style="margin-top:8px">
          <button type="submit" class="btn btn-verde btn-lg btn-block">Crear cuenta</button>
        </div>
      </form>

      <div style="margin-top:20px;text-align:center;font-size:var(--tam-sm);color:var(--texto-suave)">
        ¿Ya tienes cuenta? <a href="<?= BASE_URL ?>/cuentas/login.php" style="font-weight:600">Ingresar</a>
      </div>

      <div style="margin-top:12px;text-align:center">
        <a href="<?= BASE_URL ?>/publico/index.php" style="font-size:var(--tam-sm);color:var(--texto-pálido)">← Volver al inicio</a>
      </div>
    </div>
  </div>

</div>
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
<script>
function toggleTipo(tipo) {
  document.getElementById('secPersona').style.display  = tipo === 'persona' ? '' : 'none';
  document.getElementById('secEmpresa').style.display  = tipo === 'empresa' ? '' : 'none';
  document.getElementById('apellidos').required        = tipo === 'persona';
  document.getElementById('razon_social').required     = tipo === 'empresa';
  document.getElementById('rut').required              = tipo === 'empresa';
  document.getElementById('dir_retiro').required       = tipo === 'empresa';
}
toggleTipo(document.querySelector('input[name="tipo"]:checked')?.value || 'persona');
</script>
</body>
</html>
