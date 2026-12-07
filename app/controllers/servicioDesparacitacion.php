<?php
// hola
// hola 2
declare(strict_types=1);
date_default_timezone_set('America/Mexico_City');
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../models/citas.php';
require_once __DIR__ . '/cita_pendiente.php';
// session_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function errorSession($mensaje)
{
    $_SESSION['error'] = $mensaje;

    $_SESSION['oldTipo'] = trim($_POST['Tipo'] ?? '');
    $_SESSION['oldProductoUtilizado'] = trim($_POST['ProductoUtilizado'] ?? '');
    $_SESSION['oldFecha'] = trim($_POST['fecha'] ?? '');
    $_SESSION['oldDicis'] = trim($_POST['Dicis'] ?? '');
    $_SESSION['oldPiezas'] = trim($_POST['Piezas'] ?? '');
    $_SESSION['oldObservaciones'] = trim($_POST['observaciones'] ?? '');


    $id_cita = (int)($_POST['id_cita'] ?? 0);  
    header("Location: ../views/desparasitacion.php?id_consulta=" . $id_cita . "&error=" . urlencode($mensaje));
    exit();
}



if ($_SERVER["REQUEST_METHOD"] === "POST")
{
    exigirCitaPendiente((int)($_POST['id_cita'] ?? 0), fn($n, $c) => $n === 'Desparasitación');
    revisarCamposServicio(function ($mensaje) { errorSession($mensaje, (int)($_POST['id_cita'] ?? 0)); });

    $id_cita = $_POST['id_cita'] ?? '';

    // datos 
    $TipoDesparacitacion = trim($_POST['Tipo'] ?? '');
    $ProductoUtilizado = trim($_POST['ProductoUtilizado'] ?? '');
    $ProximaCita = trim($_POST['fecha'] ?? '');
    $Docies = trim($_POST['Dicis'] ?? '');
    $Piezas = trim($_POST['Piezas'] ?? '');
    $Observaciones = trim($_POST['observaciones'] ?? '');

    $errores = [];

    if ($TipoDesparacitacion === '' || $ProductoUtilizado === '' || $ProximaCita === '' || $Docies === '' || $Piezas === '') {
        $errores[] = "Todos los campos son obligatorios.";
    }
    if ($Docies !== '') {
        if (filter_var($Docies, FILTER_VALIDATE_FLOAT) === false) {
            $errores[] = "El valor ingresado para Dosis debe ser un número válido.";
        } elseif ((float)$Docies <= 0 || (float)$Docies > 1000) {
            $errores[] = "La dosis debe ser mayor a 0 y no mayor a 1000.";
        } else {
            $Docies = (float)$Docies;
        }
    }
    // Piezas del producto que se usaron
    if ($Piezas !== '' && (filter_var($Piezas, FILTER_VALIDATE_INT) === false || (int)$Piezas < 1 || (int)$Piezas > 99)) {
        $errores[] = "Las piezas usadas deben ser un número entero de 1 a 99.";
    }
    if ($ProximaCita !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $ProximaCita);
        if (!$d || $d->format('Y-m-d') !== $ProximaCita) {
            $errores[] = "El formato de la fecha no es válido.";
        } elseif ($ProximaCita < date('Y-m-d')) {
            $errores[] = "Verifique la fecha por favor. Debe ingresar una fecha de hoy en adelante.";
        }
    }

    $fechaActual = date('Y-m-d', strtotime('+1 day'));
    if ($ProximaCita < $fechaActual)
    {
        errorSession("Verifique la fecha por favor. Debe ingresar una fecha de hoy en adelante.");
        header("Location: ../views/desparasitacion.php");
        exit();
    }
    if (!empty($errores)) {
        errorSession(implode("\n", $errores));
    }


    // validados
    $idEmpleado =  ConexionesClientes::consultarResponsablePorConsulta($id_cita);
    
    $insercion = ConexionesClientes::insertarDesparacitacion($id_cita, $TipoDesparacitacion, $ProductoUtilizado, $ProximaCita, $Docies, $idEmpleado, $Observaciones, (int)$Piezas);
    if ($insercion !== true) {
        errorSession(is_string($insercion) ? $insercion : "Error al guardar la información. Por favor, inténtelo de nuevo.");
        header("Location: ../views/desparasitacion.php");
        exit();
    }

    ConexionesClientes::marcarCitaAtendida((int)$id_cita);

    header("Location: ../views/citas.php?exito=2");
    exit();
}


$accion = $_GET['accion'] ?? '';
if ($accion === 'mostrarProductos')
{
    $mostrarProductos = ConexionesClientes::productosDesparasitantes();
    echo json_encode($mostrarProductos);
    exit();
}
?>