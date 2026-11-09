<?php
require_once __DIR__ . '/../config/bootstrap.php';

$token_raw = trim($_GET['token'] ?? '');
$resultado = null; // 'activa' | 'pendiente' | 'invalido' | 'vencido' | 'ya_usado'

if ($token_raw) {
    $token_hash = hash('sha256', $token_raw);

    $st = $pdo->prepare("
        SELECT t.*, u.tipo, u.estado AS estado_usuario
          FROM token t
          JOIN usuario u ON u.id = t.usuario_id
         WHERE t.token_hash = ? AND t.tipo = 'confirmar_correo'
    ");
    $st->execute([$token_hash]);
    $token = $st->fetch();

    if (!$token) {
        $resultado = 'invalido';
    } elseif ($token['usado_en']) {
        $resultado = 'ya_usado';
    } elseif (strtotime($token['vence_en']) < time()) {
        $resultado = 'vencido';
    } else {
        // Marcar token como usado
        $pdo->prepare("UPDATE token SET usado_en = NOW() WHERE id = ?")
            ->execute([$token['id']]);

        // Activar cuenta: persona → activa, empresa → pendiente (RF-04)
        $nuevo_estado = ($token['tipo'] === 'empresa') ? 'pendiente' : 'activa';
        $pdo->prepare("
            UPDATE usuario SET estado = ?, correo_confirmado_en = NOW() WHERE id = ?
        ")->execute([$nuevo_estado, $token['usuario_id']]);

        registrar_actividad(
            $pdo, 'usuario', $token['usuario_id'],
            'confirmar_correo', 'usuario', (string) $token['usuario_id']
        );

        $resultado = $nuevo_estado; // 'activa' o 'pendiente'
    }
}

$titulo = 'Confirmar correo';
require_once ROOT . '/includes/header.php';
?>

<div class="auth-box" style="max-width:480px; text-align:center">

  <?php if ($resultado === 'activa'): ?>
    <div style="font-size:3rem">✅</div>
    <h1>¡Correo confirmado!</h1>
    <p>Tu cuenta está activa. Ya podés ingresar.</p>
    <a href="<?= BASE_URL ?>/cuentas/login.php" class="btn btn-oscuro" style="margin-top:8px">Ir a Ingresar</a>

  <?php elseif ($resultado === 'pendiente'): ?>
    <div style="font-size:3rem">🕐</div>
    <h1>Correo confirmado</h1>
    <p>Tu correo fue confirmado. Tu cuenta de empresa quedó <strong>pendiente de aprobación</strong>.</p>
    <p style="color:var(--color-texto-suave); font-size:.9rem">El administrador revisará tu solicitud en las próximas 72 horas.</p>

  <?php elseif ($resultado === 'ya_usado'): ?>
    <div style="font-size:3rem">ℹ️</div>
    <h1>Enlace ya utilizado</h1>
    <p>Este enlace ya fue usado. Si tu cuenta está activa, podés <a href="<?= BASE_URL ?>/cuentas/login.php">ingresar directamente</a>.</p>

  <?php elseif ($resultado === 'vencido'): ?>
    <div style="font-size:3rem">⏰</div>
    <h1>Enlace vencido</h1>
    <p>Este enlace venció. Podés solicitar uno nuevo registrándote de nuevo o contactándonos.</p>

  <?php elseif ($resultado === 'invalido'): ?>
    <div style="font-size:3rem">❌</div>
    <h1>Enlace inválido</h1>
    <p>No reconocemos este enlace de confirmación. Verifica que copiaste bien la URL.</p>

  <?php else: ?>
    <div style="font-size:3rem">🔗</div>
    <h1>Confirmar correo</h1>
    <p>Este enlace confirma tu dirección de correo electrónico en RenuevaTI.</p>
    <p style="color:var(--color-peligro)">No se recibió ningún token.</p>
  <?php endif; ?>

</div>

<?php require_once ROOT . '/includes/footer.php'; ?>
