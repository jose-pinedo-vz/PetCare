<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['usuario'])) {
    header('Location: ../views/login.php');
    exit();
}

require_once __DIR__ . '/../models/conexion_db.php';
require_once __DIR__ . '/../models/CorteCaja.php';

$db = ConexionDB::obtenerConexion();
$idEmpleado = isset($_SESSION['id_empleado']) ? (int)$_SESSION['id_empleado'] : 0;
$rolSesion = strtolower(trim((string)($_SESSION['rol'] ?? '')));
$motivoAccesoCaja = CorteCaja::motivoDenegacionAcceso($db, $idEmpleado, $rolSesion);
$puedeOperarCaja = $motivoAccesoCaja === null;
$esAdministrador = $rolSesion === 'admin' && $puedeOperarCaja;
$periodo = $_POST['periodo'] ?? $_GET['periodo'] ?? date('Y-m');
if (!is_string($periodo) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodo)) {
    $periodo = date('Y-m');
}
$inicioPeriodo = new DateTimeImmutable($periodo . '-01 00:00:00');
$finPeriodo = $inicioPeriodo->modify('+1 month');
$activePanel = $_GET['panel'] ?? 'diario';
if (!is_string($activePanel) || !in_array($activePanel, ['diario', 'historial', 'mensual', 'estadisticas'], true)) {
    $activePanel = 'diario';
}
if ($activePanel === 'estadisticas' && !$esAdministrador) {
    $activePanel = 'diario';
}
if ($activePanel === 'mensual' && !$esAdministrador) {
    $activePanel = 'diario';
}
$nombresMeses = [
    'January' => 'enero',
    'February' => 'febrero',
    'March' => 'marzo',
    'April' => 'abril',
    'May' => 'mayo',
    'June' => 'junio',
    'July' => 'julio',
    'August' => 'agosto',
    'September' => 'septiembre',
    'October' => 'octubre',
    'November' => 'noviembre',
    'December' => 'diciembre',
];
$periodoTexto = $nombresMeses[$inicioPeriodo->format('F')] . ' ' . $inicioPeriodo->format('Y');
$leerTexto = static function (array $datos, string $campo): string {
    $valor = $datos[$campo] ?? '';

    return is_string($valor) ? $valor : '';
};
$leerEntero = static function (array $datos, string $campo) {
    $valor = $datos[$campo] ?? null;

    return is_scalar($valor) ? filter_var($valor, FILTER_VALIDATE_INT) : false;
};
$validarFecha = static function ($fecha): ?DateTimeImmutable {
    if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return null;
    }

    $resultado = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    $errores = DateTimeImmutable::getLastErrors();
    if (!$resultado || ($errores && ($errores['warning_count'] || $errores['error_count'])) || $resultado->format('Y-m-d') !== $fecha) {
        return null;
    }

    return $resultado;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = $leerTexto($_POST, 'csrf_token');
        if (empty($_SESSION['csrf_corte']) || !hash_equals($_SESSION['csrf_corte'], $token)) {
            throw new DomainException('La sesión del formulario venció. Intenta de nuevo.');
        }

        $accion = $leerTexto($_POST, 'accion');
        if (!$puedeOperarCaja) {
            throw new DomainException('Tu usuario no tiene permiso para abrir ni operar una caja.');
        }
        if ($idEmpleado < 1 && !$esAdministrador) {
            throw new DomainException('Tu usuario no está asociado a un empleado.');
        }

        switch ($accion) {
            case 'abrir':
                if ($idEmpleado < 1) {
                    throw new DomainException('Tu usuario no está asociado a un empleado.');
                }
                $fondoPost = $_POST['fondo_inicial'] ?? null;
                // Vacio = fondo por defecto; letras u otro texto = error (antes abria la caja con $0)
                if (is_scalar($fondoPost) && trim((string) $fondoPost) !== '' && !is_numeric($fondoPost)) {
                    throw new DomainException('El fondo inicial debe ser un monto en números, por ejemplo 500.00.');
                }
                $fondoInicial = (is_scalar($fondoPost) && is_numeric($fondoPost)) ? (float)$fondoPost : CorteCaja::FONDO_INICIAL;
                CorteCaja::crearCorte($db, $idEmpleado, $leerTexto($_POST, 'turno'), $fondoInicial);
                unset($_SESSION['corte_arqueo']);
                $_SESSION['corte_flash'] = ['tipo' => 'exito', 'mensaje' => 'Caja abierta con fondo inicial de $' . number_format($fondoInicial, 2) . '.'];
                break;

            case 'movimiento':
                if ($idEmpleado < 1) {
                    throw new DomainException('Tu usuario no está asociado a un empleado.');
                }
                $corteId = $leerEntero($_POST, 'corte');
                $importe = $_POST['importe'] ?? null;
                if (!$corteId || !is_scalar($importe) || !is_numeric($importe)) {
                    throw new DomainException('Revisa el corte y el importe del movimiento.');
                }
                if (CorteCaja::arqueoPendiente((int)$corteId)) {
                    throw new DomainException(CorteCaja::AVISO_ARQUEO);
                }
                $beneficiario = $leerEntero($_POST, 'empleado_beneficiario');
                // La nomina solo se paga en Ventas > Pagos a empleados (por quincena)
                if ($leerTexto($_POST, 'tipo') === 'nomina') {
                    throw new DomainException('La nómina solo se paga en Ventas y pagos > Pagos a empleados.');
                }
                CorteCaja::registrarMovimiento(
                    $db,
                    $corteId,
                    $idEmpleado,
                    $leerTexto($_POST, 'tipo'),
                    trim($leerTexto($_POST, 'concepto')),
                    (float)$importe,
                    $beneficiario ?: null,
                    trim($leerTexto($_POST, 'observaciones')) ?: null
                );
                $_SESSION['corte_flash'] = ['tipo' => 'exito', 'mensaje' => 'Movimiento guardado en el corte.'];
                break;

            case 'declarar_arqueo':
                if ($idEmpleado < 1) {
                    throw new DomainException('Tu usuario no está asociado a un empleado.');
                }
                $corteId = $leerEntero($_POST, 'corte');
                $pendiente = $_SESSION['corte_arqueo'] ?? null;
                if (is_array($pendiente) && (int)($pendiente['corte'] ?? 0) === (int)$corteId) {
                    throw new DomainException('Ya existe una declaración para este corte. Debes cerrarlo sin reemplazarla.');
                }
                $contado = $_POST['efectivo_contado'] ?? null;
                if (!$corteId || !is_scalar($contado) || !is_numeric($contado)) {
                    throw new DomainException('Ingresa el total de efectivo contado.');
                }
                $_SESSION['corte_arqueo'] = [
                    'corte' => $corteId,
                    'observaciones' => trim($leerTexto($_POST, 'observaciones')),
                    'datos' => CorteCaja::prepararArqueo($db, $corteId, $idEmpleado, (float)$contado),
                ];
                $_SESSION['corte_flash'] = ['tipo' => 'info', 'mensaje' => 'Revisa el resultado del arqueo y confirma el cierre.'];
                break;

            case 'confirmar_cierre':
                $pendiente = $_SESSION['corte_arqueo'] ?? null;
                if ($idEmpleado < 1 || !is_array($pendiente) || (int)$pendiente['corte'] !== (int)($leerEntero($_POST, 'corte') ?: 0)) {
                    throw new DomainException('No hay una declaración pendiente para este corte.');
                }
                try {
                    $resultado = CorteCaja::cerrarCorte(
                        $db,
                        (int)$pendiente['corte'],
                        $idEmpleado,
                        (float)$pendiente['datos']['efectivo_contado'],
                        (float)$pendiente['datos']['efectivo_esperado'],
                        $pendiente['observaciones'] !== '' ? $pendiente['observaciones'] : null
                    );
                } catch (DomainException $e) {
                    // Si hubo cobros despues de contar, se borra la declaracion para volver a contar
                    if (str_contains($e->getMessage(), 'cambiaron')) {
                        unset($_SESSION['corte_arqueo']);
                        throw new DomainException('Hubo cobros o movimientos después de contar el dinero. Vuelve a contar el efectivo y declara el arqueo de nuevo.');
                    }
                    throw $e;
                }
                unset($_SESSION['corte_arqueo']);
                $efectivoEsperado = (float)$pendiente['datos']['efectivo_esperado'];
                $efectivoContado = (float)$pendiente['datos']['efectivo_contado'];
                $diferenciaArqueo = (float)$pendiente['datos']['diferencia'];
                $mensaje = 'Corte cerrado correctamente. Arqueo: esperado $'
                    . number_format($efectivoEsperado, 2) . ', contado $'
                    . number_format($efectivoContado, 2) . '; ';
                if ($diferenciaArqueo > 0) {
                    $mensaje .= 'sobrante registrado de $' . number_format($diferenciaArqueo, 2) . '.';
                } elseif ($diferenciaArqueo < 0) {
                    $mensaje .= 'faltante registrado de $' . number_format(abs($diferenciaArqueo), 2) . '.';
                } else {
                    $mensaje .= 'sin diferencia.';
                }
                $mensaje .= ' Ventas en efectivo registradas: $'
                    . number_format((float)$resultado['ventas_efectivo'], 2) . '.';
                if ($resultado['excedente'] > 0) {
                    $mensaje .= ' Enviado a resguardo: $'
                        . number_format($resultado['excedente'], 2) . '.';
                } else {
                    $mensaje .= ' Enviado a resguardo: $0.00.';
                }
                $_SESSION['corte_flash'] = ['tipo' => 'exito', 'mensaje' => $mensaje];
                break;

            default:
                throw new DomainException('La acción solicitada no es válida.');
        }
    } catch (DomainException | InvalidArgumentException $e) {
        $_SESSION['corte_flash'] = ['tipo' => 'error', 'mensaje' => $e->getMessage()];
    } catch (PDOException $e) {
        error_log('Error de base de datos en CorteCaja: ' . $e->getMessage());
        $_SESSION['corte_flash'] = ['tipo' => 'error', 'mensaje' => 'No se pudo guardar la operación de caja. Intenta de nuevo.'];
    } catch (RuntimeException $e) {
        error_log('Error en CorteCaja: ' . $e->getMessage());
        $_SESSION['corte_flash'] = ['tipo' => 'error', 'mensaje' => 'No se pudo completar la operación de caja. Intenta de nuevo.'];
    }

    header('Location: ../views/corte_caja.php?panel=diario&periodo=' . rawurlencode((string)$periodo));
    exit();
}

