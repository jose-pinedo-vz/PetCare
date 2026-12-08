<?php
declare(strict_types=1);
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../models/citas.php';
require_once __DIR__ . '/cita_pendiente.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function errorSession($mensaje, $id_cita = '')
{
    $_SESSION['error'] = $mensaje;

    $_SESSION['oldComportamiento'] = trim($_POST['comportamiento'] ?? '');
    $_SESSION['oldObserbaciones'] = trim($_POST['observaciones'] ?? '');

    $id_cita = (int)($_POST['id_cita'] ?? 0);  
    header("Location: ../views/corte_unias.php?id_consulta=" . $id_cita . "&error=" . urlencode($mensaje));
    exit();
}


if ($_SERVER["REQUEST_METHOD"] === "POST")
{
    exigirCitaPendiente((int)($_POST['id_cita'] ?? 0), fn($n, $c) => $n === 'Corte de uñas' && $c !== 'Salud');
    revisarCamposServicio(function ($mensaje) { errorSession($mensaje, (int)($_POST['id_cita'] ?? 0)); });
    //$id_cita = trim($_POST['id_consulta'] ?? '');
    $id_cita = trim($_POST['id_cita'] ?? '');
    $comportamiento = trim($_POST['comportamiento'] ?? '');
    $observaciones = trim($_POST['observaciones'] ?? '');

    if ($id_cita === '') {
        errorSession("ID de cita no proporcionado.");
        exit();
    }

    if ($id_cita <= 0) {
        errorSession("Error: No se recibió un ID de cita válido.");
        exit();
    }

    if ($comportamiento === '' || $observaciones === '') {
        errorSession("Todos los campos son obligatorios.");
        exit();
    }

    if (!preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s\.,]+$/u', $comportamiento) || 
        !preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s\.,]+$/u', $observaciones)) 
    {
        errorSession("Los campos contienen caracteres no válidos.");
        exit();
    }

    $tipo_servicio = "Corte de uñas";
    $precio = 0.00; 
    $estado = "1";    

    $insercion = ConexionesClientes::insertarCorteUnias(
        (int)$id_cita, 
        $tipo_servicio, 
        (float)$precio, 
        $observaciones, 
        $comportamiento, 
        (int)$estado
    );

    

    if (!$insercion) {
        errorSession("Error al guardar la información. Por favor, inténtelo de nuevo.");
        exit();
    }

    ConexionesClientes::marcarCitaAtendida((int)$id_cita);

    // actualizar consulta

    header("Location: ../views/citas.php?exito=2");
    exit();
}
?>