<?php
session_start();

require_once __DIR__ . '/../models/Cliente.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/cliente/recuperar_contrasena.php');
    exit;
}

$token = is_string($_POST['token'] ?? null) ? trim($_POST['token']) : '';
$contrasena = is_string($_POST['contrasena'] ?? null) ? $_POST['contrasena'] : '';
$confirmar = is_string($_POST['confirmar_contrasena'] ?? null) ? $_POST['confirmar_contrasena'] : '';
$usuario = is_string($_POST['usuario'] ?? null) ? trim($_POST['usuario']) : '';

$volver = '../views/cliente/restablecer_contrasena.php?token=' . urlencode($token);

// El token se valida otra vez (pudo expirar o ya haberse usado)
$cliente = Cliente::obtenerPorTokenRecuperacion($token);
if ($cliente === null) {
    header('Location: ' . $volver);
    exit;
}

// Ficha creada en sucursal (sin usuario): ademas de la contrasena elige su usuario
$activar = trim((string) ($cliente['usuario'] ?? '')) === '';

$errores = [];
if ($activar) {
    // Mismas reglas que al crear cuenta
    if ($usuario === '') {
        $errores[] = 'El nombre de usuario es obligatorio.';
    } elseif (strlen($usuario) > 30) {
        $errores[] = 'El nombre de usuario no puede tener más de 30 letras.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $usuario)) {
        $errores[] = 'El nombre de usuario solo puede tener letras sin acentos, números y guion bajo (_).';
    } elseif (Cliente::usuarioEnUso($usuario)) {
        $errores[] = 'Ese nombre de usuario ya está en uso.';
    }
}
if (mb_strlen($contrasena, 'UTF-8') < 6) {
    $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
} elseif (mb_strlen($contrasena, 'UTF-8') > 20) {
    $errores[] = 'La contraseña no puede tener más de 20 caracteres.';
} elseif ($contrasena !== $confirmar) {
    $errores[] = 'Las contraseñas no coinciden.';
}

if (count($errores) > 0) {
    $_SESSION['errores'] = $errores;
    $_SESSION['old'] = ['usuario' => $usuario];
    header('Location: ' . $volver);
    exit;
}

// Mismo hash que el registro. El UPDATE borra el token: solo sirve una vez
$hashContrasena = password_hash($contrasena, PASSWORD_DEFAULT);
$guardado = $activar
    ? Cliente::activarCuentaPorToken($token, $usuario, $hashContrasena)
    : Cliente::actualizarContrasenaPorToken($token, $hashContrasena);
if (!$guardado) {
    if ($activar) {
        $_SESSION['errores'] = ['No se pudo activar la cuenta. Intenta con otro nombre de usuario.'];
        $_SESSION['old'] = ['usuario' => $usuario];
    }
    // Otro envio lo uso o expiro justo ahora: la vista mostrara "no es valido o ya expiro"
    header('Location: ' . $volver);
    exit;
}

$_SESSION['exito'] = $activar
    ? 'Cuenta activada, ya puedes iniciar sesión con tu usuario'
    : 'Contraseña actualizada, ya puedes iniciar sesión';
header('Location: ../views/cliente/iniciar_sesion.php');
exit;
