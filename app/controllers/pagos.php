<?php
// Pagos de servicios y de empleados (JSON). Requiere sesion de empleado.
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['usuario']) || empty($_SESSION['id_empleado'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

require_once __DIR__ . '/../models/PagosAdmin.php';

$rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
$idEmpleado = (int)$_SESSION['id_empleado'];
$d = json_decode(file_get_contents('php://input'), true) ?: [];
$accion = (string)($d['accion'] ?? '');
$soloAdmin = in_array($accion, ['abonar_caja', 'guardar_sueldo', 'pagar_empleado', 'devolver', 'pagar_pedido'], true);
if ($soloAdmin && !in_array($rol, ['admin', 'gerente'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Solo el administrador o gerente puede hacer esta operación.']);
    exit;
}

try {
    $db = ConexionDB::obtenerConexion();
    switch ($accion) {
        case 'registrar_pago':
            if (!isset($d['monto']) || !is_numeric($d['monto'])) {
                $r = ['ok' => false, 'error' => 'Captura un abono válido.'];
                break;
            }
            $r = PagosAdmin::registrarPagoServicio(
                $db, (string)($d['tipo'] ?? 'cita'), (int)($d['id'] ?? $d['id_cita'] ?? 0), (float)($d['monto'] ?? 0), (string)($d['metodo'] ?? ''),
                (array)($d['tarjeta'] ?? []), (string)($d['referencia'] ?? ''), $idEmpleado
            );
            break;
        case 'devolver':
            $r = PagosAdmin::devolver($db, (string)($d['tipo'] ?? 'cita'), (int)($d['id'] ?? 0), $idEmpleado);
            break;
        case 'pagar_empleado':
            // Nomina por quincena: AAAA-MM-Q1 o AAAA-MM-Q2
            // Solo se paga la quincena en curso (ni futuras ni pasadas)
            $periodo = (string)($d['periodo'] ?? '');
            if ($periodo === '') {
                $periodo = PagosAdmin::periodoQuincena();
            }
            if ($periodo !== PagosAdmin::periodoQuincena()) {
                $r = ['ok' => false, 'error' => 'Solo se puede pagar la quincena en curso.'];
                break;
            }
            $r = PagosAdmin::pagarEmpleado($db, $idEmpleado, (int)($d['id_empleado'] ?? 0), $periodo);
            break;
        case 'pagar_pedido':
            if (!isset($d['id']) || !is_numeric($d['id']) || (int)$d['id'] <= 0) {
                $r = ['ok' => false, 'error' => 'Pedido no válido.'];
                break;
            }
            $r = PagosAdmin::pagarPedido($db, (int)$d['id'], $idEmpleado);
            break;
        case 'abonar_caja':
            if (!isset($d['monto']) || !is_numeric($d['monto'])) {
                $r = ['ok' => false, 'error' => 'Captura un monto válido.'];
                break;
            }
            $r = PagosAdmin::abonarCaja($db, $idEmpleado, (float)($d['monto'] ?? 0), (string)($d['concepto'] ?? ''));
            break;
        case 'meter_pago_externo':
            $r = PagosAdmin::meterPagoExternoACaja($db, (string)($d['tipo'] ?? ''), (int)($d['id'] ?? 0), $idEmpleado);
            break;
        case 'guardar_sueldo':
            $r = ['ok' => isset($d['sueldo']) && is_numeric($d['sueldo']) && PagosAdmin::guardarSueldo($db, (int)($d['id_empleado'] ?? 0), (float)$d['sueldo'])];
            if (!$r['ok']) {
                $r['error'] = 'Sueldo no válido.';
            }
            break;
        default:
            $r = ['ok' => false, 'error' => 'Acción no válida.'];
    }
} catch (Throwable $e) {
    error_log('pagos.php ' . $e->getMessage());
    $r = ['ok' => false, 'error' => 'Ocurrió un error al procesar el pago.'];
}
echo json_encode($r);
