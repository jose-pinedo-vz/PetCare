<?php
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
/* codigo aqui*/
require_once __DIR__ . '/../models/Cliente.php';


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





function validar_datos($datos){
    require_once __DIR__ . '/../models/proveedores.php';
    require_once __DIR__ . '/validar_rfc.php';
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];
    // La razon social es obligatorio
    if (empty($datos['razon_social'])) {
        $errores[] = "La razón social es obligatoria.";
    }else if (mb_strlen($datos['razon_social']) > 30) {
        $errores[] = "La razón social no puede tener más de 30 letras";
    }else if (is_numeric($datos['razon_social'])) {
        $errores[] = "La razón social no puede ser únicamente números.";
    }else if (existeRazonSocial($datos['razon_social'])) {
        $errores[] = "La razón social ya existe en la base de datos.";
    }

    else if (!preg_match('/^[\p{L}0-9 .,&\-]+$/u', $datos['razon_social']))
    {
        $errores[] = "La razón social solo puede contener letras, números y los caracteres especiales . , & -";
    }

    

    // Nombre comercial es obligatorio
    if (empty($datos['nombre_comercial'])) {
        $errores[] = "El nombre comercial es obligatorio.";
    }else if (mb_strlen($datos['nombre_comercial']) > 30) {
        $errores[] = "El nombre comercial no puede tener más de 30 letras.";
    }else if (is_numeric($datos['nombre_comercial'])) {
        $errores[] = "El nombre comercial no puede ser únicamente números.";
    }

    else if (!preg_match('/^[\p{L}0-9 .,&\-]+$/u', $datos['nombre_comercial']))
    {
        $errores[] = "El nombre comercial solo puede contener letras, números y los caracteres especiales . , & -";
    }

    

    // El RFC es obligatorio
    if (empty($datos['rfc'])) {
        $errores[] = "El RFC es obligatorio.";
    }else if (strlen($datos['rfc']) > 13) {
        $errores[] = "El RFC no puede tener más de 13 caracteres.";
    }else {
        $erroresRfc = validarRfc($datos['rfc']);
        if (!empty($erroresRfc)) {
            $errores = array_merge($errores, $erroresRfc);
        }else if (existeRfc($datos['rfc'])) {
            $errores[] = "El RFC ya existe en la base de datos.";
        }
    }

    // El telefono es obligatorio
    if (empty($datos['telefono'])) {
        $errores[] = "El teléfono es obligatorio.";
    }else if (preg_match('/[a-zA-Z]/', $datos['telefono'])) {
        $errores[] = "El teléfono no puede contener letras.";
    } else {
        // Extraer solo los números ignorando guiones, espacios y paréntesis
        $soloNumerosTel = preg_replace('/\D/', '', $datos['telefono']);
        $datos['telefono'] = $soloNumerosTel; // Actualiza el valor del teléfono con solo números
        if (strlen($datos['telefono']) !== 10) {
            $errores[] = "El teléfono debe contener exactamente 10 dígitos (ej: 3312345678).";
        }else if (existeTelefono($datos['telefono'])) {
            $errores[] = "El teléfono ya existe en la base de datos.";
        }elseif (preg_match('/^0{3,}/', $datos['telefono'])) {
            $errores[] = "El teléfono ingresado no es válido.";
        }
        // Bloquear un mismo dígito repetido en todo el número (1111111111, 2222222222, etc.)
        elseif (preg_match('/^([0-9])\1+$/', $datos['telefono'])) {
            $errores[] = "El teléfono no puede tener todos los dígitos iguales.";
        }
    }
    

    // El correo es obligatorio
    if (empty($datos['correo'])) {
        $errores[] = "El correo es obligatorio.";
        //$datos['correo'] = NULL;
    }else if (strlen($datos['correo']) > 100) {
        $errores[] = "El correo no puede tener más de 100 letras";   
    }elseif (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El formato del correo no es válido.";
    }else{
        $dominio = explode('@', $datos['correo'])[1];
        // Verifica registros MX o A (algunos dominios usan registro A como respaldo)
        if(!checkdnsrr($dominio, 'MX') && !checkdnsrr($dominio, 'A')){
            $errores[] = "El dominio del correo no existe o no admite mensajes.";
        }else if (existeCorreo($datos['correo'])) {
            $errores[] = "El correo ya existe en la base de datos.";
        }
    }

    //El domicilio es obligatorio
    if (empty($datos['domicilio'])) {
        $errores[] = "El domicilio es obligatorio.";
        //$datos['domicilio'] = NULL;
    }else if (strlen($datos['domicilio']) > 35) {
        $errores[] = "El domicilio no puede tener más de 35 letras";
    }else if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['domicilio'])) {
        $errores[] = "El domicilio debe incluir el nombre de la calle, no solo números.";
    }
    else if (preg_match('/[<>]/', $datos['domicilio'])) 
    {
        $errores[] = "El domicilio no puede contener < ni >.";
    }

    //La ciudad es obligatorio
    if (empty($datos['ciudad'])) {
        $errores[] = "La ciudad es obligatoria.";
        //$datos['ciudad'] = NULL;
    }else if (mb_strlen($datos['ciudad']) > 100) {
        $errores[] = "La ciudad no puede tener más de 100 letras";
    }else if (preg_match('/\d/', $datos['ciudad'])) {
        $errores[] = "La ciudad no puede contener números.";
    }
    else if (!preg_match('/^[\p{L} .\-]+$/u', $datos['ciudad'])) 
    {
        $errores[] = "La ciudad solo puede tener letras, espacios, punto y guion.";
    }

    //El estado es obligatorio
    if (empty($datos['estado'])) {
        $errores[] = "El estado es obligatorio.";
        //$datos['estado'] = NULL;
    }else if (mb_strlen($datos['estado']) > 100) {
        $errores[] = "El estado no puede tener más de 100 letras";
    }else if (preg_match('/\d/', $datos['estado'])) {
        $errores[] = "El estado no puede contener números.";
    }

    //El Codigo postal es obligatorio
    if (empty($datos['codigo_postal'])) {
        $errores[] = "El código postal es obligatorio.";
        //$datos['codigo_postal'] = NULL;
    }else if (strlen($datos['codigo_postal']) != 5) {
        $errores[] = "El código postal debe tener exactamente 5 números.";
    }else if(!is_numeric($datos['codigo_postal'])){
        $errores[] = "El código postal debe tener solo números.";
    }

    //La condicion de pago es obligatorio
    if (empty($datos['condicion_pago'])) {
        $errores[] = "La condición de pago es obligatoria.";
        //$datos['condicion_pago'] = NULL;
    }else if (strlen($datos['condicion_pago']) > 30) {
        $errores[] = "La condición de pago no puede tener más de 30 caracteres";
    }

    // El tiempo de entrega debe ser obligatorio
    if (trim((string)$datos['tiempo_entrega']) === '') {
        $errores[] = "El tiempo de entrega es obligatorio.";
    } elseif (!ctype_digit(trim((string)$datos['tiempo_entrega']))) {
        $errores[] = "El tiempo de entrega debe ser un número entero de días.";
    } else {
        $datos['tiempo_entrega'] = (int)$datos['tiempo_entrega'];
        if ($datos['tiempo_entrega'] < 1) {
            $errores[] = "El tiempo de entrega debe ser de al menos 1 día.";
        } elseif ($datos['tiempo_entrega'] > 30) {
            $errores[] = "El tiempo de entrega no puede ser mayor a 30 días.";
        }
    }

    //Las observaciones es opcional
    if (empty($datos['observaciones'])) {
        //$errores[] = "Las observaciones son obligatorias.";
        $datos['observaciones'] = NULL;
    }else if (mb_strlen($datos['observaciones']) > 255) {
        $errores[] = "Las observaciones no pueden tener más de 255 caracteres.";
    }else if (!preg_match('/^[\p{L}0-9 .,&\-]+$/u', $datos['observaciones'])) {
        $errores[] = "Las observaciones solo pueden contener letras, números y los caracteres especiales . , & -";
    }

    if (count($errores) > 0) {
        // se muestra errores de que campos no se llenaron
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;
        header("Location: ../views/agregar_proveedor.php");
        exit;
    } else {
        
        $advert = insertar($datos);
        if (is_array($advert) && count($advert) > 0) {
            if($advert[0] == "Error BD"){
                $_SESSION['errores'] = ["No se pudo conectar a la base de datos: " . $advert[1]];
            }
            if($advert[0] == "Error al Insertar"){
                $_SESSION['errores'] = ["Error al guardar en la base de datos: " . $advert[1]];
            }
            $_SESSION['old'] = $datos;

            header("Location: ../views/agregar_proveedor.php");
            exit;
        }else {
            // Éxito: redirige a la lista de proveedores con aviso
            $_SESSION['mensaje_proveedores'] = 'El proveedor se agregó correctamente.';
            header('Location: ../views/proveedores.php');
            exit;
        }
    }
}

