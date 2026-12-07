<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header("Location: ../views/login.php");
    exit();
}
$rolSesion = strtolower(trim((string)($_SESSION['rol'] ?? '')));
if (!in_array($rolSesion, ['admin', 'gerente', 'hotelero', 'recepcionista'], true)) {
    header("Location: inicio.php");
    exit();
}

require_once __DIR__ . '/../models/Hotel.php';
require_once __DIR__ . '/../models/Parametros.php';
require_once __DIR__ . '/../models/CorteCaja.php';
// Marcar fallecida paga el seguro desde caja: solo lo ve quien puede operar caja
$puedeOperarCajaSesion = CorteCaja::puedeOperarCaja(ConexionDB::obtenerConexion(), (int)($_SESSION['id_empleado'] ?? 0), $rolSesion);

if (empty($_SESSION['csrf_hotel'])) {
    $_SESSION['csrf_hotel'] = bin2hex(random_bytes(32));
}
// Ya no se pasan solas a adopcion: se hace con un clic desde Detalles hotel
$jaulas = Hotel::obtenerJaulasParaListado();
$reservaciones = Hotel::obtenerReservacionesParaListado();
$errorJaulas = is_array($jaulas) && isset($jaulas['error']);
$errorReservaciones = is_array($reservaciones) && isset($reservaciones['error']);

if ($errorJaulas || !is_array($jaulas)) {
    $mensajeErrorJaulas = is_array($jaulas) && isset($jaulas['error']) ? $jaulas['error'] : 'No fue posible cargar la disponibilidad de jaulas.';
    $jaulas = [];
}
if ($errorReservaciones || !is_array($reservaciones)) {
    $mensajeErrorReservaciones = is_array($reservaciones) && isset($reservaciones['error']) ? $reservaciones['error'] : 'No fue posible cargar las reservaciones.';
    $reservaciones = [];
}

$escapar = static fn($valor) => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

// Detalles hotel: mascotas hospedadas y seguro
$hospedadas = Hotel::obtenerHospedadas();
$errorHospedadas = isset($hospedadas['error']);
if ($errorHospedadas) {
    $mensajeErrorHospedadas = $hospedadas['error'];
    $hospedadas = [];
}
$fichasHotel = Hotel::fichasReservaciones(array_merge(
    array_column($reservaciones, 'id_reservacion'),
    array_column($hospedadas, 'id_reservacion')
));
$seguroMascota = Parametros::seguroMascota();
// El seguro lo ven admin, gerente, hotelero y veterinario; solo admin y gerente lo cambian
$puedeVerSeguro = in_array($rolSesion, ['admin', 'gerente', 'hotelero', 'veterinario'], true);
$puedeCambiarSeguro = in_array($rolSesion, ['admin', 'gerente'], true);
$fechaCorta = static function ($fecha) use ($escapar) {
    $timestamp = $fecha ? strtotime((string) $fecha) : false;
    return $timestamp === false ? '—' : $escapar(date('Y-m-d', $timestamp));
};

$conteoJaulas = [
    'disponible' => 0,
    'ocupado' => 0,
    'mantenimiento' => 0,
];
foreach ($jaulas as &$jaula) {
    $estadoOriginal = strtolower(trim((string) $jaula['estado_actual']));
    if ($estadoOriginal === 'mantenimiento') {
        $jaula['estado_actual'] = 'mantenimiento';
    } elseif ($estadoOriginal === 'ocupado' || !empty($jaula['mascota_actual'])) {
        $jaula['estado_actual'] = 'ocupado';
    } elseif ($estadoOriginal === 'disponible') {
        $jaula['estado_actual'] = 'disponible';
    }

    if (isset($conteoJaulas[$jaula['estado_actual']])) {
        $conteoJaulas[$jaula['estado_actual']]++;
    }
}
unset($jaula);

