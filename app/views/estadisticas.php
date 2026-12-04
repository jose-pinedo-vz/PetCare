<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario'])) {
    header('Location: ../views/login.php');
    exit();
}

$rolSesion = strtolower(trim((string)($_SESSION['rol'] ?? '')));
if (!in_array($rolSesion, ['admin', 'gerente'], true)) {
    header('Location: inicio.php');
    exit();
}

require_once __DIR__ . '/../controllers/estadisticas.php';
$servicioMasSolicitado = $datosEstadisticas['servicios_mas_solicitados'][0] ?? null;
$formatearDinero = static function ($importe): string {
    return '$' . number_format((float)$importe, 2);
};
$renderGrafica = static function (string $id, string $titulo, array $datos, bool $esDinero = false) use ($formatearDinero): string {
    if (!$datos) {
        return '<div class="estadisticas-grafica"><p class="estadisticas-grafica-vacia">No hay datos para mostrar.</p></div>';
    }

    $colores = ['#493117', '#a9875b', '#829b94', '#c67a5b', '#98a76f', '#7d8ca3', '#bd8d9d', '#a49a72'];
    $maximo = max(array_map(static fn ($fila): float => max(0.0, (float)$fila['valor']), $datos));
    $total = array_sum(array_map(static fn ($fila): float => max(0.0, (float)$fila['valor']), $datos));
    $filasBarras = '';
    $elementosLeyenda = '';
    $segmentos = [];
    $inicio = 0.0;

    foreach ($datos as $indice => $fila) {
        $nombre = htmlspecialchars((string)$fila['nombre'], ENT_QUOTES, 'UTF-8');
        $valor = max(0.0, (float)$fila['valor']);
        $color = $colores[$indice % count($colores)];
        $ancho = $maximo > 0 ? min(100.0, ($valor / $maximo) * 100) : 0.0;
        $valorTexto = $esDinero ? $formatearDinero($valor) : number_format($valor);
        $porcentaje = $total > 0 ? ($valor / $total) * 100 : 0;
        $fin = $inicio + $porcentaje;
        $segmentos[] = "{$color} {$inicio}% {$fin}%";
        $inicio = $fin;

        $filasBarras .= '<div class="estadisticas-barra-fila"><span class="estadisticas-barra-etiqueta" title="' . $nombre . '">' . $nombre . '</span>'
            . '<span class="estadisticas-barra-fondo"><i style="width:' . number_format($ancho, 2, '.', '') . '%;background:' . $color . '"></i></span>'
            . '<strong>' . $valorTexto . '</strong></div>';
        $elementosLeyenda .= '<li><span class="estadisticas-punto" style="background:' . $color . '"></span>'
            . '<span>' . $nombre . '</span><strong>' . $valorTexto . '</strong></li>';
    }

    $gradiente = $total > 0
        ? 'conic-gradient(' . implode(', ', $segmentos) . ')'
        : 'conic-gradient(#dcd3c7 0 100%)';
    $totalTexto = $esDinero ? $formatearDinero($total) : number_format($total);

    return '<div class="estadisticas-grafica" data-grafica-grupo="' . $id . '">'
        . '<div class="estadisticas-grafica-encabezado"><h4>' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '</h4>'
        . '<div class="estadisticas-grafica-selector" role="group" aria-label="Formato de la gráfica">'
        . '<button type="button" class="activa" data-grafica-vista="barras" aria-pressed="true">Barras</button>'
        . '<button type="button" data-grafica-vista="pastel" aria-pressed="false">Pastel</button></div></div>'
        . '<div class="estadisticas-barras" data-grafica-panel="barras" role="list">' . $filasBarras . '</div>'
        . '<div class="estadisticas-pastel" data-grafica-panel="pastel" role="img" aria-label="' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '" hidden>'
        . '<div class="estadisticas-dona" style="background:' . $gradiente . '"><div><strong>' . $totalTexto . '</strong><span>Total</span></div></div>'
        . '<ul class="estadisticas-leyenda">' . $elementosLeyenda . '</ul></div></div>';
};
$datosGraficaServicios = array_map(
    static fn ($fila): array => ['nombre' => $fila['nombre'], 'valor' => (float)$fila['solicitadas']],
    $datosEstadisticas['servicios_mas_solicitados'] ?? []
);
$datosGraficaIngresos = array_map(
    static fn ($fila): array => ['nombre' => $fila['nombre'], 'valor' => (float)$fila['ingresos']],
    $datosEstadisticas['ingresos_por_servicio'] ?? []
);
$datosGraficaEspecies = array_map(
    static fn ($fila): array => ['nombre' => $fila['especie'] ?? 'Sin especificar', 'valor' => (float)$fila['mascotas']],
    $datosEstadisticas['especies_mascotas'] ?? []
);
$datosGraficaRazas = array_map(
    static fn ($fila): array => ['nombre' => ($fila['especie'] ?? 'Sin especificar') . ' · ' . $fila['raza'], 'valor' => (float)$fila['mascotas']],
    $datosEstadisticas['razas_mascotas'] ?? []
);
$datosGraficaClientes = array_map(
    static fn ($fila): array => ['nombre' => $fila['rango'], 'valor' => (float)$fila['clientes']],
    $datosEstadisticas['mascotas_por_cliente'] ?? []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veterinaria PetCare - Estadísticas</title>
    <link rel="stylesheet" href="css/estilos_base_v2.css">
    <link rel="stylesheet" href="css/estadisticas.css">
</head>
<body>
    <div class="layout">
        <?php $paginaActiva = 'estadisticas'; include __DIR__ . '/layout/sidebar.php'; ?>

        <main class="estadisticas">
            <div class="migaja">Panel principal / Estadísticas</div>
            <div class="encabezado-pagina estadisticas-encabezado">
                <div>
                    <span class="estadisticas-kicker">Análisis del negocio</span>
                    <h1>Estadísticas</h1>
                    <p>Consulta tendencias de servicios y mascotas de clientes.</p>
                </div>
                <div class="estadisticas-acciones">
                    <a class="btn estadisticas-enlace-pdf" href="../controllers/pdf_estadisticas.php" target="_blank" rel="noopener">Ver / imprimir PDF</a>
                    <a class="btn-secundario estadisticas-enlace-caja" href="corte_caja.php">Consultar dinero en Corte de caja</a>
                </div>
            </div>

            <?php if ($errorEstadisticas !== ''): ?>
                <div class="msg-error" role="alert"><?= htmlspecialchars($errorEstadisticas) ?></div>
            <?php else: ?>
                <nav class="estadisticas-navegacion" aria-label="Secciones de estadísticas">
                    <a href="#servicios">Servicios</a>
                    <a href="#mascotas-clientes">Mascotas de clientes</a>
                </nav>

                <div class="estadisticas-aviso" role="status">
                    <span class="estadisticas-aviso-icono" aria-hidden="true">i</span>
                    <p>Datos acumulados de la base de datos. Se cuentan las mascotas activas de clientes.</p>
                </div>

                <section class="estadisticas-kpis" aria-label="Indicadores principales">
                    <article class="estadisticas-kpi">
                        <span class="estadisticas-kpi-etiqueta">Citas atendidas</span>
                        <strong><?= number_format($datosEstadisticas['citas']['atendidas']) ?></strong>
                        <span class="estadisticas-kpi-nota">De <?= number_format($datosEstadisticas['citas']['total']) ?> citas registradas</span>
                    </article>
                    <article class="estadisticas-kpi">
                        <span class="estadisticas-kpi-etiqueta">Servicio más solicitado</span>
                        <strong class="estadisticas-kpi-texto"><?= htmlspecialchars($servicioMasSolicitado['nombre'] ?? 'Sin registros') ?></strong>
                        <span class="estadisticas-kpi-nota"><?= $servicioMasSolicitado ? number_format((int)$servicioMasSolicitado['solicitadas']) . ' citas' : 'No hay citas registradas' ?></span>
                    </article>
                    <article class="estadisticas-kpi">
                        <span class="estadisticas-kpi-etiqueta">Mascotas registradas</span>
                        <strong><?= number_format($datosEstadisticas['total_mascotas']) ?></strong>
                        <span class="estadisticas-kpi-nota">Activas y vinculadas a clientes</span>
                    </article>
                </section>

                <section class="estadisticas-seccion" id="servicios" aria-labelledby="titulo-servicios">
                    <div class="estadisticas-seccion-encabezado">
                        <div>
                            <span class="estadisticas-numero-seccion">01</span>
                            <h2 id="titulo-servicios">Servicios</h2>
                            <p>Solicitudes, citas atendidas e ingresos cobrados por servicio.</p>
                        </div>
                    </div>
                    <div class="estadisticas-grid estadisticas-grid-dos">
                        <article class="estadisticas-panel">
                            <h3>Servicios más solicitados</h3>
                            <p class="estadisticas-panel-descripcion">Citas registradas por servicio, incluidas las canceladas.</p>
                            <?= $renderGrafica('servicios-solicitados', 'Solicitudes por servicio', $datosGraficaServicios) ?>
                            <div class="tabla-envoltura">
                                <table>
                                    <thead><tr><th>Servicio</th><th>Solicitadas</th><th>Atendidas</th><th>Canceladas</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($datosEstadisticas['servicios_mas_solicitados'] as $servicio): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($servicio['nombre']) ?></td>
                                                <td><?= number_format((int)$servicio['solicitadas']) ?></td>
                                                <td><?= number_format((int)$servicio['atendidas']) ?></td>
                                                <td><?= number_format((int)$servicio['canceladas']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$datosEstadisticas['servicios_mas_solicitados']): ?>
                                            <tr><td colspan="4">No hay servicios registrados.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <h4 class="estadisticas-subtitulo">Menos solicitados</h4>
                            <div class="tabla-envoltura">
                                <table>
                                    <thead><tr><th>Servicio</th><th>Solicitadas</th><th>Atendidas</th><th>Canceladas</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($datosEstadisticas['servicios_menos_solicitados'] as $servicio): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($servicio['nombre']) ?></td>
                                                <td><?= number_format((int)$servicio['solicitadas']) ?></td>
                                                <td><?= number_format((int)$servicio['atendidas']) ?></td>
                                                <td><?= number_format((int)$servicio['canceladas']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$datosEstadisticas['servicios_menos_solicitados']): ?>
                                            <tr><td colspan="4">No hay servicios registrados.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                        <article class="estadisticas-panel">
                            <h3>Ingresos cobrados por servicio</h3>
                            <p class="estadisticas-panel-descripcion">Suma de pagos no devueltos registrados para citas.</p>
                            <?php if (!$datosEstadisticas['ingresos_disponibles']): ?>
                                <div class="estadisticas-aviso-detalle" role="status"><?= htmlspecialchars($datosEstadisticas['ingresos_aviso']) ?></div>
                            <?php else: ?>
                                <?= $renderGrafica('ingresos-servicio', 'Ingresos por servicio', $datosGraficaIngresos, true) ?>
                                <?php if ($datosEstadisticas['ingresos_aviso'] !== ''): ?>
                                    <div class="estadisticas-aviso-detalle" role="status"><?= htmlspecialchars($datosEstadisticas['ingresos_aviso']) ?></div>
                                <?php endif; ?>
                                <div class="tabla-envoltura">
                                    <table>
                                        <thead><tr><th>Servicio</th><th>Ingresos</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($datosEstadisticas['ingresos_por_servicio'] as $servicio): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($servicio['nombre']) ?></td>
                                                    <td><?= htmlspecialchars($formatearDinero($servicio['ingresos'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if (!$datosEstadisticas['ingresos_por_servicio']): ?>
                                                <tr><td colspan="2">No hay servicios registrados.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                            <p class="estadisticas-nota-historico">Los totales generales y cierres de caja siguen en <a href="corte_caja.php">Corte de caja</a>.</p>
                        </article>
                    </div>
                </section>

                <section class="estadisticas-seccion" id="mascotas-clientes" aria-labelledby="titulo-mascotas">
                    <div class="estadisticas-seccion-encabezado">
                        <div>
                            <span class="estadisticas-numero-seccion">02</span>
                            <h2 id="titulo-mascotas">Mascotas de clientes</h2>
                            <p>Distribución de mascotas actualmente activas y vinculadas a clientes.</p>
                        </div>
                    </div>
                    <div class="estadisticas-grid estadisticas-grid-tres">
                        <article class="estadisticas-panel">
                            <h3>Especies más comunes</h3>
                            <p class="estadisticas-panel-descripcion">Mascotas y clientes por especie.</p>
                            <?= $renderGrafica('mascotas-especie', 'Mascotas por especie', $datosGraficaEspecies) ?>
                            <div class="tabla-envoltura">
                                <table>
                                    <thead><tr><th>Especie</th><th>Mascotas</th><th>Clientes</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($datosEstadisticas['especies_mascotas'] as $fila): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($fila['especie'] ?? 'Sin especificar') ?></td>
                                                <td><?= number_format((int)$fila['mascotas']) ?></td>
                                                <td><?= number_format((int)$fila['clientes']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$datosEstadisticas['especies_mascotas']): ?>
                                            <tr><td colspan="3">No hay mascotas registradas.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                        <article class="estadisticas-panel">
                            <h3>Razas más comunes</h3>
                            <p class="estadisticas-panel-descripcion">Conteo agrupado por especie y raza.</p>
                            <?= $renderGrafica('mascotas-raza', 'Mascotas por especie y raza', $datosGraficaRazas) ?>
                            <div class="tabla-envoltura">
                                <table>
                                    <thead><tr><th>Especie</th><th>Raza</th><th>Mascotas</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($datosEstadisticas['razas_mascotas'] as $fila): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($fila['especie'] ?? 'Sin especificar') ?></td>
                                                <td><?= htmlspecialchars($fila['raza']) ?></td>
                                                <td><?= number_format((int)$fila['mascotas']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$datosEstadisticas['razas_mascotas']): ?>
                                            <tr><td colspan="3">No hay mascotas registradas.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                        <article class="estadisticas-panel">
                            <h3>Mascotas por cliente</h3>
                            <p class="estadisticas-panel-descripcion">Clientes activos agrupados por cantidad de mascotas.</p>
                            <?= $renderGrafica('mascotas-cliente', 'Clientes por cantidad de mascotas', $datosGraficaClientes) ?>
                            <div class="tabla-envoltura">
                                <table>
                                    <thead><tr><th>Mascotas activas</th><th>Clientes</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($datosEstadisticas['mascotas_por_cliente'] as $fila): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($fila['rango']) ?></td>
                                                <td><?= number_format((int)$fila['clientes']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$datosEstadisticas['mascotas_por_cliente']): ?>
                                            <tr><td colspan="2">No hay clientes activos registrados.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    </div>
                </section>

            <?php endif; ?>
        </main>
    </div>

    <script src="js/estadisticas.js"></script>
    <footer>
        <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
    </footer>
</body>
</html>
