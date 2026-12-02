<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/inventario.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_proveedor', FILTER_VALIDATE_INT);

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