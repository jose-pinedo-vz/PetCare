<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Solo los roles que entran a Ventas
require_once __DIR__ . '/requiere_rol.php';
requiereRol(['admin', 'gerente', 'vendedor', 'recepcionista', 'cajero']);

require_once __DIR__ . '/../models/ventas.php';

const ID_CLIENTE_PUBLICO = 11;

$accion = $_GET['accion'] ?? '';

if ($accion === 'buscar_productos') {
    ventaBuscarProductos();
} elseif ($accion === 'producto_por_codigo') {
    ventaProductoPorCodigo();
} elseif ($accion === 'buscar_servicios') {
    ventaBuscarServicios();
} elseif ($accion === 'guardar_venta') {
    ventaGuardar();
} elseif ($accion === 'historial_ventas') {
    ventaHistorial();
} elseif ($accion === 'detalle_venta') {
    ventaDetalle();
} elseif ($accion === 'guardar_factura') {
    ventaGuardarFactura();
} elseif ($accion === 'estado_caja') {
    ventaEstadoCaja();
} elseif ($accion === 'citas_por_cobrar') {
    ventaCitasPorCobrar();
} elseif ($accion === 'datos_factura_cliente') {
    ventaDatosFacturaCliente();
} elseif ($accion === 'cliente_por_telefono') {
    ventaClientePorTelefono();
}

// Nombre del cliente por su telefono, para verlo antes de cobrar
function ventaClientePorTelefono()
{
    header('Content-Type: application/json; charset=utf-8');
    $tel = (string)($_GET['telefono'] ?? '');
    if (!preg_match('/^[0-9]{10}$/', $tel)) {
        echo json_encode(['ok' => false, 'error' => 'El teléfono debe tener 10 dígitos.']);
        exit;
    }
    $nombre = Ventas::nombreClientePorTelefono($tel);
    echo json_encode($nombre === null
        ? ['ok' => false, 'error' => 'No existe un cliente con ese teléfono. Déjalo vacío para público en general.']
        : ['ok' => true, 'nombre' => $nombre]);
    exit;
}

// Citas con saldo pendiente para cobrarlas desde el punto de venta
function ventaCitasPorCobrar()
{
    header('Content-Type: application/json; charset=utf-8');
    try {
        require_once __DIR__ . '/../models/PagosAdmin.php';
        $lista = PagosAdmin::citasPorCobrar(ConexionDB::obtenerConexion());
        echo json_encode(array_map(fn($f) => [
            'id_cita' => (int)$f['id'], 'id_servicio' => (int)$f['id_servicio'], 'folio' => $f['folio'],
            'cliente' => $f['cliente'], 'mascota' => $f['mascota'], 'servicio' => $f['servicio'],
            'categoria' => $f['categoria'], 'saldo' => $f['saldo']
        ], $lista));
    } catch (Throwable $e) {
        error_log('citas_por_cobrar: ' . $e->getMessage());
        echo json_encode([]);
    }
    exit;
}

// Lista el historial con filtros y paginas
function ventaHistorial()
{
    header('Content-Type: application/json; charset=utf-8');
    $filtros = [
        'q' => trim($_GET['q'] ?? ''),
        'desde' => trim($_GET['desde'] ?? ''),
        'hasta' => trim($_GET['hasta'] ?? ''),
        'estado' => trim($_GET['estado'] ?? ''),
        'pagina' => (int)($_GET['pagina'] ?? 1)
    ];
    echo json_encode(Ventas::listarHistorial($filtros));
    exit;
}

// Detalle de una venta por id
// Datos del cliente de la venta para llenar la factura
function ventaDatosFacturaCliente()
{
    header('Content-Type: application/json; charset=utf-8');
    $datos = Ventas::datosFacturaCliente((int)($_GET['id'] ?? 0));
    echo json_encode($datos ?? ['ok' => false]);
    exit;
}

function ventaDetalle()
{
    header('Content-Type: application/json; charset=utf-8');
    $id = (int)($_GET['id'] ?? 0);
    $venta = ($id > 0) ? Ventas::detalleVenta($id) : null;

    if ($venta === null) {
        echo json_encode(['error' => 'Venta no encontrada.']);
        exit;
    }

    echo json_encode($venta);
    exit;
}

// Guarda los datos de factura de una venta (solo por POST)
function ventaGuardarFactura()
{
    header('Content-Type: application/json; charset=utf-8');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
        exit;
    }

    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) {
        echo json_encode(['ok' => false, 'error' => 'Datos no válidos.']);
        exit;
    }

    $idVenta = (int)($datos['id_venta'] ?? 0);
    $r = Ventas::guardarFactura($idVenta, $datos);
    // Si se guardo, se manda el PDF al correo del cliente
    if (!empty($r['ok'])) {
        require_once __DIR__ . '/factura_correo.php';
        $r['correo_enviado'] = enviarFacturaPorCorreo($idVenta);
    }
    echo json_encode($r);
    exit;
}

// Lista servicios activos por nombre o categoria (si esta vacio muestra todos)
function ventaBuscarServicios()
{
    header('Content-Type: application/json; charset=utf-8');
    $termino = trim($_GET['q'] ?? '');
    echo json_encode(Ventas::buscarServicios($termino));
    exit;
}

