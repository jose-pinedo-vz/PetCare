<?php
// Mostrar nombre del usuario
session_start();
if (!isset($_SESSION['usuario']))
{
  header("Location: ../views/login.php");
  exit();
}
$rolSesion = strtolower(trim((string)($_SESSION['rol'] ?? '')));
if (!in_array($rolSesion, ['admin', 'gerente', 'vendedor', 'recepcionista', 'cajero'], true)) {
  header("Location: inicio.php");
  exit();
}
$usuario=$_SESSION['usuario'];
$empleado_asociado = $_SESSION['empleado_asociado'] ?? null;
$horario_empleado = $_SESSION['horario_empleado'] ?? null;
$id_empleado = $_SESSION['id_empleado'] ?? null;

require_once __DIR__ . '/../models/conexion_db.php';
require_once __DIR__ . '/../models/CorteCaja.php';

$tieneCajaAbierta = false;
$puedeOperarCaja = false;
if (!empty($id_empleado)) {
    try {
        $dbCorte = ConexionDB::obtenerConexion();
        $puedeOperarCaja = CorteCaja::puedeOperarCaja(
            $dbCorte,
            (int)$id_empleado,
            strtolower(trim((string)($_SESSION['rol'] ?? '')))
        );
        $tieneCajaAbierta = CorteCaja::obtenerCorteAbierto($dbCorte, (int)$id_empleado) !== null;
    } catch (Exception $e) {
        $tieneCajaAbierta = false;
    }
}
require_once __DIR__ . '/../models/PagosAdmin.php';
// La nomina se paga por quincena: 1 al 15 (Q1) y 16 a fin de mes (Q2)
$periodoNomina = PagosAdmin::periodoQuincena();
$mesesEs = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$etiquetaPeriodo = 'Pago por quincena (' . ((int)date('j') <= 15 ? '1 al 15' : '16 al ' . date('t')) . ' de '
    . $mesesEs[(int)date('n') - 1] . ' de ' . date('Y') . ')';
$pagosServicios = [];
$pedidosPorPagar = [];
$nominaFilas = [];
$pagosExternos = [];
$cajaPagos = ['abierta' => false, 'efectivo' => 0.0, 'movimientos' => []];
$puedeAdminPagos = in_array($rolSesion, ['admin', 'gerente'], true);
try {
    $dbPagos = ConexionDB::obtenerConexion();
    $pagosServicios = PagosAdmin::servicios($dbPagos);
    $pedidosPorPagar = PagosAdmin::pedidosPorPagar($dbPagos);
    $nominaFilas = PagosAdmin::nomina($dbPagos, $periodoNomina);
    $pagosExternos = PagosAdmin::pagosExternos($dbPagos);
    if (!empty($id_empleado)) {
        $cajaPagos = PagosAdmin::resumenCaja($dbPagos, (int)$id_empleado);
    }
} catch (Throwable $e) {
    error_log('Ventas pagos: ' . $e->getMessage());
}
$serviciosCitas = array_values(array_filter($pagosServicios, fn($f) => $f['tipo'] === 'cita'));
$serviciosHotel = array_values(array_filter($pagosServicios, fn($f) => $f['tipo'] === 'hotel'));
$pendientesServ = array_filter($serviciosCitas, fn($f) => $f['saldo'] > 0 && $f['estado'] !== 'devolver');
$pendientesHotel = array_filter($serviciosHotel, fn($f) => $f['saldo'] > 0 && $f['estado'] !== 'devolver');
$saldoHotel = array_sum(array_column($pendientesHotel, 'saldo'));
$conAbonoHotel = count(array_filter($pendientesHotel, fn($f) => $f['abonado'] > 0));
$saldoServ = array_sum(array_column($pendientesServ, 'saldo'));
$conAbonoServ = count(array_filter($pendientesServ, fn($f) => $f['abonado'] > 0));
$categoriasServ = array_values(array_unique(array_filter(array_column($serviciosCitas, 'categoria'))));
$nominaPendiente = array_sum(array_map(fn($f) => $f['pagado'] ? 0 : $f['sueldo'], $nominaFilas));
$nominaPagados = count(array_filter($nominaFilas, fn($f) => $f['pagado']));
// Solo los entregados se pueden pagar; los pendientes faltan por recibir
$pedidosEntregados = array_values(array_filter($pedidosPorPagar, fn($p) => $p['estado'] === 'entregado'));
$pedidosPorRecibir = count($pedidosPorPagar) - count($pedidosEntregados);
$totalPedidosPorPagar = array_sum(array_column($pedidosEntregados, 'total'));

// Mascotas en venta o adopcion
require_once __DIR__ . '/../models/VentaMascotas.php';
$mascotasVenta = VentaMascotas::disponibles();
$puedeVenderMascotas = in_array($rolSesion, VentaMascotas::ROLES, true);
$clientesMascota = $puedeVenderMascotas ? VentaMascotas::clientesActivos() : [];
$rutaFotoAnimal = function (string $foto): string {
    $foto = trim($foto);
    if ($foto === '' || $foto === 'Sin foto') return '';
    if (preg_match('#^(https?://|/|\.\./\.\./)#', $foto)) return $foto;
    if (str_starts_with($foto, '../')) return '../' . $foto;
    if (str_starts_with($foto, 'uploads/')) return '../../' . $foto;
    return '../../uploads/mascotas/' . ltrim($foto, '/');
};
// Mostrar nombre del usuario
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veterinaria PetCare - Ventas</title>
    <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>