function listar_proveedores(): array {
    require_once __DIR__ . '/../models/proveedores.php';
    return obtenerProveedoresActivos();
}
//valida al provvedor y hace la validacion de datos 
function actualizar_proveedor(int $id, array $datos) {
    require_once __DIR__ . '/../models/proveedores.php';
    require_once __DIR__ . '/validar_rfc.php';

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];

    if (empty($datos['razon_social'])) {
        $errores[] = "La razón social es obligatoria.";
    } else if (mb_strlen($datos['razon_social']) > 30) {
        $errores[] = "La razón social no puede tener más de 30 letras";
    } else if (is_numeric($datos['razon_social'])) {
        $errores[] = "La razón social no puede ser únicamente números.";
    } else if (existeRazonSocial($datos['razon_social'], $id)) {
        $errores[] = "La razón social ya existe en la base de datos.";
    }

    if (empty($datos['nombre_comercial'])) {
        $errores[] = "El nombre comercial es obligatorio.";
    } else if (mb_strlen($datos['nombre_comercial']) > 30) {
        $errores[] = "El nombre comercial no puede tener más de 30 letras.";
    } else if (is_numeric($datos['nombre_comercial'])) {
        $errores[] = "El nombre comercial no puede ser únicamente números.";
    }

    if (empty($datos['rfc'])) {
        $errores[] = "El RFC es obligatorio.";
    } else if (strlen($datos['rfc']) > 13) {
        $errores[] = "El RFC no puede tener más de 13 caracteres.";
    } else {
        $erroresRfc = validarRfc($datos['rfc']);
        if (!empty($erroresRfc)) {
            $errores = array_merge($errores, $erroresRfc);
        } else if (existeRfc($datos['rfc'], $id)) {
            $errores[] = "El RFC ya existe en la base de datos.";
        }
    }

    if (empty($datos['telefono'])) {
        $errores[] = "El teléfono es obligatorio.";
    } else if (preg_match('/[a-zA-Z]/', $datos['telefono'])) {
        $errores[] = "El teléfono no puede contener letras.";
    } else {
        $soloNumerosTel = preg_replace('/\D/', '', $datos['telefono']);
        $datos['telefono'] = $soloNumerosTel;
        if (strlen($datos['telefono']) !== 10) {
            $errores[] = "El teléfono debe contener exactamente 10 dígitos (ej: 3312345678).";
        } else if (existeTelefono($datos['telefono'], $id)) {
            $errores[] = "El teléfono ya existe en la base de datos.";
        }elseif (preg_match('/^0{3,}/', $datos['telefono'])) {
            $errores[] = "El teléfono ingresado no es válido.";
        }
        // Bloquear un mismo dígito repetido en todo el número (1111111111, 2222222222, etc.)
        elseif (preg_match('/^([0-9])\1+$/', $datos['telefono'])) {
            $errores[] = "El teléfono no puede tener todos los dígitos iguales.";
        }
    }

    if (empty($datos['correo'])) {
        $errores[] = "El correo es obligatorio.";
    } else if (mb_strlen($datos['correo']) > 100) {
        $errores[] = "El correo no puede tener más de 100 letras";
    } else if (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El formato del correo no es válido.";
    } else {
        $partesCorreo = explode('@', $datos['correo']);
        if (isset($partesCorreo[1])) {
            $dominio = $partesCorreo[1];
            if (!checkdnsrr($dominio, 'MX') && !checkdnsrr($dominio, 'A')) {
                $errores[] = "El dominio del correo no existe o no admite mensajes.";
            } else if (existeCorreo($datos['correo'], $id)) {
                $errores[] = "El correo ya existe en la base de datos.";
            }
        }
    }

    if (empty($datos['domicilio'])) {
        $errores[] = "El domicilio es obligatorio.";
    } else if (mb_strlen($datos['domicilio']) > 35) {
        $errores[] = "El domicilio no puede tener más de 35 letras";
    } else if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['domicilio'])) {
        $errores[] = "El domicilio debe incluir el nombre de la calle, no solo números.";
    }

    if (empty($datos['ciudad'])) {
        $errores[] = "La ciudad es obligatoria.";
    } else if (mb_strlen($datos['ciudad']) > 100) {
        $errores[] = "La ciudad no puede tener más de 100 letras";
    } else if (preg_match('/\d/', $datos['ciudad'])) {
        $errores[] = "La ciudad no puede contener números.";
    }

    if (empty($datos['estado'])) {
        $errores[] = "El estado es obligatorio.";
    } else if (mb_strlen($datos['estado']) > 100) {
        $errores[] = "El estado no puede tener más de 100 letras";
    } else if (preg_match('/\d/', $datos['estado'])) {
        $errores[] = "El estado no puede contener números.";
    }

    if (empty($datos['codigo_postal'])) {
        $errores[] = "El código postal es obligatorio.";
    } else if (strlen($datos['codigo_postal']) != 5) {
        $errores[] = "El código postal debe tener exactamente 5 caracteres";
    } else if (!is_numeric($datos['codigo_postal'])) {
        $errores[] = "El código postal debe tener solo números.";
    }

    if (empty($datos['condicion_pago'])) {
        $errores[] = "La condición de pago es obligatoria.";
    } else if (strlen($datos['condicion_pago']) > 30) {
        $errores[] = "La condición de pago no puede tener más de 30 caracteres";
    }

    if (trim((string)$datos['tiempo_entrega']) === '') {
        $errores[] = "El tiempo de entrega es obligatorio.";
    } elseif (!ctype_digit(trim((string)$datos['tiempo_entrega']))) {
        $errores[] = "El tiempo de entrega debe ser un número entero de días.";
    } else {
        $datos['tiempo_entrega'] = (int)$datos['tiempo_entrega'];
        if ($datos['tiempo_entrega'] < 1) {
            $errores[] = "El tiempo de entrega debe ser de al menos 1 día.";
        } elseif ($datos['tiempo_entrega'] > 30) {
            $errores[] = "El tiempo de entrega no puede ser mayor a 30 días.";
        }
    }

    if (empty($datos['observaciones'])) {
        $datos['observaciones'] = NULL;
    }else if (mb_strlen($datos['observaciones']) > 255) {
        $errores[] = "Las observaciones no pueden tener más de 255 caracteres.";
    }else if (!preg_match('/^[\p{L}0-9 .,&\-]+$/u', $datos['observaciones'])) {
        $errores[] = "Las observaciones solo pueden contener letras, números y los caracteres especiales . , & -";
    }

    if (count($errores) > 0) {
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;
        header("Location: editar_proveedor.php?id=$id");
        exit;
    }

    require_once __DIR__ . '/../models/proveedores.php';
    $resultado = actualizarProveedor($id, $datos);

    if ($resultado !== true) {
        $_SESSION['errores'] = ["No se pudo actualizar el proveedor: " . ($resultado[1] ?? 'error desconocido')];
        header("Location: editar_proveedor.php?id=$id");
        exit;
    }

    $_SESSION['mensaje_proveedores'] = 'El proveedor se actualizó correctamente.';
    header("Location: proveedores.php");
    exit;
}

?>