if (empty($_SESSION['csrf_corte'])) {
    $_SESSION['csrf_corte'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_corte'];
$corteAbierto = $puedeOperarCaja && $idEmpleado > 0
    ? CorteCaja::obtenerCorteAbierto($db, $idEmpleado)
    : null;
$movimientosCorte = $corteAbierto
    ? CorteCaja::listarMovimientos($db, (int)$corteAbierto['id'])
    : [];
$arqueoPendiente = $_SESSION['corte_arqueo'] ?? null;
if (
    !is_array($arqueoPendiente)
    || !$corteAbierto
    || (int)$arqueoPendiente['corte'] !== (int)$corteAbierto['id']
) {
    unset($_SESSION['corte_arqueo']);
    $arqueoPendiente = null;
}

$estadoHistorial = is_string($_GET['estado'] ?? null) && in_array($_GET['estado'], ['todos', 'abierto', 'cerrado'], true)
    ? $_GET['estado']
    : 'todos';
$empleadoHistorial = $esAdministrador ? ($leerEntero($_GET, 'empleado') ?: null) : null;
$historialCortes = $puedeOperarCaja && ($idEmpleado > 0 || $esAdministrador)
    ? CorteCaja::listarCortes(
        $db,
        $inicioPeriodo,
        $finPeriodo,
        $idEmpleado,
        $esAdministrador,
        $empleadoHistorial,
        $estadoHistorial
    )
    : [];
$pagosCorte = $corteAbierto
    ? CorteCaja::listarPagos($db, (int)$corteAbierto['id'])
    : [];
// Anticipos del portal desde que se abrio la caja (solo informativo)
$cobrosEnLinea = $corteAbierto
    ? CorteCaja::cobrosEnLinea($db, (string)$corteAbierto['apertura'])
    : [];
$resumenPagosCorte = $corteAbierto
    ? CorteCaja::obtenerResumenPagos($db, (int)$corteAbierto['id'])
    : ['efectivo' => 0.0, 'tarjeta' => 0.0, 'transferencia' => 0.0, 'general' => 0.0, 'pagos' => 0, 'ventas' => 0];
$fechaInicioEstadisticas = $validarFecha($_GET['fecha_inicio'] ?? null) ?? $inicioPeriodo;
$fechaFinEstadisticas = $validarFecha($_GET['fecha_fin'] ?? null) ?? $inicioPeriodo->modify('last day of this month');
if ($fechaFinEstadisticas < $fechaInicioEstadisticas || $fechaFinEstadisticas->diff($fechaInicioEstadisticas)->days > 366) {
    $fechaInicioEstadisticas = $inicioPeriodo;
    $fechaFinEstadisticas = $inicioPeriodo->modify('last day of this month');
}
$finExclusivoEstadisticas = $fechaFinEstadisticas->modify('+1 day');
$filtroEmpleadoEstadisticas = $esAdministrador ? ($leerEntero($_GET, 'empleado_estadisticas') ?: null) : null;
$empleados = $esAdministrador || ($idEmpleado > 0 && $corteAbierto)
    ? CorteCaja::listarEmpleados($db)
    : [];
$resumenMensual = $esAdministrador
    ? CorteCaja::obtenerResumenMensual($db, $fechaInicioEstadisticas, $finExclusivoEstadisticas, $filtroEmpleadoEstadisticas)
    : null;
$cortesEstadisticas = $esAdministrador
    ? CorteCaja::listarCortes(
        $db,
        $fechaInicioEstadisticas,
        $finExclusivoEstadisticas,
        $idEmpleado,
        true,
        $filtroEmpleadoEstadisticas,
        'cerrado'
    )
    : [];
$movimientosEstadisticas = $esAdministrador
    ? CorteCaja::listarMovimientosPeriodo(
        $db,
        $fechaInicioEstadisticas,
        $finExclusivoEstadisticas,
        $filtroEmpleadoEstadisticas
    )
    : [];
$pagosEstadisticas = $esAdministrador
    ? CorteCaja::listarPagosPeriodo(
        $db,
        $fechaInicioEstadisticas,
        $finExclusivoEstadisticas,
        $filtroEmpleadoEstadisticas
    )
    : [];
$filtroEmpleadoMensual = $esAdministrador ? ($leerEntero($_GET, 'empleado_mensual') ?: null) : null;
$resumenMensualPeriodo = $esAdministrador
    ? CorteCaja::obtenerResumenMensual($db, $inicioPeriodo, $finPeriodo, $filtroEmpleadoMensual)
    : null;
$cortesResumenMensual = $esAdministrador
    ? CorteCaja::listarCortes(
        $db,
        $inicioPeriodo,
        $finPeriodo,
        $idEmpleado,
        true,
        $filtroEmpleadoMensual,
        'cerrado'
    )
    : [];
$movimientosMensuales = $esAdministrador
    ? CorteCaja::listarMovimientosPeriodo($db, $inicioPeriodo, $finPeriodo, $filtroEmpleadoMensual)
    : [];
$pagosMensuales = $esAdministrador
    ? CorteCaja::listarPagosPeriodo($db, $inicioPeriodo, $finPeriodo, $filtroEmpleadoMensual)
    : [];
$detalleCorte = null;
$movimientosDetalle = [];
$detalleId = $leerEntero($_GET, 'detalle');
if ($detalleId && $puedeOperarCaja) {
    $detalleCorte = CorteCaja::obtenerDetalle($db, $detalleId, $idEmpleado, $esAdministrador);
    if ($detalleCorte) {
        $movimientosDetalle = CorteCaja::listarMovimientos($db, $detalleId);
    } else {
        $_SESSION['corte_flash'] = [
            'tipo' => 'error',
            'mensaje' => 'El corte solicitado no existe o no tienes permiso para consultarlo.',
        ];
    }
}
$avisoFlash = $_SESSION['corte_flash'] ?? null;
unset($_SESSION['corte_flash']);
