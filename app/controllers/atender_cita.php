<?php
declare(strict_types=1);
// Boton Consulta de Citas: abre el formulario que le toca al servicio
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../models/citas.php';
require_once __DIR__ . '/cita_pendiente.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function irAFormularioDeCita(int $idCita): void
{
    $id = urlencode((string)$idCita);
    $idServicio = (int)ConexionesClientes::consultarServicioPorConsulta($idCita);
    $servicio = ConexionesClientes::consultarServicio($idServicio);
    if (!$servicio) {
        $_SESSION['error'] = 'El servicio de esta cita ya no existe.';
        header('Location: ../views/citas.php');
        exit();
    }
    $nombre = (string)$servicio['nombre'];

    if ($nombre === 'Desparasitación') {
        header('Location: ../views/desparasitacion.php?id_consulta=' . $id);
        exit();
    }

    // Todo servicio de Salud se atiende con ficha medica
    $clasificacion = ConexionesClientes::consultarServicioPorCategoria((string)$idServicio);
    if (($clasificacion['categoria'] ?? '') === 'Salud') {
        header('Location: FichaMedicaController.php?id_consulta=' . $id);
        exit();
    }

    if ($nombre === 'Corte de uñas') {
        header('Location: ../views/corte_unias.php?id_consulta=' . $id);
        exit();
    }
    if (stripos($nombre, 'Baño') === 0) { // "Baño" o "Baño y secado"
        header('Location: ../views/servicioBanio.php?id_consulta=' . $id);
        exit();
    }
    if ($nombre === 'Corte de pelo') {
        header('Location: ../views/servicioCortepelo.php?id_consulta=' . $id);
        exit();
    }

    // Lo demas usa el formulario general
    header('Location: ../views/servicioGeneral.php?id_consulta=' . $id . '&nombreServicio=' . urlencode($nombre));
    exit();
}

$idCita = (int)($_GET['id_consulta'] ?? 0);
if ($idCita <= 0) {
    header('Location: ../views/citas.php');
    exit();
}
// Solo se abre el formulario si la cita sigue pendiente
exigirCitaPendiente($idCita);
irAFormularioDeCita($idCita);