<body>
    <div class="layout">
        <?php $paginaActiva = 'ventas'; include __DIR__ . '/layout/sidebar.php'; ?>

        <main>
            <div class="migaja">Ventas y pagos /</div>
            <header class="encabezado-pagina">
                <h1>Ventas y pagos</h1>
                <div class="venta-cajero">Cajero: <strong><?php echo htmlspecialchars((string)$empleado_asociado); ?></strong> | Turno: <strong><?php echo htmlspecialchars((string)$horario_empleado); ?></strong> | Caja: <strong style="color: <?php echo $tieneCajaAbierta ? '#166534' : '#991b1b'; ?>;"><?php echo $tieneCajaAbierta ? 'Abierta' : 'Sin abrir'; ?></strong></div>
            </header>

            <nav class="inventario-pestanas" aria-label="Secciones de ventas y pagos">
                <a href="#ventas" class="activa" id="pestanaVentas" aria-controls="panel-ventas" aria-current="page">1. Punto de venta</a>
                <a href="#pagos" id="pestanaPagos" aria-controls="panel-pagos">2. Pagos de servicios</a>
                <a href="#pagos-empleados" id="pestanaPagosEmpleados" aria-controls="panel-pagos-empleados">3. Pagos a empleados</a>
                <a href="#pagos-hotel" id="pestanaPagosHotel" aria-controls="panel-pagos-hotel">4. Pagos de hotel</a>
                <a href="#pagos-pedidos" id="pestanaPagosPedidos" aria-controls="panel-pagos-pedidos">5. Pagos de pedidos</a>
                <a href="#mascotas" id="pestanaMascotas" aria-controls="panel-mascotas">6. Mascotas</a>
                <a href="#pagos-externos" id="pestanaPagosExternos" aria-controls="panel-pagos-externos">7. Pagos externos</a>
            </nav>

            <section id="panel-ventas" class="ventas-panel" aria-labelledby="pestanaVentas">
            <div class="venta-contenedor">
                <section class="tarjeta venta-carrito" aria-labelledby="titulo-carrito">
                    <h2 id="titulo-carrito">Productos de la venta</h2>
                    <div class="venta-captura">
                        <div class="input-group venta-codigo">
                            <label for="barcodeInput">Código de barras</label>
                            <div class="venta-busqueda">
                                <input class="campo" type="text" id="barcodeInput" placeholder="Escanea o escribe un código" autocomplete="off">
                                <button class="btn btn-info btn-chico" id="btnBuscarProducto" type="button">Buscar producto</button>
                            </div>
                            <span class="nota-campo">El producto se agregará a la lista de venta.</span>
                        </div>
                        
                        <div class="input-group venta-cliente">
                            <label for="clienteInput">Cliente</label>
                            <input class="campo" type="tel" id="clienteInput" placeholder="Teléfono (opcional)" inputmode="numeric" autocomplete="off">
                        </div>
                    </div>

                    <div class="tabla-envoltura venta-tabla-envoltura">
                        <table class="venta-tabla">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Código</th>
                                    <th>Precio U.</th>
                                    <th>Cant.</th><!--este campo se puede hacer de ingremento(+,-) si asi se quiere -->
                                    <th>Descuento</th><!--este campo se puede hacer de entrada si se desea agregar algun descuento, o igual de incremento (+,-) -->
                                    <th>Importe</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>

                            <tbody id="cartTableBody">
                                <tr>
                                    <td>Pelota</td>
                                    <td>12345</td>
                                    <td>$10.00</td>
                                    <td>2</td>
                                    <td>$0.00</td>
                                    <td>$20.00</td>
                                    <td class="acciones">
                                        <a class="btn btn-peligro btn-chico" href="enespera.php?id=1">Eliminar</a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="venta-carrito-acciones">
                        <!-- Oculto temporalmente (el JS aún lo referencia, por eso no se comenta): -->
                        <button class="btn btn-info btn-chico" id="btnAgregarServicio" type="button" hidden style="display:none">Agregar servicio</button>
                        <button class="btn btn-chico" id="btnNuevaVenta" type="button">Nueva venta</button> <!-- este boton deberia limpiar la venta actual y reiniciar todo, tambien se deberia preguntar si se desea cancelar la venta actual, o eso interprete -->
                    </div>
                    <p class="venta-mensaje" id="ventaMensaje" role="status" aria-live="polite"></p>
                </section>

                <div class="venta-lateral">
                    <aside class="tarjeta venta-resumen" aria-label="Resumen de venta">
                        <h2>Resumen</h2>
                        <div class="venta-totales">
                            <div><span>Artículos</span><strong id="lblItems">2</strong></div>
                            <div><span>Subtotal</span><strong id="lblSubtotal">$20.00</strong></div>
                            <div><span>IVA (16%)</span><strong id="lblIva">$3.20</strong></div>
                            <div class="venta-total"><span>Total</span><strong id="lblTotal">$23.20 MXN</strong></div>
                        </div>
                        <div class="venta-acciones">
                            <button class="btn btn-info btn-chico" id="btnCobrar" type="button" data-caja-abierta="<?php echo $tieneCajaAbierta ? '1' : '0'; ?>">Cobrar</button>
                            <button class="btn btn-peligro btn-chico" id="btnCancelarVenta" type="button">Cancelar venta</button> <!-- este boton deberia cancelar la venta actual, y se deberia preguntar si se desea cancelar la venta actual y limpiar la ventana actual, o eso entnedi -->
                        </div>
                    </aside>
                    <section class="tarjeta venta-herramientas" aria-labelledby="tituloHerramientasVenta">
                        <h2 id="tituloHerramientasVenta">Accesos</h2>
                        <div class="venta-reportes">
                            <?php if ($puedeOperarCaja): ?>
                                <a class="btn btn-secundario btn-chico" href="corte_caja.php">Corte de caja</a>
                            <?php endif; ?>
                            <a class="btn btn-secundario btn-chico" href="historial_ventas.php">Historial de ventas</a>
                        </div>
                    </section>
                </div>
            </div>
            </section>

            <section id="panel-pagos" class="ventas-panel" aria-labelledby="pestanaPagos" hidden>
                <div class="inventario-resumen pagos-resumen" aria-label="Resumen de pagos pendientes">
                    <article class="inventario-tarjeta">
                        <h3>Servicios por cobrar</h3>
                        <p id="pagosPendientesConteo"><?= count($pendientesServ) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Saldo pendiente</h3>
                        <p id="pagosPendientesTotal">$<?= number_format($saldoServ, 2) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Con abonos</h3>
                        <p id="pagosConAbonoConteo"><?= $conAbonoServ ?></p>
                    </article>
                </div>

                <section class="tarjeta" aria-labelledby="tituloPagosPendientes">
                    <div class="pagos-encabezado">
                        <div>
                            <h2 id="tituloPagosPendientes">Pagos de servicios</h2>
                            <p>Citas de consulta y estética por pagar y pagadas. Al liquidarlas pasan a Pagado.</p>
                        </div>
                    </div>
                    <div class="pagos-filtros">
                        <div>
                            <label class="label-campo" for="buscarPagoServicio">Buscar</label>
                            <input class="campo" id="buscarPagoServicio" type="search" placeholder="Cliente, mascota o servicio">
                        </div>
                        <div>
                            <label class="label-campo" for="filtroTipoServicio">Tipo de servicio</label>
                            <select class="campo" id="filtroTipoServicio">
                                <option value="">Todos los servicios</option>
                                <?php foreach ($categoriasServ as $cat): ?>
                                    <option value="<?= htmlspecialchars(strtolower($cat)) ?>"><?= htmlspecialchars($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label-campo" for="filtroEstadoPago">Estado del pago</label>
                            <select class="campo" id="filtroEstadoPago">
                                <option value="">Todos los estados</option>
                                <option value="pendiente">Por pagar</option>
                                <option value="parcial">Abono parcial</option>
                                <option value="pagado">Pagado</option>
                            </select>
                        </div>
                    </div>
                    <div class="tabla-envoltura pagos-tabla-envoltura">
                        <table class="pagos-tabla">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Cliente / mascota</th>
                                    <th>Servicio</th>
                                    <th>Total</th>
                                    <th>Abonado</th>
                                    <th>Saldo</th>
                                    <th>Estado</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tablaPagosPendientes">
                                <?php if (empty($serviciosCitas)): ?>
                                    <tr><td colspan="8">No hay citas por cobrar.</td></tr>
                                <?php endif; ?>
                                <tr id="sinResultadosPagoServicio" hidden><td colspan="8">No se encontraron pagos con esa búsqueda.</td></tr>
                                <?php foreach ($serviciosCitas as $ps):
                                    $clsEstado = $ps['estado'] === 'pagado' ? 'pagada' : ($ps['estado'] === 'parcial' ? 'parcial' : ($ps['estado'] === 'devolver' ? 'cancelada' : 'pendiente'));
                                    $txtEstado = ['pagado' => 'Pagado', 'parcial' => 'Abono parcial', 'devolver' => 'Por devolver', 'pendiente' => 'Por pagar'][$ps['estado']];
                    // Abonado de mas (por ejemplo si cambio el precio del servicio)
                    if (!empty($ps['a_favor'])) {
                        $txtEstado .= ' · saldo a favor $' . number_format($ps['a_favor'], 2);
                    }
                    // Cita cancelada: el anticipo se queda en el negocio
                    if (!empty($ps['retenido'])) {
                        $txtEstado .= ' · anticipo retenido $' . number_format($ps['retenido'], 2);
                    }
                                ?>
                                <tr data-kind="<?= $ps['tipo'] ?>" data-id="<?= (int)$ps['id'] ?>" data-tipo="<?= htmlspecialchars(strtolower((string)$ps['categoria'])) ?>" data-estado="<?= $ps['estado'] ?>" data-fecha="<?= htmlspecialchars(substr((string)$ps['fecha'], 0, 10)) ?>" data-total="<?= $ps['total'] ?>" data-pagado="<?= $ps['abonado'] ?>" data-saldo="<?= $ps['saldo'] ?>">
                                    <td><?= $ps['fecha'] ? date('d/m/Y', strtotime($ps['fecha'])) : '' ?></td>
                                    <td><?= htmlspecialchars((string)$ps['cliente']) ?><small><?= htmlspecialchars((string)$ps['mascota'] . ' · ' . (string)$ps['especie']) ?></small></td>
                                    <td><?= htmlspecialchars((string)$ps['servicio']) ?></td>
                                    <td>$<?= number_format($ps['total'], 2) ?></td>
                                    <td class="pago-abonado">$<?= number_format($ps['abonado'], 2) ?></td>
                                    <td class="pago-saldo"><strong>$<?= number_format($ps['saldo'], 2) ?></strong></td>
                                    <td class="pago-estado"><span class="historial-estado <?= $clsEstado ?>"><?= $txtEstado ?></span></td>
                                    <td>
                                        <?php if ($ps['estado'] === 'devolver'): ?>
                                            <button class="btn btn-secundario btn-chico" type="button" data-devolver <?= $puedeAdminPagos ? '' : 'disabled' ?>>Devolver</button>
                                        <?php else: ?>
                                            <button class="btn btn-info btn-chico" type="button" data-registrar-pago <?= $ps['saldo'] <= 0 ? 'disabled' : '' ?>>Registrar pago</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p id="mensajePagoServicio" class="venta-mensaje" role="status" aria-live="polite"></p>
                </section>
            </section>

            <section id="panel-pagos-hotel" class="ventas-panel" aria-labelledby="pestanaPagosHotel" hidden>
                <div class="inventario-resumen pagos-resumen" aria-label="Resumen de pagos de hotel">
                    <article class="inventario-tarjeta">
                        <h3>Reservaciones por pagar</h3>
                        <p><?= count($pendientesHotel) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Saldo pendiente</h3>
                        <p>$<?= number_format($saldoHotel, 2) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Con abonos</h3>
                        <p><?= $conAbonoHotel ?></p>
                    </article>
                </div>

                <section class="tarjeta" aria-labelledby="tituloPagosHotel">
                    <div class="pagos-encabezado">
                        <div>
                            <h2 id="tituloPagosHotel">Pagos de hotel</h2>
                            <p>Reservaciones de hotel por pagar. Al liquidarlas pasan a Pagado.</p>
                        </div>
                    </div>
                    <div class="pagos-filtros">
                        <div>
                            <label class="label-campo" for="buscarPagoHotel">Buscar</label>
                            <input class="campo" id="buscarPagoHotel" type="search" placeholder="Cliente o mascota">
                        </div>
                        <div>
                            <label class="label-campo" for="filtroEstadoHotel">Estado del pago</label>
                            <select class="campo" id="filtroEstadoHotel">
                                <option value="">Todos los estados</option>
                                <option value="pendiente">Por pagar</option>
                                <option value="parcial">Abono parcial</option>
                                <option value="pagado">Pagado</option>
                            </select>
                        </div>
                    </div>
                    <div class="tabla-envoltura pagos-tabla-envoltura">
                        <table class="pagos-tabla">
                            <thead>
                                <tr>
                                    <th>Entrada</th>
                                    <th>Cliente / mascota</th>
                                    <th>Estancia</th>
                                    <th>Total</th>
                                    <th>Abonado</th>
                                    <th>Saldo</th>
                                    <th>Estado</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tablaPagosHotel">
                                <?php if (empty($serviciosHotel)): ?>
                                    <tr><td colspan="8">No hay reservaciones de hotel.</td></tr>
                                <?php endif; ?>
                                <tr id="sinResultadosPagoHotel" hidden><td colspan="8">No se encontraron reservaciones con esa búsqueda.</td></tr>
                                <?php foreach ($serviciosHotel as $ph):
                                    $clsEstadoH = $ph['estado'] === 'pagado' ? 'pagada' : ($ph['estado'] === 'parcial' ? 'parcial' : ($ph['estado'] === 'devolver' ? 'cancelada' : 'pendiente'));
                                    $txtEstadoH = ['pagado' => 'Pagado', 'parcial' => 'Abono parcial', 'devolver' => 'Por devolver', 'pendiente' => 'Por pagar'][$ph['estado']];
                    if (!empty($ph['a_favor'])) {
                        $txtEstadoH .= ' · saldo a favor $' . number_format($ph['a_favor'], 2);
                    }
                                ?>
                                <tr data-kind="hotel" data-id="<?= (int)$ph['id'] ?>" data-estado="<?= $ph['estado'] ?>" data-total="<?= $ph['total'] ?>" data-pagado="<?= $ph['abonado'] ?>" data-saldo="<?= $ph['saldo'] ?>">
                                    <td><?= $ph['fecha'] ? date('d/m/Y', strtotime($ph['fecha'])) : '' ?></td>
                                    <td><?= htmlspecialchars((string)$ph['cliente']) ?><small><?= htmlspecialchars((string)$ph['mascota'] . ' · ' . (string)$ph['especie']) ?></small></td>
                                    <td><?= htmlspecialchars((string)$ph['servicio']) ?></td>
                                    <td>$<?= number_format($ph['total'], 2) ?></td>
                                    <td class="pago-abonado">$<?= number_format($ph['abonado'], 2) ?></td>
                                    <td class="pago-saldo"><strong>$<?= number_format($ph['saldo'], 2) ?></strong></td>
                                    <td class="pago-estado"><span class="historial-estado <?= $clsEstadoH ?>"><?= $txtEstadoH ?></span></td>
                                    <td>
                                        <?php if ($ph['estado'] === 'devolver'): ?>
                                            <button class="btn btn-secundario btn-chico" type="button" data-devolver <?= $puedeAdminPagos ? '' : 'disabled' ?>>Devolver</button>
                                        <?php else: ?>
                                            <button class="btn btn-info btn-chico" type="button" data-registrar-pago <?= $ph['saldo'] <= 0 ? 'disabled' : '' ?>>Registrar pago</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p id="mensajePagoHotel" class="venta-mensaje" role="status" aria-live="polite"></p>
                </section>
            </section>

            <section id="panel-pagos-pedidos" class="ventas-panel" aria-labelledby="pestanaPagosPedidos" hidden>
                <div class="inventario-resumen pagos-resumen" aria-label="Resumen de pagos de pedidos">
                    <article class="inventario-tarjeta">
                        <h3>Pedidos por pagar</h3>
                        <p><?= count($pedidosEntregados) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Total por pagar</h3>
                        <p>$<?= number_format($totalPedidosPorPagar, 2) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Por recibir</h3>
                        <p><?= $pedidosPorRecibir ?></p>
                    </article>
                </div>

                <section class="tarjeta" aria-labelledby="tituloPagosPedidos">
                    <div class="pagos-encabezado">
                        <div>
                            <h2 id="tituloPagosPedidos">Pagos de pedidos</h2>
                            <p>Pedidos a proveedores sin pagar. Los entregados se pagan con el efectivo de la caja y pasan a Pagado; los pendientes primero se reciben en Inventario → Pedidos pendientes.<?= $puedeAdminPagos ? '' : ' Solo administrador o gerente pueden pagar pedidos.' ?></p>
                        </div>
                    </div>
                    <div class="pagos-filtros">
                        <div>
                            <label class="label-campo" for="buscarPagoPedido">Buscar</label>
                            <input class="campo" id="buscarPagoPedido" type="search" placeholder="Pedido, proveedor o producto">
                        </div>
                    </div>
                    <div class="tabla-envoltura pagos-tabla-envoltura">
                        <table class="pagos-tabla">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Pedido</th>
                                    <th>Proveedor</th>
                                    <th>Productos</th>
                                    <th>Total</th>
                                    <th>Estado</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tablaPagosPedidos">
                                <?php if (empty($pedidosPorPagar)): ?>
                                    <tr id="sinPedidosPorPagar"><td colspan="7">No hay pedidos por pagar.</td></tr>
                                <?php endif; ?>
                                <tr id="sinResultadosPagoPedido" hidden><td colspan="7">No se encontraron pedidos con esa búsqueda.</td></tr>
                                <?php foreach ($pedidosPorPagar as $pp): $porRecibir = $pp['estado'] !== 'entregado'; ?>
                                <tr data-id="<?= (int)$pp['id'] ?>" data-total="<?= $pp['total'] ?>" data-proveedor="<?= htmlspecialchars((string)$pp['proveedor']) ?>" data-ya-cobrado="<?= !empty($pp['ya_cobrado']) ? '1' : '0' ?>">
                                    <td><?= $pp['fecha'] ? date('d/m/Y', strtotime($pp['fecha'])) : '' ?></td>
                                    <td>ORD-<?= (int)$pp['id'] ?></td>
                                    <td><?= htmlspecialchars((string)$pp['proveedor']) ?></td>
                                    <td><?= htmlspecialchars((string)$pp['productos']) ?><small><?= (int)$pp['piezas'] ?> piezas</small></td>
                                    <td><strong>$<?= number_format($pp['total'], 2) ?></strong></td>
                                    <td class="pago-estado"><span class="historial-estado pendiente"><?= $porRecibir ? 'Por recibir' : 'Por pagar' ?></span></td>
                                    <td>
                                        <?php if ($porRecibir): ?>
                                            <button class="btn btn-info btn-chico" type="button" disabled title="Primero recibe el pedido en Inventario → Pedidos pendientes">Recíbelo primero</button>
                                        <?php else: ?>
                                        <button class="btn btn-info btn-chico" type="button" data-pagar-pedido <?= (($pp['total'] <= 0 && empty($pp['ya_cobrado'])) || !$tieneCajaAbierta || !$puedeAdminPagos) ? 'disabled' : '' ?>><?= !empty($pp['ya_cobrado']) ? 'Marcar como pagado' : 'Pagar desde caja' ?></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p id="mensajePagoPedido" class="venta-mensaje" role="status" aria-live="polite"></p>
                </section>
            </section>

            <section id="panel-pagos-externos" class="ventas-panel" aria-labelledby="pestanaPagosExternos" hidden>
                <div class="inventario-resumen pagos-resumen" aria-label="Resumen de pagos externos">
                    <article class="inventario-tarjeta">
                        <h3>Pagos sin meter a caja</h3>
                        <p><?= count($pagosExternos) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Total de ingresos</h3>
                        <p>$<?= number_format(array_sum(array_column($pagosExternos, 'monto')), 2) ?></p>
                    </article>
                </div>

                <section class="tarjeta" aria-labelledby="tituloPagosExternos">
                    <div class="pagos-encabezado">
                        <div>
                            <h2 id="tituloPagosExternos">Pagos externos</h2>
                            <p>Pagos con tarjeta que los clientes hicieron desde el portal. No entran a ningún corte de caja hasta que, con tu caja abierta, decidas meterlos.</p>
                        </div>
                    </div>
                    <div class="tabla-envoltura pagos-tabla-envoltura">
                        <table class="pagos-tabla">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Cliente</th>
                                    <th>Folio</th>
                                    <th>Concepto</th>
                                    <th>Forma de pago</th>
                                    <th>Referencia</th>
                                    <th>Ingreso</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tablaPagosExternos">
                                <?php if (empty($pagosExternos)): ?>
                                    <tr><td colspan="8">No hay pagos externos por meter a caja.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($pagosExternos as $pe): ?>
                                <tr data-tipo="<?= htmlspecialchars($pe['tipo']) ?>" data-id="<?= (int)$pe['id_pago'] ?>">
                                    <td><?= $pe['fecha'] ? date('d/m/Y H:i', strtotime($pe['fecha'])) : '' ?></td>
                                    <td><?= htmlspecialchars((string)$pe['cliente']) ?></td>
                                    <td><?= htmlspecialchars((string)$pe['folio']) ?></td>
                                    <td><?= htmlspecialchars((string)$pe['concepto']) ?></td>
                                    <td><?= htmlspecialchars(ucfirst((string)$pe['metodo'])) ?></td>
                                    <td><?= htmlspecialchars((string)($pe['referencia'] ?? '')) ?></td>
                                    <td><strong>$<?= number_format($pe['monto'], 2) ?></strong></td>
                                    <td><button class="btn btn-info btn-chico" type="button" data-meter-pago-externo <?= $tieneCajaAbierta ? '' : 'disabled title="Abre tu caja en Corte de caja"' ?>>Meter a caja</button></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p id="mensajePagoExterno" class="venta-mensaje" role="status" aria-live="polite"><?= $tieneCajaAbierta ? '' : 'Abre tu caja en Corte de caja para meter estos pagos.' ?></p>
                </section>
            </section>

            <section id="panel-mascotas" class="ventas-panel" aria-labelledby="pestanaMascotas" hidden>
                <section class="tarjeta" aria-labelledby="tituloMascotasVenta">
                    <div class="pagos-encabezado">
                        <div>
                            <h2 id="tituloMascotasVenta">Mascotas en venta y adopción</h2>
                            <p>Para entregar una mascota el cliente debe estar registrado y la caja abierta. Las de venta se cobran; las de adopción no tienen costo.<?= $puedeVenderMascotas ? '' : ' Solo administrador, gerente o vendedor pueden entregarlas.' ?></p>
                        </div>
                    </div>
                    <div class="tabla-envoltura pagos-tabla-envoltura">
                        <table class="pagos-tabla">
                            <thead>
                                <tr>
                                    <th>Foto</th>
                                    <th>Especie / raza</th>
                                    <th>Sexo</th>
                                    <th>Color</th>
                                    <th>Peso</th>
                                    <th>Tipo</th>
                                    <th>Precio</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tablaMascotasVenta">
                                <?php if (empty($mascotasVenta)): ?>
                                    <tr><td colspan="8">No hay mascotas disponibles para venta o adopción.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($mascotasVenta as $mv): $fotoMv = $rutaFotoAnimal((string)($mv['fotografia'] ?? '')); ?>
                                <tr data-id="<?= (int)$mv['id_animal'] ?>" data-precio="<?= $mv['precio'] ?>" data-adopcion="<?= $mv['adopcion'] ? '1' : '0' ?>" data-tamanio="<?= htmlspecialchars(VentaMascotas::tamanioPorPeso((float)$mv['peso'])) ?>" data-descripcion="<?= htmlspecialchars(trim($mv['especie'] . ' ' . $mv['raza'])) ?>">
                                    <td><?php if ($fotoMv !== ''): ?><img src="<?= htmlspecialchars($fotoMv) ?>" alt="Sin foto" onerror="this.replaceWith('Sin foto')" style="width:56px;height:56px;object-fit:cover;border-radius:8px"><?php else: ?>Sin foto<?php endif; ?></td>
                                    <td><strong><?= htmlspecialchars((string)$mv['especie']) ?></strong><small><?= htmlspecialchars((string)$mv['raza']) ?></small></td>
                                    <td><?= htmlspecialchars((string)$mv['sexo']) ?></td>
                                    <td><?= htmlspecialchars((string)$mv['color']) ?></td>
                                    <td><?= number_format((float)$mv['peso'], 2) ?> kg</td>
                                    <td><span class="historial-estado <?= $mv['adopcion'] ? 'pagada' : 'pendiente' ?>"><?= $mv['adopcion'] ? 'Adopción' : 'Venta' ?></span></td>
                                    <td><strong><?= $mv['adopcion'] ? 'Sin costo' : '$' . number_format($mv['precio'], 2) ?></strong></td>
                                    <td><button class="btn btn-info btn-chico" type="button" data-entregar-mascota <?= (!$puedeVenderMascotas || !$tieneCajaAbierta) ? 'disabled' : '' ?>><?= $mv['adopcion'] ? 'Dar en adopción' : 'Vender' ?></button></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p id="mensajeMascotasVenta" class="venta-mensaje" role="status" aria-live="polite"><?= ($puedeVenderMascotas && !$tieneCajaAbierta) ? 'Abre tu caja en Corte de caja para vender o dar en adopción.' : '' ?></p>
                </section>
            </section>

            <section id="panel-pagos-empleados" class="ventas-panel" aria-labelledby="pestanaPagosEmpleados" hidden>
                <div class="inventario-resumen pagos-resumen nomina-resumen" aria-label="Resumen de pagos a empleados">
                    <article class="inventario-tarjeta">
                        <h3>Nómina pendiente</h3>
                        <p id="nominaPendienteTotal">$<?= number_format($nominaPendiente, 2) ?></p>
                    </article>
                    <article class="inventario-tarjeta">
                        <h3>Empleados pagados</h3>
                        <p id="empleadosPagadosConteo"><?= $nominaPagados ?> de <?= count($nominaFilas) ?></p>
                    </article>
                </div>

                <section class="tarjeta" aria-labelledby="tituloPagosEmpleados">
                    <div class="pagos-encabezado nomina-encabezado">
                        <div>
                            <h2 id="tituloPagosEmpleados">Pagos a empleados</h2>
                            <p>Los pagos se cubren completos y exclusivamente en efectivo, descontando el importe de caja.</p>
                        </div>
                        <?php if ($puedeAdminPagos): ?><button class="btn btn-secundario btn-chico" id="btnAbonarCaja" type="button">Abonar a caja</button><?php endif; ?>
                    </div>
                    <p class="nomina-nota">Periodo: <?= htmlspecialchars($etiquetaPeriodo) ?>. <?= $cajaPagos['abierta'] ? 'Los pagos salen del efectivo de tu caja abierta.' : 'Abre caja en Corte de caja para poder pagar nómina.' ?><?= $puedeAdminPagos ? ' Captura lo que se le paga a cada empleado por quincena antes de pagar.' : ' Solo administrador o gerente pueden pagar nómina.' ?></p>
                    <div class="tabla-envoltura pagos-tabla-envoltura">
                        <table class="pagos-tabla nomina-tabla">
                            <thead>
                                <tr>
                                    <th>Empleado</th>
                                    <th>Puesto</th>
                                    <th>Periodo</th>
                                    <th>Pago pendiente</th>
                                    <th>Estado</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tablaPagosEmpleados">
                                <?php foreach ($nominaFilas as $ne): ?>
                                <tr data-id="<?= (int)$ne['id_empleado'] ?>" data-empleado="<?= htmlspecialchars($ne['nombre']) ?>" data-pago="<?= $ne['sueldo'] ?>" data-estado="<?= $ne['pagado'] ? 'pagado' : 'pendiente' ?>">
                                    <td><strong><?= htmlspecialchars($ne['nombre']) ?></strong></td>
                                    <td><?= htmlspecialchars((string)$ne['puesto']) ?></td>
                                    <td><?= htmlspecialchars($etiquetaPeriodo) ?></td>
                                    <td>
                                        <?php if ($puedeAdminPagos && !$ne['pagado']): ?>
                                            <input class="campo" type="number" min="0" max="999999" step="0.01" value="<?= $ne['sueldo'] ?>" data-sueldo aria-label="Sueldo de <?= htmlspecialchars($ne['nombre']) ?>" style="max-width:120px">
                                        <?php else: ?>
                                            $<?= number_format($ne['sueldo'], 2) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nomina-estado"><span class="historial-estado <?= $ne['pagado'] ? 'pagada' : 'pendiente' ?>"><?= $ne['pagado'] ? 'Pagado' : 'Pendiente' ?></span></td>
                                    <td><button class="btn btn-info btn-chico" type="button" data-pagar-empleado <?= ($ne['pagado'] || !$puedeAdminPagos || (int)$ne['id_empleado'] === (int)$id_empleado) ? 'disabled' : '' ?>>Pagar en efectivo</button></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p id="mensajePagoEmpleado" class="venta-mensaje" role="status" aria-live="polite"></p>
                </section>

            </section>
        </main>
    </div>
    <?php include __DIR__ . '/buscar_productos.php'; ?>
    <?php include __DIR__ . '/buscar_servicios.php'; ?>
    <?php include __DIR__ . '/pagar_vents.php'; ?>
    <!-- Backend: tras validar y registrar el pago, abrir este dialgo para que se elija imprimir ticket, generar factura o iniciar una nueva venta. -->
    <dialog class="inventario-dialog producto-dialog resultado-dialog" id="modalPagoConfirmado" aria-labelledby="tituloPagoConfirmado">
        <div class="producto-dialog-encabezado">
            <h1 id="tituloPagoConfirmado">Pago confirmado</h1>
            <form method="dialog">
                <button class="producto-dialog-cerrar" type="submit" aria-label="Cerrar">&times;</button>
            </form>
        </div>
        <div class="resultado-contenido">
            <p class="resultado-mensaje">Procesando el cobro...</p>
            <div class="venta-total">Total de la venta: <strong id="totalVentaDemostracion">$23.20 MXN</strong></div>
            <p class="resultado-factura" id="mensajeFactura" role="status" hidden></p>
            <div class="venta-carrito-acciones">
                <button class="btn btn-secundario btn-chico" id="btnImprimirTicket" type="button">Imprimir ticket</button>
                <button class="btn btn-chico" id="btnGenerarFactura" type="button">Generar factura</button>
                <button class="btn btn-secundario btn-chico" id="btnNuevaVentaConfirmada" type="button">Nueva venta</button>
            </div>
        </div>
    </dialog>
    <dialog class="inventario-dialog producto-dialog factura-dialog" id="modalDatosFactura" aria-labelledby="tituloDatosFactura">
        <div class="producto-dialog-encabezado">
            <h1 id="tituloDatosFactura">Datos para facturación</h1>
            <form method="dialog">
                <button class="producto-dialog-cerrar" type="submit" aria-label="Cerrar">&times;</button>
            </form>
        </div>
        <form class="factura-formulario" id="formDatosFactura">
            <label class="label-campo" for="facturaRfc">RFC</label>
            <input class="campo" id="facturaRfc" name="rfc" type="text" autocomplete="off" required>
            <label class="label-campo" for="facturaRazonSocial">Razón social</label>
            <input class="campo" id="facturaRazonSocial" name="razonSocial" type="text" autocomplete="organization" required>
            <label class="label-campo" for="facturaCodigoPostal">Código postal fiscal</label>
            <input class="campo" id="facturaCodigoPostal" name="codigoPostal" type="text" maxlength="5" pattern="[0-9]{5}" inputmode="numeric" autocomplete="postal-code" required>
            <label class="label-campo" for="facturaCorreo">Correo electrónico</label>
            <input class="campo" id="facturaCorreo" name="correo" type="email" autocomplete="email" required>
            <div class="pago-acciones">
                <button class="btn btn-secundario btn-chico" id="btnVolverPagoConfirmado" type="button">Cancelar</button>
                <button class="btn btn-chico" type="submit">Continuar</button>
            </div>
        </form>
    </dialog>
    <dialog class="inventario-dialog producto-dialog pago-empleado-dialog" id="modalConfirmarPagoPedido" aria-labelledby="tituloConfirmarPagoPedido">
        <div class="producto-dialog-encabezado pago-dialog-encabezado">
            <h1 id="tituloConfirmarPagoPedido">Confirmar pago de pedido</h1>
            <button class="producto-dialog-cerrar" id="cerrarConfirmarPagoPedido" type="button" aria-label="Cerrar">&times;</button>
        </div>
        <div class="pago-empleado-contenido">
            <p id="resumenPagoPedido"></p>
            <p class="pago-nota">Este pago se descontará del efectivo disponible en caja y se registrará la entrada del pedido en el inventario.</p>
            <div class="pago-acciones">
                <button class="btn btn-secundario btn-chico" id="cancelarPagoPedido" type="button">Cancelar</button>
                <button class="btn btn-chico" id="confirmarPagoPedido" type="button">Confirmar pago en efectivo</button>
            </div>
        </div>
    </dialog>
    <dialog class="inventario-dialog producto-dialog pago-empleado-dialog" id="modalConfirmarPagoEmpleado" aria-labelledby="tituloConfirmarPagoEmpleado">
        <div class="producto-dialog-encabezado pago-dialog-encabezado">
            <h1 id="tituloConfirmarPagoEmpleado">Confirmar pago a empleado</h1>
            <button class="producto-dialog-cerrar" id="cerrarConfirmarPagoEmpleado" type="button" aria-label="Cerrar">&times;</button>
        </div>
        <div class="pago-empleado-contenido">
            <p id="resumenPagoEmpleado"></p>
            <p class="pago-nota">Este pago se descontará del efectivo disponible en caja. No se aceptan otros métodos de pago.</p>
            <div class="pago-acciones">
                <button class="btn btn-secundario btn-chico" id="cancelarPagoEmpleado" type="button">Cancelar</button>
                <button class="btn btn-chico" id="confirmarPagoEmpleado" type="button">Confirmar pago en efectivo</button>
            </div>
        </div>
    </dialog>
    <dialog class="inventario-dialog producto-dialog pago-empleado-dialog" id="modalEntregarMascota" aria-labelledby="tituloEntregarMascota">
        <div class="producto-dialog-encabezado pago-dialog-encabezado">
            <h1 id="tituloEntregarMascota">Entregar mascota</h1>
            <button class="producto-dialog-cerrar" id="cerrarEntregarMascota" type="button" aria-label="Cerrar">&times;</button>
        </div>
        <form class="pago-servicio-formulario" id="formEntregarMascota" novalidate>
            <p id="resumenEntregaMascota" style="font-weight:600"></p>
            <label class="label-campo" for="clienteMascota">Cliente *</label>
            <select class="campo" id="clienteMascota" required>
                <option value="">Selecciona un cliente...</option>
                <?php foreach ($clientesMascota as $cli): ?>
                    <option value="<?= (int)$cli['id_cliente'] ?>"><?= htmlspecialchars(trim($cli['nombre'] . ' ' . $cli['apellido']) . ' · ' . $cli['telefono'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($clientesMascota)): ?>
                <p class="pago-nota">No hay clientes registrados. Regístralo primero en Clientes.</p>
            <?php endif; ?>
            <label class="label-campo" for="nombreMascotaNueva">Nombre de la mascota *</label>
            <input class="campo" id="nombreMascotaNueva" type="text" maxlength="20" placeholder="Nombre que le pone el cliente" required>
            <label class="label-campo" for="tamanioMascotaNueva">Tamaño *</label>
            <select class="campo" id="tamanioMascotaNueva" required>
                <option value="">Selecciona...</option>
                <option value="Pequeño">Pequeño</option>
                <option value="Mediano">Mediano</option>
                <option value="Grande">Grande</option>
                <option value="Gigante">Gigante</option>
            </select>
            <div id="cobroMascota">
                <label class="label-campo" for="metodoPagoMascota">Forma de pago *</label>
                <select class="campo" id="metodoPagoMascota">
                    <option value="efectivo">Efectivo</option>
                    <option value="tarjeta">Tarjeta</option>
                </select>
                <div id="efectivoMascota">
                    <label class="label-campo" for="recibidoMascota">Monto recibido *</label>
                    <input class="campo" id="recibidoMascota" type="number" min="0" step="0.01" inputmode="decimal">
                </div>
                <div id="tarjetaMascota" hidden>
                    <label class="label-campo" for="numeroTarjetaMascota">Número de tarjeta *</label>
                    <input class="campo" id="numeroTarjetaMascota" type="text" inputmode="numeric" maxlength="23" autocomplete="cc-number">
                    <label class="label-campo" for="titularTarjetaMascota">Titular *</label>
                    <input class="campo" id="titularTarjetaMascota" type="text" maxlength="60" autocomplete="cc-name">
                    <label class="label-campo" for="vencimientoTarjetaMascota">Vencimiento (MM/AA) *</label>
                    <input class="campo" id="vencimientoTarjetaMascota" type="text" data-vencimiento autocomplete="cc-exp" placeholder="MM/AA">
                    <label class="label-campo" for="cvvTarjetaMascota">CVV *</label>
                    <input class="campo" id="cvvTarjetaMascota" type="password" inputmode="numeric" maxlength="4" autocomplete="cc-csc">
                </div>
                <div id="transferenciaMascota" hidden>
                    <label class="label-campo" for="referenciaMascota">Referencia / folio *</label>
                    <input class="campo" id="referenciaMascota" type="text" maxlength="30" autocomplete="off">
                </div>
            </div>
            <p id="errorEntregaMascota" role="alert" style="color:#b00020;font-weight:600;margin:8px 0" hidden></p>
            <div class="pago-acciones">
                <button class="btn btn-secundario btn-chico" id="cancelarEntregarMascota" type="button">Cancelar</button>
                <button class="btn btn-chico" id="confirmarEntregarMascota" type="submit">Confirmar</button>
            </div>
        </form>
    </dialog>
    <dialog class="inventario-dialog producto-dialog pago-empleado-dialog" id="modalAbonoCaja" aria-labelledby="tituloAbonoCaja">
        <div class="producto-dialog-encabezado pago-dialog-encabezado">
            <h1 id="tituloAbonoCaja">Abonar efectivo a caja</h1>
            <button class="producto-dialog-cerrar" id="cerrarAbonoCaja" type="button" aria-label="Cerrar">&times;</button>
        </div>
        <form class="pago-servicio-formulario" id="formAbonoCaja">
            <p id="notaAbonoCaja">Registra un ingreso manual de efectivo a caja.</p>
            <label class="label-campo" for="montoAbonoCaja">Monto del abono</label>
            <input class="campo" id="montoAbonoCaja" name="monto" type="number" min="0.01" step="0.01" inputmode="decimal" required>
            <label class="label-campo" for="conceptoAbonoCaja">Concepto</label>
            <input class="campo" id="conceptoAbonoCaja" name="concepto" type="text" maxlength="100" value="Abono administrativo" required>
            <p class="pago-nota">Este ingreso se registra en tu caja abierta.<!-- En producción, solo el administrador debe tener este permiso. --></p>
            <div class="pago-acciones">
                <button class="btn btn-secundario btn-chico" id="cancelarAbonoCaja" type="button">Cancelar</button>
                <button class="btn btn-chico" type="submit">Registrar abono en efectivo</button>
            </div>
        </form>
    </dialog>
    <script>
        const botonBuscarProducto = document.getElementById('btnBuscarProducto');
        const modalBuscarProducto = document.getElementById('modalBuscarProducto');
        const botonAgregarServicio = document.getElementById('btnAgregarServicio');
        const modalBuscarServicio = document.getElementById('modalBuscarServicio');
        const botonCobrar = document.getElementById('btnCobrar');
        const modalPagarVenta = document.getElementById('modalPagarVenta');
        const modalPagoConfirmado = document.getElementById('modalPagoConfirmado');
        const modalDatosFactura = document.getElementById('modalDatosFactura');
        const botonConfirmarPago = document.getElementById('btnConfirmarPago');
        const inputMontoRecibido = document.getElementById('montoRecibido');
        const inputMontoAbono = document.getElementById('montoAbonoServicio');
        const inputRecibidoServicio = document.getElementById('montoRecibidoServicio');
        const metodosPago = [...document.querySelectorAll('[data-metodo-pago]')];
        const detallesTarjeta = document.getElementById('detallesTarjeta');
        const detallesTransferencia = document.getElementById('detallesTransferencia');
        const filasResumenPago = document.getElementById('tablaResumenPago').querySelector('tbody');
        const resumenVentaOriginal = filasResumenPago.innerHTML;
        const numeroTarjeta = document.getElementById('numeroTarjeta');
        const nombreTarjeta = document.getElementById('nombreTarjeta');
        const vencimientoTarjeta = document.getElementById('vencimientoTarjeta');
        const cvvTarjeta = document.getElementById('cvvTarjeta');
        let metodoPagoActual = 'Efectivo';
        let contextoPago = { tipo: 'venta', total: 23.20, fila: null };

        async function llamarPagos(datos) {
            try {
                const r = await fetch('../controllers/pagos.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(datos)
                });
                return await r.json();
            } catch (e) {
                return { ok: false, error: 'No se pudo conectar con el servidor.' };
            }
        }

        // Aviso en verde si salio bien y en rojo si es error
        function pintarAviso(el, texto, esError) {
            if (!el) return;
            el.textContent = texto;
            el.classList.remove('msg-success', 'msg-error');
            if (texto) el.classList.add(esError ? 'msg-error' : 'msg-success');
        }

        function recargarCon(mensaje, hash) {
            try { sessionStorage.setItem('mensajePagos', JSON.stringify({ mensaje, hash })); } catch (e) {}
            window.location.hash = hash;
            window.location.reload();
        }

        const pestanasVentas = [
            { enlace: document.getElementById('pestanaVentas'), panel: document.getElementById('panel-ventas') },
            { enlace: document.getElementById('pestanaPagos'), panel: document.getElementById('panel-pagos') },
            { enlace: document.getElementById('pestanaPagosEmpleados'), panel: document.getElementById('panel-pagos-empleados') },
            { enlace: document.getElementById('pestanaPagosHotel'), panel: document.getElementById('panel-pagos-hotel') },
            { enlace: document.getElementById('pestanaPagosPedidos'), panel: document.getElementById('panel-pagos-pedidos') },
            { enlace: document.getElementById('pestanaMascotas'), panel: document.getElementById('panel-mascotas') },
            { enlace: document.getElementById('pestanaPagosExternos'), panel: document.getElementById('panel-pagos-externos') }
        ];

        function activarPestana() {
            const indiceActivo = window.location.hash === '#pagos-externos'
                ? 6
                : window.location.hash === '#mascotas'
                ? 5
                : window.location.hash === '#pagos-pedidos'
                ? 4
                : window.location.hash === '#pagos-hotel'
                    ? 3
                    : window.location.hash === '#pagos-empleados'
                        ? 2
                        : window.location.hash === '#pagos'
                            ? 1
                            : 0;
            pestanasVentas.forEach(({ enlace, panel }, indice) => {
                const activa = indice === indiceActivo;
                enlace.classList.toggle('activa', activa);
                if (activa) enlace.setAttribute('aria-current', 'page');
                else enlace.removeAttribute('aria-current');
                panel.hidden = !activa;
            });
        }

        window.addEventListener('hashchange', activarPestana);
        activarPestana();

        botonBuscarProducto.addEventListener('click', () => {
            modalBuscarProducto.showModal();
        });

        botonAgregarServicio.addEventListener('click', () => {
            modalBuscarServicio.showModal();
        });

        function obtenerMontoVenta() {
            const texto = document.getElementById('lblTotal').textContent;
            return Number(texto.replace(/[^\d.-]/g, ''));
        }

        function establecerResumenPago({ tipo, total, fila }) {
            const esServicio = tipo === 'servicio';
            const etiquetaTotal = esServicio ? 'Saldo pendiente' : 'Total';
            document.getElementById('tituloPagarVenta').textContent = esServicio ? 'Pagar servicio' : 'Pagar venta';
            document.getElementById('etiquetaResumenPago').textContent = esServicio ? 'Resumen del servicio' : 'Resumen de la venta';
            document.getElementById('etiquetaTotalPago').textContent = etiquetaTotal;
            document.getElementById('totalPago').textContent = moneda.format(total);
            document.getElementById('montoTotalPago').innerHTML = `${moneda.format(total)} <small>MXN</small>`;
            document.getElementById('filaIvaPago').hidden = esServicio;
            document.getElementById('filaSubtotalPago').hidden = esServicio;
            // En servicios tambien se ve de quien es el pago
            document.getElementById('tablaResumenPago').hidden = false;
            document.getElementById('campoAbonoServicio').hidden = !esServicio;
            document.getElementById('campoEfectivo').hidden = esServicio;
            document.getElementById('etiquetaMontoTotal').textContent = esServicio ? 'Saldo pendiente' : 'Total a pagar';
            document.getElementById('notaMetodoPago').textContent = esServicio
                ? 'Puedes abonar una parte o liquidar el saldo del servicio.'
                : 'El monto recibido debe cubrir el total de la venta.';
            document.getElementById('etiquetaCambio').hidden = esServicio;
            document.getElementById('cambioPago').hidden = esServicio;

            if (esServicio) {
                const nombreServicio = fila.cells[2].textContent.trim();
                const celdaCliente = fila.cells[1];
                const textoMascota = celdaCliente.querySelector('small') ? celdaCliente.querySelector('small').textContent.trim() : '';
                const textoCliente = celdaCliente.textContent.replace(textoMascota, '').trim();
                const clienteMascota = `Cliente: ${textoCliente}` + (textoMascota ? ` · Mascota: ${textoMascota}` : '');
                filasResumenPago.replaceChildren();
                const renglon = document.createElement('tr');
                const detalle = document.createElement('td');
                detalle.textContent = `${nombreServicio} · ${clienteMascota}`;
                const cantidad = document.createElement('td');
                cantidad.textContent = '1';
                const precio = document.createElement('td');
                precio.textContent = moneda.format(total);
                const subtotal = document.createElement('td');
                subtotal.textContent = moneda.format(total);
                renglon.append(detalle, cantidad, precio, subtotal);
                filasResumenPago.append(renglon);
                document.getElementById('saldoServicioPago').innerHTML = `${moneda.format(total)} <small>MXN</small>`;
                inputMontoAbono.max = total.toFixed(2);
                inputMontoAbono.value = total.toFixed(2);
                inputRecibidoServicio.value = total.toFixed(2);
                inputMontoAbono.required = true;
                botonConfirmarPago.textContent = 'Registrar abono';
            } else {
                filasResumenPago.innerHTML = resumenVentaOriginal;
                inputMontoRecibido.value = total.toFixed(2);
                document.getElementById('subtotalPago').textContent = document.getElementById('lblSubtotal').textContent;
                document.getElementById('ivaPago').textContent = document.getElementById('lblIva').textContent;
                inputMontoAbono.required = false;
                botonConfirmarPago.textContent = 'Confirmar pago';
            }

            contextoPago = { tipo, total, fila };
            // Un cobro anterior del punto de venta pudo dejar el boton apagado
            if (esServicio) botonConfirmarPago.disabled = false;
            actualizarCambio();
        }

        function actualizarCambio() {
            if (metodoPagoActual !== 'Efectivo') {
                document.getElementById('cambioPago').innerHTML = '$0.00 <small>MXN</small>';
                return;
            }
            // En servicios el cambio es contra lo que se abona
            const esServicio = contextoPago.tipo === 'servicio';
            const recibido = Number(esServicio ? inputRecibidoServicio.value : inputMontoRecibido.value);
            const aPagar = esServicio ? Number(inputMontoAbono.value) || 0 : contextoPago.total;
            const cambio = Number.isFinite(recibido) ? Math.max(0, recibido - aPagar) : 0;
            document.getElementById('cambioPago').innerHTML = `${moneda.format(cambio)} <small>MXN</small>`;
        }

        function seleccionarMetodoPago(metodo) {
            metodoPagoActual = metodo;
            metodosPago.forEach((boton) => {
                const seleccionado = boton.dataset.metodoPago === metodo;
                boton.classList.toggle('seleccionado', seleccionado);
                boton.setAttribute('aria-pressed', String(seleccionado));
            });

            const esEfectivo = metodo === 'Efectivo';
            const esTarjeta = metodo === 'Tarjeta';
            const esTransferencia = metodo === 'Transferencia';
            document.getElementById('campoEfectivo').hidden = contextoPago.tipo === 'servicio' || !esEfectivo;
            document.getElementById('campoAbonoServicio').hidden = contextoPago.tipo !== 'servicio';
            document.getElementById('campoRecibidoServicio').hidden = contextoPago.tipo !== 'servicio' || !esEfectivo;
            document.getElementById('etiquetaCambio').hidden = !esEfectivo;
            document.getElementById('cambioPago').hidden = !esEfectivo;
            detallesTarjeta.hidden = !esTarjeta;
            detallesTransferencia.hidden = !esTransferencia;
            document.getElementById('referenciaTransferencia').required = esTransferencia;
            [numeroTarjeta, nombreTarjeta, vencimientoTarjeta, cvvTarjeta].forEach((campo) => {
                campo.required = esTarjeta;
            });
            document.getElementById('notaMetodoPago').textContent = contextoPago.tipo === 'servicio'
                ? 'Puedes abonar una parte o liquidar el saldo del servicio.'
                : esEfectivo
                    ? 'El monto recibido debe cubrir el total de la venta.'
                    : esTarjeta
                        ? 'El cobro se autoriza con el banco: usa el CVV que aparece en la banca en línea.'
                        : 'Captura la referencia de la transferencia (solo letras, números y guiones).';
            actualizarCambio();
        }

        function abrirModalPagoVenta() {
            establecerResumenPago({ tipo: 'venta', total: obtenerMontoVenta(), fila: null });
            seleccionarMetodoPago('Efectivo');
            modalPagarVenta.showModal();
        }

        botonCobrar.addEventListener('click', abrirModalPagoVenta);
        inputMontoRecibido.addEventListener('input', actualizarCambio);
        inputRecibidoServicio.addEventListener('input', actualizarCambio);
        inputMontoAbono.addEventListener('input', () => {
            // El recibido sigue al abono para no tener que escribirlo dos veces
            inputRecibidoServicio.value = inputMontoAbono.value;
            actualizarCambio();
        });
        metodosPago.forEach((boton) => {
            boton.addEventListener('click', () => seleccionarMetodoPago(boton.dataset.metodoPago));
        });

        [numeroTarjeta, cvvTarjeta].forEach((campo) => {
            campo.addEventListener('input', () => campo.value = campo.value.replace(/\D/g, ''));
        });

        numeroTarjeta.addEventListener('input', () => {
            const digitos = numeroTarjeta.value.replace(/\D/g, '').slice(0, 19);
            numeroTarjeta.value = digitos.replace(/(\d{4})(?=\d)/g, '$1 ').trim();
            const cantidadDigitos = digitos.length;
            numeroTarjeta.setCustomValidity(cantidadDigitos >= 13 && cantidadDigitos <= 19 ? '' : 'Ingresa entre 13 y 19 dígitos.');
        });


        function limpiarDatosTarjeta() {
            const avisoError = document.getElementById('errorPagoModal');
            if (avisoError) { avisoError.textContent = ''; avisoError.hidden = true; }
            [numeroTarjeta, nombreTarjeta, vencimientoTarjeta, cvvTarjeta].forEach((campo) => {
                campo.value = '';
                campo.required = false;
                campo.setCustomValidity('');
            });
            document.getElementById('referenciaTransferencia').value = '';
            seleccionarMetodoPago('Efectivo');
        }

        document.getElementById('cerrarModalPago').addEventListener('click', () => modalPagarVenta.close());
        document.getElementById('cancelarPago').addEventListener('click', () => modalPagarVenta.close());
        modalPagarVenta.addEventListener('close', limpiarDatosTarjeta);

        // Mensaje de error dentro del modal de pago
        function mostrarErrorPago(texto) {
            let aviso = document.getElementById('errorPagoModal');
            if (!aviso) {
                aviso = document.createElement('p');
                aviso.id = 'errorPagoModal';
                aviso.setAttribute('role', 'alert');
                aviso.style.cssText = 'color:#b00020;font-weight:600;margin:8px 0';
                botonConfirmarPago.parentNode.parentNode.insertBefore(aviso, botonConfirmarPago.parentNode);
            }
            aviso.textContent = texto;
            aviso.hidden = !texto;
            if (texto) aviso.scrollIntoView({ block: 'nearest' });
        }

        botonConfirmarPago.addEventListener('click', () => {
            const esServicio = contextoPago.tipo === 'servicio';
            const importe = esServicio ? Number(inputMontoAbono.value) : contextoPago.total;

            if (!Number.isFinite(importe) || importe <= 0 ||
                (esServicio && importe > contextoPago.total) ||
                (!esServicio && metodoPagoActual === 'Efectivo' && Number(inputMontoRecibido.value) < contextoPago.total)) {
                (esServicio ? inputMontoAbono : inputMontoRecibido).setCustomValidity(
                    esServicio
                        ? 'El abono debe ser mayor a cero y no superar el saldo pendiente.'
                        : 'El monto recibido debe cubrir el total de la venta.'
                );
                (esServicio ? inputMontoAbono : inputMontoRecibido).reportValidity();
                (esServicio ? inputMontoAbono : inputMontoRecibido).setCustomValidity('');
                return;
            }
            // Servicio en efectivo: lo recibido debe cubrir el abono
            const cambioServicio = esServicio && metodoPagoActual === 'Efectivo'
                ? Number(inputRecibidoServicio.value) - importe : 0;
            if (cambioServicio < -0.001 || !Number.isFinite(cambioServicio)) {
                inputRecibidoServicio.setCustomValidity('El dinero recibido debe cubrir el abono.');
                inputRecibidoServicio.reportValidity();
                inputRecibidoServicio.setCustomValidity('');
                return;
            }

            if (metodoPagoActual === 'Tarjeta') {
                const tarjetaValida = [numeroTarjeta, nombreTarjeta, vencimientoTarjeta, cvvTarjeta]
                    .every((campo) => campo.reportValidity());
                if (!tarjetaValida) return;
            }
            if (metodoPagoActual === 'Transferencia' && !document.getElementById('referenciaTransferencia').reportValidity()) return;

            if (esServicio) {
                const fila = contextoPago.fila;
                mostrarErrorPago('');
                botonConfirmarPago.disabled = true;
                llamarPagos({
                    accion: 'registrar_pago',
                    tipo: fila.dataset.kind,
                    id: Number(fila.dataset.id),
                    monto: importe,
                    metodo: metodoPagoActual,
                    referencia: document.getElementById('referenciaTransferencia').value,
                    tarjeta: {
                        numero: numeroTarjeta.value,
                        titular: nombreTarjeta.value,
                        vencimiento: vencimientoAAAAMM(vencimientoTarjeta.value),
                        cvv: cvvTarjeta.value
                    }
                }).then((r) => {
                    botonConfirmarPago.disabled = false;
                    const esHotel = fila.dataset.kind === 'hotel';
                    if (!r.ok) {
                        // El error se muestra dentro del modal y no se borran los datos escritos
                        mostrarErrorPago(r.error || 'No se pudo registrar el pago.');
                        return;
                    }
                    modalPagarVenta.close();
                    recargarCon(`Abono de ${moneda.format(importe)} con ${metodoPagoActual} registrado` + (r.autorizacion ? ` (autorización ${r.autorizacion}).` : '.')
                        + (cambioServicio > 0 ? ` Cambio: ${moneda.format(cambioServicio)}.` : ''), esHotel ? '#pagos-hotel' : '#pagos');
                });
                return;
            }

            document.getElementById('totalVentaDemostracion').textContent = moneda.format(contextoPago.total);
            modalPagarVenta.close();
            modalPagoConfirmado.showModal();
        });

        document.getElementById('btnGenerarFactura').addEventListener('click', () => {
            modalPagoConfirmado.close();
            modalDatosFactura.showModal();
        });

        document.getElementById('btnVolverPagoConfirmado').addEventListener('click', () => {
            modalDatosFactura.close();
            modalPagoConfirmado.showModal();
        });

        document.getElementById('formDatosFactura').addEventListener('submit', (evento) => {
            evento.preventDefault();
            modalDatosFactura.close();
            const mensajeFactura = document.getElementById('mensajeFactura');
            mensajeFactura.textContent = 'Datos fiscales capturados. La factura queda pendiente de emisión.';
            mensajeFactura.hidden = false;
            modalPagoConfirmado.showModal();
        });

        document.getElementById('btnNuevaVentaConfirmada').addEventListener('click', () => {
            window.location.reload();
        });

        const moneda = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
        const filasPagoServicio = [...document.querySelectorAll('#tablaPagosPendientes tr[data-id], #tablaPagosHotel tr[data-id]')];
        const filasSoloServicios = [...document.querySelectorAll('#tablaPagosPendientes tr[data-id]')];
        const filasSoloHotel = [...document.querySelectorAll('#tablaPagosHotel tr[data-id]')];

        function actualizarResumenPagos() {
            const pendientes = filasPagoServicio.filter((fila) => Number(fila.dataset.saldo) > 0);
            const conAbono = pendientes.filter((fila) => Number(fila.dataset.pagado) > 0);
            const saldoTotal = pendientes.reduce((total, fila) => total + Number(fila.dataset.saldo), 0);
            document.getElementById('pagosPendientesConteo').textContent = String(pendientes.length);
            document.getElementById('pagosPendientesTotal').textContent = moneda.format(saldoTotal);
            document.getElementById('pagosConAbonoConteo').textContent = String(conAbono.length);
        }

        filasPagoServicio.forEach((fila) => {
            const btnDev = fila.querySelector('[data-devolver]');
            if (btnDev) {
                btnDev.addEventListener('click', () => {
                    if (!confirm(`¿Devolver ${moneda.format(Number(fila.dataset.pagado))} de ${fila.cells[1].textContent.trim()}? Tarjeta: se reversa en el banco. Efectivo: sale de tu caja.`)) return;
                    btnDev.disabled = true;
                    llamarPagos({ accion: 'devolver', tipo: fila.dataset.kind, id: Number(fila.dataset.id) }).then((r) => {
                        if (!r.ok) {
                            btnDev.disabled = false;
                            document.getElementById(fila.dataset.kind === 'hotel' ? 'mensajePagoHotel' : 'mensajePagoServicio').textContent = r.error || 'No se pudo devolver.';
                            return;
                        }
                        recargarCon(`Devolución registrada: ${moneda.format(r.devuelto || 0)}.`, fila.dataset.kind === 'hotel' ? '#pagos-hotel' : '#pagos');
                    });
                });
                return;
            }
            fila.querySelector('[data-registrar-pago]').addEventListener('click', () => {
                const saldo = Number(fila.dataset.saldo);
                establecerResumenPago({ tipo: 'servicio', total: saldo, fila });
                seleccionarMetodoPago('Efectivo');
                modalPagarVenta.showModal();
            });
        });

        // Viene de Citas > Atendidas: abre el pago de esa cita
        const citaPorPagar = new URLSearchParams(window.location.search).get('cita');
        if (citaPorPagar) {
            history.replaceState(null, '', 'Ventas.php#pagos');
            const filaCita = filasPagoServicio.find((f) => f.dataset.kind === 'cita' && f.dataset.id === citaPorPagar);
            const botonCita = filaCita ? filaCita.querySelector('[data-registrar-pago]') : null;
            if (botonCita && !botonCita.disabled) {
                filaCita.scrollIntoView({ block: 'center' });
                botonCita.click();
            }
        }

        const normalizarTextoBusqueda = (s) => (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

        function filtrarPagosServicio() {
            const palabras = normalizarTextoBusqueda(document.getElementById('buscarPagoServicio').value).split(/\s+/).filter(Boolean);
            const tipo = document.getElementById('filtroTipoServicio').value;
            const estado = document.getElementById('filtroEstadoPago').value;
            filasSoloServicios.forEach((fila) => {
                const texto = normalizarTextoBusqueda(fila.textContent);
                const coincide = (palabras.length === 0 || palabras.every(p => texto.includes(p))) &&
                    (!tipo || fila.dataset.tipo === tipo) && (!estado || fila.dataset.estado === estado);
                fila.hidden = !coincide;
            });
            // Aviso si nada coincide
            document.getElementById('sinResultadosPagoServicio').hidden = filasSoloServicios.length === 0 || filasSoloServicios.some(f => !f.hidden);
        }
        ['buscarPagoServicio', 'filtroTipoServicio', 'filtroEstadoPago'].forEach((id) => {
            document.getElementById(id).addEventListener('input', filtrarPagosServicio);
        });

        function filtrarPagosHotel() {
            const palabras = normalizarTextoBusqueda(document.getElementById('buscarPagoHotel').value).split(/\s+/).filter(Boolean);
            const estado = document.getElementById('filtroEstadoHotel').value;
            filasSoloHotel.forEach((fila) => {
                const texto = normalizarTextoBusqueda(fila.textContent);
                fila.hidden = !((palabras.length === 0 || palabras.every(p => texto.includes(p))) && (!estado || fila.dataset.estado === estado));
            });
            document.getElementById('sinResultadosPagoHotel').hidden = filasSoloHotel.length === 0 || filasSoloHotel.some(f => !f.hidden);
        }
        ['buscarPagoHotel', 'filtroEstadoHotel'].forEach((id) => {
            document.getElementById(id).addEventListener('input', filtrarPagosHotel);
        });

        try {
            const guardado = sessionStorage.getItem('mensajePagos');
            if (guardado) {
                sessionStorage.removeItem('mensajePagos');
                const { mensaje, hash } = JSON.parse(guardado);
                const destino = document.getElementById(hash === '#pagos-externos' ? 'mensajePagoExterno' : hash === '#pagos-pedidos' ? 'mensajePagoPedido' : (hash === '#pagos-empleados' ? 'mensajePagoEmpleado' : (hash === '#pagos-hotel' ? 'mensajePagoHotel' : 'mensajePagoServicio')));
                if (destino) {
                    // El aviso se pone arriba de la tabla para verlo sin bajar
                    pintarAviso(destino, mensaje, false);
                    const tabla = destino.parentElement ? destino.parentElement.querySelector('table') : null;
                    const bloque = tabla ? (tabla.closest('.tabla-contenedor, .tabla-scroll, div') || tabla) : null;
                    if (bloque && bloque.parentElement === destino.parentElement) bloque.before(destino);
                }
            }
        } catch (e) {}

        // Pagos externos (portal): meter a la caja abierta
        document.querySelectorAll('#tablaPagosExternos [data-meter-pago-externo]').forEach((boton) => {
            boton.addEventListener('click', async () => {
                const fila = boton.closest('tr');
                const folio = fila.cells[2].textContent.trim();
                const monto = fila.cells[6].textContent.trim();
                if (!window.confirm(`¿Meter a tu caja el pago ${folio} de ${monto}?`)) return;
                boton.disabled = true;
                const r = await llamarPagos({ accion: 'meter_pago_externo', tipo: fila.dataset.tipo, id: Number(fila.dataset.id) });
                if (!r.ok) {
                    pintarAviso(document.getElementById('mensajePagoExterno'), r.error || 'No se pudo meter el pago a caja.', true);
                    boton.disabled = false;
                    return;
                }
                recargarCon(`Pago ${folio} (${monto}) metido a tu caja.`, '#pagos-externos');
            });
        });

        const filasPagoEmpleado = [...document.querySelectorAll('#tablaPagosEmpleados tr[data-id]')];
        const modalConfirmarPagoEmpleado = document.getElementById('modalConfirmarPagoEmpleado');
        const modalAbonoCaja = document.getElementById('modalAbonoCaja');
        const inputAbonoCaja = document.getElementById('montoAbonoCaja');
        const monedaCaja = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
        // Arqueo ciego: el efectivo de la caja no se manda a la pagina; el servidor valida si alcanza
        // let saldoCajaEmpleados = <?php /* json_encode((float)$cajaPagos['efectivo']) */ ?>;
        const periodoNomina = <?= json_encode($periodoNomina) ?>;
        let empleadoPagoSeleccionado = null;

        function obtenerPendienteNomina() {
            return filasPagoEmpleado
                .filter((fila) => fila.dataset.estado === 'pendiente')
                .reduce((total, fila) => total + Number(fila.dataset.pago), 0);
        }

        function actualizarResumenEmpleados() {
            const pagados = filasPagoEmpleado.filter((fila) => fila.dataset.estado === 'pagado').length;
            // El efectivo de caja no se muestra (arqueo a ciegas)
            document.getElementById('nominaPendienteTotal').textContent = monedaCaja.format(obtenerPendienteNomina());
            document.getElementById('empleadosPagadosConteo').textContent = `${pagados} de ${filasPagoEmpleado.length}`;
        }

        function abrirConfirmacionPagoEmpleado(fila) {
            empleadoPagoSeleccionado = fila;
            const monto = Number(fila.dataset.pago);
            if (!(monto > 0)) {
                pintarAviso(document.getElementById('mensajePagoEmpleado'), 'Captura primero el sueldo del empleado.', true);
                return;
            }
            if (false) {
                document.getElementById('mensajePagoEmpleado').textContent =
                    `No hay efectivo suficiente en caja para pagar a ${fila.dataset.empleado}; se requiere un abono a caja del administrador.`;
                inputAbonoCaja.value = '';
                document.getElementById('notaAbonoCaja').textContent =
                    `El pago de ${fila.dataset.empleado} requiere ${monedaCaja.format(monto)} y no alcanza el efectivo de la caja. Registra un abono para continuar.`;
                modalAbonoCaja.showModal();
                return;
            }

            pintarAviso(document.getElementById('mensajePagoEmpleado'), '', false);
            document.getElementById('resumenPagoEmpleado').textContent =
                `¿Confirmas el pago en efectivo de ${monedaCaja.format(monto)} a ${fila.dataset.empleado}?`;
            modalConfirmarPagoEmpleado.showModal();
        }

        filasPagoEmpleado.forEach((fila) => {
            fila.querySelector('[data-pagar-empleado]').addEventListener('click', () => abrirConfirmacionPagoEmpleado(fila));
        });

        document.getElementById('btnAbonarCaja')?.addEventListener('click', () => {
            empleadoPagoSeleccionado = null;
            inputAbonoCaja.value = '';
            document.getElementById('notaAbonoCaja').textContent = 'Registra un ingreso manual de efectivo a caja.';
            document.getElementById('formAbonoCaja').reset();
            modalAbonoCaja.showModal();
        });

        document.getElementById('formAbonoCaja').addEventListener('submit', (evento) => {
            evento.preventDefault();
            const importe = Number(inputAbonoCaja.value);
            if (!Number.isFinite(importe) || importe <= 0) {
                inputAbonoCaja.setCustomValidity('Ingresa un abono mayor que cero.');
                inputAbonoCaja.reportValidity();
                inputAbonoCaja.setCustomValidity('');
                return;
            }

            const campoConcepto = document.getElementById('conceptoAbonoCaja');
            const concepto = campoConcepto.value.trim();
            // El concepto necesita al menos 3 letras o numeros (no solo espacios o guiones)
            if ((concepto.match(/[\p{L}0-9]/gu) || []).length < 3) {
                campoConcepto.setCustomValidity('Escribe un concepto con al menos 3 letras o números.');
                campoConcepto.reportValidity();
                campoConcepto.setCustomValidity('');
                return;
            }

            llamarPagos({ accion: 'abonar_caja', monto: importe, concepto }).then((r) => {
                modalAbonoCaja.close();
                if (!r.ok) {
                    pintarAviso(document.getElementById('mensajePagoEmpleado'), r.error || 'No se pudo registrar el abono.', true);
                    return;
                }
                recargarCon(`Abono de ${monedaCaja.format(importe)} registrado en caja.`, '#pagos-empleados');
            });
        });

        document.getElementById('confirmarPagoEmpleado').addEventListener('click', () => {
            if (!empleadoPagoSeleccionado) return;
            const fila = empleadoPagoSeleccionado;
            const nombre = fila.dataset.empleado;
            const importe = Number(fila.dataset.pago);
            llamarPagos({ accion: 'pagar_empleado', id_empleado: Number(fila.dataset.id), periodo: periodoNomina }).then((r) => {
                modalConfirmarPagoEmpleado.close();
                if (!r.ok) {
                    pintarAviso(document.getElementById('mensajePagoEmpleado'), r.error || 'No se pudo registrar el pago.', true);
                    // Sin efectivo suficiente: se ofrece el abono a caja
                    if (/efectivo suficiente/i.test(r.error || '')) {
                        inputAbonoCaja.value = '';
                        document.getElementById('notaAbonoCaja').textContent =
                            `El pago de ${nombre} requiere ${monedaCaja.format(importe)} y no alcanza el efectivo de la caja. Registra un abono para continuar.`;
                        modalAbonoCaja.showModal();
                    }
                    return;
                }
                recargarCon(`Pago en efectivo de ${monedaCaja.format(importe)} a ${nombre} registrado en caja.`, '#pagos-empleados');
            });
        });

        document.querySelectorAll('[data-sueldo]').forEach((campo) => {
            campo.addEventListener('change', () => {
                const fila = campo.closest('tr');
                const valor = Number(campo.value);
                if (!Number.isFinite(valor) || valor < 0) {
                    campo.setCustomValidity('Sueldo no válido.');
                    campo.reportValidity();
                    campo.setCustomValidity('');
                    return;
                }
                llamarPagos({ accion: 'guardar_sueldo', id_empleado: Number(fila.dataset.id), sueldo: valor }).then((r) => {
                    if (!r.ok) {
                        pintarAviso(document.getElementById('mensajePagoEmpleado'), r.error || 'No se pudo guardar el sueldo.', true);
                        return;
                    }
                    fila.dataset.pago = valor.toFixed(2);
                    actualizarResumenEmpleados();
                    pintarAviso(document.getElementById('mensajePagoEmpleado'), 'Sueldo guardado.', false);
                });
            });
        });

        // ---- Pagos de pedidos a proveedores (efectivo de caja)
        const filasPagoPedido = [...document.querySelectorAll('#tablaPagosPedidos tr[data-id]')];
        const modalConfirmarPagoPedido = document.getElementById('modalConfirmarPagoPedido');
        const mensajePagoPedido = document.getElementById('mensajePagoPedido');
        // Arqueo ciego: el servidor valida si alcanza el efectivo
        // const efectivoCajaPedidos = <?php /* json_encode((float)$cajaPagos['efectivo']) */ ?>;
        let pedidoPagoSeleccionado = null;

        document.getElementById('buscarPagoPedido').addEventListener('input', (evento) => {
            const texto = evento.target.value.trim().toLocaleLowerCase('es');
            filasPagoPedido.forEach((fila) => {
                fila.hidden = !fila.textContent.toLocaleLowerCase('es').includes(texto);
            });
            document.getElementById('sinResultadosPagoPedido').hidden = filasPagoPedido.length === 0 || filasPagoPedido.some(f => !f.hidden);
        });

        filasPagoPedido.forEach((fila) => {
            const botonPagarPedido = fila.querySelector('[data-pagar-pedido]');
            if (!botonPagarPedido) return;
            botonPagarPedido.addEventListener('click', () => {
                const total = Number(fila.dataset.total);
                const codigo = fila.cells[1].textContent.trim();
                const yaCobrado = fila.dataset.yaCobrado === '1';
                if (!(total > 0) && !yaCobrado) {
                    pintarAviso(mensajePagoPedido, 'El pedido no tiene un total válido.', true);
                    return;
                }
                if (false) {
                    mensajePagoPedido.textContent =
                        `No hay efectivo suficiente en caja para pagar el pedido ${codigo} (${monedaCaja.format(total)}).`;
                    return;
                }
                pintarAviso(mensajePagoPedido, '', false);
                pedidoPagoSeleccionado = fila;
                document.getElementById('resumenPagoPedido').textContent = yaCobrado
                    ? `El pedido ${codigo} ya se cobró de la caja al recibirlo. ¿Lo marcas como pagado sin volver a cobrar?`
                    : `¿Confirmas el pago en efectivo de ${monedaCaja.format(total)} del pedido ${codigo} a ${fila.dataset.proveedor}?`;
                modalConfirmarPagoPedido.showModal();
            });
        });

        document.getElementById('confirmarPagoPedido').addEventListener('click', (evento) => {
            if (!pedidoPagoSeleccionado) return;
            const boton = evento.currentTarget;
            const fila = pedidoPagoSeleccionado;
            const total = Number(fila.dataset.total);
            const codigo = fila.cells[1].textContent.trim();
            boton.disabled = true;
            llamarPagos({ accion: 'pagar_pedido', id: Number(fila.dataset.id) }).then((r) => {
                boton.disabled = false;
                modalConfirmarPagoPedido.close();
                if (!r.ok) {
                    pintarAviso(mensajePagoPedido, r.error || 'No se pudo registrar el pago del pedido.', true);
                    return;
                }
                recargarCon(r.ya_cobrado
                    ? `Pedido ${codigo} marcado como pagado (ya se había cobrado al recibirlo).`
                    : `Pedido ${codigo} pagado: ${monedaCaja.format(r.total)} en efectivo.`, '#pagos-pedidos');
            });
        });

        document.getElementById('cerrarConfirmarPagoPedido').addEventListener('click', () => modalConfirmarPagoPedido.close());
        document.getElementById('cancelarPagoPedido').addEventListener('click', () => modalConfirmarPagoPedido.close());

        document.getElementById('cerrarConfirmarPagoEmpleado').addEventListener('click', () => modalConfirmarPagoEmpleado.close());
        document.getElementById('cancelarPagoEmpleado').addEventListener('click', () => modalConfirmarPagoEmpleado.close());
        document.getElementById('cerrarAbonoCaja').addEventListener('click', () => modalAbonoCaja.close());
        document.getElementById('cancelarAbonoCaja').addEventListener('click', () => modalAbonoCaja.close());
    </script>
    <script>window.descuentoMaximo = <?= in_array($rolSesion, ['admin', 'gerente'], true) ? 99 : 20 ?>;</script>
    <script src="js/ventas.js?v=<?= filemtime(__DIR__ . '/js/ventas.js') ?>"></script>
    <script src="js/venta_mascotas.js?v=<?= filemtime(__DIR__ . '/js/venta_mascotas.js') ?>"></script>
</body>
</html>
