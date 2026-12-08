<?php
declare(strict_types=1);
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../models/Cliente.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$accion = $_GET['accion'] ?? '';

if ($accion === 'codigo_postal')
{
    resivirCodigoPostal();
}

function resivirCodigoPostal()
{
    $json = file_get_contents('php://input');
    $codigoPostal = json_decode($json, true);

    $res = Cliente::obtenerCodigoPostal($codigoPostal['codigo_postal']);

    if ($res === [])
    {
        echo json_encode(false);
        exit;
    }
    else
    {
        echo json_encode($res);
        exit;
    }
}


// function errorSession(string $error) : null
function errorSession(string $error)
{
    $_SESSION['error'] = $error;
    // $_SESSION['oldClave'] = $_POST['claveCliente'];
    // $_SESSION['oldFecha'] = $_POST['fecha'];
    // $_SESSION['oldMotivo'] = $_POST['motivoConsulta'];

    $_SESSION['oldnombre_clientes'] = $_POST['nombre'] ?? '';
    $_SESSION['oldApellido_clientes'] = $_POST['apellido'] ?? '';
    $_SESSION['oldFechaNacimiento_clientes'] = $_POST['fecha_nacimiento'] ?? '';
    $_SESSION['oldSexo_clientes'] = $_POST['sexo'] ?? '';
    $_SESSION['oldRfc_clientes'] = $_POST['rfc'] ?? '';
    $_SESSION['oldTelefono_clientes'] = $_POST['telefono'] ?? '';
    $_SESSION['oldTelefonoAlternativo_clientes'] = $_POST['telefono_alternativo'] ?? '';
    $_SESSION['oldCorreo_clientes'] = $_POST['correo'] ?? '';
    $_SESSION['oldCalle_clientes'] = $_POST['calle'] ?? '';
    $_SESSION['oldNumeroExterior_clientes'] = $_POST['numero_exterior'] ?? '';
    $_SESSION['oldNumeroInterior_clientes'] = $_POST['numero_interior'] ?? '';
    $_SESSION['oldColonia_clientes'] = $_POST['colonia'] ?? '';
    $_SESSION['oldCiudad_clientes'] = $_POST['ciudad'] ?? '';
    $_SESSION['oldEstado_clientes'] = $_POST['estado'] ?? '';
    $_SESSION['oldCodigoPostal_clientes'] = $_POST['codigo_postal'] ?? '';
    $_SESSION['oldContactoEmergencia_clientes'] = $_POST['contacto_emergencia'] ?? '';
    $_SESSION['oldTelefonoEmergencia_clientes'] = $_POST['telefono_emergencia'] ?? '';
    $_SESSION['oldObservaciones_clientes'] = $_POST['observaciones'] ?? '';

    $idCliente = !empty($_POST['id_cliente']) ? (int)$_POST['id_cliente'] : 0;

    if ($idCliente > 0) {
        header("Location: ../views/editar_cliente.php?id=" . $idCliente);
        exit();
    }
    header("Location: ../views/agregar_cliente.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $errores = [];

    $id_cliente            = !empty($_POST['id_cliente']) ? (int)$_POST['id_cliente'] : null;
    $nombre                = htmlspecialchars(trim($_POST['nombre'] ?? ''));
    $apellido              = htmlspecialchars(trim($_POST['apellido'] ?? ''));
    $fecha_nacimiento      = trim($_POST['fecha_nacimiento'] ?? '');
    $sexo                  = htmlspecialchars(trim($_POST['sexo'] ?? ''));
    $rfc                   = htmlspecialchars(trim($_POST['rfc'] ?? ''));
    $telefono              = htmlspecialchars(trim($_POST['telefono'] ?? ''));
    $telefono_alternativo  = htmlspecialchars(trim($_POST['telefono_alternativo'] ?? ''));
    $correo                = filter_var(trim($_POST['correo'] ?? ''), FILTER_SANITIZE_EMAIL);
    $calle                 = htmlspecialchars(trim($_POST['calle'] ?? ''));
    $numero_exterior       = htmlspecialchars(trim($_POST['numero_exterior'] ?? ''));
    $numero_interior       = htmlspecialchars(trim($_POST['numero_interior'] ?? ''));
    $colonia               = htmlspecialchars(trim($_POST['colonia'] ?? ''));
    $ciudad                = htmlspecialchars(trim($_POST['ciudad'] ?? ''));
    $estado                = htmlspecialchars(trim($_POST['estado'] ?? ''));
    $codigo_postal         = htmlspecialchars(trim($_POST['codigo_postal'] ?? ''));
    $contacto_emergencia   = htmlspecialchars(trim($_POST['contacto_emergencia'] ?? ''));
    $telefono_emergencia   = htmlspecialchars(trim($_POST['telefono_emergencia'] ?? ''));
    $observaciones         = htmlspecialchars(trim($_POST['observaciones'] ?? ''));


    $fechaObj = DateTime::createFromFormat('Y-m-d', $fecha_nacimiento);

    if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha_nacimiento) 
    {
        errorSession("La fecha tiene que ser válida.");
    }

    $hoy = new DateTime();

    if ($fechaObj > $hoy) {
        errorSession("La fecha de nacimiento no puede ser futura");
    }

    $edad = $hoy->diff($fechaObj)->y;

    if ($edad < 18) {
        errorSession("El cliente tiene que ser mayor de edad.");
    }
    else if ($edad > 80)
    {
        errorSession("La edad del cliente no puede ser mayor a 80 años.");
    }

    // El sexo solo puede ser una de las opciones de la lista
    if (!in_array($sexo, ['Femenino', 'Masculino', 'Otro'], true)) {
        errorSession("Selecciona un sexo válido.");
    }

    // Las observaciones no pueden pasar de 500 caracteres
    if (mb_strlen($observaciones) > 500) {
        errorSession("Las observaciones no pueden tener más de 500 caracteres.");
    }

    // Validaciones
    if (empty($nombre)) {
        errorSession("El nombre del cliente es obligatorio.");
        //$errores[] = "El nombre del cliente es obligatorio.";
    } elseif (mb_strlen($nombre) < 3) {
        errorSession("El nombre debe tener al menos 3 caracteres.");
    } elseif (!preg_match("/^\p{L}[\p{L} .'\-]*$/u", trim($_POST['nombre'] ?? ''))) {
        errorSession("El nombre solo puede llevar letras, espacios, punto, apóstrofo o guion.");
    } elseif (mb_strlen($nombre) > 50) {
        errorSession("El nombre no puede exceder los 50 caracteres");
        //$errores[] = "El nombre no puede exceder los 50 caracteres.";
    }

    if (empty($apellido)) {
        errorSession("El apellido del cliente es obligatorio.");
        //$errores[] = "El apellido del cliente es obligatorio.";
    } elseif (!preg_match("/^\p{L}[\p{L} .'\-]*$/u", trim($_POST['apellido'] ?? ''))) {
        errorSession("El apellido solo puede llevar letras, espacios, punto, apóstrofo o guion.");
    } elseif (mb_strlen($apellido) > 100) {
        errorSession("El apellido no puede exceder los 100 caracteres.");
        //$errores[] = "El apellido no puede exceder los 100 caracteres.";
    }

    if (empty($telefono)) {
        errorSession("El teléfono principal es obligatorio.");
        //$errores[] = "El teléfono principal es obligatorio.";
    } elseif (!preg_match('/^[0-9]+$/', $telefono)) {
        errorSession("El teléfono solo puede contener números.");
    } elseif (strlen($telefono) !== 10) {
        errorSession("El teléfono debe tener exactamente 10 dígitos.");
    } elseif (preg_match('/^(\d)\1+$/', $telefono)) {
        // Igual que en Empleados y en el portal
        errorSession("El teléfono no puede tener todos los dígitos iguales.");
    }

    if ($telefono_alternativo !== '') {
        if (!preg_match('/^[0-9]+$/', $telefono_alternativo)) {
            errorSession("El teléfono alternativo solo puede contener números.");
        } elseif (strlen($telefono_alternativo) !== 10) {
            errorSession("El teléfono alternativo debe tener exactamente 10 dígitos.");
        } elseif (preg_match('/^(\d)\1+$/', $telefono_alternativo)) {
            errorSession("El teléfono alternativo no puede tener todos los dígitos iguales.");
        }
    }

    if (empty($correo) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        errorSession("Debe proporcionar un correo electrónico válido.");
        //$errores[] = "Debe proporcionar un correo electrónico válido.";
    }

    // validar ftc
    if (empty($rfc)) {
        errorSession("El RFC es obligatorio.");
    }else if ($rfc !== '' && !preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', strtoupper($rfc))) 
    {
        errorSession("El RFC no tiene un formato válido ej. PEGJ900101XXX.");
    }


    // validar calles 
    if (empty($calle)) {
        errorSession("La calle es obligatoria.");
        //$errores[] = "La calle es obligatoria.";
    }
    else if (mb_strlen($calle) < 3 || mb_strlen($calle) > 100) 
    {
        errorSession("La calle debe tener entre 3 y 100 caracteres.");
    } 
    else if (!preg_match('/[\p{L}]/u', $calle)) 
    {
        errorSession("La calle debe incluir el nombre de la calle en letras.");
    } 
    else if (!preg_match('/^[\p{L}0-9\s.,#\-\/]+$/u', $calle)) 
    {
        errorSession("La calle contiene caracteres no permitidos.");
    }



    if (empty($numero_exterior)) {
        errorSession("El número exterior es obligatorio.");
        //$errores[] = "El número exterior es obligatorio.";
    } else if (mb_strlen($numero_exterior) > 15) {
        errorSession("El número exterior no debe tener más de 15 caracteres.");
    } else if (substr($numero_exterior, 0, 1) === '-'){
        errorSession("El número exterior no puede ser negativo");
    }else if (!preg_match('/^[a-zA-Z0-9\s.\-\/]{1,15}$/', $numero_exterior)) {
        errorSession("El número exterior solo puede contener números, letras y guiones (sin espacios ni símbolos raros).");
    }

    if (empty($numero_interior)) {
        $numero_interior = null;
    } else if (mb_strlen($numero_interior) > 15) {
        errorSession("El número interior no debe tener más de 15 caracteres.");
    } else if (substr($numero_interior, 0, 1) === '-'){
        errorSession("El número interior no puede ser negativo");
    } else if (!preg_match('/^[a-zA-Z0-9\s.\-\/]{1,15}$/', $numero_interior)) {
        errorSession("El número interior contiene caracteres no permitidos.");
    } else if (!preg_match('/\d/', $numero_interior) && !in_array(strtoupper(trim($numero_interior)), ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z','PB','PH','SN','S/N'], true)) {
        errorSession("El número interior debe contener al menos un dígito o ser una designación válida (ej: 4, 10-A, S/N).");
    }


    if (empty($colonia)) {
        errorSession("La colonia es obligatoria.");
        //$errores[] = "La colonia es obligatoria.";
    }

    if (empty($ciudad)) {
        errorSession("La ciudad es obligatoria.");
        //$errores[] = "La ciudad es obligatoria.";
    }

    if (empty($estado)) {
        errorSession("El estado es obligatorio.");
        //$errores[] = "El estado es obligatorio.";
    }

    if (empty($codigo_postal)) {
        errorSession("El código postal es obligatorio.");
        //$errores[] = "El código postal es obligatorio.";
    }

    // Igual que en Empleados: el código postal debe existir y la colonia debe ser una de las suyas
    $datosCP = Cliente::obtenerCodigoPostal($codigo_postal);
    if (empty($datosCP)) {
        errorSession("El código postal ingresado no existe en el catálogo postal.");
    }
    $coloniasCP = array_map(function ($c) { return mb_strtolower(trim((string)$c['colonia'])); }, $datosCP);
    if (!in_array(mb_strtolower(html_entity_decode($colonia, ENT_QUOTES, 'UTF-8')), $coloniasCP, true)) {
        errorSession("La colonia seleccionada no corresponde al código postal " . $codigo_postal . ".");
    }

    if (empty($contacto_emergencia)) {
        errorSession("El nombre del contacto de emergencia es obligatorio.");
        //$errores[] = "El nombre del contacto de emergencia es obligatorio.";
    } elseif (!preg_match("/^\p{L}[\p{L} .'\-]*$/u", trim($_POST['contacto_emergencia'] ?? ''))) {
        errorSession("El contacto de emergencia solo puede llevar letras, espacios, punto, apóstrofo o guion.");
    }

    if (empty($telefono_emergencia)) {
        errorSession("El teléfono del contacto de emergencia es obligatorio.");
    } elseif (!preg_match('/^[0-9]+$/', $telefono_emergencia)) {
        errorSession("El teléfono de emergencia solo puede contener números.");
    } elseif (strlen($telefono_emergencia) !== 10) {
        errorSession("El teléfono de emergencia debe tener exactamente 10 dígitos.");
    } elseif (preg_match('/^(\d)\1+$/', $telefono_emergencia)) {
        errorSession("El teléfono de emergencia no puede tener todos los dígitos iguales.");
    } elseif ($telefono_emergencia === $telefono) {
        errorSession("El teléfono de emergencia debe ser distinto al teléfono del cliente.");
    }

    if ($telefono === $telefono_alternativo) {
        errorSession("El teléfono y el teléfono alternativo no pueden ser iguales.");
    }

    if ($telefono_alternativo === $telefono_emergencia) {
        errorSession("El teléfono alternativo y el teléfono de emergencia no pueden ser iguales.");
    }

    if ($id_cliente === Cliente::ID_PUBLICO) {
        errorSession("El cliente Público en general no se puede editar.");
    }

    if (Cliente::estaRegistrado($correo, $telefono, $id_cliente)) {
        errorSession("Ya existe un cliente registrado con el mismo correo electrónico o número de teléfono. Si fue eliminado, reactívalo desde Clientes > Clientes eliminados.");
    }

    if (Cliente::rfcRegistrado($rfc, $id_cliente)) {
        errorSession("Ya existe un cliente registrado con ese RFC.");
    }

    $datos = [
        'nombre'                => $nombre,
        'apellido'              => $apellido,
        'fecha_nacimiento'      => $fecha_nacimiento,
        'sexo'                  => $sexo,
        'rfc'                   => $rfc,
        'telefono'              => $telefono,
        'telefono_alternativo'  => $telefono_alternativo,
        'correo'                => $correo,
        'calle'                 => $calle,
        'numero_exterior'       => $numero_exterior,
        'numero_interior'       => $numero_interior,
        'colonia'               => $colonia,
        'ciudad'                => $ciudad,
        'estado'                => $estado,
        'codigo_postal'         => $codigo_postal,
        'contacto_emergencia'   => $contacto_emergencia,
        'telefono_emergencia'   => $telefono_emergencia,
        'observaciones'         => $observaciones
    ];

    if (count($errores) > 0) {
        // echo "<!DOCTYPE html><html lang='es'><head><meta charset='UTF-8'><title>Error de validación</title><link rel='stylesheet' href='../views/css/estilos_base.css'></head><body>";
        // echo "<div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #f44336; background: #ffebee; max-width: 500px; border-radius: 8px; margin: 40px auto;'>";
        // echo "<h3 style='color: #c62828; margin-top: 0;'>Errores en el formulario:</h3><ul>";
        // foreach ($errores as $error) {
        //     echo "<li style='color: #b71c1c; margin-bottom: 5px;'>" . htmlspecialchars($error) . "</li>";
        // }
        // echo "</ul>";
        // echo "<a href='javascript:history.back()' class='btn' style='background: #c62828;'>← Corregir datos</a>";
        // echo "</div></body></html>";

        header("Location: ../views/clientes.php");
        exit();
    }

    if ($id_cliente) {
        $res = Cliente::actualizar($id_cliente, $datos);
        $idClienteFinal = $id_cliente;
    } else {
        $res = Cliente::insertar($datos);
        $idClienteFinal = $res['id'];
    }

    if ($res['exito']) {
        $_SESSION['exito_cliente'] = $id_cliente ? 'Cliente actualizado con éxito.' : 'Cliente registrado con éxito.';
        header("Location: ../views/clientes.php");
        exit();

        // echo "<!DOCTYPE html><html lang='es'><head><meta charset='UTF-8'><title>Cliente guardado</title><link rel='stylesheet' href='../views/css/estilos_base.css'></head><body>";
        // echo "<div style='font-family: Arial, sans-serif; padding: 25px; border: 1px solid #4CAF50; background: #e8f5e9; max-width: 550px; border-radius: 8px; margin: 40px auto; text-align: center;'>";
        // echo "<h2 style='color: #2e7d32; margin-top: 0;'>✔ " . htmlspecialchars($res['mensaje']) . "</h2>";
        // echo "<p style='font-size: 16px;'><strong>ID Asignado al cliente:</strong> <code>#" . htmlspecialchars((string)$idClienteFinal) . "</code></p>";
        // echo "<p style='color: #555;'>Cliente: <strong>" . htmlspecialchars($nombre . ' ' . $apellido) . "</strong> (" . htmlspecialchars($telefono) . ")</p>";
        // echo "<div style='margin-top: 25px;'>";
        // echo "<a href='../views/clientes.php' class='btn' style='margin-right: 10px;'>Ver Lista de Clientes</a> ";
        // echo "<a href='../views/agregar_mascota.php?id_cliente=" . urlencode((string)$idClienteFinal) . "' class='btn' style='background: #2196F3;'>+ Registrar Mascota para este Cliente</a>";
        // echo "</div>";
        // echo "</div></body></html>";
    } else {
        errorSession($res['mensaje']);
    }
} else {
    header("Location: ../views/clientes.php");
    exit();
}
?>
