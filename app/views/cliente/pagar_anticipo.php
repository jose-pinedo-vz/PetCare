<?php
session_start();
if (empty($_SESSION['id_cliente'])) {
    header('Location: iniciar_sesion.php');
    exit;
}
require_once __DIR__ . '/../../models/CitasCliente.php';
require_once __DIR__ . '/../../models/PagosAdmin.php';
$paginaActiva = 'citas';
$idCliente = (int)$_SESSION['id_cliente'];
$db = ConexionDB::obtenerConexion();
$idCita = (int)($_POST['id_cita'] ?? $_GET['id_cita'] ?? 0);
$nueva = null;

if ($idCita > 0) {
    // Cita que ya existe y le falta el anticipo
    $cita = CitasCliente::obtener($idCita, $idCliente);
    if (!$cita || !CitasCliente::modificable($cita)) {
        $_SESSION['exito_cita'] = 'Esa cita ya no admite pago de anticipo.';
        header('Location: mis_citas.php');
        exit;
    }
    $total = (float)$cita['precio'];
    $anticipo = CitasCliente::anticipo($total);
    $pagado = PagosAdmin::pagadoCita($db, $idCita);
    if ($pagado >= $anticipo) {
        $_SESSION['exito_cita'] = 'El anticipo de esa cita ya está pagado.';
        header('Location: mis_citas.php');
        exit;
    }
    $aPagar = round($anticipo - $pagado, 2);
    $resumen = [$cita['servicio'], $cita['mascota'], (string)$cita['empleado'], $cita['fecha']];
} else {
    // Cita nueva: viene de agendar y todavia no se guarda
    $nueva = $_SESSION['cita_por_pagar'] ?? null;
    if (!is_array($nueva)) {
        header('Location: agendar_cita.php');
        exit;
    }
    $volver = 'agendar_cita.php?' . http_build_query([
        'servicio' => $nueva['servicio'], 'mascota' => $nueva['mascota'], 'empleado' => $nueva['empleado'], 'fecha' => $nueva['fecha']
    ]);
    // Se revisa otra vez por si el horario ya se ocupo
    $errorNueva = CitasCliente::validarNueva($idCliente, $nueva['mascota'], $nueva['servicio'], $nueva['fecha'], $nueva['hora'], $nueva['motivo'], $nueva['empleado']);
    if ($errorNueva !== '') {
        unset($_SESSION['cita_por_pagar']);
        $_SESSION['error_cita'] = $errorNueva;
        $_SESSION['old'] = ['motivo' => $nueva['motivo']];
        header('Location: ' . $volver);
        exit;
    }
    $srv = CitasCliente::servicio($nueva['servicio']);
    $total = (float)$srv['precio'];
    $aPagar = CitasCliente::anticipo($total);
    $m = $db->prepare("SELECT nombre FROM mascotas WHERE id_mascota = ?");
    $m->execute([$nueva['mascota']]);
    $nombreEmpleado = '';
    foreach (CitasCliente::empleadosParaServicio($nueva['servicio']) as $em) {
        if ((int)$em['id_empleado'] === $nueva['empleado']) {
            $nombreEmpleado = $em['nombre'];
        }
    }
    $resumen = [$srv['nombre'], (string)$m->fetchColumn(), $nombreEmpleado, $nueva['fecha'] . ' ' . $nueva['hora']];

    // Servicio sin costo: no hay anticipo que pagar
    if ($aPagar <= 0) {
        $r = CitasCliente::agendar($idCliente, $nueva['mascota'], $nueva['servicio'], $nueva['fecha'], $nueva['hora'], $nueva['motivo'], $nueva['empleado']);
        unset($_SESSION['cita_por_pagar']);
        $_SESSION['exito_cita'] = $r['ok'] ? 'Cita agendada.' : $r['error'];
        header('Location: mis_citas.php');
        exit;
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titular = trim((string)($_POST['titular'] ?? ''));
    $venc = trim((string)($_POST['vencimiento'] ?? ''));
    // Se escribe como MM/AA; el banco lo recibe como AAAA-MM
    if (preg_match('#^(0[1-9]|1[0-2])\s*/\s*(\d{2})$#', $venc, $mv)) {
        $venc = '20' . $mv[2] . '-' . $mv[1];
    }
    $cvv = (string)($_POST['cvv'] ?? '');
    $num = preg_replace('/\D/', '', (string)($_POST['numero'] ?? ''));
    $tarjeta = ['numero' => $num, 'vencimiento' => $venc, 'cvv' => $cvv];
    if (!preg_match('/^\p{L}[\p{L} .\'\-]{2,59}$/u', $titular)) {
        $error = 'Escribe el nombre del titular como aparece en la tarjeta.';
    } elseif (strlen($num) < 13 || strlen($num) > 19) {
        $error = 'El número de tarjeta debe tener entre 13 y 19 dígitos.';
    } elseif (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $venc) || $venc < date('Y-m')) {
        $error = 'La tarjeta está vencida o la fecha no es válida. Escríbela como MM/AA, por ejemplo 08/29.';
    } elseif (!preg_match('/^\d{3,4}$/', $cvv)) {
        $error = 'El CVV debe tener 3 o 4 dígitos.';
    } elseif ($nueva) {
        // Se guarda la cita y se cobra; si el banco rechaza, la cita se borra
        $r = CitasCliente::agendar($idCliente, $nueva['mascota'], $nueva['servicio'], $nueva['fecha'], $nueva['hora'], $nueva['motivo'], $nueva['empleado']);
        if (!$r['ok']) {
            $error = $r['error'];
        } else {
            $pago = PagosAdmin::pagarAnticipoCliente($db, $r['id'], $aPagar, $tarjeta);
            if ($pago['ok']) {
                unset($_SESSION['cita_por_pagar']);
                $_SESSION['exito_cita'] = 'Cita agendada y anticipo pagado. Autorización del banco: ' . $pago['folio'] . '.';
                header('Location: mis_citas.php');
                exit;
            }
            CitasCliente::borrarSinPago($r['id'], $idCliente);
            $error = $pago['error'];
        }
    } else {
        $pago = PagosAdmin::pagarAnticipoCliente($db, $idCita, $aPagar, $tarjeta);
        if ($pago['ok']) {
            $_SESSION['exito_cita'] = 'Anticipo pagado. Autorización del banco: ' . $pago['folio'] . '.';
            header('Location: mis_citas.php');
            exit;
        }
        $error = $pago['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pagar anticipo</title>
    <link rel="stylesheet" href="../css/v2/cliente.css?v=20261206">
</head>
<body>
    <?php include __DIR__ . '/../layout/menu_cliente.php'; ?>


    <main class="contenedor contenedor--medio">
        <p class="migas-de-pan"><a href="mis_citas.php">Mis citas</a> › Pagar anticipo</p>

        <div class="tarjeta tarjeta--formulario">
            <h1 class="tarjeta__titulo">Pagar anticipo</h1>
            <p class="tarjeta__subtitulo">
                <?= $nueva ? 'Tu cita se aparta cuando pagues el anticipo.' : 'Paga el anticipo para confirmar tu cita.' ?>
            </p>
            <?php if ($error !== ''): ?>
                <div class="aviso aviso--error"><p><?= htmlspecialchars($error) ?></p></div>
            <?php endif; ?>

            <div class="tarjeta resumen-cita">
                <dl class="resumen-cita__lista">
                    <dt class="resumen-cita__dato">Servicio</dt>
                    <dd class="resumen-cita__valor"><?= htmlspecialchars($resumen[0]) ?></dd>
                    <dt class="resumen-cita__dato">Mascota</dt>
                    <dd class="resumen-cita__valor"><?= htmlspecialchars($resumen[1]) ?></dd>
                    <dt class="resumen-cita__dato">Atiende</dt>
                    <dd class="resumen-cita__valor"><?= htmlspecialchars($resumen[2]) ?></dd>
                    <dt class="resumen-cita__dato">Fecha y hora</dt>
                    <dd class="resumen-cita__valor"><?= htmlspecialchars(date('d/m/Y · H:i', strtotime($resumen[3]))) ?></dd>
                    <dt class="resumen-cita__dato">Total del servicio</dt>
                    <dd class="resumen-cita__valor">$<?= number_format($total, 2) ?></dd>
                </dl>
                <p class="resumen-cita__total"><span>Anticipo a pagar (10%)</span> <span>$<?= number_format($aPagar, 2) ?></span></p>
            </div>

            <div class="aviso aviso-banco">
                <p>El pago es con el banco de prueba. Si no tienes tarjeta, crea una cuenta. Para ver tu CVV, consulta tu tarjeta.</p>
                <div class="grupo-botones grupo-botones--compacto">
                    <a class="boton boton--chico boton--contorno" href="../../../banca_simulada/crear_cuenta.php" target="_blank" rel="noopener noreferrer">Crear cuenta en el banco</a>
                    <a class="boton boton--chico boton--contorno" href="../../../banca_simulada/banca_cliente.php" target="_blank" rel="noopener noreferrer">Consultar mi tarjeta y CVV</a>
                </div>
            </div>

            <form action="pagar_anticipo.php" method="post" id="formAnticipo">
                <?php if ($idCita > 0): ?>
                    <input type="hidden" name="id_cita" value="<?= $idCita ?>">
                <?php endif; ?>
                <div class="formulario-rejilla">
                    <div class="campo campo--ancho-completo">
                        <label class="campo__etiqueta" for="titular">Titular <span class="campo__obligatorio">*</span></label>
                        <input class="campo__entrada" type="text" id="titular" name="titular" maxlength="60" autocomplete="cc-name" required value="<?= htmlspecialchars((string)($_POST['titular'] ?? '')) ?>">
                    </div>
                    <div class="campo campo--ancho-completo">
                        <label class="campo__etiqueta" for="numero">Número de tarjeta <span class="campo__obligatorio">*</span></label>
                        <input class="campo__entrada" type="text" id="numero" name="numero" inputmode="numeric" maxlength="23" autocomplete="cc-number" required value="<?= htmlspecialchars((string)($_POST['numero'] ?? '')) ?>">
                    </div>
                    <div class="campo">
                        <label class="campo__etiqueta" for="vencimiento">Vencimiento (MM/AA) <span class="campo__obligatorio">*</span></label>
                        <input class="campo__entrada" type="text" id="vencimiento" name="vencimiento" data-vencimiento autocomplete="cc-exp" placeholder="MM/AA" required value="<?= htmlspecialchars((string)($_POST['vencimiento'] ?? '')) ?>">
                    </div>
                    <div class="campo">
                        <label class="campo__etiqueta" for="cvv">CVV <span class="campo__obligatorio">*</span></label>
                        <input class="campo__entrada" type="password" id="cvv" name="cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" required value="<?= htmlspecialchars((string)($_POST['cvv'] ?? '')) ?>">
                    </div>
                </div>
                <div class="grupo-botones">
                    <button class="boton" type="submit">Pagar anticipo</button>
                    <?php if ($nueva): ?>
                        <a class="boton boton--contorno" href="<?= htmlspecialchars($volver) ?>">Cambiar datos</a>
                    <?php endif; ?>
                    <a class="boton boton--contorno" href="mis_citas.php">Cancelar</a>
                </div>
            </form>
        </div>
    </main>
    <script src="../js/vencimiento_tarjeta.js?v=20261206"></script>
    <script>
    // Solo numeros en tarjeta y CVV; el boton se desactiva para no cobrar dos veces
    ['numero', 'cvv'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function (e) { e.target.value = e.target.value.replace(/[^\d ]/g, ''); });
    });
    document.getElementById('formAnticipo').addEventListener('submit', function (e) {
        e.target.querySelector('button[type="submit"]').disabled = true;
    });
    </script>

    <footer class="pie-pagina">
        <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
    </footer>
</body>
</html>
