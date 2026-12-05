<?php
// Reactiva un cliente eliminado (desde Clientes eliminados o desde Usuarios)
session_start();
if (!isset($_SESSION['usuario'])) {
    header('Location: ../views/login.php');
    exit;
}
require_once __DIR__ . '/../models/Cliente.php';

$volver = (($_POST['volver'] ?? '') === 'usuarios') ? '../views/usuarios.php' : '../views/clientes.php';
if (($_POST['volver'] ?? '') === 'usuarios' && strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
    header('Location: ../views/inicio.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . $volver);
    exit;
}

$id = filter_input(INPUT_POST, 'id_cliente', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    header('Location: ' . $volver);
    exit;
}

if (Cliente::reactivar($id)) {
    $_SESSION[$volver === '../views/usuarios.php' ? 'mensaje' : 'exito_cliente'] = 'Cliente reactivado. Ya puede volver a usar el sistema y el portal.';
} else {
    $_SESSION['error'] = 'No se pudo reactivar el cliente (puede que ya esté activo).';
}
header('Location: ' . $volver);
exit;
