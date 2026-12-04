<?php
session_start();
if (empty($_SESSION['id_cliente'])) {
    header('Location: iniciar_sesion.php');
    exit;
}
require_once __DIR__ . '/../../models/CitasCliente.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: agendar_cita.php');
    exit;
}
$idServicio = (int)($_POST['servicio'] ?? 0);
$idMascota = (int)($_POST['mascota'] ?? 0);
$fecha = (string)($_POST['fecha'] ?? '');
$hora = (string)($_POST['hora'] ?? '');
$idEmpleado = (int)($_POST['id_empleado'] ?? 0);
$motivo = (string)($_POST['motivo'] ?? '');

// Regresa al formulario con el error; el motivo no viaja en la URL (puede ser
// informacion de salud), se guarda en sesion
function errorSession(string $error, int $idServicio, int $idMascota, int $idEmpleado, string $fecha): void
{
    $_SESSION['error_cita'] = $error;
    $_SESSION['old'] = ['motivo' => (string)($_POST['motivo'] ?? '')];
    header('Location: agendar_cita.php?' . http_build_query([
        'servicio' => $idServicio, 'mascota' => $idMascota, 'empleado' => $idEmpleado, 'fecha' => $fecha
    ]));
    exit;
}

$error = CitasCliente::validarNueva((int)$_SESSION['id_cliente'], $idMascota, $idServicio, $fecha, $hora, $motivo, $idEmpleado);
if ($error !== '') {
    errorSession($error, $idServicio, $idMascota, $idEmpleado, $fecha);
}

// La cita se guarda hasta que se paga el anticipo
$_SESSION['cita_por_pagar'] = [
    'servicio' => $idServicio,
    'mascota' => $idMascota,
    'empleado' => $idEmpleado,
    'fecha' => $fecha,
    'hora' => $hora,
    'motivo' => trim($motivo),
];
header('Location: pagar_anticipo.php');
exit;
