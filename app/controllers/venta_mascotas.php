<?php
// Venta y adopcion de mascotas (JSON). Solo admin, gerente y vendedor.
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../models/VentaMascotas.php';

$rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
if (empty($_SESSION['usuario']) || empty($_SESSION['id_empleado']) || !in_array($rol, VentaMascotas::ROLES, true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Solo administrador, gerente o vendedor pueden hacer esta operación.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

$d = json_decode(file_get_contents('php://input'), true) ?: [];
$accion = (string)($d['accion'] ?? '');

try {
    switch ($accion) {
        case 'buscar_cliente':
            $c = VentaMascotas::clientePorTelefono(trim((string)($d['telefono'] ?? '')));
            $r = $c ? ['ok' => true, 'cliente' => $c] : ['ok' => false, 'error' => 'No hay un cliente registrado con ese teléfono.'];
            break;
        case 'entregar':
            $r = VentaMascotas::entregar(
                (int)($d['id_animal'] ?? 0),
                (int)($d['id_cliente'] ?? 0),
                (string)($d['nombre'] ?? ''),
                (string)($d['tamanio'] ?? ''),
                strtolower((string)($d['metodo'] ?? '')),
                is_numeric($d['recibido'] ?? null) ? (float)$d['recibido'] : 0.0,
                (array)($d['pago'] ?? []),
                (int)$_SESSION['id_empleado']
            );
            break;
        default:
            $r = ['ok' => false, 'error' => 'Acción no válida.'];
    }
} catch (Throwable $e) {
    error_log('venta_mascotas.php ' . $e->getMessage());
    $r = ['ok' => false, 'error' => 'Ocurrió un error al procesar la operación.'];
}
echo json_encode($r);
