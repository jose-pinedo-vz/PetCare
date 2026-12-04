<?php
session_start();


// sin cliente en la sesiom no se puede registrar una mascota
$idCliente = (int) ($_SESSION['id_cliente'] ?? 0);
if ($idCliente <= 0) {
    header('Location: ../views/cliente/inicio.php');
    exit;
}

//leer lo que mando el formulario
$nombre = trim($_POST['nombre'] ?? '');
$especie = trim($_POST['especie'] ?? '');
$raza = trim($_POST['raza'] ?? '');
$sexo = trim($_POST['sexo'] ?? '');
$edad = trim($_POST['edad'] ?? '');
$peso = trim($_POST['peso'] ?? '');
$color = trim($_POST['color'] ?? '');
$temperamento = trim($_POST['temperamento'] ?? '');
$tamanio = trim($_POST['tamanio'] ?? '');
$alergias = trim($_POST['alergias'] ?? '');
$condiciones_especiales = trim($_POST['condiciones_especiales'] ?? '');
$enfermedades = trim($_POST['enfermedades'] ?? '');
$medicamentos = trim($_POST['medicamentos'] ?? '');
$ultima_desparasitacion = trim($_POST['ultima_desparasitacion'] ?? '');
$restricciones_para_manejo = trim($_POST['restricciones_para_manejo'] ?? '');
$observaciones = trim($_POST['observaciones'] ?? '');

$errores = [];
// nombre, especie, raza y color (mismas reglas en registrar y editar)
require_once __DIR__ . '/cliente_validar_mascota.php';
$color = validarCamposMascotaCliente($errores, $nombre, $especie, $raza, $color, trim($_POST['color_otro'] ?? ''));

if (!in_array($sexo, ['Hembra', 'Macho'])) {
    $errores[] = '¿Es macho o hembra?';
} 

// Peso opcional (lo registra la veterinaria); si se pone, de 0.1 a 100 kg
$peso = str_replace(',', '.', $peso);
if ($peso === '') {
    $peso = null;
} elseif (!is_numeric($peso) || round((float) $peso, 2) < 0.1 || (float) $peso > 100) {
    $errores[] = 'El peso debe ser de 0.1 a 100 kg.';
} else {
    $peso = round((float) $peso, 2);
}

// Tamaño de la lista
if (!in_array($tamanio, ['Pequeño', 'Mediano', 'Grande', 'Gigante'], true)) {
    $errores[] = 'Elige un tamaño de la lista.';
}

// fecha de nacimiento: obligatoria, no futura y con edad maxima segun la especie
validarFechaNacimientoMascotaCliente($errores, $edad, $especie);

// temperamento: opcional, sin numeros
validarTemperamentoMascotaCliente($errores, $temperamento);

// Ultima desparasitacion obligatoria al registrar
if ($ultima_desparasitacion === '') {
    $errores[] = 'Debe especificar la última desparasitación.';
}

// alergias, enfermedades, medicamentos, desparasitacion, etc.
validarSaludMascotaCliente($errores, [
    'alergias' => $alergias,
    'enfermedades' => $enfermedades,
    'medicamentos' => $medicamentos,
    'condiciones_especiales' => $condiciones_especiales,
    'ultima_desparasitacion' => $ultima_desparasitacion,
    'restricciones_para_manejo' => $restricciones_para_manejo,
    'observaciones' => $observaciones,
], $edad);

// No repetir mascota (mismo nombre y especie)
if (!$errores && Mascota::existeMascotaActiva($nombre, $idCliente, $especie)) {
    $errores[] = 'Ya tienes una mascota registrada llamada ' . $nombre . ' (' . $especie . ').';
}

//foto: se sube aunque haya errores, para que no tenga que elegirla otra vez.
//si no eligio una nueva, se usa la del intento anterior (queda en la sesion)
$rutaFoto = $_SESSION['foto_pendiente_mascota'] ?? null;
if (!empty($_FILES['fotografia']['name'])) {
    require_once __DIR__ . '/ImagenController.php';
    $resultado = ImagenController::subir($_FILES['fotografia']);
    if (!$resultado['exito']) {
        $errores[] = $resultado['mensaje'];
    } else {
        borrarFotoPendienteMascota();   // la anterior ya no se usa
        $rutaFoto = $resultado['ruta'];
        $_SESSION['foto_pendiente_mascota'] = $rutaFoto;
    }
}

if (count($errores) > 0) {
    $_SESSION['errores'] = $errores;
    $_SESSION['old'] = $_POST;
    header('Location: ../views/cliente/registrar_mascota.php');
    exit;
}

//la BD guarda la fecha de nacimiento tal cual
$fechaNacimiento = $edad;

//guardar
require_once __DIR__ . '/../models/Mascota.php';
$resultado = Mascota::insertar([
    'nombre' => $nombre,
    'especie' => $especie,
    'raza' => $raza,
    'sexo' => $sexo,
    'edad' => $fechaNacimiento,
    'color' => $color,
    'peso' => $peso,
    'tamanio' => $tamanio,
    'fotografia' => $rutaFoto, 
    'id_cliente' => $idCliente,
    'alergias' => $alergias,
    'condiciones_especiales' => $condiciones_especiales,
    'temperamento' => $temperamento,
    'enfermedades' => $enfermedades,
    'medicamentos' => $medicamentos,
    'ultima_desparasitacion' => $ultima_desparasitacion !== '' ? $ultima_desparasitacion : null,
    'restricciones_para_manejo' => $restricciones_para_manejo,
    'observaciones' => $observaciones
]);

if (is_array($resultado)) {
    // falló: insertar solo devuelve un arreglo cuando hay error
    $_SESSION['errores'] =  ['No se pudo guardar la mascota. Intenta de nuevo.'];   
    $_SESSION['old'] = $_POST;
    header('Location: ../views/cliente/registrar_mascota.php');
    exit;
}

// la foto ya es de la mascota: deja de estar pendiente (sin borrar el archivo)
unset($_SESSION['foto_pendiente_mascota']);

$_SESSION['mascota_exito'] = 'Se registró a ' . $nombre . '.';
header('Location: ../views/cliente/mis_mascotas.php');
exit;