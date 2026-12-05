<?php
// Solo personal con sesion iniciada puede usar las acciones del sistema.
// Las peticiones de datos (JSON) reciben 401; las de formulario regresan al login.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['usuario'])) {
    $esPeticionDatos = stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false
        || isset($_GET['accion']);
    if ($esPeticionDatos) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'exito' => false, 'error' => 'Sesión no válida.', 'mensaje' => 'Sesión no válida.']);
    } else {
        header('Location: ../views/login.php');
    }
    exit;
}
