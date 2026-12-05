<?php
// Solo personal con sesion y con el mismo rol que puede ver la lista
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header('Location: ../views/login.php');
    exit;
}
if (!in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente', 'vendedor', 'recepcionista', 'cajero'], true)) {
    header('Location: ../views/inicio.php');
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/adopcion_venta.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_adopcion_venta', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    $id = filter_input(INPUT_POST, 'id_animal', FILTER_VALIDATE_INT);
}

if ($id === false || $id === null || $id <= 0) {
    header('Location: ../views/adopcion_venta.php');
    exit;
}

require_once __DIR__ . '/../models/adopcion_venta.php';

eliminar_adopcion($id);

header('Location: ../views/adopcion_venta.php');
exit;
