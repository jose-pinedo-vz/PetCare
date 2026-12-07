<?php
// Un servicio de una cita se registra una sola vez: si la cita ya no esta pendiente
// (ya se atendio o se cancelo) se regresa a Citas con el aviso.
require_once __DIR__ . '/../models/conexion_db.php';

function exigirCitaPendiente(int $idCita, ?callable $servicioValido = null): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $estado = false;
    $cita = false;
    if ($idCita > 0) {
        $consulta = ConexionDB::obtenerConexion()->prepare("SELECT LOWER(TRIM(c.estado_cita)) AS estado, s.nombre, s.categoria FROM citas c LEFT JOIN servicios s ON s.id_servicio = c.servicio WHERE c.id_cita = ?");
        $consulta->execute([$idCita]);
        $cita = $consulta->fetch(PDO::FETCH_ASSOC);
        $estado = $cita ? $cita['estado'] : false;
    }
    if ($estado === 'pendiente' && $servicioValido !== null && !$servicioValido((string)($cita['nombre'] ?? ''), (string)($cita['categoria'] ?? ''))) {
        $_SESSION['error'] = 'Este formulario no corresponde al servicio de la cita.';
        header('Location: ../views/citas.php');
        exit();
    }
    if ($estado === 'pendiente') {
        return;
    }
    $_SESSION['error'] = $estado === false
        ? 'La cita no existe.'
        : 'Esta cita ya fue atendida o cancelada; su servicio no se puede registrar otra vez.';
    header('Location: ../views/citas.php');
    exit();
}

// Revisa los campos de un formulario de servicio: "Otro" sin escribir cual,
// y observaciones o condiciones con puros numeros. $error manda el mensaje y regresa al formulario.
function revisarCamposServicio(callable $error): void
{
    foreach ($_POST as $campo => $valor) {
        if (!is_string($valor)) {
            continue;
        }
        $valor = trim($valor);
        if ($valor === 'Otro') {
            $error('Escribe cuál es la opción "Otro".');
            exit();
        }
        if ($valor !== '' && preg_match('/observ|condicion/i', (string) $campo) && !preg_match('/\p{L}/u', $valor)) {
            $error('Las observaciones y condiciones deben llevar texto, no solo números.');
            exit();
        }
    }
}
