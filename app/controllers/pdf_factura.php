<?php
declare(strict_types=1);

// Factura de una venta en PDF (solo si la venta tiene datos fiscales guardados).
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    http_response_code(403);
    exit('Inicia sesión para descargar la factura.');
}
require_once __DIR__ . '/../controllers/requiere_rol.php';
requiereRol(['admin', 'gerente', 'vendedor', 'recepcionista', 'cajero']);

require_once __DIR__ . '/factura_correo.php'; // arma el PDF

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id < 1) {
    http_response_code(400);
    exit('La venta no es válida.');
}

try {
    $d = Ventas::detalleVenta((int)$id);
} catch (Throwable $e) {
    error_log('pdf_factura: ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudo generar la factura.');
}
if (!$d) {
    http_response_code(404);
    exit('La venta no existe.');
}
if (empty($d['factura']) || !is_array($d['factura'])) {
    http_response_code(409);
    exit('Esta venta no tiene factura solicitada.');
}
$dompdf = facturaDompdf($d);
$dompdf->stream('Factura_' . $d['folio'] . '.pdf', ['Attachment' => false]);
