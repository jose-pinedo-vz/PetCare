<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

function responderHotelAccion(int $codigo, array $respuesta): void
{
    http_response_code($codigo);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function errorHotelAccion(int $codigo, string $mensaje): void
{
    responderHotelAccion($codigo, ['exito' => false, 'mensaje' => $mensaje]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorHotelAccion(405, 'Método no permitido.');
}

$rol = strtolower(trim((string) ($_SESSION['rol'] ?? '')));
if (
    empty($_SESSION['usuario']) ||
    !in_array($rol, ['admin', 'gerente', 'hotelero', 'recepcionista'], true)
) {
    errorHotelAccion(403, 'No tienes permiso para realizar esta acción.');
}

$cuerpo = file_get_contents('php://input');
if ($cuerpo === false || $cuerpo === '' || strlen($cuerpo) > 8192) {
    errorHotelAccion(400, 'La solicitud está vacía o supera el tamaño permitido.');
}

try {
    $datos = json_decode($cuerpo, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    errorHotelAccion(400, 'La solicitud no tiene un formato válido.');
}

if (!is_array($datos)) {
    errorHotelAccion(400, 'La solicitud no tiene un formato válido.');
}
if (
    !is_string($datos['csrf'] ?? null) ||
    !isset($_SESSION['csrf_hotel']) ||
    !hash_equals($_SESSION['csrf_hotel'], $datos['csrf'])
) {
    errorHotelAccion(403, 'La sesión expiró. Recarga la página e inténtalo nuevamente.');
}

require_once __DIR__ . '/../models/Hotel.php';

$accion = is_string($datos['accion'] ?? null) ? $datos['accion'] : '';
try {
    if ($accion === 'avisar_salidas') {
        $notificadas = [];
        $fallidas = 0;
        foreach (Hotel::obtenerAvisosSalidaPendientes() as $aviso) {
            try {
                if (Hotel::procesarAvisoSalidaPendiente(
                    (int) $aviso['id_reservacion'],
                    'enviarAvisoSalidaHotel'
                )) {
                    $notificadas[] = (int) $aviso['id_reservacion'];
                }
            } catch (Throwable $e) {
                $fallidas++;
                error_log('No se pudo enviar un aviso de salida del hotel: ' . $e->getMessage());
            }
        }

        responderHotelAccion(200, [
            'exito' => true,
            'notificadas' => $notificadas,
            'fallidas' => $fallidas,
        ]);
    }

    if ($accion === 'reservacion_extender') {
        $id = filter_var($datos['id'] ?? null, FILTER_VALIDATE_INT);
        $dias = filter_var($datos['dias'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            errorHotelAccion(422, 'La reservación seleccionada no es válida.');
        }
        if ($dias === false || $dias === null || $dias < 1 || $dias > 365) {
            errorHotelAccion(422, 'Indica entre 1 y 365 días para la extensión.');
        }

        $resultado = Hotel::extenderReservacion($id, $dias);
        if (isset($resultado['error'])) {
            errorHotelAccion(409, $resultado['error']);
        }
        responderHotelAccion(200, ['exito' => true, 'fecha_salida' => $resultado['fecha_salida']]);
    }

    if ($accion === 'jaula_crear') {
        $tamano = is_string($datos['tamano'] ?? null) ? trim($datos['tamano']) : '';
        if (!in_array($tamano, ['chico', 'mediano', 'grande'], true)) {
            errorHotelAccion(422, 'Selecciona un tamaño de jaula válido.');
        }
        $jaula = Hotel::insertarJaula($tamano);
        responderHotelAccion(201, ['exito' => true, 'jaula' => $jaula]);
    }

    if (in_array($accion, ['jaula_eliminar', 'jaula_mantenimiento', 'jaula_disponible'], true)) {
        $id = filter_var($datos['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            errorHotelAccion(422, 'La jaula seleccionada no es válida.');
        }

        if ($accion === 'jaula_eliminar') {
            if (!Hotel::eliminarJaulaDisponible($id)) {
                errorHotelAccion(409, 'Solo se pueden eliminar jaulas disponibles.');
            }
            responderHotelAccion(200, ['exito' => true]);
        }

        $estado = $accion === 'jaula_mantenimiento' ? 'mantenimiento' : 'disponible';
        if (!Hotel::actualizarEstadoJaulaDisponible($id, $estado)) {
            errorHotelAccion(409, 'No se pudo actualizar el estado de la jaula.');
        }
        responderHotelAccion(200, ['exito' => true]);
    }

    if (in_array($accion, ['reservacion_cancelar', 'reservacion_no_asistio', 'reservacion_finalizar'], true)) {
        $id = filter_var($datos['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            errorHotelAccion(422, 'La reservación seleccionada no es válida.');
        }

        $accionModelo = substr($accion, strlen('reservacion_'));
        $resultado = Hotel::actualizarEstadoReservacion($id, $accionModelo);
        if (isset($resultado['error'])) {
            errorHotelAccion(409, $resultado['error']);
        }
        responderHotelAccion(200, ['exito' => true, 'estado' => $resultado['estado']]);
    }

    errorHotelAccion(422, 'La acción solicitada no es válida.');
} catch (Throwable $e) {
    error_log('Error al procesar una acción del hotel: ' . $e->getMessage());
    errorHotelAccion(500, 'No fue posible completar la acción. Intenta nuevamente.');
}

function enviarAvisoSalidaHotel(array $aviso): void
{
    $correo = trim((string) ($aviso['correo'] ?? ''));
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('El cliente no tiene un correo válido registrado.');
    }

    require_once __DIR__ . '/../../vendor/autoload.php';
    $configuracion = require __DIR__ . '/../../config_correo.php';
    if (!is_array($configuracion)) {
        throw new RuntimeException('No está disponible la configuración del correo.');
    }

    $nombre = trim((string) ($aviso['cliente'] ?? 'cliente'));
    $mascota = trim((string) ($aviso['mascota'] ?? 'su mascota'));
    $salida = new DateTimeImmutable((string) $aviso['fecha_salida']);
    $salidaTexto = $salida->format('d/m/Y');
    if (strpos((string) $aviso['fecha_salida'], ':') !== false) {
        $salidaTexto .= ' a las ' . $salida->format('H:i');
    }

    $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $mascotaSegura = htmlspecialchars($mascota, ENT_QUOTES, 'UTF-8');
    $salidaSegura = htmlspecialchars($salidaTexto, ENT_QUOTES, 'UTF-8');
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->CharSet = 'UTF-8';
    $mail->Host = (string) ($configuracion['host'] ?? '');
    $mail->SMTPAuth = true;
    $mail->Username = (string) ($configuracion['username'] ?? '');
    $mail->Password = (string) ($configuracion['password'] ?? '');
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) ($configuracion['port'] ?? 587);
    $mail->setFrom($mail->Username, (string) ($configuracion['from_name'] ?? 'PetCare'));
    $mail->addAddress($correo, $nombre);
    $mail->addReplyTo($mail->Username, (string) ($configuracion['from_name'] ?? 'PetCare'));
    $mail->isHTML(true);
    $mail->Subject = 'Recordatorio de salida de ' . $mascota . ' - PetCare';
    $mail->Body = '<p>Hola, <strong>' . $nombreSeguro . '</strong>.</p>'
        . '<p>Te recordamos que mañana, ' . $salidaSegura . ', vence la fecha de salida de '
        . $mascotaSegura . '. Por favor, acude por tu mascota.</p>'
        . '<p>Si necesitas extender su estadía, comunícate con la veterinaria PetCare para solicitarlo.</p>'
        . '<p>Atentamente,<br>Veterinaria PetCare</p>';
    $mail->AltBody = 'Hola, ' . $nombre . ".\n"
        . 'Te recordamos que mañana, ' . $salidaTexto . ', vence la fecha de salida de '
        . $mascota . ". Por favor, acude por tu mascota.\n"
        . 'Si necesitas extender su estadía, comunícate con la veterinaria PetCare para solicitarlo.'
        . "\n\nAtentamente,\nVeterinaria PetCare";
    $mail->send();
}
