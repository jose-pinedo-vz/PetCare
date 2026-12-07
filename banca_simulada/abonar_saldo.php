<?php
// Abona saldo a una tarjeta del banco simulado (para recargar tarjetas de prueba)
header('Content-Type: application/json');
require_once 'conexion_banco.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'mensaje' => 'Solicitud no válida.']);
    exit;
}

$tarjeta = str_replace([' ', '-'], '', trim($_POST['card_number'] ?? ''));
$montoTexto = trim((string)($_POST['monto'] ?? ''));

if (!preg_match('/^\d{16}$/', $tarjeta)) {
    echo json_encode(['status' => 'error', 'mensaje' => 'Ingresa un número de tarjeta válido.']);
    exit;
}
// Monto mayor a 0, hasta 2 decimales y maximo $100,000 por abono
if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $montoTexto) || (float)$montoTexto <= 0 || (float)$montoTexto > 100000) {
    echo json_encode(['status' => 'error', 'mensaje' => 'El monto debe ser mayor a $0 y hasta $100,000, con máximo 2 decimales.']);
    exit;
}
$monto = round((float)$montoTexto, 2);

try {
    $pdoBanco->beginTransaction();
    $stmt = $pdoBanco->prepare("SELECT id, saldo, estado FROM cuentas_bancarias WHERE numero_tarjeta = ? FOR UPDATE");
    $stmt->execute([$tarjeta]);
    $cuenta = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cuenta) {
        $pdoBanco->rollBack();
        echo json_encode(['status' => 'error', 'mensaje' => 'Tarjeta no encontrada.']);
        exit;
    }
    if ($cuenta['estado'] !== 'activa') {
        $pdoBanco->rollBack();
        echo json_encode(['status' => 'error', 'mensaje' => 'La tarjeta está bloqueada; no se puede abonar.']);
        exit;
    }

    $pdoBanco->prepare("UPDATE cuentas_bancarias SET saldo = saldo + ? WHERE id = ?")->execute([$monto, $cuenta['id']]);
    // Queda en el historial de transacciones como deposito
    $folio = 'DEP-' . date('ymdHis') . random_int(10, 99);
    $pdoBanco->prepare(
        "INSERT INTO transacciones_bancarias (folio, numero_tarjeta, monto, comercio, codigo_respuesta, estado_transaccion)
         VALUES (?, ?, ?, 'Abono de saldo', '00', 'Deposito')"
    )->execute([$folio, $tarjeta, $monto]);
    $pdoBanco->commit();

    $nuevo = round((float)$cuenta['saldo'] + $monto, 2);
    echo json_encode([
        'status' => 'success',
        'mensaje' => 'Se abonaron $' . number_format($monto, 2) . '. Folio ' . $folio . '.',
        'saldo' => number_format($nuevo, 2, '.', ',')
    ]);
} catch (Throwable $e) {
    if ($pdoBanco->inTransaction()) {
        $pdoBanco->rollBack();
    }
    error_log('Abono banco: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'mensaje' => 'No se pudo abonar el saldo.']);
}
