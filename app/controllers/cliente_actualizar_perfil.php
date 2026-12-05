<?php
session_start();


if (empty($_SESSION['id_cliente'])) {
    header('Location: ../views/cliente/iniciar_sesion.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/cliente/mi_perfil.php');
    exit;
}

require_once __DIR__ . '/../models/Cliente.php';

$idCliente = (int) $_SESSION['id_cliente'];
$accion = $_POST['accion'] ?? '';


function regresarConErrores(array $errores, string $destino, array $old = []): void
{
    $_SESSION['perfil_errores'] = $errores;
    $_SESSION['perfil_old'] = $old;
    header('Location: ../views/cliente/mi_perfil.php' . $destino);
    exit;
}

// Para comparar textos sin importar mayúsculas ni acentos: "MÉXICO" y "mexico" son iguales
function textoComparable(string $texto): string
{
    return strtr(mb_strtolower($texto, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
}

/* ---------- 0. Buscar código postal (lo llama el JS de Mi perfil) ---------- */
if ($accion === 'codigo_postal') {
    header('Content-Type: application/json; charset=utf-8');
    $cp = trim($_POST['codigo_postal'] ?? '');
    echo json_encode(preg_match('/^[0-9]{5}$/', $cp) ? Cliente::obtenerCodigoPostal($cp) : []);
    exit;
}

/* ---------- 1. Datos personales ---------- */
if ($accion === 'datos') {
    $campos = [
        'usuario', 'nombre', 'apellido', 'fecha_nacimiento', 'sexo', 'rfc',
        'telefono', 'telefono_alternativo', 'correo',
        'calle', 'numero_exterior', 'numero_interior', 'codigo_postal', 'colonia', 'ciudad', 'estado',
        'contacto_emergencia', 'telefono_emergencia',
    ];
    $datos = [];
    foreach ($campos as $campo) {
        $datos[$campo] = trim($_POST[$campo] ?? '');
    }
    $datos['rfc'] = strtoupper($datos['rfc']);

    $errores = [];
    $soloLetras = '/^[\p{L} ]+$/u';
    // Nombres de persona: letras, espacios, punto, apostrofo o guion
    $nombreValido = "/^\p{L}[\p{L} .'\-]*$/u";

    // Usuario: obligatorio, solo letras sin acentos, números y _, y que no lo tenga otro cliente
    if ($datos['usuario'] === '') {
        $errores[] = 'El nombre de usuario es obligatorio.';
    } elseif (strlen($datos['usuario']) > 30) {
        $errores[] = 'El nombre de usuario no puede tener más de 30 letras.';
    } elseif (str_contains($datos['usuario'], ' ')) {
        $errores[] = 'El nombre de usuario no debe contener espacios.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $datos['usuario'])) {
        // la misma regla que al crear la cuenta
        $errores[] = 'El nombre de usuario solo puede tener letras sin acentos, números y guion bajo (_).';
    } else {
        $otro = Cliente::obtenerPorUsuario($datos['usuario']);
        if ($otro && (int) $otro['id_cliente'] !== $idCliente) {
            $errores[] = 'Ese nombre de usuario ya está en uso.';
        }
    }

    // Nombre y apellidos: obligatorios
    if ($datos['nombre'] === '') {
        $errores[] = 'Los nombres son obligatorios.';
    } elseif (mb_strlen($datos['nombre']) < 3) {
        $errores[] = 'El nombre debe tener al menos 3 caracteres.';
    } elseif (mb_strlen($datos['nombre']) > 50) {
        $errores[] = 'Los nombres no pueden tener más de 50 letras.';
    } elseif (!preg_match($nombreValido, $datos['nombre'])) {
        $errores[] = 'El nombre solo puede llevar letras, espacios, punto, apóstrofo o guion.';
    }
    if ($datos['apellido'] === '') {
        $errores[] = 'Los apellidos son obligatorios.';
    } elseif (mb_strlen($datos['apellido']) > 100) {
        $errores[] = 'Los apellidos no pueden tener más de 100 letras.';
    } elseif (!preg_match($nombreValido, $datos['apellido'])) {
        $errores[] = 'El apellido solo puede llevar letras, espacios, punto, apóstrofo o guion.';
    }

    // Fecha de nacimiento: opcional; si viene, válida y mayor de edad
    if ($datos['fecha_nacimiento'] !== '') {
        $fecha = DateTime::createFromFormat('!Y-m-d', $datos['fecha_nacimiento']);
        if (!$fecha || $fecha->format('Y-m-d') !== $datos['fecha_nacimiento']) {
            $errores[] = 'La fecha de nacimiento no es válida.';
        } elseif ($fecha > new DateTime('today')) {
            $errores[] = 'La fecha de nacimiento no puede ser posterior a hoy.';
        } elseif ($fecha->diff(new DateTime('today'))->y < 18) {
            $errores[] = 'Tienes que ser mayor de edad.';
        } elseif ($fecha->diff(new DateTime('today'))->y > 80) {
            $errores[] = 'La edad no puede ser mayor a 80 años.';
        }
    }

    // Sexo: opcional, solo las opciones del formulario
    if ($datos['sexo'] !== '' && !in_array($datos['sexo'], ['Femenino', 'Masculino', 'Otro'], true)) {
        $errores[] = 'Elige una opción válida en Sexo.';
    }

    // RFC: opcional; si viene, mismas reglas que proveedores (validar_rfc.php)
    if ($datos['rfc'] !== '') {
        require_once __DIR__ . '/validar_rfc.php';
        foreach (validarRfc($datos['rfc']) as $errorRfc) {
            $errores[] = 'RFC: ' . $errorRfc . '.';
        }
        // RFC sin repetir
        if (Cliente::rfcRegistrado($datos['rfc'], $idCliente)) {
            $errores[] = 'Ya existe un cliente registrado con ese RFC.';
        }
    }

    // Teléfonos de 10 dígitos, sin un solo dígito repetido
    if (!preg_match('/^[0-9]{10}$/', $datos['telefono'])) {
        $errores[] = 'El teléfono debe tener 10 dígitos.';
    } elseif (preg_match('/^(\d)\1+$/', $datos['telefono'])) {
        $errores[] = 'El teléfono no es válido.';
    }
    if ($datos['telefono_alternativo'] !== '' && !preg_match('/^[0-9]{10}$/', $datos['telefono_alternativo'])) {
        $errores[] = 'El teléfono alternativo debe tener 10 dígitos.';
    } elseif ($datos['telefono_alternativo'] !== '' && preg_match('/^(\d)\1+$/', $datos['telefono_alternativo'])) {
        $errores[] = 'El teléfono alternativo no es válido.';
    } elseif ($datos['telefono_alternativo'] !== '' && $datos['telefono_alternativo'] === $datos['telefono']) {
        $errores[] = 'El teléfono alternativo debe ser diferente a tu teléfono.';
    }

    // Correo
    if (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'Formato de correo inválido.';
    } elseif (strlen($datos['correo']) > 100) {
        $errores[] = 'El correo no puede tener más de 100 caracteres.';
    }

    if (!$errores && Cliente::estaRegistrado($datos['correo'], $datos['telefono'], $idCliente)) {
        $errores[] = 'Ya existe otro cliente con ese correo o teléfono.';
    }

    $direccion = ['calle', 'numero_exterior', 'numero_interior', 'codigo_postal', 'colonia', 'ciudad', 'estado'];
    $hayDireccion = false;
    foreach ($direccion as $campo) {
        if ($datos[$campo] !== '') {
            $hayDireccion = true;
        }
    }
    if ($hayDireccion) {
        // sin < > ni otros símbolos; los signos permitidos son los que traen las colonias de codigos_postales
        $textoDireccion = '/^[\p{L}0-9 .,#°º\'"´\-\/()\[\]]+$/u';

        $obligatorios = [
            'calle' => 'la calle', 'numero_exterior' => 'el número exterior', 'codigo_postal' => 'el código postal',
            'colonia' => 'la colonia', 'ciudad' => 'la ciudad', 'estado' => 'el estado',
        ];
        foreach ($obligatorios as $campo => $texto) {
            if ($datos[$campo] === '') {
                $errores[] = 'Para completar tu dirección falta ' . $texto . '.';
            }
        }
        if (mb_strlen($datos['calle']) > 100) {
            $errores[] = 'La calle no puede tener más de 100 caracteres.';
        } elseif ($datos['calle'] !== '' && (!preg_match($textoDireccion, $datos['calle']) || !preg_match('/[\p{L}0-9]/u', $datos['calle']))) {
            // hay calles que son solo un número ("Calle 4"), por eso se aceptan números
            $errores[] = 'La calle solo puede tener letras, números y signos como . , # - / ( ).';
        }
    
        foreach (['numero_exterior' => 'El número exterior', 'numero_interior' => 'El número interior'] as $campo => $texto) {
            if ($datos[$campo] !== '' && !preg_match('/^[a-zA-Z0-9.\-\/ ]{1,15}$/', $datos[$campo])) {
                $errores[] = $texto . ' solo puede tener números, letras, guiones y diagonal (máximo 15).';
            } elseif (preg_match('/^-[ ]*[0-9]/', $datos[$campo])) {
                $errores[] = $texto . ' no puede ser negativo.';
            }
        }
        // no basta con puros signos ("---", "///"): el exterior lleva un número o S/N; el interior puede ser una letra
        if (preg_match('/^[a-zA-Z.\-\/ ]+$/', $datos['numero_exterior']) && !preg_match('/^s[\/.]?n[.]?$/i', $datos['numero_exterior'])) {
            $errores[] = 'El número exterior debe llevar números (ej. 123 o 12-A) o S/N si no tiene.';
        }
        if (preg_match('/^[.\-\/ ]+$/', $datos['numero_interior'])) {
            $errores[] = 'El número interior debe llevar números o letras (ej. 4 o 4-B).';
        }
        // Código postal: 5 dígitos y que exista en la tabla codigos_postales
        $lugares = [];
        if ($datos['codigo_postal'] !== '') {
            if (!preg_match('/^[0-9]{5}$/', $datos['codigo_postal'])) {
                $errores[] = 'El código postal debe tener 5 dígitos.';
            } else {
                $lugares = Cliente::obtenerCodigoPostal($datos['codigo_postal']);
                if (!$lugares) {
                    $errores[] = 'El código postal no existe.';
                }
            }
        }
        foreach (['colonia' => 'La colonia', 'ciudad' => 'La ciudad', 'estado' => 'El estado'] as $campo => $texto) {
            if (mb_strlen($datos[$campo]) > 60) {
                $errores[] = $texto . ' no puede tener más de 60 caracteres.';
            }
        }

        // Colonia: puede llevar números ("5 de Mayo") pero al menos una letra, o ser una colonia de ese código postal
        $coloniasDelCp = array_map('textoComparable', array_column($lugares, 'colonia'));
        if ($datos['colonia'] !== '' && !in_array(textoComparable($datos['colonia']), $coloniasDelCp, true)
            && (!preg_match($textoDireccion, $datos['colonia']) || !preg_match('/\p{L}/u', $datos['colonia']))) {
            $errores[] = 'La colonia debe tener letras; solo acepta números y signos como . , # - / ( ).';
        }

        // Ciudad: solo letras, o tal como viene en codigos_postales (algunas traen números)
        $ciudadesDelCp = array_map('textoComparable', array_filter(array_merge(array_column($lugares, 'ciudad'), array_column($lugares, 'municipio'))));
        if ($datos['ciudad'] !== '' && !in_array(textoComparable($datos['ciudad']), $ciudadesDelCp, true)
            && !preg_match('/^\p{L}[\p{L} .\-()]*$/u', $datos['ciudad'])) {
            $errores[] = 'La ciudad solo puede tener letras y espacios.';
        }

        // Estado: solo letras y el que corresponde al código postal
        if ($datos['estado'] !== '') {
            if (!preg_match($soloLetras, $datos['estado'])) {
                $errores[] = 'El estado solo puede tener letras y espacios.';
            } elseif ($lugares) {
                if (textoComparable($datos['estado']) !== textoComparable($lugares[0]['estado'])) {
                    $errores[] = 'El estado no corresponde al código postal ' . $datos['codigo_postal'] . ' (es ' . $lugares[0]['estado'] . ').';
                } else {
                    $datos['estado'] = $lugares[0]['estado'];
                }
            }
        }
    }

    if ($datos['contacto_emergencia'] === '') {
        $errores[] = 'El contacto de emergencia es obligatorio.';
    } elseif (mb_strlen($datos['contacto_emergencia']) > 100) {
        $errores[] = 'El contacto de emergencia no puede tener más de 100 letras.';
    } elseif (!preg_match($nombreValido, $datos['contacto_emergencia'])) {
        $errores[] = 'El contacto de emergencia solo puede llevar letras, espacios, punto, apóstrofo o guion.';
    }
    if (!preg_match('/^[0-9]{10}$/', $datos['telefono_emergencia'])) {
        $errores[] = 'El teléfono de emergencia debe tener 10 dígitos.';
    } elseif (preg_match('/^(\d)\1+$/', $datos['telefono_emergencia'])) {
        $errores[] = 'El teléfono de emergencia no es válido.';
    } elseif ($datos['telefono_emergencia'] === $datos['telefono'] || $datos['telefono_emergencia'] === $datos['telefono_alternativo']) {
        $errores[] = 'El teléfono de emergencia debe ser diferente a tus otros teléfonos.';
    }

    if ($errores) {
        regresarConErrores($errores, '?editar=1', $_POST);
    }

    $resultado = Cliente::actualizarPerfil($idCliente, $datos);
    if (!$resultado['exito']) {
        regresarConErrores([$resultado['mensaje']], '?editar=1', $_POST);
    }

    $_SESSION['cliente_nombre'] = $datos['nombre'];
    $_SESSION['perfil_exito'] = $resultado['mensaje'];
    header('Location: ../views/cliente/mi_perfil.php');
    exit;
}

if ($accion === 'contrasena') {
    $actual    = $_POST['contrasena_actual'] ?? '';
    $nueva     = $_POST['contrasena_nueva'] ?? '';
    $confirmar = $_POST['confirmar_contrasena'] ?? '';

    $cliente = Cliente::obtenerPorId($idCliente);

    $errores = [];
    if (!$cliente || empty($cliente['contrasena']) || !password_verify($actual, $cliente['contrasena'])) {
        $errores[] = 'La contraseña actual no es correcta.';
    }
    if (mb_strlen($nueva, 'UTF-8') < 6) {
        $errores[] = 'La nueva contraseña debe tener al menos 6 caracteres.';
    } elseif (mb_strlen($nueva, 'UTF-8') > 20) {
        $errores[] = 'La nueva contraseña no puede tener más de 20 caracteres.';
    } elseif ($nueva !== $confirmar) {
        $errores[] = 'Las contraseñas nuevas no coinciden.';
    }

    if ($errores) {
        regresarConErrores($errores, '#seguridad');
    }

    if (!Cliente::actualizarContrasena($idCliente, password_hash($nueva, PASSWORD_DEFAULT))) {
        regresarConErrores(['No se pudo cambiar la contraseña. Intenta de nuevo.'], '#seguridad');
    }

    $_SESSION['perfil_exito'] = 'Tu contraseña se cambió correctamente.';
    header('Location: ../views/cliente/mi_perfil.php');
    exit;
}

header('Location: ../views/cliente/mi_perfil.php');
exit;
