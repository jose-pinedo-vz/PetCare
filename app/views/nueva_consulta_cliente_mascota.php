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

// Servicio elegido desde Servicios
$servicio = filter_input(INPUT_GET, 'idServicio', FILTER_VALIDATE_INT);
if ($servicio) {
    $_SESSION['oldServicio'] = $servicio;
}

// direccion si llega desde veterinaria 
if (($_GET['origen'] ?? '') === 'veterinaria') {
    $_SESSION['origen_agendar_cita'] = 'veterinaria';
} else {
    unset($_SESSION['origen_agendar_cita']);
}

header('Location: agendarCita.php');
exit();
