<?php
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../controllers/requiere_rol.php';
requiereRol(['admin', 'gerente', 'vendedor']);

require_once __DIR__ . '/../models/Lotes.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../views/lotes.php#lotes');
    exit;
}

$accion = $_POST['accion'] ?? '';
if ($accion === 'eliminar') {
    $token = $_POST['csrf'] ?? '';
    $idProducto = filter_var($_POST['id_producto'] ?? null, FILTER_VALIDATE_INT);
    $lote = $_POST['lote'] ?? '';
    $idEmpleado = filter_var($_SESSION['id_empleado'] ?? null, FILTER_VALIDATE_INT);

    if (
        !is_string($token)
        || !isset($_SESSION['csrf_lotes'])
        || !hash_equals($_SESSION['csrf_lotes'], $token)
    ) {
        $_SESSION['mensaje_lotes'] = [
            'tipo' => 'error',
            'texto' => 'La sesión expiró. Recarga la página e inténtalo nuevamente.',
        ];
    } elseif ($idEmpleado === false || $idEmpleado === null || $idEmpleado < 1) {
        $_SESSION['mensaje_lotes'] = [
            'tipo' => 'error',
            'texto' => 'Tu sesión no tiene un empleado asociado para registrar el movimiento de inventario.',
        ];
    } elseif (
        $idProducto === false
        || $idProducto < 1
        || !is_string($lote)
        || trim($lote) === ''
        || strlen($lote) > 20
    ) {
        $_SESSION['mensaje_lotes'] = [
            'tipo' => 'error',
            'texto' => 'Los datos del lote no son válidos.',
        ];
    } else {
        try {
            if (Lotes::eliminarLote($idProducto, trim($lote), (int) $idEmpleado)) {
                $_SESSION['mensaje_lotes'] = [
                    'tipo' => 'success',
                    'texto' => 'El lote se eliminó correctamente.',
                ];
            } else {
                $_SESSION['mensaje_lotes'] = [
                    'tipo' => 'error',
                    'texto' => 'No se encontró el lote para eliminar.',
                ];
            }
        } catch (Throwable $e) {
            error_log('Error al eliminar lote: ' . $e->getMessage());
            $_SESSION['mensaje_lotes'] = [
                'tipo' => 'error',
                'texto' => 'No se pudo eliminar el lote. Inténtalo nuevamente.',
            ];
        }
    }

    header('Location: ../views/lotes.php#lotes');
    exit;
}

$obtenerCampo = static function (string $campo): string {
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
};

$datos = [
    'lote'            => $obtenerCampo('lote'),
    'id_producto'     => $obtenerCampo('id_producto'),
    'fecha_caducidad' => $obtenerCampo('fecha_caducidad'),
    'precio_compra'   => $obtenerCampo('precio_compra'),
    'ubicacion'       => $obtenerCampo('ubicacion'),
    'cantidad'        => $obtenerCampo('cantidad'),
];

$errores = [];

if ($datos['lote'] === '') {
    $errores[] = 'El código de lote es obligatorio.';
} elseif (strlen($datos['lote']) > 20) {
    $errores[] = 'El código de lote no puede tener más de 20 caracteres.';
} elseif (!preg_match('/^(?=.*[a-zA-ZñÑ])(?=.*\d)[a-zA-Z0-9ñÑ\-_]+$/', $datos['lote'])) {
    $errores[] = 'El lote debe contener al menos una letra, un número y sin caracteres especiales.';
}

$idProducto = filter_var($datos['id_producto'], FILTER_VALIDATE_INT);
if ($idProducto === false || $idProducto < 1) {
    $errores[] = 'Selecciona un producto válido.';
}

