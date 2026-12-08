<?php
    session_start();
    // Solo personal con sesion puede eliminar clientes
    if (!isset($_SESSION['usuario'])) {
        header('Location: ../views/login.php');
        exit;
    }
    if (!in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente'], true)) {
        $_SESSION['error'] = 'Solo el administrador o el gerente pueden eliminar clientes.';
        header('Location: ../views/clientes.php');
        exit;
    }
    require_once __DIR__ . '/../models/Cliente.php';

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Location: ../views/clientes.php');
        exit;
    }

    $id = filter_input(INPUT_POST, 'id_cliente', FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id <= 0 || $id === Cliente::ID_PUBLICO) {
        header('Location: ../views/clientes.php');
        exit;
    }

    $motivo = Cliente::motivoNoEliminable($id);
    if ($motivo !== null) {
        $_SESSION['error'] = $motivo;
    } elseif (Cliente::eliminar($id)) {
        $_SESSION['exito_cliente'] = 'Cliente eliminado. Sus mascotas también se dieron de baja.';
    } else {
        $_SESSION['error'] = 'No se pudo eliminar el cliente. Intenta de nuevo.';
    }

    header('Location: ../views/clientes.php');
    exit;
?>