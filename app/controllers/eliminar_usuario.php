<?php
session_start();
if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
    header("Location: ../views/inicio.php");
    exit();
}
require_once '../models/usuarios_db.php';
require_once '../models/Empleados.php';

// Desactiva el usuario (no lo borra) y tambien da de baja a su empleado
$id_usuario = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id_usuario !== false && $id_usuario !== null && $id_usuario > 0) {
    $empleadoUsuario = UsuariosDB::empleadoDeUsuario($id_usuario);
    $motivo = $empleadoUsuario !== null ? Empleados::motivoNoEliminable($empleadoUsuario) : null;
    if ($motivo !== null) {
        $_SESSION['error'] = "No se puede desactivar el usuario: su empleado " . $motivo;
    } elseif (UsuariosDB::eliminar($id_usuario)) {
        $_SESSION['mensaje'] = $empleadoUsuario !== null
            ? "Usuario desactivado con éxito. Su empleado también se dio de baja."
            : "Usuario desactivado con éxito.";
    } else {
        $_SESSION['error'] = "No se pudo desactivar el usuario.";
    }
}

header("Location: ../views/usuarios.php");
exit();