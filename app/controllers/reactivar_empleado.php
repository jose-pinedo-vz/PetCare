<?php
// Reactiva un empleado eliminado (solo admin)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
    header('Location: ../views/inicio.php');
    exit;
}

$token = (string)($_POST['csrf'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['csrf_empleados']) || !hash_equals($_SESSION['csrf_empleados'], $token)) {
    header('Location: ../views/empleados.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_empleado', FILTER_VALIDATE_INT);
if ($id !== false && $id !== null && $id > 0) {
    require_once __DIR__ . '/../models/Empleados.php';
    if (Empleados::reactivar($id)) {
        $_SESSION['mensaje'] = 'Empleado reactivado. Si tenía usuario, actívalo en Usuarios.';
    } else {
        $_SESSION['error'] = 'No se pudo reactivar el empleado.';
    }
}

header('Location: ../views/empleados.php');
exit;
