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

    // La mascota llego: queda en su jaula
    if ($accion === 'reservacion_en_jaula') {
        $id = filter_var($datos['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            errorHotelAccion(422, 'La reservación seleccionada no es válida.');
        }
        $resultado = Hotel::marcarEnJaula($id);
        if (isset($resultado['error'])) {
            errorHotelAccion(409, $resultado['error']);
        }
        responderHotelAccion(200, ['exito' => true, 'estado' => $resultado['estado']]);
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

    // ---------- Detalles hotel ----------
    if (in_array($accion, ['detalle_aviso', 'detalle_adopcion', 'detalle_fallecida'], true)) {
        $id = filter_var($datos['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id < 1) {
            errorHotelAccion(422, 'La reservación seleccionada no es válida.');
        }
        $reservacion = Hotel::reservacionAbierta($id);
        if ($reservacion === null) {
            errorHotelAccion(409, 'La reservación ya no está abierta.');
        }
        // Detalles hotel solo trabaja con mascotas que ya llegaron (En jaula)
        if (strtolower(trim((string) $reservacion['estado'])) !== 'en jaula') {
            errorHotelAccion(409, 'Esta mascota no está en jaula. Primero marca que llegó en la pestaña Hotel.');
        }

        // Aviso al dueno: la estadia esta por vencer o ya se vencio
        if ($accion === 'detalle_aviso') {
            try {
                enviarCorreoHotel(
                    (string) $reservacion['correo'],
                    (string) $reservacion['cliente'],
                    'Estadía de ' . $reservacion['mascota_nombre'] . ' - PetCare',
                    'Su mascota ' . $reservacion['mascota_nombre'] . ' está cerca de superar los días de estadía '
                        . '(fecha de salida: ' . date('d/m/Y', strtotime((string) $reservacion['fecha_salida'])) . '). '
                        . 'Repórtese a la sucursal o pague más tiempo de estadía. '
                        . 'De lo contrario, su mascota será puesta en adopción y venta dentro del negocio.'
                );
            } catch (Throwable $e) {
                error_log('No se pudo enviar el aviso de estadía: ' . $e->getMessage());
                errorHotelAccion(502, 'No se pudo enviar el correo al dueño: ' . $e->getMessage());
            }
            Hotel::marcarAvisoEnviado($id);
            responderHotelAccion(200, ['exito' => true, 'mensaje' => 'Aviso enviado a ' . $reservacion['correo'] . '.']);
        }

        // Abandono: mas de 10 dias despues de la salida y ya avisado -> Adopcion y venta
        if ($accion === 'detalle_adopcion') {
            // El empleado elige: adopcion (sin precio) o venta (con precio)
            $precio = 0.0;
            if (($datos['destino'] ?? '') === 'venta') {
                $textoPrecio = trim((string) ($datos['precio'] ?? ''));
                if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $textoPrecio) || (float) $textoPrecio <= 0) {
                    errorHotelAccion(422, 'Escribe un precio de venta mayor a $0 con máximo dos decimales.');
                }
                $precio = (float) $textoPrecio;
            }
            $resultado = Hotel::pasarReservacionAAdopcion($id, $precio);
            if (isset($resultado['error'])) {
                errorHotelAccion(409, $resultado['error']);
            }
            $destino = $precio > 0 ? 'venta ($' . number_format($precio, 2) . ')' : 'adopción';
            responderHotelAccion(200, ['exito' => true, 'mensaje' => $reservacion['mascota_nombre'] . ' pasó a Adopción y venta como ' . $destino . '.']);
        }

        // Fallecimiento: se paga el seguro desde la caja abierta, se avisa al dueno y la mascota se desactiva
        if ($accion === 'detalle_fallecida') {
            $causa = trim((string) ($datos['causa'] ?? ''));
            $largoCausa = mb_strlen($causa, 'UTF-8');
            if ($largoCausa < 10 || $largoCausa > 500) {
                errorHotelAccion(422, 'Escribe cómo o por qué falleció (de 10 a 500 caracteres).');
            }
            // Cada mascota tiene su seguro; sin monto capturado no se puede marcar fallecida
            if ($reservacion['mascota_seguro'] === null) {
                errorHotelAccion(409, 'Esta mascota no tiene seguro capturado. Un administrador o gerente debe capturarlo en Editar mascota antes de marcarla fallecida.');
            }
            require_once __DIR__ . '/../models/CorteCaja.php';
            $db = ConexionDB::obtenerConexion();
            $idEmpleado = (int) ($_SESSION['id_empleado'] ?? 0);
            $corte = $idEmpleado > 0 ? CorteCaja::obtenerCorteAbierto($db, $idEmpleado) : null;
            if (!$corte) {
                errorHotelAccion(409, 'Abre tu caja en Corte de caja para pagar el seguro de la mascota.');
            }
            if (CorteCaja::arqueoPendiente((int) $corte['id'])) {
                errorHotelAccion(409, CorteCaja::AVISO_ARQUEO);
            }
            $seguro = round((float) $reservacion['mascota_seguro'], 2);
            // Marcar fallecida y pagar el seguro van juntos: si algo falla no se guarda nada
            $resultado = Hotel::marcarFallecida($id, $causa, function (PDO $conexion) use ($corte, $idEmpleado, $reservacion, $id, $seguro) {
                CorteCaja::registrarMovimiento(
                    $conexion,
                    (int) $corte['id'],
                    $idEmpleado,
                    'gasto',
                    'Pago de seguro por fallecimiento: ' . $reservacion['mascota_nombre'] . ' (HT-' . $id . ')',
                    $seguro,
                    null,
                    'Seguro de mascota del hotel',
                    false
                );
            });
            if (isset($resultado['error'])) {
                errorHotelAccion(409, $resultado['error']);
            }
            $mensaje = 'Se registró el fallecimiento y el pago del seguro ($' . number_format($seguro, 2) . ').';
            try {
                enviarCorreoHotel(
                    (string) $reservacion['correo'],
                    (string) $reservacion['cliente'],
                    'Lamentamos informarle sobre ' . $reservacion['mascota_nombre'] . ' - PetCare',
                    'Con mucha pena le informamos que su mascota ' . $reservacion['mascota_nombre']
                        . ' falleció durante su estadía en nuestro hotel. ' . $causa . ' '
                        . 'Se le paga el seguro de la mascota por $' . number_format($seguro, 2) . ' MXN. '
                        . 'Le pedimos que se comunique con la sucursal o acuda a ella. Lamentamos profundamente su pérdida.'
                );
                $mensaje .= ' Se le envió un correo al dueño.';
            } catch (Throwable $e) {
                error_log('No se pudo enviar el correo de fallecimiento: ' . $e->getMessage());
                $mensaje .= ' No se pudo enviar el correo al dueño; avísale por teléfono.';
            }
            responderHotelAccion(200, ['exito' => true, 'mensaje' => $mensaje]);
        }
    }

    // Monto del seguro por mascota (parametro de configuracion)
    if ($accion === 'seguro_guardar') {
        if (!in_array($rol, ['admin', 'gerente'], true)) {
            errorHotelAccion(403, 'Solo administrador o gerente pueden cambiar el seguro.');
        }
        $monto = $datos['monto'] ?? null;
        if (!is_numeric($monto) || !preg_match('/^\d+(\.\d{1,2})?$/', (string) $monto)) {
            errorHotelAccion(422, 'El seguro debe ser un número con máximo dos decimales.');
        }
        require_once __DIR__ . '/../models/Parametros.php';
        $error = Parametros::guardarSeguroMascota((float) $monto);
        if ($error !== '') {
            errorHotelAccion(422, $error);
        }
        responderHotelAccion(200, ['exito' => true, 'mensaje' => 'Seguro actualizado.']);
    }

    errorHotelAccion(422, 'La acción solicitada no es válida.');
} catch (Throwable $e) {
    error_log('Error al procesar una acción del hotel: ' . $e->getMessage());
    errorHotelAccion(500, 'No fue posible completar la acción. Intenta nuevamente.');
}

// Correo sencillo del hotel al dueno de la mascota (misma configuracion que el aviso de salida)
function enviarCorreoHotel(string $correo, string $nombre, string $asunto, string $texto): void
{
    $correo = trim($correo);
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('El cliente no tiene un correo válido registrado.');
    }

    require_once __DIR__ . '/../../vendor/autoload.php';
    $configuracion = require __DIR__ . '/../../config_correo.php';
    if (!is_array($configuracion)) {
        throw new RuntimeException('No está disponible la configuración del correo.');
    }

    $nombre = trim($nombre) !== '' ? trim($nombre) : 'cliente';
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
    $mail->Subject = $asunto;
    $mail->Body = '<p>Hola, <strong>' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
        . '<p>' . nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8')) . '</p>'
        . '<p>Atentamente,<br>Veterinaria PetCare</p>';
    $mail->AltBody = 'Hola, ' . $nombre . ".\n" . $texto . "\n\nAtentamente,\nVeterinaria PetCare";
    ConexionDB::cerrarConexion();
    $mail->send();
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
    ConexionDB::cerrarConexion();
    $mail->send();
}
