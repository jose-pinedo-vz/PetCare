<?php
// Deja pasar solo a los roles indicados
function requiereRol(array $roles): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
    if (!empty($_SESSION['usuario']) && in_array($rol, $roles, true)) {
        return;
    }
    $esPeticionDatos = stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false
        || isset($_GET['accion']);
    if ($esPeticionDatos) {
        http_response_code(empty($_SESSION['usuario']) ? 401 : 403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'exito' => false, 'error' => 'No tienes permiso para esta acción.', 'mensaje' => 'No tienes permiso para esta acción.']);
    } else {
        header('Location: ../views/' . (empty($_SESSION['usuario']) ? 'login.php' : 'inicio.php'));
    }
    exit;
}
