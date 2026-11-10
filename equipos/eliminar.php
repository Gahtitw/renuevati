<?php
/**
 * Eliminar equipo declarado sin sticker — RF-19 (eliminar)
 * Solo se puede eliminar un equipo en estado 'declarado' sin sticker.
 */
require_once __DIR__ . '/../config/bootstrap.php';
verificar_usuario();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

validar_csrf();

$equipo_id = (int)($_POST['equipo_id'] ?? 0);
if (!$equipo_id) {
    set_flash('error', 'Equipo no válido.');
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

// Verificar que el equipo pertenece al usuario y está en estado declarado sin sticker
$st = $pdo->prepare("
    SELECT e.id, e.estado, e.sticker_id, e.entrega_id
      FROM equipo e
      JOIN entrega en ON en.id = e.entrega_id
     WHERE e.id = ? AND en.usuario_id = ?
");
$st->execute([$equipo_id, $_SESSION['user_id']]);
$equipo = $st->fetch();

if (!$equipo) {
    set_flash('error', 'Equipo no encontrado.');
    redirigir(BASE_URL . '/equipos/mis-equipos.php');
}

if ($equipo['estado'] !== 'declarado') {
    set_flash('error', 'Solo se puede eliminar un equipo en estado Declarado.');
    redirigir(BASE_URL . '/equipos/detalle.php?id=' . $equipo_id);
}

if ($equipo['sticker_id']) {
    set_flash('error', 'No se puede eliminar: el equipo ya tiene sticker vinculado. Contáctanos si necesitas ayuda.');
    redirigir(BASE_URL . '/equipos/detalle.php?id=' . $equipo_id);
}

// Eliminar
$pdo->prepare("DELETE FROM equipo WHERE id = ?")->execute([$equipo_id]);
registrar_actividad($pdo, 'usuario', $_SESSION['user_id'],
    'eliminar_equipo', 'equipo', (string)$equipo_id);

set_flash('exito', 'Equipo eliminado correctamente.');
redirigir(BASE_URL . '/equipos/mis-equipos.php');
