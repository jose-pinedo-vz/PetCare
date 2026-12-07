<?php
session_start();

$token = $_POST['registro_token'] ?? '';
if (empty($_SESSION['registro_token']) || !hash_equals($_SESSION['registro_token'], $token)) {
    header('Location: ../views/cliente/' . (!empty($_SESSION['id_cliente']) ? 'mis_mascotas.php' : 'crear_cuenta.php'));
    exit;
}

$usuario  = trim($_POST['usuario'] ?? '');
$correo   = trim($_POST['correo'] ?? '');
$contrasena = $_POST['contrasena'] ?? '';
$confirmar  = $_POST['confirmar_contrasena'] ?? '';
$nombres  = trim($_POST['nombres'] ?? '');
$apellidos  = trim($_POST['apellidos'] ?? '');
$telefono  = trim($_POST['telefono'] ?? '');
$emergencia_nombre  = trim($_POST['emergencia_nombre'] ?? '');
$emergencia_telefono  = trim($_POST['emergencia_telefono'] ?? '');

$errores = [];
// Solo letras y espacios
// Nombres de persona: letras, espacios, punto, apostrofo o guion
$soloLetras = "/^\p{L}[\p{L} .'\-]*$/u";

if ($usuario === '') {
    $errores[] = 'El nombre de usuario es obligatorio.';
} elseif (strlen($usuario) > 30) {
    $errores[] = 'El nombre de usuario no puede tener más de 30 letras.';
} elseif (str_contains($usuario, ' ')) {
    $errores[] = 'El nombre de usuario no debe contener espacios.';
} elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $usuario)) {
    $errores[] = 'El nombre de usuario solo puede tener letras sin acentos, números y guion bajo (_).';
}

if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) { 
    $errores[] = 'Formato de correo inválido.';
} elseif (strlen($correo) > 100) {
    $errores[] = 'El correo no puede tener más de 100 caracteres.';
}

if (mb_strlen($contrasena, 'UTF-8') < 6) {
    $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
} elseif (mb_strlen($contrasena, 'UTF-8') > 20) {
    $errores[] = 'La contraseña no puede tener más de 20 caracteres.';
} elseif ($contrasena != $confirmar) {
    $errores[] = 'Las contraseñas no coinciden.';
}

if ($nombres === '') {
    $errores[] = 'Los nombres son obligatorios.';
} elseif (mb_strlen($nombres) < 3) {
    $errores[] = 'El nombre debe tener al menos 3 caracteres.';
} elseif (mb_strlen($nombres) > 50) {
    $errores[] = 'Los nombres no pueden tener más de 50 letras.';
} elseif (!preg_match($soloLetras, $nombres)) {
    $errores[] = 'El nombre solo puede llevar letras, espacios, punto, apóstrofo o guion.';
}

if ($apellidos === '') {
    $errores[] = 'Los apellidos son obligatorios.';
} elseif (mb_strlen($apellidos) > 100) {
    $errores[] = 'Los apellidos no pueden tener más de 100 letras.';
} elseif (!preg_match($soloLetras, $apellidos)) {
    $errores[] = 'El apellido solo puede llevar letras, espacios, punto, apóstrofo o guion.';
}

// Teléfonos de 10 dígitos y distintos
if (!preg_match('/^[0-9]{10}$/', $telefono)) {
    $errores[] = 'El teléfono debe tener 10 dígitos.';
} elseif (preg_match('/^(\d)\1+$/', $telefono)) {
    $errores[] = 'El teléfono no es válido.';
}

if (!preg_match('/^[0-9]{10}$/', $emergencia_telefono)) {
    $errores[] = 'El teléfono de emergencia debe tener 10 dígitos.';
} elseif (preg_match('/^(\d)\1+$/', $emergencia_telefono)) {
    $errores[] = 'El teléfono de emergencia no es válido.';
} elseif ($emergencia_telefono === $telefono) {
    $errores[] = 'El teléfono de emergencia debe ser distinto a tu teléfono.';
}

if ($emergencia_nombre === '') {
    $errores[] = 'El nombre de emergencia es obligatorio.';
} elseif (mb_strlen($emergencia_nombre) > 100) {
    $errores[] = 'El nombre de emergencia no puede tener más de 100 letras.';
} elseif (!preg_match($soloLetras, $emergencia_nombre)) {
    $errores[] = 'El nombre de emergencia solo puede llevar letras, espacios, punto, apóstrofo o guion.';
}

if (count($errores) > 0) {
    $old = $_POST;
    unset($old['contrasena'], $old['confirmar_contrasena']);
    $_SESSION['errores'] = $errores;
    $_SESSION['old'] = $old;
    header('Location: ../views/cliente/crear_cuenta.php');
    exit;
}

require_once __DIR__ . '/../models/Cliente.php';

// Mismo correo o telefono que otro cliente (tambien los de sucursal y los dados de baja)
if (Cliente::estaRegistrado($correo, $telefono)) {
    $old = $_POST;
    unset($old['contrasena'], $old['confirmar_contrasena']);
    $_SESSION['errores'] = ['Ese correo o teléfono ya está registrado.'];
    // La vista muestra los enlaces para iniciar sesion o activar la cuenta
    $_SESSION['ya_registrado'] = true;
    $_SESSION['old'] = $old;
    header('Location: ../views/cliente/crear_cuenta.php');
    exit;
}

$resultado = Cliente::registrarCuenta([
    'usuario' => $usuario,
    'nombre' => $nombres,
    'apellido' => $apellidos,
    'telefono' => $telefono,
    'correo' => $correo,
    'contacto_emergencia' => $emergencia_nombre,
    'telefono_emergencia' => $emergencia_telefono,
    'contrasena' => password_hash($contrasena, PASSWORD_DEFAULT),
]);

if (!$resultado['exito']) {
    $old = $_POST;
    unset($old['contrasena'], $old['confirmar_contrasena']);
    $_SESSION['errores'] = [$resultado['mensaje']];

    $_SESSION['nombre'] = trim($_POST['usuario'] ?? '');
    $_SESSION['errores'] = [$resultado['mensaje']];


    $_SESSION['old'] = $old;
    header('Location: ../views/cliente/crear_cuenta.php');
    exit;
}

unset($_SESSION['registro_token']);
$_SESSION['id_cliente'] = $resultado['id'];
$_SESSION['cliente_nombre'] = $nombres;
$_SESSION['mascota_exito'] = 'Cuenta creada con éxito. Bienvenido a PetCare.';
header('Location: ../views/cliente/mis_mascotas.php');
exit;
