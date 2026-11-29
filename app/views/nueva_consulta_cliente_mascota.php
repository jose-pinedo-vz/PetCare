<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header("Location: ../views/login.php");
    exit();
}

$cliente = filter_input(INPUT_GET, 'claveCliente', FILTER_VALIDATE_INT);
$mascota = filter_input(INPUT_GET, 'idMascota', FILTER_VALIDATE_INT);

if ($cliente) {
    $_SESSION['oldClave'] = $cliente;

    if ($mascota) {
        $_SESSION['oldMascota'] = $mascota;
    } else {
        unset($_SESSION['oldMascota']);
    }
}

header('Location: agendarCita.php');
exit();
