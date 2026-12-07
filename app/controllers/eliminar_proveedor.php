<?php
// Solo personal con sesion y con el mismo rol que puede ver la lista
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header('Location: ../views/login.php');
    exit;
}
if (!in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente'], true)) {
    header('Location: ../views/inicio.php');
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/proveedores.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_proveedor', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id <= 0) {
    header('Location: ../views/proveedores.php');
    exit;
}

require_once __DIR__ . '/../models/proveedores.php';

// No se elimina si todavia surte productos activos
$productosActivos = productosActivosProveedor($id);
if ($productosActivos > 0) {
    $_SESSION['error_proveedores'] = 'No se puede eliminar el proveedor: surte ' . $productosActivos
        . ($productosActivos === 1 ? ' producto activo' : ' productos activos') . '. Cambia su proveedor o elimínalos primero.';
} else {
    eliminar($id);
    $_SESSION['mensaje_proveedores'] = 'Proveedor eliminado. Puedes reactivarlo desde "Proveedores eliminados".';
}

header('Location: ../views/proveedores.php');
exit;