$estadosReservacion = [
    'por pagar' => 'Por pagar',
    'pagado' => 'Pagado',
    'cancelado' => 'Cancelado',
    'no asistio' => 'No asistio',
    'finalizado' => 'Finalizado',
    //'cancelada' => 'Cancelada',
    //'pendiente cartilla' => 'Pendiente cartilla',
    //'vencida' => 'Vencida',
    'abandonada' => 'Abandonada',
    'fallecida' => 'Fallecida',
    'en jaula' => 'En jaula',
    //'activo' => 'Activo',
    //'inactivo' => 'Inactivo',
    //'pendiente de pago' => 'Pendiente de pago',
    //'confirmada' => 'Confirmada',
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veterinaria PetCare - Hotel de mascotas</title>
    <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
    <style>
        .hotel-tabla-envoltura {
            border: 1px solid var(--border-light);
            border-radius: 10px;
            overflow-x: auto;
            overflow-y: hidden;
        }
        .link-ficha-hotel {
            padding: 0;
            border: 0;
            background: none;
            color: var(--primary-dark);
            font: inherit;
            font-weight: 600;
            text-decoration: underline;
            cursor: pointer;
        }
        .link-ficha-hotel:hover {
            color: var(--primary);
        }
        .ficha-hotel-dialog {
            width: min(720px, calc(100% - 32px));
            max-height: 92vh;
            overflow: hidden;
        }
        .ficha-hotel-contenido {
            max-height: calc(92vh - 150px);
            overflow-y: auto;
        }
        .ficha-hotel-cabecera {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 14px;
        }
        .ficha-hotel-cabecera img {
            width: 90px;
            height: 90px;
            border-radius: 8px;
            object-fit: cover;
            border: 1px solid var(--border-light);
        }
        .ficha-hotel-cabecera h3 {
            margin: 0 0 4px;
            font-size: 20px;
        }
        .ficha-hotel-cabecera p {
            margin: 0;
            color: var(--texto-suave);
        }
        .ficha-hotel-seccion {
            margin-top: 14px;
            padding: 12px 14px;
            border: 1px solid var(--border-light);
            border-radius: 8px;
            background: #fffaf0;
        }
        .ficha-hotel-seccion h4 {
            margin: 0 0 8px;
            font-size: 15px;
        }
        .ficha-hotel-seccion--destacada {
            border-color: var(--primary-dark);
            background: #fff3d6;
        }
        .ficha-hotel-datos {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 8px 16px;
            margin: 0;
        }
        .ficha-hotel-datos div {
            margin: 0;
        }
        .ficha-hotel-datos dt {
            font-size: 12px;
            color: var(--texto-suave);
        }
        .ficha-hotel-datos dd {
            margin: 2px 0 0;
            font-weight: 600;
            white-space: pre-line;
        }
        .ficha-hotel-vacunas {
            margin: 0;
            padding-left: 18px;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php $paginaActiva = 'hotel'; include __DIR__ . '/layout/sidebar.php'; ?>

        <main>
            <div class="migaja">Gestión de hotel /</div>
            <div class="encabezado-pagina">
                <h1>Hotel de mascotas</h1>
            </div>
            <?php if (!empty($_SESSION['exito_hotel'])): ?>
                <div class="msg-success" role="status"><?= htmlspecialchars((string)$_SESSION['exito_hotel'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php unset($_SESSION['exito_hotel']); ?>
            <?php endif; ?>
            <div class="msg-success" role="status" id="avisoHotel" hidden></div>
            <nav class="inventario-pestanas" aria-label="Secciones del hotel">
                <a href="#hotel" class="activa" id="pestanaHotel" aria-controls="panel-hotel" aria-current="page">1. Hotel</a>
                <a href="#detalles" id="pestanaDetalles" aria-controls="panel-detalles">2. Detalles hotel</a>
            </nav>
            <section id="panel-hotel" aria-labelledby="pestanaHotel">
            <div class="tarjeta">
                <div class="barra-acciones-busqueda">
                    <h2>Disponibilidad de jaulas</h2>
                    <div class="barra-acciones">
                        <a class="btn" href="reservacion_hotel.php">+ Nueva reservación</a>
                    </div>
                </div>
                <p id="mensaje-acciones-hotel" role="alert" hidden></p>

                <div class="inventario-resumen">
                    <div class="inventario-tarjeta">
                        <h3>Disponibles</h3>
                        <p><?= $conteoJaulas['disponible'] ?></p>
                    </div>
                    <div class="inventario-tarjeta">
                        <h3>Ocupadas</h3>
                        <p><?= $conteoJaulas['ocupado'] ?></p>
                    </div>
                    <div class="inventario-tarjeta">
                        <h3>En mantenimiento</h3>
                        <p><?= $conteoJaulas['mantenimiento'] ?></p>
                    </div>
                </div>

                <div class="inventario-tarjeta">
                    <h3>Total de jaulas</h3>
                    <p><?= count($jaulas) ?></p>
                </div>
                <br>
                <div class="barra-acciones">
                        <button class="btn" type="button" id="btn-abrir-modal-jaula">+ Agregar jaula</button>
                    </div>
                <?php if ($errorJaulas): ?>
                    <p class="msg-error" role="alert"><?= $escapar($mensajeErrorJaulas) ?></p>
                <?php elseif (!$jaulas): ?>
                    <p class="vacio">No hay jaulas registradas.</p>
                <?php else: ?>
                    <div class="hotel-tabla-envoltura">
                        <table>
                            <thead>
                                <tr>
                                    <th>Jaula</th>
                                    <th>Tamaño</th>
                                    <th>Estado</th>
                                    <th>Mascota actual</th>
                                    <th>Libre a partir de</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($jaulas as $jaula):
                                    $estado = $jaula['estado_actual'];
                                    $textoEstado = [
                                        'disponible' => 'Disponible',
                                        'ocupado' => !empty($jaula['en_jaula']) ? 'Ocupada' : 'Reservada',
                                        'mantenimiento' => 'Mantenimiento',
                                    ][$estado] ?? ucfirst($estado);
                                    $claseEstado = $estado === 'disponible'
                                        ? 'pagada'
                                        : ($estado === 'mantenimiento' ? 'cancelada' : 'pendiente');
                                    $libreDesde = $estado === 'disponible'
                                        ? 'Ahora'
                                        : ($estado === 'ocupado'
                                            ? (!empty($jaula['libre_a_partir']) ? $fechaCorta($jaula['libre_a_partir']) : 'Sin fecha')
                                            : 'Sin fecha');
                                    if ($estado === 'ocupado' && !empty($jaula['libre_a_partir'])) {
                                        $fechaLibre = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $jaula['libre_a_partir'], 0, 10));
                                        if ($fechaLibre !== false) {
                                            $hoy = new DateTimeImmutable('today');
                                            $diasRestantes = (int) $hoy->diff($fechaLibre)->format('%r%a');
                                            if ($diasRestantes >= 0) {
                                                $libreDesde .= ' (' . $diasRestantes . ' ' . ($diasRestantes === 1 ? 'día' : 'días') . ')';
                                            }
                                        }
                                    }
                                ?>
                                    <tr>
                                        <td><?= $escapar('J-' . $jaula['id']) ?></td>
                                        <td><?= $escapar(ucfirst((string) $jaula['tamano'])) ?></td>
                                        <td><span class="historial-estado <?= $claseEstado ?>"><?= $escapar($textoEstado) ?></span></td>
                                        <td><?= $escapar($jaula['mascota_actual'] ?: '—') ?></td>
                                        <td><?= $libreDesde ?></td>
                                        <td class="acciones">
                                            <?php if ($estado === 'disponible'): ?>
                                                <button type="button" class="btn btn-chico" data-hotel-accion="jaula_mantenimiento" data-id="<?= (int) $jaula['id'] ?>">Enviar a mantenimiento</button>
                                                <button type="button" class="btn btn-eliminar btn-chico" data-hotel-accion="jaula_eliminar" data-id="<?= (int) $jaula['id'] ?>">Eliminar</button>
                                            <?php elseif ($estado === 'mantenimiento'): ?>
                                                <button type="button" class="btn btn-chico" data-hotel-accion="jaula_disponible" data-id="<?= (int) $jaula['id'] ?>">Marcar disponible</button>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <section style="margin-top: 24px;" aria-labelledby="titulo-reservaciones">
                    <h2 id="titulo-reservaciones">Reservaciones</h2>

                    <div class="inventario-pedidos-toolbar">
                        <label class="visualmente-oculto" for="buscar-reservacion">Buscar por cliente o mascota</label>
                        <input
                            id="buscar-reservacion"
                            class="campo buscador-inteligente"
                            type="search"
                            placeholder="Buscar por cliente o mascota..."
                        >
                        <label class="visualmente-oculto" for="filtro-fecha-reservacion">Filtrar por fecha de entrada</label>
                        <input
                            id="filtro-fecha-reservacion"
                            class="campo pedidos-filtro-estado"
                            type="date"
                            aria-label="Fecha de entrada"
                        >
                        <label class="visualmente-oculto" for="filtro-estado-reservacion">Filtrar por estado</label>
                        <select id="filtro-estado-reservacion" class="campo pedidos-filtro-estado">
                            <option value="">Todos los estados</option>
                            <?php foreach ($estadosReservacion as $valor => $etiqueta): ?>
                                <option value="<?= $escapar($valor) ?>"><?= $escapar($etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($errorReservaciones): ?>
                        <p class="msg-error" role="alert"><?= $escapar($mensajeErrorReservaciones) ?></p>
                    <?php else: ?>
                        <div class="tabla-envoltura reservaciones-tabla">
                            <table id="tabla-reservaciones">
                                <thead>
                                    <tr>
                                        <th>Folio</th>
                                        <th>Cliente</th>
                                        <th>Mascota</th>
                                        <th>Jaula</th>
                                        <th>Entrada</th>
                                        <th>Salida</th>
                                        <th>Noches</th>
                                        <th>Saldo</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($reservaciones as $reservacion):
                                        $estado = strtolower(trim((string) $reservacion['estado']));
                                        $textoEstado = $estadosReservacion[$estado] ?? ucfirst($estado);
                                        $claseEstado = $estado === 'pagado' || $estado === 'finalizado'
                                            ? 'pagada'
                                            : (in_array($estado, ['cancelado', 'cancelada', 'no asistio', 'inactivo', 'vencida', 'abandonada', 'fallecida'], true)
                                                ? 'cancelada'
                                                : 'pendiente');
                                        $estadosAbiertos = ['por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula'];
                                        $fechaSalidaISO = substr((string) $reservacion['fecha_salida'], 0, 10);
                                        $puedeFinalizar = $estado === 'en jaula'
                                            && $fechaSalidaISO !== ''
                                            && $fechaSalidaISO <= date('Y-m-d');
                                        // Ya llego la mascota: se puede marcar en jaula desde su fecha de entrada
                                        $puedeRecibir = $estado !== 'en jaula'
                                            && substr((string) $reservacion['fecha_entrada'], 0, 10) <= date('Y-m-d');
                                    ?>
                                        <tr
                                            data-reservacion
                                            data-id-reservacion="<?= (int) $reservacion['id_reservacion'] ?>"
                                            data-estado="<?= $escapar($estado) ?>"
                                            data-fecha-entrada="<?= $fechaCorta($reservacion['fecha_entrada']) ?>"
                                        >
                                            <td><?= $escapar('HT-' . $reservacion['id_reservacion']) ?></td>
                                            <td><?= $escapar($reservacion['cliente']) ?></td>
                                            <td><button type="button" class="link-ficha-hotel" data-ficha-hotel="<?= (int) $reservacion['id_reservacion'] ?>"><?= $escapar($reservacion['mascota']) ?></button></td>
                                            <td>
                                                <?= $escapar('J-' . $reservacion['id_jaula']) ?>
                                                <?php if (!empty($reservacion['tamano_jaula'])): ?>
                                                    · <?= $escapar(ucfirst((string) $reservacion['tamano_jaula'])) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= $fechaCorta($reservacion['fecha_entrada']) ?></td>
                                            <td><?= $fechaCorta($reservacion['fecha_salida']) ?></td>
                                            <td><?= $escapar($reservacion['num_noches'] ?? '—') ?></td>
                                            <td>$<?= number_format((float) $reservacion['saldo'], 2) ?></td>
                                            <td><span class="historial-estado <?= $claseEstado ?>"><?= $escapar($textoEstado) ?></span></td>
                                            <td class="acciones">
                                                <?php if (in_array($estado, $estadosAbiertos, true)): ?>
                                                    <?php if ($puedeRecibir): ?>
                                                        <button type="button" class="btn btn-chico" data-hotel-accion="reservacion_en_jaula" data-id="<?= (int) $reservacion['id_reservacion'] ?>">Llegó (en jaula)</button>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-secundario btn-chico" data-hotel-accion="reservacion_cancelar" data-id="<?= (int) $reservacion['id_reservacion'] ?>">Cancelar</button>
                                                    <?php if ($estado !== 'en jaula' && substr((string) $reservacion['fecha_entrada'], 0, 10) <= date('Y-m-d')): ?>
                                                        <button type="button" class="btn btn-secundario btn-chico" data-hotel-accion="reservacion_no_asistio" data-id="<?= (int) $reservacion['id_reservacion'] ?>">No asistió</button>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($puedeFinalizar): ?>
                                                        <button type="button" class="btn btn-chico" data-hotel-accion="reservacion_finalizar" data-id="<?= (int) $reservacion['id_reservacion'] ?>">Finalizar</button>
                                                    <?php endif; ?>
                                                    <?php if (substr((string) $reservacion['fecha_entrada'], 0, 10) <= date('Y-m-d')): ?>
                                                        <button type="button" class="btn btn-chico" data-hotel-extender data-id="<?= (int) $reservacion['id_reservacion'] ?>">Extender días</button>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p id="sin-reservaciones" class="vacio" <?= $reservaciones ? 'hidden' : '' ?>>
                            <?= $reservaciones ? 'No se encontró ninguna reservación con eso.' : 'No hay reservaciones registradas.' ?>
                        </p>
                    <?php endif; ?>
                </section>
            </div>
            </section>

            <section id="panel-detalles" aria-labelledby="pestanaDetalles" hidden>
                <div class="tarjeta">
                    <div class="barra-acciones-busqueda">
                        <h2>Detalles hotel</h2>
                    </div>
                    <p>Mascotas que están hospedadas ahora. Cuando la estadía está por vencer o ya venció, envía el aviso al dueño.
                        Si pasan más de <?= (int) Hotel::DIAS_ABANDONO ?> días después de su salida y el dueño no respondió, se puede pasar a Adopción y venta.</p>

                    <p id="mensaje-detalles-hotel" role="alert" hidden></p>

                    <?php if ($errorHospedadas): ?>
                        <p class="msg-error" role="alert"><?= $escapar($mensajeErrorHospedadas) ?></p>
                    <?php elseif (!$hospedadas): ?>
                        <p class="vacio">No hay mascotas hospedadas en este momento.</p>
                    <?php else: ?>
                        <div class="tabla-envoltura">
                            <table id="tabla-detalles-hotel">
                                <thead>
                                    <tr>
                                        <th>Folio</th>
                                        <th>Mascota</th>
                                        <th>Dueño</th>
                                        <th>Entrada</th>
                                        <th>Salida</th>
                                        <th>Días que lleva</th>
                                        <th>Días que faltan</th>
                                        <?php if ($puedeVerSeguro): ?><th>Seguro</th><?php endif; ?>
                                        <th>Aviso</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($hospedadas as $h):
                                        $hoy = new DateTimeImmutable('today');
                                        $entrada = new DateTimeImmutable(substr((string) $h['fecha_entrada'], 0, 10));
                                        $salida = new DateTimeImmutable(substr((string) $h['fecha_salida'], 0, 10));
                                        $diasLleva = max((int) $entrada->diff($hoy)->format('%r%a'), 0);
                                        $diasFaltan = (int) $hoy->diff($salida)->format('%r%a');
                                        $diasVencida = $diasFaltan < 0 ? -$diasFaltan : 0;
                                        $avisoEnviado = (string) ($h['mensaje'] ?? '0') === '1';
                                        $puedeAdopcion = $diasVencida > Hotel::DIAS_ABANDONO;
                                    ?>
                                        <tr>
                                            <td><?= $escapar('HT-' . $h['id_reservacion']) ?></td>
                                            <td><strong><button type="button" class="link-ficha-hotel" data-ficha-hotel="<?= (int) $h['id_reservacion'] ?>"><?= $escapar($h['mascota']) ?></button></strong><br><small><?= $escapar(trim(($h['especie'] ?? '') . ' ' . ($h['raza'] ?? ''))) ?></small></td>
                                            <td><?= $escapar($h['cliente']) ?><br><small><?= $escapar($h['correo'] ?? '') ?></small></td>
                                            <td><?= $fechaCorta($h['fecha_entrada']) ?></td>
                                            <td><?= $fechaCorta($h['fecha_salida']) ?></td>
                                            <td><?= $diasLleva ?> <?= $diasLleva === 1 ? 'día' : 'días' ?></td>
                                            <td>
                                                <?php if ($diasFaltan > 0): ?>
                                                    <?= $diasFaltan ?> <?= $diasFaltan === 1 ? 'día' : 'días' ?>
                                                <?php elseif ($diasFaltan === 0): ?>
                                                    <span class="historial-estado pendiente">Sale hoy</span>
                                                <?php else: ?>
                                                    <span class="historial-estado cancelada">Vencida hace <?= $diasVencida ?> <?= $diasVencida === 1 ? 'día' : 'días' ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <?php if ($puedeVerSeguro): ?><td><?= $h['seguro'] === null ? 'Sin capturar' : '$' . number_format((float) $h['seguro'], 2) ?></td><?php endif; ?>
                                            <td><?= $avisoEnviado ? 'Enviado' : 'Sin enviar' ?></td>
                                            <td class="acciones">
                                                <?php if ($diasFaltan <= 1): ?>
                                                    <button type="button" class="btn btn-chico" data-detalle-accion="detalle_aviso" data-id="<?= (int) $h['id_reservacion'] ?>"><?= $avisoEnviado ? 'Reenviar aviso' : 'Enviar aviso' ?></button>
                                                <?php endif; ?>
                                                <?php if ($puedeAdopcion): ?>
                                                    <button type="button" class="btn btn-aviso btn-chico" data-detalle-accion="detalle_adopcion" data-id="<?= (int) $h['id_reservacion'] ?>" data-mascota="<?= $escapar($h['mascota']) ?>"
                                                        <?= $avisoEnviado ? '' : 'disabled title="Primero envía el aviso al dueño"' ?>>Pasar a adopción</button>
                                                    <button type="button" class="btn btn-aviso btn-chico" data-detalle-accion="detalle_adopcion" data-destino="venta" data-id="<?= (int) $h['id_reservacion'] ?>" data-mascota="<?= $escapar($h['mascota']) ?>"
                                                        <?= $avisoEnviado ? '' : 'disabled title="Primero envía el aviso al dueño"' ?>>Pasar a venta</button>
                                                <?php endif; ?>
                                                <?php if (strtolower(trim((string) $h['estado'])) === 'en jaula' && !$puedeOperarCajaSesion): ?>
                                                <span class="nota-campo">Si falleció, lo marca alguien con caja abierta (pago del seguro).</span>
                                                <?php elseif (strtolower(trim((string) $h['estado'])) === 'en jaula'): ?>
                                                <button type="button" class="btn btn-peligro btn-chico" data-detalle-fallecida data-id="<?= (int) $h['id_reservacion'] ?>" data-mascota="<?= $escapar($h['mascota']) ?>">Marcar fallecida</button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>

    <footer>
        <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
    </footer>

    <?php include __DIR__ . '/modal_jaula.php'; ?>
    <dialog class="jaula-dialog" id="modal-extender-reservacion" aria-labelledby="titulo-modal-extender">
        <div class="jaula-dialog-encabezado">
            <h2 id="titulo-modal-extender">Extender estadía</h2>
            <button type="button" class="jaula-dialog-cerrar" data-cerrar-extender aria-label="Cerrar">×</button>
        </div>
        <div class="jaula-dialog-contenido">
            <label class="label-campo" for="dias-extension">¿Cuántos días deseas agregar?</label>
            <input class="campo" id="dias-extension" type="number" min="1" max="365" step="1" value="1" required>
            <p class="jaula-dialog-nota" id="mensaje-modal-extender" role="status" aria-live="polite" hidden></p>
            <div class="jaula-dialog-acciones">
                <button type="button" class="btn-secundario btn-chico" data-cerrar-extender>Cancelar</button>
                <button type="button" class="btn btn-chico" id="btn-confirmar-extension">Extender estadía</button>
            </div>
        </div>
    </dialog>
    <dialog class="jaula-dialog" id="modal-fallecida" aria-labelledby="titulo-modal-fallecida">
        <div class="jaula-dialog-encabezado">
            <h2 id="titulo-modal-fallecida">Marcar como fallecida</h2>
            <button type="button" class="jaula-dialog-cerrar" data-cerrar-fallecida aria-label="Cerrar">×</button>
        </div>
        <div class="jaula-dialog-contenido">
            <p id="texto-modal-fallecida"></p>
            <label class="label-campo" for="causa-fallecida">¿Cómo o por qué falleció? *</label>
            <textarea class="campo" id="causa-fallecida" rows="4" minlength="10" maxlength="500" required></textarea>
            <p class="jaula-dialog-nota">Se le enviará al dueño por correo. Se registra una salida de caja por el seguro de la mascota (necesitas tu caja abierta) y la mascota queda deshabilitada en el sistema.</p>
            <p class="jaula-dialog-nota" id="mensaje-modal-fallecida" role="alert" hidden></p>
            <div class="jaula-dialog-acciones">
                <button type="button" class="btn-secundario btn-chico" data-cerrar-fallecida>Cancelar</button>
                <button type="button" class="btn btn-peligro btn-chico" id="btn-confirmar-fallecida">Confirmar</button>
            </div>
        </div>
    </dialog>
    <dialog class="jaula-dialog ficha-hotel-dialog" id="modal-ficha-hotel" aria-labelledby="titulo-modal-ficha-hotel">
        <div class="jaula-dialog-encabezado">
            <h2 id="titulo-modal-ficha-hotel">Datos de la mascota</h2>
            <button type="button" class="jaula-dialog-cerrar" data-cerrar-ficha-hotel aria-label="Cerrar">×</button>
        </div>
        <div class="jaula-dialog-contenido ficha-hotel-contenido" id="contenido-ficha-hotel"></div>
        <div class="jaula-dialog-contenido">
            <div class="jaula-dialog-acciones" style="margin-top: 0;">
                <button type="button" class="btn btn-chico" data-cerrar-ficha-hotel>Cerrar</button>
            </div>
        </div>
    </dialog>
    <script type="application/json" id="datos-fichas-hotel"><?= json_encode($fichasHotel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
    <script src="js/hotel_ficha.js?v=<?= filemtime(__DIR__ . '/js/hotel_ficha.js') ?>"></script>
    <script src="js/hotel_detalles.js?v=<?= filemtime(__DIR__ . '/js/hotel_detalles.js') ?>"></script>
    <script src="js/buscador_inteligente.js?v=<?= filemtime(__DIR__ . '/js/buscador_inteligente.js') ?>"></script>
    <script src="js/hotel_filtros.js?v=<?= filemtime(__DIR__ . '/js/hotel_filtros.js') ?>"></script>
    <script src="js/hotel_acciones.js?v=<?= filemtime(__DIR__ . '/js/hotel_acciones.js') ?>"></script>
</body>

</html>
