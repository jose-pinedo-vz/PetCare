<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Mismos roles que pueden ver el inventario
if (!isset($_SESSION['usuario'])
    || !in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente', 'vendedor'], true)) {
    header('Location: ../views/login.php');
    exit;
}
require_once __DIR__ . '/../models/UsoInterno.php';

$volver = '../views/inventario.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !hash_equals((string)($_SESSION['csrf_inventario'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
    $_SESSION['error_eliminar_producto'] = 'La solicitud no es válida. Recarga la página.';
    header('Location: ' . $volver);
    exit;
}

$idProducto = (int)($_POST['id_producto'] ?? 0);
$cantidad = filter_var($_POST['cantidad'] ?? '', FILTER_VALIDATE_INT);
$motivo = trim((string)($_POST['motivo'] ?? ''));
$empleado = (int)($_SESSION['id_empleado'] ?? 0);

if ($cantidad === false || $cantidad < 1) {
    $_SESSION['error_eliminar_producto'] = 'Captura una cantidad entera mayor a cero.';
} elseif ($motivo === '' || mb_strlen($motivo) > 150) {
    $_SESSION['error_eliminar_producto'] = 'Escribe para qué se usa el producto (máximo 150 caracteres).';
} elseif ($empleado < 1) {
    $_SESSION['error_eliminar_producto'] = 'Tu usuario no tiene empleado asociado.';
} else {
    $r = UsoInterno::extraer($idProducto, (int)$cantidad, $motivo, $empleado);
    if ($r['ok']) {
        $_SESSION['exito_producto'] = 'Se extrajeron ' . $cantidad . ' pieza(s) de ' . $r['nombre']
            . ' para uso de la veterinaria. Costo cargado a la veterinaria: $' . number_format($r['costo'], 2) . '.';
    } else {
        $_SESSION['error_eliminar_producto'] = $r['error'];
    }
}
header('Location: ' . $volver);
exit;
