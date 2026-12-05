<?php
require_once __DIR__ . '/../controllers/corte_caja.php';

$moneda = static fn($importe): string => '$' . number_format((float)$importe, 2);
$monedaConSigno = static function ($importe) use ($moneda): string {
    $importe = (float)$importe;
    return ($importe < 0 ? '−' : '') . $moneda(abs($importe));
};
$nombreEmpleado = $corteAbierto['cajero_apertura']
    ?? ($_SESSION['empleado_asociado'] ?? $_SESSION['usuario']);
$hayCorteAbierto = $corteAbierto !== null;
$movimientosTipos = [
    'ingreso manual' => 'Otro ingreso de caja',
    'nomina' => 'Nómina',
    'retiro' => 'Dinero separado para resguardo',
    'gasto' => 'Gasto',
];
$anchoGrafica = static function ($valor, $maximo): float {
    if ((float)$maximo <= 0) {
        return 0.0;
    }

    return max(0.0, min(100.0, ((float)$valor / (float)$maximo) * 100));
};
$escalaGrafica = static function ($valor): array {
    $maximo = (float)$valor;
    if ($maximo <= 0) {
        return ['limite' => 100.0, 'pasos' => [100.0, 75.0, 50.0, 25.0, 0.0]];
    }

    $exponente = (int)floor(log10($maximo));
    $magnitud = 10 ** $exponente;
    $normalizado = $maximo / $magnitud;
    $multiplicador = $normalizado <= 1 ? 1 : ($normalizado <= 2 ? 2 : ($normalizado <= 5 ? 5 : 10));
    $limite = $multiplicador * $magnitud;

    return [
        'limite' => $limite,
        'pasos' => [
            $limite,
            $limite * .75,
            $limite * .50,
            $limite * .25,
            0.0,
        ],
    ];
};
$motivosAccesoCaja = [
    'sin_empleado' => 'Tu cuenta no está asociada a un empleado. Pide a un administrador que vincule tu usuario con un empleado activo.',
    'empleado_no_encontrado' => 'No se encontró el empleado asociado a tu cuenta. Pide a un administrador que revise la asociación.',
    'empleado_inactivo' => 'El empleado asociado a tu cuenta está inactivo. Contacta a un administrador para revisar tu acceso.',
    'puesto_no_autorizado' => 'El puesto de tu empleado no está habilitado para operar caja.',
    'rol_puesto_no_coincide' => 'El rol de tu usuario no coincide con el puesto de tu empleado para operar caja.',
];
$mensajeMotivoCaja = $motivosAccesoCaja[$motivoAccesoCaja] ?? 'Tu cuenta no tiene acceso para operar caja. Contacta a un administrador.';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veterinaria PetCare - Corte de caja</title>
    <link rel="stylesheet" href="css/estilos_base_v2.css">
    <link rel="stylesheet" href="css/corte_caja.css">
