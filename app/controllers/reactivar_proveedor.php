<?php
// Reactiva un proveedor eliminado (solo admin o gerente)
require_once __DIR__ . '/requiere_rol.php';
requiereRol(['admin', 'gerente']);

$token = (string)($_POST['csrf'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['csrf_proveedores']) || !hash_equals($_SESSION['csrf_proveedores'], $token)) {
    header('Location: ../views/proveedores.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_proveedor', FILTER_VALIDATE_INT);
if ($id !== false && $id !== null && $id > 0) {
    require_once __DIR__ . '/../models/proveedores.php';
    if (reactivarProveedor($id)) {
        $_SESSION['mensaje_proveedores'] = 'Proveedor reactivado con éxito.';
    } else {
        $_SESSION['error_proveedores'] = 'No se pudo reactivar el proveedor.';
    }
}

header('Location: ../views/proveedores.php');
exit;
