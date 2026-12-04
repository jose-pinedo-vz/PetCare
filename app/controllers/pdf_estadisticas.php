<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['usuario'])) {
    http_response_code(403);
    exit('Inicia sesión para consultar el PDF de estadísticas.');
}

$rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
$puesto = strtolower(trim((string)($_SESSION['puesto_empleado'] ?? '')));
if ($rol !== 'admin' || $puesto !== 'gerente') {
    http_response_code(403);
    exit('No tienes permiso para consultar estas estadísticas.');
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../models/Estadisticas.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$datos = Estadisticas::obtenerResumen(ConexionDB::obtenerConexion());
$escapar = static fn ($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
$moneda = static fn ($valor): string => '$' . number_format((float)$valor, 2, '.', ',');
$series = static function (array $filas, string $campoNombre, string $campoValor, bool $usarEspecie = false): array {
    $resultado = [];
    foreach ($filas as $fila) {
        $nombre = $usarEspecie
            ? (string)($fila['especie'] ?? 'Sin especificar') . ' · ' . (string)$fila['raza']
            : (string)($fila[$campoNombre] ?? 'Sin especificar');
        $resultado[] = ['nombre' => $nombre, 'valor' => (float)($fila[$campoValor] ?? 0)];
    }

    return $resultado;
};
$renderGrafica = static function (array $items, string $descripcion, bool $esDinero = false) use ($escapar, $moneda): string {
    if (!$items) {
        return '<p class="nota">No hay datos para mostrar en esta gráfica.</p>';
    }

    $maximo = 1.0;
    foreach ($items as $item) {
        $maximo = max($maximo, (float)$item['valor']);
    }
    $alto = count($items) * 38 + 12;
    $finalEje = $alto - 4;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="760" height="' . $alto
        . '" viewBox="0 0 760 ' . $alto . '" role="img">';
    $svg .= '<line x1="210" y1="6" x2="210" y2="' . $finalEje . '" stroke="#dce3e9" stroke-width="1"/>';

    foreach ($items as $indice => $item) {
        $nombre = (string)$item['nombre'];
        $caracteres = preg_split('//u', $nombre, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($caracteres) && count($caracteres) > 27) {
            $nombre = implode('', array_slice($caracteres, 0, 24)) . '...';
        }

        $valor = max(0.0, (float)$item['valor']);
        $ancho = $valor / $maximo * 390;
        $y = 10 + $indice * 38;
        $yTexto = $y + 14;
        $valorTexto = $esDinero ? $moneda($valor) : number_format($valor, 0, '.', ',');
        $svg .= '<text x="8" y="' . $yTexto . '" fill="#493117" font-family="DejaVu Sans, sans-serif" font-size="11">'
            . htmlspecialchars($nombre, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</text>';
        $svg .= '<rect x="220" y="' . $y . '" width="390" height="19" rx="3" fill="#f1ece5"/>';
        $svg .= '<rect x="220" y="' . $y . '" width="' . number_format($ancho, 2, '.', '')
            . '" height="19" rx="3" fill="#a9875b"/>';
        $svg .= '<text x="625" y="' . $yTexto . '" fill="#493117" font-family="DejaVu Sans, sans-serif" font-size="10">'
            . htmlspecialchars($valorTexto, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</text>';
    }

    $svg .= '</svg>';

    return '<img class="grafica" src="data:image/svg+xml;base64,' . base64_encode($svg)
        . '" alt="' . $escapar($descripcion) . '">';
};
$renderTabla = static function (array $encabezados, array $filas, string $mensajeVacio) use ($escapar): string {
    $html = '<table class="datos"><thead><tr>';
    foreach ($encabezados as $encabezado) {
        $html .= '<th>' . $escapar($encabezado) . '</th>';
    }
    $html .= '</tr></thead><tbody>';

    if (!$filas) {
        $html .= '<tr><td class="vacio" colspan="' . count($encabezados) . '">' . $escapar($mensajeVacio) . '</td></tr>';
    } else {
        foreach ($filas as $fila) {
            $html .= '<tr>';
            foreach ($fila as $valor) {
                $html .= '<td>' . $escapar($valor) . '</td>';
            }
            $html .= '</tr>';
        }
    }

    return $html . '</tbody></table>';
};

$graficas = [
    'servicios' => $series($datos['servicios_mas_solicitados'], 'nombre', 'solicitadas'),
    'ingresos' => $series($datos['ingresos_por_servicio'], 'nombre', 'ingresos'),
    'especies' => $series($datos['especies_mascotas'], 'especie', 'mascotas'),
    'razas' => $series($datos['razas_mascotas'], 'raza', 'mascotas', true),
    'clientes' => $series($datos['mascotas_por_cliente'], 'rango', 'clientes'),
];
$citas = $datos['citas'];
$servicioMasSolicitado = $datos['servicios_mas_solicitados'][0] ?? null;
$metricas = [
    ['Citas registradas', number_format((int)$citas['total'])],
    ['Citas atendidas', number_format((int)$citas['atendidas'])],
    ['Servicio más solicitado', $servicioMasSolicitado['nombre'] ?? 'Sin registros'],
    ['Mascotas registradas', number_format((int)$datos['total_mascotas'])],
];
$contenido = '<table class="metricas"><tr>';
foreach ($metricas as [$etiqueta, $valor]) {
    $contenido .= '<td><span>' . $escapar($etiqueta) . '</span><strong>' . $escapar($valor) . '</strong></td>';
}
$contenido .= '</tr></table>';

$contenido .= '<h2>Servicios</h2><h3>Servicios más solicitados</h3>'
    . $renderGrafica($graficas['servicios'], 'Solicitudes por servicio')
    . $renderTabla(
        ['Servicio', 'Solicitadas', 'Atendidas', 'Canceladas'],
        array_map(static fn ($fila): array => [
            $fila['nombre'],
            number_format((int)$fila['solicitadas']),
            number_format((int)$fila['atendidas']),
            number_format((int)$fila['canceladas']),
        ], $datos['servicios_mas_solicitados']),
        'No hay servicios registrados.'
    )
    . '<h3>Servicios menos solicitados</h3>'
    . $renderTabla(
        ['Servicio', 'Solicitadas', 'Atendidas', 'Canceladas'],
        array_map(static fn ($fila): array => [
            $fila['nombre'],
            number_format((int)$fila['solicitadas']),
            number_format((int)$fila['atendidas']),
            number_format((int)$fila['canceladas']),
        ], $datos['servicios_menos_solicitados']),
        'No hay servicios registrados.'
    )
    . '<h3>Ingresos cobrados por servicio</h3>';

if ($datos['ingresos_disponibles']) {
    $contenido .= $renderGrafica($graficas['ingresos'], 'Ingresos por servicio', true)
        . $renderTabla(
            ['Servicio', 'Ingresos'],
            array_map(static fn ($fila): array => [$fila['nombre'], $moneda($fila['ingresos'])], $datos['ingresos_por_servicio']),
            'No hay ingresos registrados.'
        );
} else {
    $contenido .= '<p class="nota">' . $escapar($datos['ingresos_aviso']) . '</p>';
}
if ($datos['ingresos_aviso'] !== '' && $datos['ingresos_disponibles']) {
    $contenido .= '<p class="nota">' . $escapar($datos['ingresos_aviso']) . '</p>';
}

$contenido .= '<h2>Mascotas de clientes</h2><h3>Especies más comunes</h3>'
    . $renderGrafica($graficas['especies'], 'Mascotas por especie')
    . $renderTabla(
        ['Especie', 'Mascotas', 'Clientes'],
        array_map(static fn ($fila): array => [
            $fila['especie'] ?? 'Sin especificar',
            number_format((int)$fila['mascotas']),
            number_format((int)$fila['clientes']),
        ], $datos['especies_mascotas']),
        'No hay mascotas registradas.'
    )
    . '<h3>Razas más comunes</h3>'
    . $renderGrafica($graficas['razas'], 'Mascotas por especie y raza')
    . $renderTabla(
        ['Especie', 'Raza', 'Mascotas'],
        array_map(static fn ($fila): array => [
            $fila['especie'] ?? 'Sin especificar',
            $fila['raza'],
            number_format((int)$fila['mascotas']),
        ], $datos['razas_mascotas']),
        'No hay mascotas registradas.'
    )
    . '<h3>Mascotas por cliente</h3>'
    . $renderGrafica($graficas['clientes'], 'Clientes por cantidad de mascotas')
    . $renderTabla(
        ['Mascotas activas', 'Clientes'],
        array_map(static fn ($fila): array => [$fila['rango'], number_format((int)$fila['clientes'])], $datos['mascotas_por_cliente']),
        'No hay clientes activos registrados.'
    );

$fechaGeneracion = date('d/m/Y H:i');
$htmlPdf = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
    @page { margin: 28px 34px; }
    body { color: #493117; font-family: "DejaVu Sans", sans-serif; font-size: 10px; }
    h1 { margin: 0 0 4px; color: #176b58; font-size: 20px; }
    h2 { margin: 20px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #d9c8a9; color: #176b58; font-size: 15px; }
    h3 { margin: 13px 0 6px; color: #493117; font-size: 11px; }
    .encabezado { margin-bottom: 15px; }
    .encabezado p { margin: 0; color: #65758b; font-size: 9px; }
    .metricas { width: 100%; margin: 12px 0; border-collapse: collapse; }
    .metricas td { width: 25%; padding: 9px; border: 1px solid #dce3e9; vertical-align: top; }
    .metricas span, .metricas strong { display: block; }
    .metricas span { margin-bottom: 5px; color: #65758b; font-size: 8px; }
    .metricas strong { font-size: 11px; }
    .datos { width: 100%; margin: 6px 0 12px; border-collapse: collapse; }
    .datos th { background: #6b4817; color: #fff; text-align: left; }
    .datos th, .datos td { padding: 6px; border: 1px solid #dce3e9; }
    .grafica { display: block; width: 100%; height: auto; margin: 6px 0 12px; }
    .vacio { color: #65758b; text-align: center; }
    .nota { color: #65758b; font-size: 9px; }
    tr { page-break-inside: avoid; }
</style></head><body><header class="encabezado"><h1>Estadísticas PetCare</h1>'
    . '<p>Servicios y mascotas de clientes · Generado: ' . $escapar($fechaGeneracion) . '</p></header>'
    . $contenido . '</body></html>';
$nombreArchivo = 'estadisticas-petcare.pdf';

if (isset($_GET['pdf']) || isset($_GET['download'])) {
    $opciones = new Options();
    $opciones->set('defaultFont', 'DejaVu Sans');
    $dompdf = new Dompdf($opciones);
    $dompdf->loadHtml($htmlPdf, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $dompdf->stream($nombreArchivo, ['Attachment' => isset($_GET['download'])]);
    exit;
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vista previa · Estadísticas PetCare</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2f5; color: #243044; font-family: Arial, sans-serif; }
        .barra { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 24px; background: #fff; box-shadow: 0 2px 8px #2430441a; }
        .titulo { font-size: 18px; font-weight: 700; }
        .acciones { display: flex; gap: 8px; }
        .boton { padding: 11px 16px; border: 0; border-radius: 5px; background: #176b58; color: #fff; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .marco { height: calc(100vh - 68px); padding: 18px; }
        iframe { width: 100%; height: 100%; border: 0; background: #fff; box-shadow: 0 3px 14px #24304426; }
        @media (max-width: 600px) {
            .barra { align-items: flex-start; flex-direction: column; padding: 12px; }
            .marco { height: calc(100vh - 112px); padding: 10px; }
        }
    </style>
</head>
<body>
    <header class="barra">
        <div class="titulo">Vista previa · Estadísticas PetCare</div>
        <div class="acciones">
            <button class="boton" type="button" onclick="document.getElementById('vistaPdf').contentWindow.print()">Imprimir</button>
            <a class="boton" href="pdf_estadisticas.php?download=1">Descargar PDF</a>
        </div>
    </header>
    <main class="marco">
        <iframe id="vistaPdf" src="pdf_estadisticas.php?pdf=1" title="Vista previa del PDF de estadísticas"></iframe>
    </main>
</body>
</html>
