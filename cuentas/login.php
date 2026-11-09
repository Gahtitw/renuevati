<?php
require_once __DIR__ . '/../config/bootstrap.php';

if (trabajador_logueado()) {
    $destinos = [
        ROL_OPERARIO      => BASE_URL . '/recepcion/recibir.php',
        ROL_TECNICO       => BASE_URL . '/tecnico/cola.php',
        ROL_SUPERVISOR    => BASE_URL . '/supervisor/aprobaciones.php',
        ROL_ADMINISTRADOR => BASE_URL . '/admin/panel.php',
    ];
    redirigir($destinos[$_SESSION['trabajador_rol']] ?? BASE_URL . '/publico/index.php');
}
if (usuario_logueado()) {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

$error   = null;
$correo  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $correo     = trim($_POST['correo'] ?? '');
    $contrasena = $_POST['contrasena'] ?? '';

    if (!$correo || !$contrasena) {
        $error = 'Ingresa tu correo y contraseña.';
    } else {
        // — Intentar como trabajador (interno) —
        $st = $pdo->prepare("SELECT * FROM trabajador WHERE correo = ? AND activo = 1");
        $st->execute([$correo]);
        $trabajador = $st->fetch();

        if ($trabajador) {
            if ($trabajador['bloqueado_hasta'] && strtotime($trabajador['bloqueado_hasta']) > time()) {
                $mins  = ceil((strtotime($trabajador['bloqueado_hasta']) - time()) / 60);
                $error = "Cuenta bloqueada. Intenta en {$mins} minuto(s).";
            } elseif (empty($trabajador['hash_contrasena'])) {
                $error = 'Esta cuenta aún no tiene contraseña configurada.';
            } elseif (!password_verify($contrasena, $trabajador['hash_contrasena'])) {
                $intentos = $trabajador['intentos_fallidos'] + 1;
                if ($intentos >= 5) {
                    $hasta = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                    $pdo->prepare("UPDATE trabajador SET intentos_fallidos=?, bloqueado_hasta=? WHERE id=?")
                        ->execute([$intentos, $hasta, $trabajador['id']]);
                    $error = 'Demasiados intentos fallidos. Cuenta bloqueada 15 minutos.';
                } else {
                    $pdo->prepare("UPDATE trabajador SET intentos_fallidos=? WHERE id=?")
                        ->execute([$intentos, $trabajador['id']]);
                    $error = 'Correo o contraseña incorrectos.';
                }
            } else {
                $pdo->prepare("UPDATE trabajador SET intentos_fallidos=0, bloqueado_hasta=NULL WHERE id=?")
                    ->execute([$trabajador['id']]);
                session_regenerate_id(true);
                $_SESSION['trabajador_id']     = $trabajador['id'];
                $_SESSION['trabajador_rol']    = $trabajador['rol'];
                $_SESSION['trabajador_nombre'] = $trabajador['nombre'];
                registrar_actividad($pdo, 'trabajador', $trabajador['id'], 'ingreso', 'trabajador', (string)$trabajador['id']);
                $destinos = [
                    ROL_OPERARIO      => BASE_URL . '/recepcion/recibir.php',
                    ROL_TECNICO       => BASE_URL . '/tecnico/cola.php',
                    ROL_SUPERVISOR    => BASE_URL . '/supervisor/aprobaciones.php',
                    ROL_ADMINISTRADOR => BASE_URL . '/admin/panel.php',
                ];
                redirigir($destinos[$trabajador['rol']] ?? BASE_URL . '/publico/index.php');
            }
        } else {
            // — Intentar como usuario externo —
            $st = $pdo->prepare("SELECT * FROM usuario WHERE correo = ?");
            $st->execute([$correo]);
            $usuario = $st->fetch();

            if (!$usuario) {
                $error = 'Correo o contraseña incorrectos.';
            } elseif ($usuario['estado'] === 'sin_confirmar') {
                $error = 'Debes confirmar tu correo antes de ingresar. Revisa tu bandeja de entrada.';
            } elseif ($usuario['estado'] === 'pendiente') {
                $error = 'Tu cuenta de empresa está pendiente de aprobación por el administrador.';
            } elseif ($usuario['estado'] === 'rechazada') {
                $error = 'Tu cuenta fue rechazada. Contáctanos para más información.';
            } elseif ($usuario['bloqueado_hasta'] && strtotime($usuario['bloqueado_hasta']) > time()) {
                $mins  = ceil((strtotime($usuario['bloqueado_hasta']) - time()) / 60);
                $error = "Cuenta bloqueada. Intenta en {$mins} minuto(s).";
            } elseif (!password_verify($contrasena, $usuario['hash_contrasena'])) {
                $intentos = $usuario['intentos_fallidos'] + 1;
                if ($intentos >= 5) {
                    $hasta = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                    $pdo->prepare("UPDATE usuario SET intentos_fallidos=?, bloqueado_hasta=? WHERE id=?")
                        ->execute([$intentos, $hasta, $usuario['id']]);
                    $error = 'Demasiados intentos fallidos. Cuenta bloqueada 15 minutos.';
                } else {
                    $pdo->prepare("UPDATE usuario SET intentos_fallidos=? WHERE id=?")
                        ->execute([$intentos, $usuario['id']]);
                    $error = 'Correo o contraseña incorrectos.';
                }
            } else {
                $pdo->prepare("UPDATE usuario SET intentos_fallidos=0, bloqueado_hasta=NULL WHERE id=?")
                    ->execute([$usuario['id']]);
                session_regenerate_id(true);
                $_SESSION['user_id']     = $usuario['id'];
                $_SESSION['user_tipo']   = $usuario['tipo'];
                $_SESSION['user_nombre'] = $usuario['nombres'];
                registrar_actividad($pdo, 'usuario', $usuario['id'], 'ingreso', 'usuario', (string)$usuario['id']);
                redirigir(BASE_URL . '/equipos/mis-equipos.php');
            }
        }
    }
}

