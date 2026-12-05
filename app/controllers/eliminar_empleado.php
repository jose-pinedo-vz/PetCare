<?php
    /*declare(strict_types=1);
    require_once __DIR__ . '/../models/Empleados.php';

    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if ($id !== false && $id !== null && $id > 0) {
        Empleados::Cambiar_estado_empleado($id);
    }

    header('Location: ../views/empleados.php');
    exit;*/

    require_once __DIR__ . '/../models/Empleados.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
        header('Location: ../views/inicio.php');
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/empleados.php');
    exit;
    }

    $id = filter_input(INPUT_POST, 'id_empleado', FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id <= 0) {
        header('Location: ../views/empleados.php');
        exit;
    }

    // Igual que con clientes: no se elimina si tiene algo pendiente
    $motivo = Empleados::motivoNoEliminable($id);
    if ($motivo !== null) {
        $_SESSION['error'] = 'No se puede eliminar el empleado: ' . $motivo;
        header('Location: ../views/empleados.php');
        exit;
    }

    $resultado = Empleados::Cambiar_estado_empleado($id);

    if (!$resultado['exito']) {
        $_SESSION['error'] = 'No se pudo eliminar el empleado. No se hizo ningún cambio; intenta de nuevo.';
    } elseif (count($resultado['usuarios']) > 0) {
        $_SESSION['mensaje'] = 'Empleado eliminado. Su usuario "' . implode('", "', $resultado['usuarios'])
            . '" también se desactivó.';
    } else {
        $_SESSION['mensaje'] = 'Empleado eliminado. No tenía usuario del sistema.';
    }

    header('Location: ../views/empleados.php');
    exit;
?>