// Lista productos por nombre o codigo (si esta vacio muestra todos)
function ventaBuscarProductos()
{
    header('Content-Type: application/json; charset=utf-8');
    $termino = trim($_GET['q'] ?? '');
    echo json_encode(Ventas::buscarProductos($termino));
    exit;
}

// Busca un producto por codigo exacto
function ventaProductoPorCodigo()
{
    header('Content-Type: application/json; charset=utf-8');
    $codigo = trim($_GET['codigo'] ?? '');

    if ($codigo === '') {
        echo json_encode(['error' => 'Escribe un código.']);
        exit;
    }

    $producto = Ventas::buscarProductoPorCodigo($codigo);

    if ($producto === null) {
        echo json_encode(['error' => 'Producto no encontrado.']);
        exit;
    }
    if (!empty($producto['duplicado'])) {
        echo json_encode(['error' => 'Hay más de un producto con el código ' . $codigo . '. Búscalo por nombre y avisa a inventario.']);
        exit;
    }

    echo json_encode($producto);
    exit;

}
// Guarda la venta que llega del carrito (solo por POST)
function ventaGuardar()
{
    header('Content-Type: application/json; charset=utf-8');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
        exit;
    }

    // El JS manda un JSON con los productos y el pago
    $datos = json_decode(file_get_contents('php://input'), true);

    // Productos y servicios, si no llegan como lista se toman vacios
    $items = (is_array($datos) && is_array($datos['items'] ?? null)) ? $datos['items'] : [];
    $servicios = (is_array($datos) && is_array($datos['servicios'] ?? null)) ? $datos['servicios'] : [];

    if (empty($items) && empty($servicios)) {
        echo json_encode(['ok' => false, 'error' => 'El carrito está vacío.']);
        exit;
    }

    $formaPago = strtolower(trim($datos['forma_pago'] ?? ''));
    $recibido = (float)($datos['recibido'] ?? 0);

    // Datos de tarjeta o transferencia; solo se pasan al modelo, nunca se registran
    $datosPago = (is_array($datos) && is_array($datos['datos_pago'] ?? null)) ? $datos['datos_pago'] : [];

    $idEmpleado = isset($_SESSION['id_empleado']) ? (int)$_SESSION['id_empleado'] : 0;
    if ($idEmpleado <= 0) {
        echo json_encode(['ok' => false, 'error' => 'No hay una sesión de empleado activa. Inicia sesión para continuar.']);
        exit;
    }

    // Descuento: hasta 20 % cualquier cajero; mas solo admin o gerente
    $rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
    $maxDescuento = in_array($rol, ['admin', 'gerente'], true) ? 99 : 20;
    foreach (array_merge($items, $servicios) as $linea) {
        if (is_array($linea) && (float)($linea['descuento'] ?? 0) > $maxDescuento) {
            echo json_encode(['ok' => false, 'error' => $maxDescuento === 99
                ? 'El descuento máximo es de 99 %.'
                : 'Solo un administrador o gerente puede dar más de 20 % de descuento.']);
            exit;
        }
    }

    // Cliente por telefono; si va vacio es publico en general
    $telefonoCliente = trim((string)($datos['telefono_cliente'] ?? ''));
    $idCliente = ID_CLIENTE_PUBLICO;
    if ($telefonoCliente !== '' && !preg_match('/^[0-9]{10}$/', $telefonoCliente)) {
        echo json_encode(['ok' => false, 'error' => 'El teléfono del cliente debe tener 10 dígitos (o déjalo vacío para público en general).']);
        exit;
    }
    if ($telefonoCliente !== '') {
        $idCliente = Ventas::buscarClientePorTelefono($telefonoCliente);
        if ($idCliente === null) {
            echo json_encode(['ok' => false, 'error' => 'No existe un cliente con ese teléfono. Deja el campo vacío para público en general.']);
            exit;
        }
    }

    $resultado = Ventas::guardarVenta(
        $items,
        $formaPago,
        $recibido,
        $idEmpleado,
        $idCliente,
        $servicios,
        $datosPago
    );
    unset($datos, $datosPago);

    echo json_encode($resultado);
    exit;
}

function ventaEstadoCaja()
{
    header('Content-Type: application/json; charset=utf-8');
    $idEmpleado = isset($_SESSION['id_empleado']) ? (int)$_SESSION['id_empleado'] : 0;
    if ($idEmpleado <= 0) {
        echo json_encode(['ok' => false, 'abierta' => false, 'error' => 'Sin sesión de empleado']);
        exit;
    }
    require_once __DIR__ . '/../models/conexion_db.php';
    require_once __DIR__ . '/../models/CorteCaja.php';
    try {
        $db = ConexionDB::obtenerConexion();
        $corte = CorteCaja::obtenerCorteAbierto($db, $idEmpleado);
        echo json_encode(['ok' => true, 'abierta' => $corte !== null, 'corte' => $corte]);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'abierta' => false, 'error' => $e->getMessage()]);
    }
    exit;
}