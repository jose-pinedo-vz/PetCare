<?php
session_start();
if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
    header("Location: ../views/inicio.php");
    exit();
}
require_once '../models/usuarios_db.php';

// Desactiva el usuario (no lo borra)
$id_usuario = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id_usuario !== false && $id_usuario !== null && $id_usuario > 0) {
    if (UsuariosDB::eliminar($id_usuario)) {
        $_SESSION['mensaje'] = "Usuario desactivado con éxito.";
    } else {
        $_SESSION['error'] = "No se pudo desactivar el usuario.";
    }
}

header("Location: ../views/usuarios.php");
exit();