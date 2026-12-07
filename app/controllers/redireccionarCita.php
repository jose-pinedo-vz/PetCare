<?php
    declare(strict_types=1);
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
    require_once __DIR__ . '/../models/citas.php';
    // session_start();

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    
    $id_consulta = $_GET['id_consulta'] ?? null;

    
    if ($id_consulta === null) 
    {
        header("Location: ../views/citas.php");
        exit();
    }
    // Solo se abre el formulario del servicio si la cita sigue pendiente
    require_once __DIR__ . '/cita_pendiente.php';
    exigirCitaPendiente((int)$id_consulta);
        redireccion($id_consulta);
    

    function redireccion($id_consulta)
    {
        $id_servicio = ConexionesClientes::consultarServicioPorConsulta($id_consulta);

        $esrvicio = ConexionesClientes::consultarServicio((int)$id_servicio);

        if ($esrvicio['nombre'] === 'Desparasitación') 
        {
            header("Location: ../views/desparasitacion.php?id_consulta=" . urlencode((string)$id_consulta));
            exit();
        }

        // Todo servicio de Salud se atiende con ficha medica
        $clasificacion = ConexionesClientes::consultarServicioPorCategoria((string)$id_servicio);
        if (($clasificacion['categoria'] ?? '') === 'Salud') {
            header("Location: FichaMedicaController.php?id_consulta=" . urlencode((string)$id_consulta));
            exit();
        }

        if ($esrvicio['nombre'] === 'Corte de uñas') 
        {
            header("Location: ../views/corte_unias.php?id_consulta=" . urlencode((string)$id_consulta));
            exit();
        } else if (mb_stripos((string)$esrvicio['nombre'], 'Baño') === 0) // "Baño" o "Baño y secado"
        {
            header("Location: ../views/servicioBanio.php?id_consulta=" . urlencode((string)$id_consulta));
            exit();
        } else if ($esrvicio['nombre'] === 'Corte de pelo') 
        {
            header("Location: ../views/servicioCortepelo.php?id_consulta=" . urlencode((string)$id_consulta));
            exit();
        }

<<<<<<< HEAD
        $clasificacion = ConexionesClientes::consultarServicioPorCategoria((string)$id_servicio);
        if ($clasificacion['categoria'] === 'Salud') {
            header("Location: FichaMedicaController.php?id_consulta=" . urlencode((string)$id_consulta));
            exit();
        } else 
        {
            header("Location: ../views/servicioGeneral.php?id_consulta=" . urlencode((string)$id_consulta) . "&nombreServicio=" . urlencode($esrvicio['nombre']));
            exit();
        }
=======
        // Lo demas usa el formulario general
        header("Location: ../views/servicioGeneral.php?id_consulta=" . urlencode((string)$id_consulta) . "&nombreServicio=" . urlencode($esrvicio['nombre']));
        exit();
>>>>>>> 358d8525e1ba6847dda5b2d27d63f89a48e38021
    }
?>