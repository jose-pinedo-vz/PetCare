<?php
// Solo personal con sesion y con el mismo rol que puede ver la lista
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header('Location: ../views/login.php');
    exit;
}
if (!in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente', 'vendedor'], true)) {
    header('Location: ../views/inicio.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/inventario.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_producto', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id <= 0) {
    header('Location: ../views/inventario.php');
    exit;
}

require_once __DIR__ . '/../models/Productos.php';

try {
    if (!Productos::eliminar_producto($id)) {
        $_SESSION['error_eliminar_producto'] = 'No se pudo eliminar el producto. Inténtalo nuevamente.';
    }
} catch (DomainException $e) {
    $_SESSION['error_eliminar_producto'] = $e->getMessage();
}

header('Location: ../views/inventario.php');
exit;