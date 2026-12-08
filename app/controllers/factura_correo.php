<?php
declare(strict_types=1);

// Arma el PDF de la factura y lo manda al correo del cliente
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../models/ventas.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function hf($t): string { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); }
function mf($n): string { return '$' . number_format((float)$n, 2); }

// HTML de la factura con el detalle de la venta
function facturaHtml(array $d): string
{
    $f = $d['factura'];
    $filas = '';
    foreach ($d['productos'] as $x) {
        $filas .= '<tr><td>' . hf($x['nombre']) . '</td><td class="r">' . (int)$x['cantidad'] . '</td><td class="r">' . mf($x['subtotal']) . '</td></tr>';
    }
    foreach ($d['servicios'] as $x) {
        $filas .= '<tr><td>' . hf($x['nombre']) . '</td><td class="r">1</td><td class="r">' . mf($x['subtotal']) . '</td></tr>';
    }

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}
h1{font-size:20px;margin:0;color:#0b6b6b} .m{color:#666}
table{width:100%;border-collapse:collapse;margin-top:12px}
th{background:#0b6b6b;color:#fff;text-align:left;padding:6px} td{padding:6px;border-bottom:1px solid #ddd}
.r{text-align:right} .caja{border:1px solid #ccc;padding:8px;margin-top:12px}
.tot td{border:0;padding:3px 6px} .fuerte{font-weight:bold;font-size:13px}
</style></head><body>
<h1>PetCare</h1><div class="m">Factura de venta ' . hf($d['folio']) . ' · ' . hf(substr((string)$d['fecha'], 0, 16)) . '</div>
<div class="caja"><strong>Datos fiscales del cliente</strong><br>
RFC: ' . hf($f['rfc'] ?? '') . '<br>Razón social: ' . hf($f['razon_social'] ?? '') . '<br>
C.P.: ' . hf($f['codigo_postal'] ?? '') . '<br>Correo: ' . hf($f['correo'] ?? '') . '</div>
<table><thead><tr><th>Concepto</th><th class="r">Cant.</th><th class="r">Importe</th></tr></thead><tbody>' . $filas . '</tbody></table>
<table class="tot" style="width:45%;margin-left:55%">
<tr><td>Subtotal</td><td class="r">' . mf($d['subtotal']) . '</td></tr>
<tr><td>IVA 16%</td><td class="r">' . mf($d['iva']) . '</td></tr>
<tr class="fuerte"><td>Total</td><td class="r">' . mf($d['total']) . ' MXN</td></tr></table>
<p class="m">Forma de pago: ' . hf(ucfirst((string)$d['forma_pago'])) . '. Documento informativo generado por el sistema PetCare.</p>
</body></html>';
}

// PDF ya renderizado
function facturaDompdf(array $d): Dompdf
{
    $op = new Options();
    $op->set('isRemoteEnabled', false);
    $dompdf = new Dompdf($op);
    $dompdf->loadHtml(facturaHtml($d), 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    return $dompdf;
}

// Manda la factura en PDF al correo guardado; regresa true si se envio
function enviarFacturaPorCorreo(int $idVenta): bool
{
    try {
        $d = Ventas::detalleVenta($idVenta);
        if (!$d || empty($d['factura']) || !is_array($d['factura'])) {
            return false;
        }
        $correo = trim((string)($d['factura']['correo'] ?? ''));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $configuracion = require __DIR__ . '/../../config_correo.php';
        if (!is_array($configuracion)) {
            return false;
        }

        $pdf = facturaDompdf($d)->output();
        $razon = (string)($d['factura']['razon_social'] ?? '');
        $folio = (string)$d['folio'];

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Host = (string)($configuracion['host'] ?? '');
        $mail->SMTPAuth = true;
        $mail->Username = (string)($configuracion['username'] ?? '');
        $mail->Password = (string)($configuracion['password'] ?? '');
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int)($configuracion['port'] ?? 587);
        $mail->setFrom($mail->Username, (string)($configuracion['from_name'] ?? 'PetCare'));
        $mail->addAddress($correo, $razon);
        $mail->addReplyTo($mail->Username, (string)($configuracion['from_name'] ?? 'PetCare'));
        $mail->isHTML(true);
        $mail->Subject = 'Factura de la venta ' . $folio . ' - PetCare';
        $mail->Body = '<p>Hola, <strong>' . hf($razon) . '</strong>.</p>'
            . '<p>Te enviamos adjunta la factura de tu compra ' . hf($folio) . ' por ' . mf($d['total']) . ' MXN.</p>'
            . '<p>Gracias por tu preferencia.<br>Veterinaria PetCare</p>';
        $mail->AltBody = 'Hola, ' . $razon . ".\nTe enviamos adjunta la factura de tu compra " . $folio
            . ' por ' . mf($d['total']) . " MXN.\n\nGracias por tu preferencia.\nVeterinaria PetCare";
        $mail->addStringAttachment($pdf, 'Factura_' . $folio . '.pdf', 'base64', 'application/pdf');
        ConexionDB::cerrarConexion();
        $mail->send();
        return true;
    } catch (Throwable $e) {
        error_log('factura_correo: ' . $e->getMessage());
        return false;
    }
}