if ($datos['fecha_caducidad'] !== '') {
    $fecha = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $datos['fecha_caducidad'],
        new DateTimeZone('America/Mexico_City')
    );
    $erroresFecha = DateTimeImmutable::getLastErrors();
    if (
        $fecha === false
        || ($erroresFecha !== false && ($erroresFecha['warning_count'] > 0 || $erroresFecha['error_count'] > 0))
        || $fecha->format('Y-m-d') !== $datos['fecha_caducidad']
    ) {
        $errores[] = 'La fecha de caducidad no tiene un formato válido.';
    } elseif ($fecha < new DateTimeImmutable('today', new DateTimeZone('America/Mexico_City'))) {
        $errores[] = 'La fecha de caducidad no puede ser anterior a hoy.';
    } elseif ($fecha > new DateTimeImmutable('today +6 years', new DateTimeZone('America/Mexico_City'))) {
        // Limite de 6 años para evitar fechas absurdas
        $errores[] = 'La fecha de caducidad no puede ser mayor a 6 años a partir de hoy.';
    }
}

if ($datos['precio_compra'] === '') {
    $errores[] = 'El precio de compra es obligatorio.';
} elseif (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $datos['precio_compra'])) {
    $errores[] = 'El precio de compra debe ser numérico y no puede tener más de dos decimales.';
} elseif ((float) $datos['precio_compra'] <= 0) {
    $errores[] = 'El precio de compra debe ser un valor mayor a 0.';
}

if ($datos['ubicacion'] === '') {
    $errores[] = 'La ubicación es obligatoria.';
} elseif (strlen($datos['ubicacion']) > 20) {
    $errores[] = 'La ubicación no puede tener más de 20 caracteres.';
} elseif (!preg_match('/^(?=.*[a-zA-ZñÑ])(?=.*\d)(?=.*[-_])[a-zA-Z0-9ñÑ_-]+$/', $datos['ubicacion'])) {
    $errores[] = 'La ubicación debe contener al menos una letra, un número y un guion (-) o guion bajo (_), sin otros caracteres especiales. Ejemplos: A-001 o estante-1A.';
}

if ($datos['cantidad'] === '') {
    $errores[] = 'La cantidad es obligatoria.';
}
$cantidad = filter_var($datos['cantidad'], FILTER_VALIDATE_INT);
if ($datos['cantidad'] !== '' && ($cantidad === false || $cantidad <= 0)) {
    if (preg_match('/^\d+$/D', $datos['cantidad']) && $idProducto !== false && $idProducto >= 1) {
        try {
            $productoMaximo = null;
            foreach (Lotes::obtenerProductosActivosConProveedor() as $productoDisponible) {
                if ((int) $productoDisponible['id_producto'] === (int) $idProducto) {
                    $productoMaximo = (int) $productoDisponible['existencia_maxima'];
                    break;
                }
            }
            if ($productoMaximo !== null && $productoMaximo > 0) {
                $cantidadIngresa = ltrim($datos['cantidad'], '0');
                $cantidadTextoMaximo = (string) $productoMaximo;
                $cantidadExcede = $cantidadIngresa === ''
                    || strlen($cantidadIngresa) > strlen($cantidadTextoMaximo)
                    || (strlen($cantidadIngresa) === strlen($cantidadTextoMaximo) && strcmp($cantidadIngresa, $cantidadTextoMaximo) > 0);
                if ($cantidadExcede) {
                    $errores[] = 'La cantidad excede el máximo permitido: ' . $productoMaximo . '.';
                } else {
                    $errores[] = 'La cantidad debe ser un número entero mayor que cero.';
                }
            } else {
                $errores[] = 'La cantidad debe ser un número entero mayor que cero.';
            }
        } catch (Throwable $e) {
            $errores[] = 'La cantidad debe ser un número entero válido y mayor que cero.';
        }
    } else {
        $errores[] = 'La cantidad debe ser un número entero mayor que cero.';
    }
} elseif ($cantidad !== false && $cantidad !== null && $cantidad > 0) {
    if ($idProducto !== false && $idProducto >= 1) {
        try {
            foreach (Lotes::obtenerProductosActivosConProveedor() as $productoDisponible) {
                if (
                    (int) $productoDisponible['id_producto'] === (int) $idProducto
                    && (int) $productoDisponible['existencia_maxima'] > 0
                    && (int) $productoDisponible['existencia_actual'] + $cantidad > (int) $productoDisponible['existencia_maxima']
                ) {
                    // El maximo se compara con el total (lo que hay + el lote nuevo)
                    $maximo = (int) $productoDisponible['existencia_maxima'];
                    $actual = (int) $productoDisponible['existencia_actual'];
                    $errores[] = 'Con este lote habría ' . ($actual + $cantidad) . ' piezas y el máximo es ' . $maximo . ' (ya hay ' . $actual . ' en existencia).';
                    break;
                }
            }
        } catch (Throwable $e) {
            error_log('Error al validar el máximo de cantidad del lote: ' . $e->getMessage());
        }
    }
}

