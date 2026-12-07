<?php

require_once __DIR__ . '/../controllers/veterinaria_acceso.php';

header('Cache-Control: no-store');

$idVeterinario = veterinarioAccesoActual();

$idAcceso = (int) ($_SESSION['acceso_veterinario'] ?? 0);

$acceso = Veterinaria::obtenerAccesoVeterinario(
    $idAcceso,
    $idVeterinario
);

if (!$acceso) {

    unset($_SESSION['acceso_veterinario']);

    $_SESSION['error_acceso'] =
        'El acceso temporal no existe o ha expirado';

    header('Location: veterinaria_Inicio.php');
    exit();
}

$idVeterinarioConsultado = (int) $acceso['veterinario'];

$vacunas = Veterinaria::historialVacunas(
    $idVeterinarioConsultado
);

$desparasitaciones = Veterinaria::historialDesparasitaciones(
    $idVeterinarioConsultado
);

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PetCare - Historial compartido</title>

    <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>

<div class="layout">

    <?php
    $paginaActiva = 'veterinaria';
    include __DIR__ . '/layout/sidebar.php';
    ?>

    <main>

        <div class="migaja">
            Veterinaria / Historial compartido
        </div>

        <div class="encabezado-pagina">
            <h1>Historial compartido</h1>
        </div>

        <div class="tarjeta">

            <h2>
                Veterinario:
                <?= htmlspecialchars($acceso['nombre']) ?>
            </h2>

            <p>Modo de solo lectura</p>

            <p>
                Acceso válido hasta:
                <?= htmlspecialchars($acceso['fecha_expiracion']) ?>
            </p>

            <form method="POST"
                  action="../controllers/veterinaria_acceso.php">

                <input type="hidden" name="accion"
                       value="cerrarAcceso">

                <button type="submit" class="btn">
                    Salir del acceso temporal
                </button>

            </form>

        </div>

        <!-- HISTORIAL DE VACUNAS -->

        <div class="tarjeta">

            <h2>Historial de vacunas</h2>

            <div class="tabla-envoltura">

                <table>

                    <thead>
                        <tr>
                            <th>Mascota</th>
                            <th>Fecha</th>
                            <th>Vacuna</th>
                            <th>Lote</th>
                            <th>Próxima aplicación</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($vacunas as $v): ?>

                            <tr>
                                <td><?= htmlspecialchars($v['mascota']) ?></td>

                                <td><?= htmlspecialchars($v['fecha_aplicacion']) ?></td>

                                <td><?= htmlspecialchars($v['tipo_vacunas']) ?></td>

                                <td><?= htmlspecialchars($v['lote'] ?? 'Sin lote') ?></td>

                                <td><?= htmlspecialchars($v['fecha_proxima'] ?? 'Sin fecha') ?></td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($vacunas)): ?>

                            <tr>
                                <td colspan="5">
                                    No hay vacunas registradas
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- HISTORIAL DE DESPARASITACIONES -->

        <div class="tarjeta">

            <h2>Historial de desparasitaciones</h2>

            <div class="tabla-envoltura">

                <table>

                    <thead>
                        <tr>
                            <th>Mascota</th>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Producto</th>
                            <th>Dosis</th>
                            <th>Próxima aplicación</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($desparasitaciones as $d): ?>

                            <tr>
                                <td><?= htmlspecialchars($d['mascota']) ?></td>

                                <td><?= htmlspecialchars($d['fecha']) ?></td>

                                <td><?= htmlspecialchars($d['tipo']) ?></td>

                                <td><?= htmlspecialchars((string)$d['producto_utilizado']) ?></td>

                                <td><?= htmlspecialchars((string)$d['dosis']) ?></td>

                                <td><?= htmlspecialchars($d['proxima_aplicacion']) ?></td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($desparasitaciones)): ?>

                            <tr>
                                <td colspan="6">
                                    No hay desparasitaciones registradas
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

</body>

</html>