</head>
<body class="<?= $detalleCorte ? 'corte-detalle-abierto' : '' ?>">
    <div class="layout">
        <?php $paginaActiva = 'corte_caja'; include __DIR__ . '/layout/sidebar.php'; ?>

        <main class="corte-pagina">
            <div class="migaja"><a href="Ventas.php">Punto de Venta</a> / Corte de caja</div>

            <header class="encabezado-pagina corte-encabezado">
                <div>
                    <span class="corte-kicker">Administración de caja</span>
                    <h1>Corte de caja</h1>
                </div>
                <div class="corte-encabezado-derecha">
                    <div class="corte-sesion" aria-label="Sesión de caja">
                        <span class="corte-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr((string)$nombreEmpleado, 0, 1))) ?></span>
                        <span><strong><?= htmlspecialchars((string)$nombreEmpleado) ?></strong><small><?= htmlspecialchars($_SESSION['usuario']) ?> · <time id="fechaActual"><?= date('d/m/Y') ?></time></small></span>
                    </div>
                    <a class="btn btn-secundario btn-chico" href="Ventas.php">Regresar a venta</a>
                </div>
            </header>

            <?php if ($avisoFlash): ?>
                <p class="corte-aviso" role="status"><?= htmlspecialchars($avisoFlash['mensaje']) ?></p>
            <?php endif; ?>

            <?php if (!$puedeOperarCaja): ?>
                <section class="corte-acceso corte-acceso--denegado" aria-labelledby="tituloAccesoCaja" role="alert">
                    <div class="corte-acceso-contenido">
                        <span class="corte-kicker">Acceso no disponible</span>
                        <h2 id="tituloAccesoCaja">No puedes operar caja todavía</h2>
                        <p><?= htmlspecialchars($mensajeMotivoCaja) ?></p>
                        <p class="corte-acceso-reglas">Acceso permitido: rol <strong>admin</strong> o <strong>gerente</strong> con puesto <strong>Gerente</strong>; rol <strong>vendedor</strong> con puesto <strong>Vendedor</strong>; rol <strong>recepcionista</strong> con puesto <strong>Recepcionista</strong>; o rol <strong>cajero</strong> con puesto <strong>Cajero</strong>. El empleado debe estar activo.</p>
                    </div>
                    <a class="btn btn-secundario btn-chico" href="inicio.php">Volver al inicio</a>
                </section>
            <?php endif; ?>

            <?php if ($puedeOperarCaja): ?>
            <nav class="corte-tabs" role="tablist" aria-label="Secciones de corte de caja">
                <button class="corte-tab <?= $activePanel === 'diario' ? 'activa' : '' ?>" id="tab-diario" type="button" role="tab" aria-selected="<?= $activePanel === 'diario' ? 'true' : 'false' ?>" aria-controls="panel-diario" tabindex="<?= $activePanel === 'diario' ? '0' : '-1' ?>" data-tab="diario">1. Corte diario</button>
                <button class="corte-tab <?= $activePanel === 'historial' ? 'activa' : '' ?>" id="tab-historial" type="button" role="tab" aria-selected="<?= $activePanel === 'historial' ? 'true' : 'false' ?>" aria-controls="panel-historial" tabindex="<?= $activePanel === 'historial' ? '0' : '-1' ?>" data-tab="historial">2. Historial de Cortes Z</button>
                <?php if ($esAdministrador): ?>
                    <button class="corte-tab <?= $activePanel === 'mensual' ? 'activa' : '' ?>" id="tab-mensual" type="button" role="tab" aria-selected="<?= $activePanel === 'mensual' ? 'true' : 'false' ?>" aria-controls="panel-mensual" tabindex="<?= $activePanel === 'mensual' ? '0' : '-1' ?>" data-tab="mensual">3. Corte mensual</button>
                    <button class="corte-tab <?= $activePanel === 'estadisticas' ? 'activa' : '' ?>" id="tab-estadisticas" type="button" role="tab" aria-selected="<?= $activePanel === 'estadisticas' ? 'true' : 'false' ?>" aria-controls="panel-estadisticas" tabindex="<?= $activePanel === 'estadisticas' ? '0' : '-1' ?>" data-tab="estadisticas">4. Estadísticas</button>
                <?php endif; ?>
            </nav>

            <section class="corte-panel" id="panel-diario" role="tabpanel" aria-labelledby="tab-diario" data-panel="diario" <?= $activePanel === 'diario' ? '' : 'hidden' ?>>
                <div class="corte-panel-encabezado">
                    <div>
                        <h2>Corte diario y turno en curso</h2>
                        <p>La información del arqueo esperado se revela únicamente después de declarar el efectivo contado.</p>
                    </div>
                    <span class="corte-estado <?= $hayCorteAbierto ? 'abierto' : 'cerrado' ?>"><?= $hayCorteAbierto ? 'Abierto' : 'Sin corte abierto' ?></span>
                </div>

                <?php if (!$hayCorteAbierto && $idEmpleado && $puedeOperarCaja): ?>
                    <section class="corte-apertura tarjeta">
                        <div class="corte-apertura-campos">
                            <form method="post" action="../controllers/corte_caja.php" class="corte-dialog-campos">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="periodo" value="<?= htmlspecialchars($periodo) ?>">
                                <input type="hidden" name="accion" value="abrir">
                                <div class="corte-campo">
                                    <label class="label-campo" for="turnoCorte">Turno</label>
                                    <?php $turnoSugerido = (int)(new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('G') >= 15 ? 'vespertino' : 'matutino'; ?>
                                    <select class="campo" id="turnoCorte" name="turno" required>
                                        <option value="matutino" <?= $turnoSugerido === 'matutino' ? 'selected' : '' ?>>Matutino</option>
                                        <option value="vespertino" <?= $turnoSugerido === 'vespertino' ? 'selected' : '' ?>>Vespertino</option>
                                        <option value="ambos">Ambos</option>
                                    </select>
                                </div>
                                <div class="corte-campo">
                                    <label class="label-campo" for="fondoInicial">Fondo inicial</label>
                                    <div class="corte-input-monto">
                                        <span aria-hidden="true">$</span>
                                        <input class="campo" id="fondoInicial" name="fondo_inicial" type="number" min="0" step="0.01" value="<?= number_format(CorteCaja::fondoSugerido($db, (int)$idEmpleado), 2, '.', '') ?>" required>
                                    </div>
                                </div>
                                <button class="btn btn-chico" type="submit">Abrir caja</button>
                            </form>
                        </div>
                        <div class="corte-apertura-estado">
                            <span class="corte-estado cerrado">Cerrado</span>
                            <span class="corte-apertura-detalle"><strong>Sin corte abierto</strong><small>El corte quedará asociado a tu usuario.</small></span>
                        </div>
                    </section>
                <?php elseif ($hayCorteAbierto && $puedeOperarCaja): ?>
                    <section class="corte-apertura tarjeta">
                        <div class="corte-apertura-campos">
                            <div class="corte-campo"><span class="label-campo">Folio</span><strong><?= htmlspecialchars($corteAbierto['folio']) ?></strong></div>
                            <div class="corte-campo"><span class="label-campo">Turno</span><strong><?= htmlspecialchars(ucfirst($corteAbierto['turno'])) ?></strong></div>
                            <div class="corte-campo"><span class="label-campo">Fondo inicial</span><strong><?= $arqueoPendiente ? $moneda($corteAbierto['fondo_inicial']) : 'Se revela después del arqueo' ?></strong></div>
                        </div>
                        <div class="corte-apertura-estado">
                            <span class="corte-estado abierto">Abierto</span>
                            <?php if (substr((string)$corteAbierto['apertura'], 0, 10) < date('Y-m-d')): ?>
                                <span class="corte-estado" role="alert">Esta caja es de otro día: haz el arqueo y ciérrala</span>
                            <?php endif; ?>
                            <span class="corte-apertura-detalle"><strong><?= htmlspecialchars($corteAbierto['cajero_apertura']) ?></strong><small><?= htmlspecialchars(date('d/m/Y H:i', strtotime($corteAbierto['apertura']))) ?></small></span>
                            <?php if (!$arqueoPendiente): ?>
                                <button class="btn btn-chico" id="abrirSalida" type="button">+ Movimiento</button>
                                <button class="btn btn-peligro btn-chico" id="abrirArqueo" type="button">Realizar arqueo</button>
                            <?php else: ?>
                                <span class="corte-estado">Arqueo declarado</span>
                            <?php endif; ?>
                        </div>
                    </section>

                <?php if ($arqueoPendiente): ?>
                    <p class="corte-dialog-nota" role="note">Este resumen cuenta las ventas cobradas durante este corte. Los cobros en efectivo de citas y hotel entran a la caja como movimientos de efectivo.</p>

                    <section class="corte-kpis corte-kpis--periodo" aria-label="Pagos asociados a este corte">
                        <article class="corte-kpi"><span class="corte-kpi-label">Efectivo cobrado</span><strong><?= $moneda($resumenPagosCorte['efectivo']) ?></strong></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Tarjeta</span><strong><?= $moneda($resumenPagosCorte['tarjeta']) ?></strong></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Transferencia</span><strong><?= $moneda($resumenPagosCorte['transferencia']) ?></strong></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Ventas relacionadas</span><strong><?= (int)$resumenPagosCorte['ventas'] ?></strong></article>
                        <article class="corte-kpi corte-kpi--total"><span class="corte-kpi-label">Total cobrado</span><strong><?= $moneda($resumenPagosCorte['general']) ?></strong><small><?= (int)$resumenPagosCorte['pagos'] ?> pago(s) registrado(s) en este corte</small></article>
                    </section>

                    <section class="tarjeta corte-movimientos" aria-labelledby="tituloPagosCorte">
                        <div class="corte-seccion-titulo"><div><h2 id="tituloPagosCorte">Pagos registrados en la caja</h2><p>Solo se muestran los pagos registrados durante este corte.</p></div></div>
                        <div class="corte-tabla-envoltura">
                            <table class="corte-tabla">
                                <thead><tr><th>Fecha</th><th>Venta</th><th>Estado de venta</th><th>Cliente</th><th>Forma de pago</th><th>Referencia</th><th class="corte-monto">Importe del pago</th><th class="corte-monto">Total de la venta</th></tr></thead>
                                <tbody>
                                    <?php foreach ($pagosCorte as $pago): ?>
                                        <tr>
                                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($pago['fecha']))) ?></td>
                                            <td><?= htmlspecialchars($pago['folio_venta']) ?></td>
                                            <td><?= htmlspecialchars($pago['estado_venta']) ?></td>
                                            <td><?= htmlspecialchars($pago['cliente'] ?? 'Público general') ?></td>
                                            <td><?= htmlspecialchars(ucfirst($pago['forma_pago'])) ?></td>
                                            <td><?= htmlspecialchars($pago['referencia_pago'] ?? '—') ?></td>
                                            <td class="corte-monto"><?= $moneda($pago['importe']) ?></td>
                                            <td class="corte-monto"><?= $moneda($pago['total_venta']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$pagosCorte): ?><tr><td colspan="8">Todavía no hay pagos registrados en este corte.</td></tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="tarjeta corte-movimientos" aria-labelledby="tituloCobrosEnLinea">
                        <div class="corte-seccion-titulo"><div><h2 id="tituloCobrosEnLinea">Cobros en línea (portal)</h2><p>Anticipos que los clientes pagaron con tarjeta desde el portal desde que abriste caja. No entran al efectivo de ninguna caja ni al arqueo; es solo informativo.</p></div></div>
                        <div class="corte-tabla-envoltura">
                            <table class="corte-tabla">
                                <thead><tr><th>Fecha</th><th>Cita</th><th>Cliente</th><th>Servicio</th><th>Autorización</th><th class="corte-monto">Importe</th></tr></thead>
                                <tbody>
                                    <?php foreach ($cobrosEnLinea as $cobro): ?>
                                        <tr>
                                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($cobro['fecha']))) ?></td>
                                            <td>CT-<?= (int)$cobro['id_cita'] ?></td>
                                            <td><?= htmlspecialchars((string)$cobro['cliente']) ?></td>
                                            <td><?= htmlspecialchars((string)$cobro['servicio']) ?></td>
                                            <td><?= htmlspecialchars((string)($cobro['referencia'] ?? '—')) ?></td>
                                            <td class="corte-monto"><?= $moneda($cobro['monto']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$cobrosEnLinea): ?><tr><td colspan="6">No hay cobros en línea desde que abriste caja.</td></tr><?php else: ?>
                                        <tr><td colspan="5"><strong>Total cobrado en línea</strong></td><td class="corte-monto"><strong><?= $moneda(array_sum(array_column($cobrosEnLinea, 'monto'))) ?></strong></td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="tarjeta corte-movimientos" aria-labelledby="tituloMovimientos">
                        <div class="corte-seccion-titulo corte-movimientos-titulo">
                            <div><h2 id="tituloMovimientos">Movimientos de efectivo</h2><p>El saldo esperado no se muestra antes de enviar el arqueo.</p></div>
                        </div>
                        <div class="corte-tabla-envoltura">
                            <table class="corte-tabla">
                                <thead><tr><th>Tipo</th><th>Concepto</th><th>Fecha y hora</th><th>Responsable</th><th class="corte-monto">Importe</th></tr></thead>
                                <tbody>
                                    <tr>
                                        <td><span class="corte-tipo-movimiento entrada">Entrada</span></td>
                                        <td>Fondo inicial</td>
                                        <td><?= htmlspecialchars(date('H:i', strtotime($corteAbierto['apertura']))) ?></td>
                                        <td><?= htmlspecialchars($corteAbierto['cajero_apertura']) ?></td>
                                        <td class="corte-monto"><?= $moneda($corteAbierto['fondo_inicial']) ?></td>
                                    </tr>
                                    <?php foreach ($movimientosCorte as $movimiento): ?>
                                        <?php $esIngreso = $movimiento['tipo'] === 'ingreso manual'; ?>
                                        <tr>
                                            <td><span class="corte-tipo-movimiento <?= $esIngreso ? 'entrada' : 'salida' ?>"><?= $esIngreso ? 'Entrada' : 'Salida' ?></span></td>
                                            <td>
                                                <strong><?= htmlspecialchars($movimientosTipos[$movimiento['tipo']] ?? $movimiento['tipo']) ?></strong>
                                                <?= htmlspecialchars((string)$movimiento['concepto']) ?>
                                                <?php if ($movimiento['beneficiario']): ?><small> · Beneficiario: <?= htmlspecialchars($movimiento['beneficiario']) ?></small><?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($movimiento['fecha']))) ?></td>
                                            <td><?= htmlspecialchars($movimiento['responsable']) ?></td>
                                            <td class="corte-monto"><?= $esIngreso ? '' : '−' ?><?= $moneda($movimiento['importe']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$movimientosCorte): ?>
                                        <tr><td colspan="5">Todavía no hay movimientos manuales en este corte.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php else: ?>
                    <p class="corte-dialog-nota" role="note">Arqueo ciego activo: antes de declarar, solo se muestran los pagos con tarjeta y transferencia. El efectivo, el total cobrado y los movimientos se revelarán después de enviar la declaración.</p>
                    <section class="corte-kpis corte-kpis--periodo" aria-label="Pagos no en efectivo asociados a este corte">
                        <article class="corte-kpi"><span class="corte-kpi-label">Tarjeta</span><strong><?= $moneda($resumenPagosCorte['tarjeta']) ?></strong></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Transferencia</span><strong><?= $moneda($resumenPagosCorte['transferencia']) ?></strong></article>
                    </section>
                <?php endif; ?>
                <?php endif; ?>

                <?php if ($corteAbierto && $arqueoPendiente && $puedeOperarCaja): ?>
                    <section class="tarjeta corte-auditoria" aria-labelledby="tituloArqueoDeclarado">
                        <div><h2 id="tituloArqueoDeclarado">Declaración de efectivo recibida</h2><p>La declaración no se puede modificar. Cierra el corte para guardar el resultado.</p></div>
                        <div class="corte-confirmacion-resumen">
                            <div><span>Efectivo esperado en caja</span><strong><?= $moneda($arqueoPendiente['datos']['efectivo_esperado']) ?></strong></div>
                            <div><span>Efectivo contado</span><strong><?= $moneda($arqueoPendiente['datos']['efectivo_contado']) ?></strong></div>
                            <div><span>Diferencia</span><strong><?= $moneda(abs($arqueoPendiente['datos']['diferencia'])) ?></strong></div>
                            <div><span>Resultado</span><strong><?= $arqueoPendiente['datos']['diferencia'] > 0 ? 'Sobrante' : ($arqueoPendiente['datos']['diferencia'] < 0 ? 'Faltante' : 'Caja cuadrada') ?></strong></div>
                        </div>
                        <form method="post" action="../controllers/corte_caja.php" class="corte-acciones">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="periodo" value="<?= htmlspecialchars($periodo) ?>">
                            <input type="hidden" name="accion" value="confirmar_cierre">
                            <input type="hidden" name="corte" value="<?= (int)$corteAbierto['id'] ?>">
                            <button class="btn btn-peligro" type="submit">Cerrar corte de caja</button>
                        </form>
                    </section>
                <?php endif; ?>
            </section>

            <section class="corte-panel" id="panel-historial" role="tabpanel" aria-labelledby="tab-historial" data-panel="historial" <?= $activePanel === 'historial' ? '' : 'hidden' ?>>
                <div class="corte-panel-encabezado">
                    <div><h2>Historial de Cortes Z</h2><p>Consulta los cortes diarios del periodo seleccionado.</p></div>
                    <button class="btn-secundario btn-chico" type="button" data-imprimir>Imprimir</button>
                </div>
                <form method="get" action="corte_caja.php" class="tarjeta corte-filtros">
                    <input type="hidden" name="panel" value="historial">
                    <div class="corte-filtro">
                        <label class="label-campo" for="filtroPeriodo">Mes / año</label>
                        <input class="campo" id="filtroPeriodo" name="periodo" type="month" value="<?= htmlspecialchars($periodo) ?>">
                    </div>
                    <div class="corte-filtro corte-filtro--buscar">
                        <label class="label-campo" for="estadoHistorial">Estado del corte</label>
                        <select class="campo" id="estadoHistorial" name="estado">
                            <option value="todos" <?= $estadoHistorial === 'todos' ? 'selected' : '' ?>>Todos</option>
                            <option value="abierto" <?= $estadoHistorial === 'abierto' ? 'selected' : '' ?>>Abiertos</option>
                            <option value="cerrado" <?= $estadoHistorial === 'cerrado' ? 'selected' : '' ?>>Cerrados</option>
                        </select>
                    </div>
                    <?php if ($esAdministrador): ?>
                        <div class="corte-filtro">
                            <label class="label-campo" for="filtroEmpleado">Cajero</label>
                            <select class="campo" id="filtroEmpleado" name="empleado">
                                <option value="">Todos los cajeros</option>
                                <?php foreach ($empleados as $empleado): ?>
                                    <option value="<?= (int)$empleado['id_empleado'] ?>" <?= $empleadoHistorial === (int)$empleado['id_empleado'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($empleado['nombre'] . ' ' . $empleado['apellido']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <button class="btn btn-chico" type="submit">Consultar</button>
                </form>

                <section class="tarjeta corte-historial" aria-labelledby="tituloHistorial">
                    <div class="corte-seccion-titulo">
                        <div><h2 id="tituloHistorial">Cortes registrados · <?= htmlspecialchars($periodoTexto) ?></h2><p id="resultadoHistorial"><?= count($historialCortes) ?> corte(s) consultados.</p></div>
                    </div>
                    <?php $tablaHistorialId = 'tablaHistorial'; include __DIR__ . '/cortes_z_tabla.php'; ?>
                </section>
            </section>

            <?php if ($esAdministrador): ?>
                <section class="corte-panel" id="panel-mensual" role="tabpanel" aria-labelledby="tab-mensual" data-panel="mensual" <?= $activePanel === 'mensual' ? '' : 'hidden' ?>>
                    <div class="corte-panel-encabezado">
                        <div><h2>Corte mensual de caja</h2><p>Selecciona un mes para consultar e imprimir resultados de sus cortes diarios cerrados. No se guarda otro registro de caja.</p></div>
                        <a class="btn-secundario btn-chico" href="../controllers/pdf_corte_caja.php?tipo=mensual&amp;periodo=<?= rawurlencode($periodo) ?>&amp;empleado=<?= $filtroEmpleadoMensual === null ? '' : (int)$filtroEmpleadoMensual ?>" target="_blank" rel="noopener">Ver / imprimir PDF</a>
                    </div>
                    <form method="get" action="corte_caja.php" class="tarjeta corte-estadisticas-filtro">
                        <input type="hidden" name="panel" value="mensual">
                        <div class="corte-filtro">
                            <label class="label-campo" for="periodoCorteMensual">Mes</label>
                            <input class="campo" id="periodoCorteMensual" name="periodo" type="month" value="<?= htmlspecialchars($periodo) ?>" required>
                        </div>
                        <div class="corte-filtro">
                            <label class="label-campo" for="empleadoMensual">Cajero</label>
                            <select class="campo" id="empleadoMensual" name="empleado_mensual">
                                <option value="">Todos los cajeros</option>
                                <?php foreach ($empleados as $empleado): ?>
                                    <option value="<?= (int)$empleado['id_empleado'] ?>" <?= $filtroEmpleadoMensual === (int)$empleado['id_empleado'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($empleado['nombre'] . ' ' . $empleado['apellido']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-chico" type="submit">Consultar resultados</button>
                    </form>

                    <?php
                    $maxPagoMensual = max(
                        1,
                        $resumenMensualPeriodo['efectivo'],
                        $resumenMensualPeriodo['tarjeta'],
                        $resumenMensualPeriodo['transferencia']
                    );
                    $pagosMensualesGrafica = [
                        ['Efectivo', (float)$resumenMensualPeriodo['efectivo'], '#493117'],
                        ['Tarjeta', (float)$resumenMensualPeriodo['tarjeta'], '#a9875b'],
                        ['Transferencia', (float)$resumenMensualPeriodo['transferencia'], '#829b94'],
                    ];
                    $escalaPagoMensual = $escalaGrafica($maxPagoMensual);
                    $totalPagosMensuales = array_sum(array_column($pagosMensualesGrafica, 1));
                    $segmentosMensuales = [];
                    $inicioMensual = 0.0;
                    foreach ($pagosMensualesGrafica as [$nombrePago, $importePago, $colorPago]) {
                        $finMensual = $inicioMensual + ($totalPagosMensuales > 0 ? ($importePago / $totalPagosMensuales) * 100 : 0);
                        $segmentosMensuales[] = "{$colorPago} {$inicioMensual}% {$finMensual}%";
                        $inicioMensual = $finMensual;
                    }
                    $gradienteMensual = $totalPagosMensuales > 0
                        ? 'conic-gradient(' . implode(', ', $segmentosMensuales) . ')'
                        : 'conic-gradient(#dcd3c7 0 100%)';
                    ?>
                    <div class="corte-kpis corte-kpis--periodo">
                        <article class="corte-kpi"><span class="corte-kpi-label">Cortes diarios cerrados</span><strong><?= (int)$resumenMensualPeriodo['cortes'] ?></strong><small>Turnos concluidos en el periodo</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Monto de ventas</span><strong><?= $moneda($resumenMensualPeriodo['ventas_importe']) ?></strong><small><?= (int)$resumenMensualPeriodo['ventas_cantidad'] ?> venta(s) · En cortes cerrados (no canceladas)</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros aplicados</span><strong><?= $moneda($resumenMensualPeriodo['comercial']) ?></strong><small>En cortes cerrados (ventas, citas, etc.)</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros en efectivo</span><strong><?= $moneda($resumenMensualPeriodo['efectivo']) ?></strong><small>Parte de los cobros aplicados</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros con tarjeta</span><strong><?= $moneda($resumenMensualPeriodo['tarjeta']) ?></strong><small>Parte de los cobros aplicados</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros por transferencia</span><strong><?= $moneda($resumenMensualPeriodo['transferencia']) ?></strong><small>Parte de los cobros aplicados</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Faltantes en arqueo</span><strong><?= $moneda($resumenMensualPeriodo['faltantes_acumulados']) ?></strong><small>Suma de diferencias negativas</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Sobrantes en arqueo</span><strong><?= $moneda($resumenMensualPeriodo['sobrantes_acumulados']) ?></strong><small>Suma de diferencias positivas</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Ingresos manuales de caja</span><strong><?= $moneda($resumenMensualPeriodo['movimientos']['ingreso manual']) ?></strong><small>Entradas extra (no ventas)</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Egresos operativos</span><strong><?= $moneda($resumenMensualPeriodo['gastos_operativos']) ?></strong><small>Gastos y nómina en cortes</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Retiros a resguardo</span><strong><?= $moneda($resumenMensualPeriodo['retiros_resguardo']) ?></strong><small>Traspaso a bóveda (no es gasto)</small></article>
                    </div>

                    <p class="corte-dialog-nota">Resumen de cortes diarios cerrados del periodo seleccionado. Faltantes y sobrantes son diferencias de arqueo, no gastos ni ingresos.</p>

                    <div class="corte-graficas">
                        <section class="tarjeta corte-grafica" aria-labelledby="tituloFormasPagoMensual" data-grafica-grupo="mensual">
                            <div class="corte-grafica-encabezado">
                                <div><h2 id="tituloFormasPagoMensual">Pagos por forma de cobro</h2><p>Importes acumulados de los cortes diarios</p></div>
                                <div class="corte-grafica-selector" role="group" aria-label="Formato de la gráfica">
                                    <button type="button" class="activa" data-grafica-vista="barras" aria-pressed="true">Barras</button>
                                    <button type="button" data-grafica-vista="pastel" aria-pressed="false">Pastel</button>
                                </div>
                            </div>
                            <div class="corte-grafica-barras corte-grafica-barras--vertical" data-grafica-panel="barras" role="img" aria-label="Pagos por efectivo, tarjeta y transferencia">
                                <div class="corte-barras-eje-y" style="margin-top: 22px; height: 180px;">
                                    <?php foreach ($escalaPagoMensual['pasos'] as $valorEje): ?>
                                        <span><?= '$' . number_format($valorEje, 0) ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <div class="corte-barras-plancha" style="background: repeating-linear-gradient(to top, transparent 0, transparent calc(25% - 1px), #e8dfd3 calc(25% - 1px), #e8dfd3 25%) 0 28px / 100% 168px no-repeat, linear-gradient(#cbbba6, #cbbba6) 0 195px / 100% 1px no-repeat; border-bottom: 0;">
                                    <?php foreach ($pagosMensualesGrafica as [$etiquetaPago, $importePago, $colorPago]): ?>
                                        <div class="corte-barra-grupo">
                                            <div class="corte-barra-valor"><?= $moneda($importePago) ?></div>
                                            <div class="corte-barra-altura">
                                                <i style="height: <?= $anchoGrafica($importePago, $escalaPagoMensual['limite']) ?>%; background: <?= $colorPago ?>;<?= (float)$importePago <= 0 ? ' display: none;' : '' ?>"></i>
                                            </div>
                                            <strong><?= htmlspecialchars($etiquetaPago) ?></strong>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="corte-dona-contenido" data-grafica-panel="pastel" role="img" aria-label="Distribución de pagos por forma de cobro" hidden>
                                <div class="corte-dona" style="background: <?= $gradienteMensual ?>;">
                                    <div class="corte-dona-centro"><strong><?= $moneda($totalPagosMensuales) ?></strong><span>Total cobrado</span></div>
                                </div>
                                <ul class="corte-leyenda">
                                    <?php foreach ($pagosMensualesGrafica as [$nombrePago, $importePago, $colorPago]): ?>
                                        <li>
                                            <span class="corte-punto" style="background: <?= $colorPago ?>;"></span>
                                            <span><?= htmlspecialchars($nombrePago) ?></span>
                                            <strong><?= $moneda($importePago) ?></strong>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </section>
                        <section class="tarjeta corte-grafica corte-grafica-origen" aria-labelledby="tituloProductosIngresosMensual">
                            <div class="corte-grafica-encabezado"><div><h2 id="tituloProductosIngresosMensual">Productos que más ingresos generan</h2><p>Ordenados por importe vendido en el periodo</p></div></div>
                            <div class="corte-tabla-envoltura"><table class="corte-tabla">
                                <thead><tr><th>Producto</th><th>Unidades</th><th>Importe generado</th></tr></thead>
                                <tbody>
                                    <?php foreach ($resumenMensualPeriodo['mas_ingresos'] as $producto): ?>
                                        <tr><td><?= htmlspecialchars($producto['nombre']) ?></td><td><?= (int)$producto['cantidad'] ?></td><td><?= $moneda($producto['importe']) ?></td></tr>
                                    <?php endforeach; ?>
                                    <?php if (!$resumenMensualPeriodo['mas_ingresos']): ?><tr><td colspan="3">No hay ventas de productos en este periodo.</td></tr><?php endif; ?>
                                </tbody>
                            </table></div>
                        </section>
                    </div>

                    <section class="tarjeta corte-historial" aria-labelledby="tituloResumenMensual">
                        <div class="corte-seccion-titulo">
                            <div><h2 id="tituloResumenMensual">Cortes diarios del periodo · <?= htmlspecialchars($periodoTexto) ?></h2><p><?= count($cortesResumenMensual) ?> corte(s) que coinciden con los filtros.</p></div>
                        </div>
                        <?php $historialCortes = $cortesResumenMensual; $tablaHistorialId = 'tablaCortesMensuales'; include __DIR__ . '/cortes_z_tabla.php'; ?>
                    </section>
                </section>
            <?php endif; ?>

            <?php if ($esAdministrador && $resumenMensual): ?>
                <section class="corte-panel" id="panel-estadisticas" role="tabpanel" aria-labelledby="tab-estadisticas" data-panel="estadisticas" <?= $activePanel === 'estadisticas' ? '' : 'hidden' ?>>
                    <div class="corte-panel-encabezado">
                        <div><h2>Estadísticas de caja</h2><p><?= htmlspecialchars($fechaInicioEstadisticas->format('d/m/Y')) ?> – <?= htmlspecialchars($fechaFinEstadisticas->format('d/m/Y')) ?>. Solo considera cortes diarios cerrados; no suma cierres mensuales.</p></div>
                        <a class="btn-secundario btn-chico" href="../controllers/pdf_corte_caja.php?tipo=estadisticas&amp;fecha_inicio=<?= rawurlencode($fechaInicioEstadisticas->format('Y-m-d')) ?>&amp;fecha_fin=<?= rawurlencode($fechaFinEstadisticas->format('Y-m-d')) ?>&amp;empleado=<?= $filtroEmpleadoEstadisticas === null ? '' : (int)$filtroEmpleadoEstadisticas ?>" target="_blank" rel="noopener">Ver / imprimir PDF</a>
                    </div>
                    <form method="get" action="corte_caja.php" class="tarjeta corte-estadisticas-filtro">
                        <input type="hidden" name="panel" value="estadisticas">
                        <div class="corte-filtro">
                            <label class="label-campo" for="fechaInicioEstadisticas">Desde</label>
                            <input class="campo" id="fechaInicioEstadisticas" name="fecha_inicio" type="date" value="<?= htmlspecialchars($fechaInicioEstadisticas->format('Y-m-d')) ?>" required>
                        </div>
                        <div class="corte-filtro">
                            <label class="label-campo" for="fechaFinEstadisticas">Hasta</label>
                            <input class="campo" id="fechaFinEstadisticas" name="fecha_fin" type="date" value="<?= htmlspecialchars($fechaFinEstadisticas->format('Y-m-d')) ?>" required>
                        </div>
                        <div class="corte-filtro">
                            <label class="label-campo" for="empleadoEstadisticas">Cajero</label>
                            <select class="campo" id="empleadoEstadisticas" name="empleado_estadisticas">
                                <option value="">Todos los cajeros</option>
                                <?php foreach ($empleados as $empleado): ?>
                                    <option value="<?= (int)$empleado['id_empleado'] ?>" <?= $filtroEmpleadoEstadisticas === (int)$empleado['id_empleado'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($empleado['nombre'] . ' ' . $empleado['apellido']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-chico" type="submit">Consultar</button>
                    </form>

                    <?php
                    $maxPagoEstadisticas = max(
                        1,
                        $resumenMensual['efectivo'],
                        $resumenMensual['tarjeta'],
                        $resumenMensual['transferencia']
                    );
                    $pagosEstadisticasGrafica = [
                        ['Efectivo', (float)$resumenMensual['efectivo'], '#493117'],
                        ['Tarjeta', (float)$resumenMensual['tarjeta'], '#a9875b'],
                        ['Transferencia', (float)$resumenMensual['transferencia'], '#829b94'],
                    ];
                    $escalaPagoEstadisticas = $escalaGrafica($maxPagoEstadisticas);
                    $totalPagosEstadisticas = array_sum(array_column($pagosEstadisticasGrafica, 1));
                    $segmentosEstadisticas = [];
                    $inicioEstadisticas = 0.0;
                    foreach ($pagosEstadisticasGrafica as [$nombrePago, $importePago, $colorPago]) {
                        $finEstadisticas = $inicioEstadisticas + ($totalPagosEstadisticas > 0 ? ($importePago / $totalPagosEstadisticas) * 100 : 0);
                        $segmentosEstadisticas[] = "{$colorPago} {$inicioEstadisticas}% {$finEstadisticas}%";
                        $inicioEstadisticas = $finEstadisticas;
                    }
                    $gradienteEstadisticas = $totalPagosEstadisticas > 0
                        ? 'conic-gradient(' . implode(', ', $segmentosEstadisticas) . ')'
                        : 'conic-gradient(#dcd3c7 0 100%)';
                    ?>
                    <div class="corte-kpis corte-kpis--periodo">
                        <article class="corte-kpi"><span class="corte-kpi-label">Monto de ventas</span><strong><?= $moneda($resumenMensual['ventas_importe']) ?></strong><small><?= (int)$resumenMensual['ventas_cantidad'] ?> venta(s) · En cortes cerrados (no canceladas)</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros aplicados</span><strong><?= $moneda($resumenMensual['comercial']) ?></strong><small>En cortes cerrados (ventas, citas, etc.)</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros en efectivo</span><strong><?= $moneda($resumenMensual['efectivo']) ?></strong><small>Parte de los cobros aplicados</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros con tarjeta</span><strong><?= $moneda($resumenMensual['tarjeta']) ?></strong><small>Parte de los cobros aplicados</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Cobros por transferencia</span><strong><?= $moneda($resumenMensual['transferencia']) ?></strong><small>Parte de los cobros aplicados</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Faltantes en arqueo</span><strong><?= $moneda($resumenMensual['faltantes_acumulados']) ?></strong><small>Suma de diferencias negativas</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Sobrantes en arqueo</span><strong><?= $moneda($resumenMensual['sobrantes_acumulados']) ?></strong><small>Suma de diferencias positivas</small></article>
                        <article class="corte-kpi"><span class="corte-kpi-label">Egresos operativos</span><strong><?= $moneda($resumenMensual['gastos_operativos']) ?></strong><small>Gastos y nómina en cortes</small></article>
                    </div>

                    <p class="corte-dialog-nota">Resumen de ventas y movimientos registrados en los cortes diarios cerrados. Faltantes y sobrantes son diferencias de arqueo, no gastos ni ingresos.</p>

                    <div class="corte-graficas">
                        <section class="tarjeta corte-grafica" aria-labelledby="tituloFormasPagoEstadisticas" data-grafica-grupo="estadisticas">
                            <div class="corte-grafica-encabezado">
                                <div><h2 id="tituloFormasPagoEstadisticas">¿Qué forma de pago genera más?</h2><p>Importes cobrados en cortes diarios</p></div>
                                <div class="corte-grafica-selector" role="group" aria-label="Formato de la gráfica">
                                    <button type="button" class="activa" data-grafica-vista="barras" aria-pressed="true">Barras</button>
                                    <button type="button" data-grafica-vista="pastel" aria-pressed="false">Pastel</button>
                                </div>
                            </div>
                            <div class="corte-grafica-barras corte-grafica-barras--vertical" data-grafica-panel="barras" role="img" aria-label="Pagos por efectivo, tarjeta y transferencia">
                                <div class="corte-barras-eje-y" style="margin-top: 22px; height: 180px;">
                                    <?php foreach ($escalaPagoEstadisticas['pasos'] as $valorEje): ?>
                                        <span><?= '$' . number_format($valorEje, 0) ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <div class="corte-barras-plancha" style="background: repeating-linear-gradient(to top, transparent 0, transparent calc(25% - 1px), #e8dfd3 calc(25% - 1px), #e8dfd3 25%) 0 28px / 100% 168px no-repeat, linear-gradient(#cbbba6, #cbbba6) 0 195px / 100% 1px no-repeat; border-bottom: 0;">
                                    <?php foreach ($pagosEstadisticasGrafica as [$etiquetaPago, $importePago, $colorPago]): ?>
                                        <div class="corte-barra-grupo">
                                            <div class="corte-barra-valor"><?= $moneda($importePago) ?></div>
                                            <div class="corte-barra-altura">
                                                <i style="height: <?= $anchoGrafica($importePago, $escalaPagoEstadisticas['limite']) ?>%; background: <?= $colorPago ?>;<?= (float)$importePago <= 0 ? ' display: none;' : '' ?>"></i>
                                            </div>
                                            <strong><?= htmlspecialchars($etiquetaPago) ?></strong>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="corte-dona-contenido" data-grafica-panel="pastel" role="img" aria-label="Distribución de pagos por forma de cobro" hidden>
                                <div class="corte-dona" style="background: <?= $gradienteEstadisticas ?>;">
                                    <div class="corte-dona-centro"><strong><?= $moneda($totalPagosEstadisticas) ?></strong><span>Total cobrado</span></div>
                                </div>
                                <ul class="corte-leyenda">
                                    <?php foreach ($pagosEstadisticasGrafica as [$nombrePago, $importePago, $colorPago]): ?>
                                        <li>
                                            <span class="corte-punto" style="background: <?= $colorPago ?>;"></span>
                                            <span><?= htmlspecialchars($nombrePago) ?></span>
                                            <strong><?= $moneda($importePago) ?></strong>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </section>
                    </div>

                    <section class="tarjeta corte-historial" aria-labelledby="tituloCortesZMensuales">
                        <div class="corte-seccion-titulo"><div><h2 id="tituloCortesZMensuales">Cortes Z del periodo</h2><p><?= count($cortesEstadisticas) ?> corte(s) diario(s) cerrado(s).</p></div></div>
                        <?php $historialCortes = $cortesEstadisticas; $tablaHistorialId = 'tablaCortesZResumen'; include __DIR__ . '/cortes_z_tabla.php'; ?>
                    </section>

                    <div class="corte-graficas">
                        <section class="tarjeta corte-grafica" aria-labelledby="tituloProductosIngresosEstadisticas">
                            <div class="corte-grafica-encabezado"><div><h2 id="tituloProductosIngresosEstadisticas">Productos que más ingresos generan</h2><p>Ordenados por importe vendido</p></div></div>
                            <div class="corte-tabla-envoltura"><table class="corte-tabla">
                                <thead><tr><th>Producto</th><th>Unidades</th><th>Importe generado</th></tr></thead>
                                <tbody><?php foreach ($resumenMensual['mas_ingresos'] as $producto): ?>
                                    <tr><td><?= htmlspecialchars($producto['nombre']) ?></td><td><?= (int)$producto['cantidad'] ?></td><td><?= $moneda($producto['importe']) ?></td></tr>
                                <?php endforeach; ?><?php if (!$resumenMensual['mas_ingresos']): ?><tr><td colspan="3">Sin ventas de productos en el periodo.</td></tr><?php endif; ?></tbody>
                            </table></div>
                        </section>
                    </div>
                </section>
            <?php endif; ?>
            <?php endif; ?>

            <p class="corte-aviso" id="avisoCorte" role="status" aria-live="polite" hidden></p>
        </main>
    </div>

    <?php if ($corteAbierto): ?>
        <?php include __DIR__ . '/modal_arqueo_efectivo.php'; ?>
        <?php if (!$arqueoPendiente): ?>
            <?php include __DIR__ . '/modal_registrar_salida.php'; ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($detalleCorte): ?>
        <?php include __DIR__ . '/modal_detalle_corte.php'; ?>
    <?php endif; ?>
    <script src="js/corte_caja.js?v=<?= filemtime(__DIR__ . '/js/corte_caja.js') ?>"></script>
</body>
</html>