$hay_logo = file_exists(ROOT . '/assets/img/logo-marca.png');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ingresar · RenuevaTI</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilos.css">
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/logo-marca.png" type="image/png">
</head>
<body>
<div class="auth-wrapper">

  <!-- Panel lateral de marca -->
  <div class="auth-lateral" aria-hidden="true">
    <?php if ($hay_logo): ?>
      <img src="<?= BASE_URL ?>/assets/img/logo-marca.png" alt="Logo RenuevaTI" class="logo-auth">
    <?php else: ?>
      <div class="logo-letra">R</div>
    <?php endif; ?>
    <h2>RenuevaTI</h2>
    <p>Recicla y dona tu tecnología dados de baja de forma segura en la Región Metropolitana.</p>
    <div style="margin-top:32px;display:flex;flex-direction:column;gap:12px;text-align:left;width:100%;max-width:280px">
      <div style="display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.7);font-size:.88rem">
        <span style="color:#74c89a;font-size:1rem">✓</span> Certificado de borrado seguro (NIST SP 800-88)
      </div>
      <div style="display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.7);font-size:.88rem">
        <span style="color:#74c89a;font-size:1rem">✓</span> Seguimiento en tiempo real del equipo
      </div>
      <div style="display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.7);font-size:.88rem">
        <span style="color:#74c89a;font-size:1rem">✓</span> Destino transparente: donar, vender o reciclar
      </div>
    </div>
  </div>

  <!-- Panel del formulario -->
  <div class="auth-form-panel">
    <div class="auth-box">
      <div style="margin-bottom:28px">
        <h1>Ingresar</h1>
        <p class="subtitulo">Escribe tu correo y contraseña para continuar.</p>
      </div>

      <?php if ($error): ?>
        <div class="alerta alerta-error" role="alert">
          <span class="alerta-icono" aria-hidden="true">✕</span>
          <span><?= h($error) ?></span>
        </div>
      <?php endif; ?>

      <?php $flash_ok = flash(); if ($flash_ok && $flash_ok['tipo'] === 'exito'): ?>
        <div class="alerta alerta-exito" role="alert">
          <span class="alerta-icono" aria-hidden="true">✓</span>
          <span><?= h($flash_ok['mensaje']) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="" novalidate>
        <input type="hidden" name="csrf_token" value="<?= h(generar_csrf()) ?>">

        <div class="form-grupo">
          <label for="correo">Correo electrónico</label>
          <input type="email" id="correo" name="correo" class="campo <?= $error ? 'campo-error' : '' ?>"
                 required autocomplete="email"
                 value="<?= h($correo) ?>"
                 placeholder="tu@correo.cl">
        </div>

        <div class="form-grupo">
          <label for="contrasena">Contraseña</label>
          <input type="password" id="contrasena" name="contrasena" class="campo"
                 required autocomplete="current-password"
                 placeholder="••••••••">
        </div>

        <div style="margin-top:24px">
          <button type="submit" class="btn btn-verde btn-lg btn-block">Ingresar</button>
        </div>
      </form>

      <div style="margin-top:20px;text-align:center;font-size:var(--tam-sm);color:var(--texto-suave)">
        ¿No tienes cuenta? <a href="<?= BASE_URL ?>/cuentas/registro.php" style="font-weight:600">Crear cuenta gratis</a>
      </div>

      <div style="margin-top:12px;text-align:center">
        <a href="<?= BASE_URL ?>/publico/index.php" style="font-size:var(--tam-sm);color:var(--texto-pálido)">← Volver al inicio</a>
      </div>
    </div>
  </div>

</div>
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