if (
    $datos['lote'] !== ''
    && strlen($datos['lote']) <= 20
    && preg_match('/^(?=.*[a-zA-ZñÑ])(?=.*\d)[a-zA-Z0-9ñÑ\-_]+$/', $datos['lote'])
) {
    try {
        if (Lotes::existeLote($datos['lote'])) {
            $errores[] = 'Ya existe un lote con ese código.';
        }
    } catch (DomainException $e) {
        $_SESSION['errores'] = [$e->getMessage()];
        $_SESSION['old'] = $datos;
        $_SESSION['abrir_formulario_lote'] = true;
        header('Location: ../views/lotes.php#lotes');
        exit;
    } catch (Exception $e) {
        error_log('Error al verificar si el código de lote existe: ' . $e->getMessage());
        $_SESSION['errores'] = ['No se pudo validar el código del lote. Inténtalo nuevamente.'];
        $_SESSION['old'] = $datos;
        $_SESSION['abrir_formulario_lote'] = true;
        header('Location: ../views/lotes.php#lotes');
        exit;
    }
}

if ($errores !== []) {
    $_SESSION['errores'] = $errores;
    $_SESSION['old'] = $datos;
    $_SESSION['abrir_formulario_lote'] = true;
    header('Location: ../views/lotes.php#lotes');
    exit;
}

$idEmpleado = filter_var($_SESSION['id_empleado'] ?? null, FILTER_VALIDATE_INT);
if ($idEmpleado === false || $idEmpleado === null || $idEmpleado < 1) {
    $_SESSION['errores'] = ['Tu sesión no tiene un empleado asociado para registrar el movimiento de inventario.'];
    $_SESSION['old'] = $datos;
    $_SESSION['abrir_formulario_lote'] = true;
    header('Location: ../views/lotes.php#lotes');
    exit;
}

try {
    $registrado = Lotes::registrarLote([
        'id_producto' => $idProducto,
        'lote' => $datos['lote'],
        'fecha_caducidad' => $datos['fecha_caducidad'] !== '' ? $datos['fecha_caducidad'] : null,
        'precio_compra' => $datos['precio_compra'],
        'ubicacion' => $datos['ubicacion'],
        'cantidad' => $cantidad,
    ], (int) $idEmpleado);

    if (!$registrado) {
        $_SESSION['errores'] = ['El producto seleccionado ya no está activo o no existe.'];
        $_SESSION['old'] = $datos;
        $_SESSION['abrir_formulario_lote'] = true;
        header('Location: ../views/lotes.php#lotes');
        exit;
    }
} catch (Exception $e) {
    error_log('Error al registrar lote: ' . $e->getMessage());
    $_SESSION['errores'] = [
        $e instanceof DomainException
            ? $e->getMessage()
            : 'No se pudo registrar el lote. Revisa los datos e inténtalo nuevamente.',
    ];
    $_SESSION['old'] = $datos;
    $_SESSION['abrir_formulario_lote'] = true;
    header('Location: ../views/lotes.php#lotes');
    exit;
}

unset($_SESSION['old'], $_SESSION['abrir_formulario_lote']);
// Aviso de exito al registrar el lote
$_SESSION['mensaje_lotes'] = [
    'tipo' => 'success',
    'texto' => 'El lote ' . $datos['lote'] . ' se registró correctamente.',
];
header('Location: ../views/lotes.php#lotes');
exit;