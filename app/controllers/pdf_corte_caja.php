<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['usuario'])) {
    http_response_code(403);
    exit('Inicia sesión para consultar el PDF del corte.');
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../models/conexion_db.php';
require_once __DIR__ . '/../models/CorteCaja.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$db = ConexionDB::obtenerConexion();
$idEmpleado = isset($_SESSION['id_empleado']) ? (int) $_SESSION['id_empleado'] : 0;
$rolSesion = strtolower(trim((string) ($_SESSION['rol'] ?? '')));
$motivoAcceso = CorteCaja::motivoDenegacionAcceso($db, $idEmpleado, $rolSesion);
if ($motivoAcceso !== null) {
    http_response_code(403);
    exit('Tu cuenta no tiene permiso para consultar cortes de caja.');
}

$esAdministrador = $rolSesion === 'admin';
$tipoReporte = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : 'diario';
$escapar = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$moneda = static fn ($valor): string => '$' . number_format((float) $valor, 2, '.', ',');
$monedaConSigno = static function ($valor) use ($moneda): string {
    $importe = (float) $valor;

    return ($importe < 0 ? '−' : '') . $moneda(abs($importe));
};
$meses = [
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
$validarFecha = static function ($fecha): ?DateTimeImmutable {
    if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return null;
    }

    $resultado = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    $errores = DateTimeImmutable::getLastErrors();
    $fechaInvalida = !$resultado || $resultado->format('Y-m-d') !== $fecha;
    if ($errores !== false) {
        $fechaInvalida = $fechaInvalida || $errores['warning_count'] > 0 || $errores['error_count'] > 0;
    }
    if ($fechaInvalida) {
        return null;
    }

    return $resultado;
};
$renderMetricas = static function (array $metricas) use ($escapar): string {
    $html = '';
    foreach (array_chunk($metricas, 6) as $filaMetricas) {
        $html .= '<table class="metricas"><tr>';
        foreach ($filaMetricas as [$etiqueta, $importe]) {
            $html .= '<td class="metrica"><span>' . $escapar($etiqueta) . '</span><strong>'
                . $escapar($importe) . '</strong></td>';
        }
        $html .= '</tr></table>';
    }

    return $html;
};
$renderGraficaBarras = static function (array $items, string $descripcion, bool $centrarCero = false) use ($escapar, $monedaConSigno): string {
    if (!$items) {
        return '<p class="nota">No hay datos para mostrar en esta gráfica.</p>';
    }

    $maximo = 0.0;
    $hayNegativos = false;
    foreach ($items as $item) {
        $maximo = max($maximo, abs((float) $item[1]));
        $hayNegativos = $hayNegativos || (float) $item[1] < 0;
    }
    // Sin montos negativos las barras empiezan desde la izquierda
    $centrarCero = $centrarCero && $hayNegativos;
    if ($maximo <= 0) {
        $maximo = 1.0;
    }

    $alto = count($items) * 36 + 16;
    $anchoMaximo = $centrarCero ? 185.0 : 390.0;
    $xCero = 395.0;
    $posicionEjeCero = $centrarCero ? $xCero : 200;
    $finalEjeY = $alto - 4;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="760" height="' . $alto
        . '" viewBox="0 0 760 ' . $alto . '" role="img">';
    $svg .= '<line x1="' . $posicionEjeCero . '" y1="8" x2="' . $posicionEjeCero
        . '" y2="' . $finalEjeY . '" stroke="#dce3e9" stroke-width="1"/>';

    foreach ($items as $indice => $item) {
        [$etiqueta, $importe, $color] = $item;
        $caracteres = preg_split('//u', (string) $etiqueta, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($caracteres) && count($caracteres) > 28) {
            $etiqueta = implode('', array_slice($caracteres, 0, 25)) . '...';
        }

        $importe = (float) $importe;
        $y = 12 + $indice * 36;
        $yTexto = $y + 14;
        $ancho = abs($importe) / $maximo * $anchoMaximo;
        $x = $centrarCero && $importe < 0 ? $xCero - $ancho : ($centrarCero ? $xCero : 200);
        $colorValido = preg_match('/^#[a-fA-F0-9]{6}$/', (string) $color) ? $color : '#829b94';
        $xTextoBarra = $centrarCero ? 205 : 200;
        $anchoFondo = $centrarCero ? 380 : 390;

        $svg .= '<text x="8" y="' . $yTexto . '" fill="#243044" font-family="DejaVu Sans, sans-serif" font-size="11">'
            . $escapar($etiqueta) . '</text>';
        $svg .= '<rect x="' . $xTextoBarra . '" y="' . $y . '" width="' . $anchoFondo
            . '" height="18" rx="3" fill="#f2f5f7"/>';
        $svg .= '<rect x="' . number_format($x, 2, '.', '') . '" y="' . $y . '" width="'
            . number_format($ancho, 2, '.', '') . '" height="18" rx="3" fill="' . $colorValido . '"/>';
        $svg .= '<text x="610" y="' . $yTexto
            . '" fill="#243044" font-family="DejaVu Sans, sans-serif" font-size="10">'
            . $escapar($monedaConSigno($importe)) . '</text>';
    }

    $svg .= '</svg>';

    return '<img class="grafica-pdf" src="data:image/svg+xml;base64,' . base64_encode($svg)
        . '" alt="' . $escapar($descripcion) . '">';
};
$renderFilasCortes = static function (array $cortes) use ($escapar, $moneda, $monedaConSigno): string {
    $html = '';
    foreach ($cortes as $corte) {
        $html .= '<tr>'
            . '<td>' . $escapar($corte['folio']) . '</td>'
            . '<td>' . $escapar(date('d/m/Y', strtotime($corte['apertura']))) . '</td>'
            . '<td>' . $escapar($corte['turno']) . '</td>'
            . '<td>' . $escapar($corte['cajero_apertura']) . '</td>'
            . '<td class="numero">' . $escapar($moneda($corte['total_efectivo'])) . '</td>'
            . '<td class="numero">' . $escapar($moneda($corte['total_tarjeta'])) . '</td>'
            . '<td class="numero">' . $escapar($moneda($corte['total_transferencia'])) . '</td>'
            . '<td class="numero">' . $escapar($moneda($corte['total_general'])) . '</td>'
            . '<td class="numero">' . $escapar($moneda($corte['efectivo_esperado'])) . '</td>'
            . '<td class="numero">' . $escapar($moneda($corte['efectivo_contado'])) . '</td>'
            . '<td class="numero">' . $escapar($monedaConSigno($corte['diferencia'])) . '</td>'
            . '</tr>';
    }

    return $html !== ''
        ? $html
        : '<tr><td colspan="11" class="vacio">No hay cortes diarios cerrados para este periodo.</td></tr>';
};
$filasHtml = '';
$tituloPdf = '';
$nombreArchivo = '';
$orientacion = 'portrait';
$consultaPdf = '';

try {
    if ($tipoReporte === 'mensual') {
        if (!$esAdministrador) {
            http_response_code(403);
            exit('Solo un administrador puede consultar el corte mensual.');
        }

        $periodo = $_GET['periodo'] ?? '';
        if (!is_string($periodo) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodo)) {
            http_response_code(400);
            exit('El periodo del corte mensual no es válido.');
        }

        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $periodo . '-01');
        $erroresFecha = DateTimeImmutable::getLastErrors();
        $periodoInvalido = !$inicio || $inicio->format('Y-m') !== $periodo;
        if ($erroresFecha !== false && ($erroresFecha['warning_count'] > 0 || $erroresFecha['error_count'] > 0)) {
            $periodoInvalido = true;
        }
        if ($periodoInvalido) {
            http_response_code(400);
            exit('El periodo del corte mensual no es válido.');
        }
        $fin = $inicio->modify('+1 month');

        $empleadoFiltro = null;
        $empleadoGet = $_GET['empleado'] ?? '';
        if ($empleadoGet !== '') {
            $empleadoFiltro = filter_var($empleadoGet, FILTER_VALIDATE_INT);
            if ($empleadoFiltro === false || $empleadoFiltro < 1) {
                http_response_code(400);
                exit('El filtro de empleado no es válido.');
            }
        }

        $resumen = CorteCaja::obtenerResumenMensual($db, $inicio, $fin, $empleadoFiltro);
        $cortes = CorteCaja::listarCortes(
            $db,
            $inicio,
            $fin,
            $idEmpleado,
            true,
            $empleadoFiltro,
            'cerrado'
        );
        $periodoNombre = $meses[$inicio->format('F')] . ' ' . $inicio->format('Y');
        $tituloPdf = 'Corte mensual de caja · ' . $periodoNombre;
        $nombreArchivo = 'corte-mensual-' . $periodo;
        if ($empleadoFiltro !== null) {
            $nombreArchivo .= '-empleado-' . $empleadoFiltro;
        }
        $nombreArchivo .= '.pdf';
        $orientacion = 'landscape';
        $consultaPdf = http_build_query([
            'tipo' => 'mensual',
            'periodo' => $periodo,
            'empleado' => $empleadoFiltro ?? '',
        ]);

        $metricas = [
            ['Cortes diarios cerrados', (string) (int) $resumen['cortes']],
            ['Ventas registradas', $moneda($resumen['ventas_importe'])],
            ['Pagos cobrados', $moneda($resumen['comercial'])],
            ['Efectivo', $moneda($resumen['efectivo'])],
            ['Tarjeta', $moneda($resumen['tarjeta'])],
            ['Transferencias', $moneda($resumen['transferencia'])],
            ['Faltantes en arqueo', $moneda($resumen['faltantes_acumulados'])],
            ['Sobrantes en arqueo', $moneda($resumen['sobrantes_acumulados'])],
            ['Otros ingresos de caja', $moneda($resumen['movimientos']['ingreso manual'])],
            ['Gastos operativos', $moneda($resumen['gastos_operativos'])],
            ['Efectivo a resguardo', $moneda($resumen['retiros_resguardo'])],
        ];
        $tarjetasHtml = $renderMetricas($metricas);
        $filasHtml = $renderFilasCortes($cortes);
        $datosPagoGrafica = [
            ['Efectivo', (float) $resumen['efectivo'], '#493117'],
            ['Tarjeta', (float) $resumen['tarjeta'], '#a9875b'],
            ['Transferencia', (float) $resumen['transferencia'], '#829b94'],
        ];
        $datosProductosGrafica = [];
        $filasProductos = '';
        foreach ($resumen['mas_ingresos'] as $producto) {
            $datosProductosGrafica[] = [$producto['nombre'], (float) $producto['importe'], '#a9875b'];
            $filasProductos .= '<tr><td>' . $escapar($producto['nombre']) . '</td>'
                . '<td class="numero">' . (int) $producto['cantidad'] . '</td>'
                . '<td class="numero">' . $escapar($moneda($producto['importe'])) . '</td></tr>';
        }
        if ($filasProductos === '') {
            $filasProductos = '<tr><td colspan="3" class="vacio">No hay ventas de productos en este periodo.</td></tr>';
        }

        $contenidoHtml = $tarjetasHtml
            . '<p class="nota">Faltantes y sobrantes son diferencias de arqueo acumuladas; no se consideran gastos ni ingresos.</p>'
            . '<h2>Pagos cobrados por forma de pago</h2>'
            . $renderGraficaBarras($datosPagoGrafica, 'Pagos cobrados por forma de pago', true)
            . '<h2>Cortes diarios cerrados</h2>'
            . '<table class="datos"><thead><tr>'
            . '<th>Folio</th><th>Fecha</th><th>Turno</th><th>Cajero</th>'
            . '<th class="numero">Efectivo</th><th class="numero">Tarjeta</th>'
            . '<th class="numero">Transferencia</th><th class="numero">Total cobrado</th>'
            . '<th class="numero">Esperado</th><th class="numero">Contado</th><th class="numero">Diferencia</th>'
            . '</tr></thead><tbody>' . $filasHtml . '</tbody></table>'
            . '<h2>Productos que más ingresos generan</h2>'
            . $renderGraficaBarras($datosProductosGrafica, 'Ingresos por productos', false)
            . '<table class="datos"><thead><tr><th>Producto</th><th class="numero">Unidades</th><th class="numero">Importe generado</th></tr></thead>'
            . '<tbody>' . $filasProductos . '</tbody></table>';
    } elseif ($tipoReporte === 'estadisticas') {
        if (!$esAdministrador) {
            http_response_code(403);
            exit('Solo un administrador puede consultar las estadísticas de caja.');
        }

        $fechaInicio = $validarFecha($_GET['fecha_inicio'] ?? null);
        $fechaFin = $validarFecha($_GET['fecha_fin'] ?? null);
        if (!$fechaInicio || !$fechaFin || $fechaFin < $fechaInicio || $fechaFin->diff($fechaInicio)->days > 366) {
            http_response_code(400);
            exit('El rango de fechas de las estadísticas no es válido.');
        }
        $finExclusivo = $fechaFin->modify('+1 day');

        $empleadoFiltro = null;
        $empleadoGet = $_GET['empleado'] ?? '';
        if ($empleadoGet !== '') {
            $empleadoFiltro = filter_var($empleadoGet, FILTER_VALIDATE_INT);
            if ($empleadoFiltro === false || $empleadoFiltro < 1) {
                http_response_code(400);
                exit('El filtro de empleado no es válido.');
            }
        }

        $resumen = CorteCaja::obtenerResumenMensual($db, $fechaInicio, $finExclusivo, $empleadoFiltro);
        $cortes = CorteCaja::listarCortes(
            $db,
            $fechaInicio,
            $finExclusivo,
            $idEmpleado,
            true,
            $empleadoFiltro,
            'cerrado'
        );
        $fechaInicioTexto = $fechaInicio->format('d/m/Y');
        $fechaFinTexto = $fechaFin->format('d/m/Y');
        $tituloPdf = 'Estadísticas de caja · ' . $fechaInicioTexto . ' – ' . $fechaFinTexto;
        $sufijoEmpleado = $empleadoFiltro === null ? '' : '-empleado-' . $empleadoFiltro;
        $nombreArchivo = 'estadisticas-caja-' . $fechaInicio->format('Ymd')
            . '-a-' . $fechaFin->format('Ymd') . $sufijoEmpleado . '.pdf';
        $orientacion = 'landscape';
        $consultaPdf = http_build_query([
            'tipo' => 'estadisticas',
            'fecha_inicio' => $fechaInicio->format('Y-m-d'),
            'fecha_fin' => $fechaFin->format('Y-m-d'),
            'empleado' => $empleadoFiltro ?? '',
        ]);

        $metricas = [
            ['Cortes diarios cerrados', (string) (int) $resumen['cortes']],
            ['Ventas registradas (' . (int) $resumen['ventas_cantidad'] . ')', $moneda($resumen['ventas_importe'])],
            ['Pagos cobrados', $moneda($resumen['comercial'])],
            ['Ingresos en efectivo', $moneda($resumen['efectivo'])],
            ['Ingresos con tarjeta', $moneda($resumen['tarjeta'])],
            ['Ingresos por transferencia', $moneda($resumen['transferencia'])],
            ['Faltantes en arqueo', $moneda($resumen['faltantes_acumulados'])],
            ['Sobrantes en arqueo', $moneda($resumen['sobrantes_acumulados'])],
            ['Gastos operativos', $moneda($resumen['gastos_operativos'])],
        ];
        $tarjetasHtml = $renderMetricas($metricas);
        $filasHtml = $renderFilasCortes($cortes);
        $datosPagoGrafica = [
            ['Efectivo', (float) $resumen['efectivo'], '#493117'],
            ['Tarjeta', (float) $resumen['tarjeta'], '#a9875b'],
            ['Transferencia', (float) $resumen['transferencia'], '#829b94'],
        ];

        $filasProductos = '';
        $datosProductosGrafica = [];
        foreach ($resumen['mas_ingresos'] as $producto) {
            $datosProductosGrafica[] = [$producto['nombre'], (float) $producto['importe'], '#a9875b'];
            $filasProductos .= '<tr><td>' . $escapar($producto['nombre']) . '</td>'
                . '<td class="numero">' . (int) $producto['cantidad'] . '</td>'
                . '<td class="numero">' . $escapar($moneda($producto['importe'])) . '</td></tr>';
        }
        if ($filasProductos === '') {
            $filasProductos = '<tr><td colspan="3" class="vacio">Sin ventas de productos en el periodo.</td></tr>';
        }

        $contenidoHtml = $tarjetasHtml
            . '<p class="nota">Faltantes y sobrantes son diferencias de arqueo acumuladas; no se consideran gastos ni ingresos.</p>'
            . '<h2>Pagos cobrados por forma de pago</h2>'
            . $renderGraficaBarras($datosPagoGrafica, 'Pagos cobrados por forma de pago', true)
            . '<h2>Cortes diarios cerrados</h2>'
            . '<table class="datos"><thead><tr>'
            . '<th>Folio</th><th>Fecha</th><th>Turno</th><th>Cajero</th>'
            . '<th class="numero">Efectivo</th><th class="numero">Tarjeta</th>'
            . '<th class="numero">Transferencia</th><th class="numero">Total cobrado</th>'
            . '<th class="numero">Esperado</th><th class="numero">Contado</th><th class="numero">Diferencia</th>'
            . '</tr></thead><tbody>' . $filasHtml . '</tbody></table>'
            . '<h2>Productos que más ingresos generan</h2>'
            . $renderGraficaBarras($datosProductosGrafica, 'Ingresos por productos', false)
            . '<table class="datos"><thead><tr><th>Producto</th><th class="numero">Unidades</th><th class="numero">Importe generado</th></tr></thead>'
            . '<tbody>' . $filasProductos . '</tbody></table>';
    } elseif ($tipoReporte === 'diario') {
        $idCorte = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($idCorte === false || $idCorte < 1) {
            http_response_code(400);
            exit('El identificador del corte no es válido.');
        }

        $corte = CorteCaja::obtenerDetalle($db, (int) $idCorte, $idEmpleado, $esAdministrador);
        if (!$corte || $corte['tipo'] !== 'diario' || $corte['estado'] !== 'cerrado') {
            http_response_code(404);
            exit('No se encontró un corte diario cerrado para generar el PDF.');
        }
        $movimientos = CorteCaja::listarMovimientos($db, (int) $idCorte);
        $tituloPdf = 'Corte de caja · ' . $corte['folio'];
        $folioSeguro = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $corte['folio']);
        $nombreArchivo = 'corte-caja-' . $folioSeguro . '.pdf';
        $consultaPdf = http_build_query(['id' => (int) $idCorte]);

        $gastos = 0.0;
        $nominas = 0.0;
        $otrosIngresos = 0.0;
        $retirosManuales = 0.0;
        $retirosAutomaticos = 0.0;
        $tiposMovimiento = [
            'ingreso manual' => 'Otro ingreso de caja',
            'nomina' => 'Nómina',
            'retiro' => 'Retiro a resguardo',
            'gasto' => 'Gasto',
        ];
        foreach ($movimientos as $movimiento) {
            $importe = (float) $movimiento['importe'];
            if ($movimiento['tipo'] === 'retiro') {
                if (stripos((string) $movimiento['concepto'], 'Entrega de excedente a resguardo') !== false) {
                    $retirosAutomaticos += $importe;
                } else {
                    $retirosManuales += $importe;
                }
            } elseif ($movimiento['tipo'] === 'gasto') {
                $gastos += $importe;
            } elseif ($movimiento['tipo'] === 'nomina') {
                $nominas += $importe;
            } elseif ($movimiento['tipo'] === 'ingreso manual') {
                $otrosIngresos += $importe;
            }
        }

        $fondoInicial = (float) $corte['fondo_inicial'];
        $esperadoAntesResguardo = (float) $corte['efectivo_esperado'] + $retirosManuales;
        $efectivoRestante = round((float) $corte['efectivo_contado'] - $retirosAutomaticos, 2);
        $datosArqueo = [
            ['Fondo inicial de caja', $moneda($fondoInicial)],
            ['Cobros en efectivo', $moneda($corte['total_efectivo'])],
            ['Otros ingresos en efectivo', $moneda($otrosIngresos)],
            ['Gastos y nómina', $monedaConSigno(-($gastos + $nominas))],
            ['Efectivo esperado antes de resguardo', $moneda($esperadoAntesResguardo)],
            ['Efectivo contado en arqueo', $moneda($corte['efectivo_contado'])],
            ['Diferencia en arqueo', $monedaConSigno($corte['diferencia'])],
            ['Efectivo restante después del resguardo', $moneda($efectivoRestante)],
        ];
        $filasArqueo = '';
        foreach ($datosArqueo as [$etiqueta, $importe]) {
            $filasArqueo .= '<tr><td>' . $escapar($etiqueta) . '</td><td class="numero">'
                . $escapar($importe) . '</td></tr>';
        }

        foreach ($movimientos as $movimiento) {
            $esIngreso = $movimiento['tipo'] === 'ingreso manual';
            $importeMovimiento = ($esIngreso ? '' : '−') . $moneda($movimiento['importe']);
            $filasHtml .= '<tr>'
                . '<td>' . $escapar($tiposMovimiento[$movimiento['tipo']] ?? $movimiento['tipo']) . '</td>'
                . '<td>' . $escapar($movimiento['concepto']) . '</td>'
                . '<td>' . $escapar(date('d/m/Y H:i', strtotime($movimiento['fecha']))) . '</td>'
                . '<td>' . $escapar($movimiento['responsable']) . '</td>'
                . '<td class="numero">' . $escapar($importeMovimiento) . '</td>'
                . '</tr>';
        }
        if ($filasHtml === '') {
            $filasHtml = '<tr><td colspan="5" class="vacio">Sin movimientos manuales.</td></tr>';
        }

        $contenidoHtml = '<table class="datos resumen-corte"><tbody>'
            . '<tr><th>Turno</th><td>' . $escapar(ucfirst((string) $corte['turno'])) . '</td>'
            . '<th>Estado</th><td>' . $escapar(ucfirst((string) $corte['estado'])) . '</td></tr>'
            . '<tr><th>Apertura</th><td>' . $escapar(date('d/m/Y H:i', strtotime($corte['apertura']))) . '</td>'
            . '<th>Cierre</th><td>' . $escapar($corte['cierre'] ? date('d/m/Y H:i', strtotime($corte['cierre'])) : '—') . '</td></tr>'
            . '<tr><th>Cajero de apertura</th><td>' . $escapar($corte['cajero_apertura']) . '</td>'
            . '<th>Empleado de cierre</th><td>' . $escapar($corte['cajero_cierre'] ?? '—') . '</td></tr>'
            . '</tbody></table>'
            . '<h2>Arqueo físico</h2>'
            . '<table class="datos resumen-arqueo"><tbody>' . $filasArqueo . '</tbody></table>'
            . '<h2>Cobros por forma de pago</h2>'
            . '<table class="metricas"><tr>'
            . '<td class="metrica"><span>Efectivo</span><strong>' . $escapar($moneda($corte['total_efectivo'])) . '</strong></td>'
            . '<td class="metrica"><span>Tarjeta</span><strong>' . $escapar($moneda($corte['total_tarjeta'])) . '</strong></td>'
            . '<td class="metrica"><span>Transferencia</span><strong>' . $escapar($moneda($corte['total_transferencia'])) . '</strong></td>'
            . '<td class="metrica"><span>Total cobrado</span><strong>' . $escapar($moneda($corte['total_general'])) . '</strong></td>'
            . '</tr></table>'
            . '<h2>Movimientos registrados</h2>'
            . '<table class="datos"><thead><tr><th>Tipo</th><th>Concepto</th><th>Fecha</th><th>Responsable</th><th class="numero">Importe</th></tr></thead>'
            . '<tbody>' . $filasHtml . '</tbody></table>';

        if (!empty($corte['observaciones'])) {
            $contenidoHtml .= '<p class="nota"><strong>Observaciones:</strong> '
                . nl2br($escapar($corte['observaciones'])) . '</p>';
        }
    } else {
        http_response_code(400);
        exit('El tipo de reporte solicitado no es válido.');
    }
} catch (Throwable $e) {
    error_log('Error al preparar el PDF de corte de caja: ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudo preparar el PDF del corte de caja.');
}

$logoContenido = file_get_contents(__DIR__ . '/../views/img/logo3.svg');
if ($logoContenido === false) {
    error_log('No se pudo leer el logotipo de PetCare para generar el PDF del corte.');
    http_response_code(500);
    exit('No se pudo cargar el logotipo para generar el PDF.');
}
$logoPdf = 'data:image/svg+xml;base64,' . base64_encode($logoContenido);
$tituloSeguro = $escapar($tituloPdf);
$fechaGeneracion = date('d/m/Y H:i');
$htmlPdf = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 36px; }
        body { font-family: DejaVu Sans, sans-serif; color: #243044; font-size: 10px; }
        .encabezado { width: 100%; margin-bottom: 24px; }
        .marca { width: 55%; vertical-align: top; }
        .reporte { width: 45%; text-align: right; vertical-align: top; }
        .logo { display: block; height: 58px; width: auto; margin-bottom: 8px; }
        h1 { color: #176b58; font-size: 22px; margin: 0 0 8px; }
        h2 { color: #176b58; font-size: 13px; margin: 18px 0 8px; }
        p { margin: 4px 0; }
        .datos,         .metricas { border-collapse: collapse; table-layout: fixed; width: 100%; margin-top: 8px; }
        .datos th { background: #6b4817; color: #fff; text-align: left; }
        .datos th, .datos td { border: 1px solid #dce3e9; padding: 7px 6px; }
        .metricas { margin: 10px 0 18px; }
        .metrica { border: 1px solid #dce3e9; padding: 8px 6px; vertical-align: top; }
        .metrica span, .metrica strong { display: block; }
        .metrica span { color: #65758b; font-size: 8px; margin-bottom: 4px; }
        .metrica strong { color: #243044; font-size: 10px; }
        .grafica-pdf { display: block; width: 100%; height: auto; margin: 4px 0 14px; }
        .numero { text-align: right; white-space: nowrap; }
        .resumen-corte th { width: 17%; background: #f2f5f7; color: #243044; }
        .resumen-corte td { width: 33%; }
        .resumen-arqueo { width: 72%; }
        .vacio { color: #65758b; text-align: center; }
        .nota { color: #65758b; font-size: 9px; margin-top: 20px; }
        .pie { color: #65758b; font-size: 8px; margin-top: 24px; text-align: right; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            <td class="marca">
                <img class="logo" src="{$logoPdf}" alt="Logotipo de PetCare">
                <p><strong>Veterinaria PetCare</strong></p>
            </td>
            <td class="reporte">
                <h1>{$tituloSeguro}</h1>
                <p>Documento de control de caja</p>
                <p>Generado: {$fechaGeneracion}</p>
            </td>
        </tr>
    </table>
    {$contenidoHtml}
    <p class="pie">Documento generado desde el sistema PetCare.</p>
</body>
</html>
HTML;

if (isset($_GET['pdf']) || isset($_GET['download'])) {
    $opciones = new Options();
    $opciones->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml($htmlPdf, 'UTF-8');
    $dompdf->setPaper('A4', $orientacion);
    $dompdf->render();
    $dompdf->stream($nombreArchivo, ['Attachment' => isset($_GET['download'])]);
    exit;
}

$tituloPagina = htmlspecialchars('Vista previa · ' . $tituloPdf, ENT_QUOTES, 'UTF-8');
$urlPdf = 'pdf_corte_caja.php?' . $consultaPdf;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $tituloPagina ?> - PetCare</title>
    <style>
        * { box-sizing: border-box; }
        body { background: #eef2f5; color: #243044; font-family: Arial, sans-serif; margin: 0; }
        .barra { align-items: center; background: #fff; box-shadow: 0 2px 8px #2430441a; display: flex; gap: 12px; justify-content: space-between; padding: 14px 24px; }
        .titulo { font-size: 18px; font-weight: 700; }
        .boton { background: #176b58; border: 0; border-radius: 5px; color: #fff; cursor: pointer; display: inline-block; font-size: 14px; font-weight: 600; padding: 11px 16px; text-decoration: none; }
        .marco { height: calc(100vh - 68px); padding: 18px; }
        iframe { background: #fff; border: 0; box-shadow: 0 3px 14px #24304426; height: 100%; width: 100%; }
        @media (max-width: 600px) {
            .barra { align-items: flex-start; flex-direction: column; padding: 12px; }
            .marco { height: calc(100vh - 112px); padding: 10px; }
        }
    </style>
</head>
<body>
    <header class="barra">
        <div class="titulo"><?= $tituloPagina ?></div>
        <a class="boton" href="<?= htmlspecialchars($urlPdf . '&download=1', ENT_QUOTES, 'UTF-8') ?>">Descargar PDF</a>
    </header>
    <main class="marco">
        <iframe src="<?= htmlspecialchars($urlPdf . '&pdf=1', ENT_QUOTES, 'UTF-8') ?>" title="Vista previa del PDF"></iframe>
    </main>
</body>
</html>
