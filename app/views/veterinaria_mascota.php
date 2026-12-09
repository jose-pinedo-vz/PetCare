<?php
require_once __DIR__ . '/../controllers/veterinaria.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// El rol Cajero solo entra a Clientes, Corte de caja, Ventas y Adopcion y venta
if (strtolower(trim((string)($_SESSION['rol'] ?? ''))) === 'cajero') {
    header('Location: inicio.php');
    exit();
}
// Mismos puestos que Veterinaria en el menu
if (!in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente', 'veterinario'], true)) {
    header('Location: inicio.php');
    exit();
}

// puestos aceptados para hacer una cita (agendarCita.php) si no a citas.php
$pustosNuevaConsulta = ['admin', 'gerente', 'recepcionista'];
$puedeNuevaConsulta = in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), $pustosNuevaConsulta, true);

$datos = extraerDatosMascota();

$idMascota = $datos['idMascota'];
$listaMascotas = $datos['listaMascotas'];
$detMascotas = $datos['detMascotas'];
$detProp = $datos['detProp'];
$edad = $datos['edad'];
$vacunas_mascota = $datos['vacunas'] ?? [];
$imagenes_mascota = $datos['imagenes'] ?? [];
$fichas_mascota = $datos['fichas'] ?? [];
$desparasitacion = $datos['desparasitacion'] ?? ['fecha' => '', 'producto' => '', 'proxima' => ''];

$txtProducto = '';
$txtProxima = '';
$txtFecha = '';

if ($idMascota > 0) {
    $txtFecha = !empty($desparasitacion['fecha']) ? htmlspecialchars(formatearFechaEsp((string)$desparasitacion['fecha'])) : 'No registrada';
    $txtProducto = $desparasitacion['producto'] !== '' ? htmlspecialchars($desparasitacion['producto']) : 'No registrado';
    $txtProxima = $desparasitacion['proxima'] !== '' ? htmlspecialchars(formatearFechaEsp($desparasitacion['proxima'])) : 'No registrada';
}


/* $urlNuevaConsulta = !empty($detProp['id_cliente']) ? 'agendarCita.php?claveCliente=' . urlencode((string)$detProp['id_cliente']) : '#'; */
if ($puedeNuevaConsulta) {
    $urlNuevaConsulta = !empty($detProp['id_cliente']) ? 'nueva_consulta_cliente_mascota.php?claveCliente=' . urlencode((string)$detProp['id_cliente']) . '&idMascota=' . $idMascota . '&origen=veterinaria' : '#';
} else {
    $urlNuevaConsulta = 'citas.php';
}

/* $urlEditarMascota = $idMascota > 0 ? 'editar_mascota.php?id_mascota=' . urlencode((string)$idMascota) : '#'; */
$urlEditarMascota = $idMascota > 0 ? 'editar_mascota.php?id_mascota=' . urlencode((string)$idMascota) . '&origen=veterinaria' : '#';

/* $idConsulta    = 0; */
/* $idVeterinario = 1; */
/* $vacunas = $datos['vacunas']; */

// Devuelve el valor viejo guardado en sesion (si hubo error) y lo borra
function old(string $clave): string
{
    $valor = (string)($_SESSION[$clave] ?? '');
    unset($_SESSION[$clave]);
    return htmlspecialchars($valor);
}

function muestra(array $datos, string $campo): string {
    return htmlspecialchars((string)($datos[$campo] ?? ''));
}

$mensajeError = $_SESSION['error'] ?? null;
unset($_SESSION['error']);


?>


<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Datos Mascota</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <style> 
    .columna-lateral .barra-acciones {
        margin-top: 16px;
        flex-shrink: 0;
    }

    .aviso-acceso {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px 16px;
        margin-bottom: 24px;
        flex: 0 0 auto;
    }

    .aviso-acceso p {
        margin: 0;
    }

    .aviso-acceso .acciones-acceso {
        display: flex;
        flex-direction: row;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .aviso-acceso .acciones-acceso form {
        display: inline-block;
        margin: 0;
    }

    .aviso-acceso .acciones-acceso .btn {
        display: inline-block;
        width: auto;
        margin: 0;
    }

    .columna-principal {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .tarjeta .tabla-envoltura {
        overflow-y: auto;
    }

    .tarjeta .tabla-envoltura thead th {
        position: sticky;
        top: 0;
        z-index: 1;
    }

    @media (min-width: 769px) {
        main {
            display: flex;
            flex-direction: column;
            height: 100vh;
            box-sizing: border-box;
            overflow-y: auto;
        }

        main .panel-inicio {
            flex: 1;
            min-height: 0;
            align-items: stretch;
        }

        .columna-principal,
        .columna-lateral {
            min-height: 0;
        }

        .columna-principal .tarjeta {
            flex: 0 0 auto;
        }

        .columna-lateral {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .columna-lateral .tarjeta {
            flex: 0 0 auto;
        }

        .columna-lateral .tarjeta:last-child .tabla-envoltura {
            max-height: 320px;
        }
    }

    @media (max-width: 768px) {
        .tarjeta .tabla-envoltura {
            max-height: 360px;
        }
    }

  </style>
</head>

<body>

  <div class="layout">

    <?php $paginaActiva = 'veterinaria'; include __DIR__ . '/layout/sidebar.php';?>

    <main>
      <div class="migaja"><a href="veterinaria_Inicio.php" class="link-tenue">Veterinaria</a> / Datos de mascota</div>

      <div class="encabezado-pagina">
        <h1>Datos de la mascota</h1>
      </div>

        <?php if (!empty($_SESSION['acceso_veterinario'])): ?> 
          <!--<div class="tarjeta"> -->
          <div class="tarjeta aviso-acceso">
            <p><strong>Estás consultando los pacientes de otro veterinario.</strong></p>
            <div class="acciones-acceso">
                <form method="POST" action="../controllers/veterinaria_acceso.php">
                  <input type="hidden" name="accion" value="cerrarAcceso">
                  <!-- <button type="submit" class="btn">Cerrar acceso compartido</button> -->
                  <button type="submit" class="btn btn-eliminar btn-peligro">Cerrar acceso compartido</button>
                </form>
            </div>
          </div>
        <?php endif; ?>

      <?php if ($mensajeError): ?>
      <div class="msg-error"> <?php echo htmlspecialchars($mensajeError)?> </div>
      <?php endif; ?>

      <div class="panel-inicio">

        <!-- COLUMNA DE LA IZQUIERDA -->
        <div class="columna-principal">
          <div class="tarjeta">
            <h2>Seleccionar mascota</h2>
            <form method="POST" action="../controllers/veterinaria.php">
                <select class="campo" name="id_mascota" id="mascota" onchange="this.form.submit()">
                    <option value="" selected disabled>Selecciona una mascota</option>
                    <?php foreach ($listaMascotas as $listM): ?>
                    <option value="<?php echo (int)$listM['id_mascota']?>" <?php echo ((int)$listM['id_mascota'] === $idMascota) ? 'selected' : '' ?> > <?php echo htmlspecialchars($listM['nombre']) ?> - <?php echo htmlspecialchars($listM['nombreCliente']) ?> </option>
                    <?php endforeach; ?>
                </select>
            </form>
          </div>
          <div class="tarjeta">

            <h2>Información de la mascota</h2>  
                <div class="Card_cita">
                    <div>
                        <p><strong>Especie: </strong><span id="especie"> <?php echo muestra($detMascotas, 'especie')?> </span></p>
                        <p><strong>Raza: </strong><span id="raza"> <?php echo muestra($detMascotas, 'raza')?> </span></p>
                        <p><strong>Edad: </strong><span id="edad"> <?php echo htmlspecialchars($edad) ?> </span></p>
                        <p><strong>Peso: </strong><span id="peso"> <?php echo muestra($detMascotas, 'peso') . (!empty($detMascotas['peso']) ? ' kg' : '') ?> </span></p>
                        <p><strong>Color: </strong><span id="color"> <?php echo muestra($detMascotas, 'color')?> </span></p>
                    </div>
                </div>
            <h2>Datos del propietario</h2>

            <div class="Card_cita">
                <p><strong>Nombre:</strong> <?php echo muestra($detProp, 'nombre') ?></p>
                <p><strong>Teléfono:</strong> <?php echo muestra($detProp, 'telefono') ?></p>
                <p><strong>Correo:</strong> <?php echo muestra($detProp, 'correo') ?></p>
            </div>
          </div>

          <div class="tarjeta">
            <h2>Historial de imágenes</h2>
            <div class="tabla-envoltura">
              <table>
                <thead>
                  <tr>
                    <th>Imagen</th>
                    <th>Consulta</th>
                    <th>Fecha</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($imagenes_mascota)): ?>
                    <tr>
                      <td colspan="3">
                        <?php echo $idMascota > 0 ? 'Esta mascota no tiene imágenes registradas' : 'Primero seleccione una mascota' ?>
                      </td>
                    </tr>
                  <?php endif; ?>
                  <?php foreach ($imagenes_mascota as $img): ?>
                    <?php
                      $rutaImg = '../../' . (string)$img['ruta'];
                      $tituloImg = $img['motivo_de_consulta'] ?: ('Consulta #' . (int)$img['id_consulta']);
                    ?>
                    <tr>
                      <td>
                        <img src="<?php echo htmlspecialchars($rutaImg) ?>"
                             alt="Imagen médica"
                             class="foto-miniatura"
                             title="Click para ampliar imagen"
                             data-full="<?php echo htmlspecialchars($rutaImg) ?>"
                             data-title="<?php echo htmlspecialchars($tituloImg) ?>">
                      </td>
                      <td><?php echo htmlspecialchars($tituloImg) ?></td>
                      <td><?php echo !empty($img['fecha_subida']) ? htmlspecialchars(formatearFechaEsp((string)$img['fecha_subida'])) : 'Sin fecha' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="tarjeta">
            <h2>Historial de fichas médicas</h2>
            <div class="tabla-envoltura">
              <table>
                <thead>
                  <tr>
                    <th>Fecha</th>
                    <th>Veterinario</th>
                    <th>Diagnóstico</th>
                    <th>Detalle</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($fichas_mascota)): ?>
                    <tr>
                      <td colspan="4">
                        <?php echo $idMascota > 0 ? 'Esta mascota no tiene fichas médicas registradas' : 'Primero seleccione una mascota' ?>
                      </td>
                    </tr>
                  <?php endif; ?>
                  <?php foreach ($fichas_mascota as $fm): ?>
                    <tr>
                      <td><?php echo !empty($fm['fecha']) ? htmlspecialchars(formatearFechaEsp((string)$fm['fecha'])) : 'Sin fecha' ?></td>
                      <td><?php echo htmlspecialchars((string)($fm['veterinario'] ?? 'Sin asignar')) ?></td>
                      <td><?php echo htmlspecialchars((string)$fm['diagnostico']) ?></td>
                      <td>
                        <details>
                          <summary class="btn btn-chico">Ver ficha</summary>
                          <p><strong>Signos vitales:</strong> Temp: <?php echo htmlspecialchars((string)$fm['temperatura']) ?> °C | Peso: <?php echo htmlspecialchars((string)$fm['peso']) ?> kg | FC: <?php echo htmlspecialchars((string)($fm['frecuencia_cardiaca'] ?? 'N/A')) ?> lpm | FR: <?php echo htmlspecialchars((string)$fm['frecuencia_respiratoria']) ?> rpm</p>
                          <p><strong>Síntomas:</strong> <?php echo htmlspecialchars((string)$fm['sintomas']) ?></p>
                          <p><strong>Tratamiento:</strong> <?php echo htmlspecialchars((string)$fm['tratamiento']) ?></p>
                          <p><strong>Medicamentos:</strong> <?php echo htmlspecialchars((string)$fm['medicamentos']) ?><?php echo !empty($fm['dosis']) ? ' (' . htmlspecialchars((string)$fm['dosis']) . ')' : '' ?></p>
                          <p><strong>Indicaciones:</strong> <?php echo htmlspecialchars((string)$fm['indicaciones']) ?></p>
                          <?php if (!empty($fm['estudios_asociados'])): ?><p><strong>Estudios:</strong> <?php echo htmlspecialchars((string)$fm['estudios_asociados']) ?></p><?php endif; ?>
                          <?php if (!empty($fm['proxima_cita'])): ?><p><strong>Próxima cita:</strong> <?php echo htmlspecialchars(formatearFechaEsp((string)$fm['proxima_cita'])) ?></p><?php endif; ?>
                          <?php if (!empty($fm['observaciones'])): ?><p><strong>Observaciones:</strong> <?php echo htmlspecialchars((string)$fm['observaciones']) ?></p><?php endif; ?>
                          <p><strong>Costo:</strong> $<?php echo number_format((float)$fm['costo'], 2) ?></p>
                        </details>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- cOLUMNA DE LA DERECHA -->
        <div class="columna-lateral">
          <div class="tarjeta">
            <h2>Acciones</h2>
            <?php if ($idMascota <= 0): ?>
              <div class="msg-error" id="avisoSinMascota" role="alert" hidden>No hay mascota seleccionada.</div>
            <?php endif; ?>
            <div class="lista-accesos">

                <?php if ($puedeNuevaConsulta): ?>
                    <a href="<?php echo $urlNuevaConsulta ?>" class="btn btn-chico" <?php echo $idMascota <= 0 ? 'data-sin-mascota' : '' ?>>Nueva consulta</a>

                <?php else: ?>
                    <a href="<?php echo $urlNuevaConsulta ?>" class="btn btn-chico">Ver citas</a>

                <?php endif; ?>

                <a href="<?php echo $urlEditarMascota ?>" class="btn btn-chico btn-secundario" <?php echo $idMascota <= 0 ? 'data-sin-mascota' : '' ?>>Editar datos</a>
            </div>
            <?php if ($idMascota <= 0): ?>
              <script>
                // Sin mascota seleccionada los botones no llevan a ningun lado: se avisa
                document.querySelectorAll('[data-sin-mascota]').forEach(function (boton) {
                  boton.addEventListener('click', function (e) {
                    e.preventDefault();
                    document.getElementById('avisoSinMascota').hidden = false;
                  });
                });
              </script>
            <?php endif; ?>
          </div>

          <div class="tarjeta">
            <h2>Última desparasitación</h2>
            <p><strong>Fecha: <?php echo $txtFecha ?></strong></p>
            <p><strong>Producto: <?php echo $txtProducto ?> </strong></p>
            <p><strong>Próxima: <?php echo $txtProxima ?> </strong></p>
          </div>

          <div class="tarjeta">
            <h2>Historial de desparasitación</h2>
            <div class="tabla-envoltura">
              <table>
                <thead>
                  <tr>
                    <th>Fecha</th>
                    <th>Tipo</th>
                    <th>Producto</th>
                    <th>Dosis</th>
                    <th>Próxima aplicación</th>
                  </tr>
                </thead>
                <tbody>
                  <?php $historialDesp = $datos['desparasitaciones'] ?? []; ?>
                  <?php if (empty($historialDesp)): ?>
                    <tr><td colspan="5"><?php echo $idMascota > 0 ? 'Esta mascota no tiene desparasitaciones registradas en el sistema' : 'Primero seleccione una mascota' ?></td></tr>
                  <?php endif; ?>
                  <?php foreach ($historialDesp as $dsp): ?>
                    <tr>
                      <td><?php echo htmlspecialchars(formatearFechaEsp((string)($dsp['fecha'] ?? ''))) ?></td>
                      <td><?php echo htmlspecialchars((string)($dsp['tipo'] ?? '')) ?></td>
                      <td><?php echo htmlspecialchars((string)($dsp['producto_utilizado'] ?? '')) ?></td>
                      <td><?php echo htmlspecialchars((string)($dsp['dosis'] ?? '')) ?></td>
                      <td><?php echo htmlspecialchars(formatearFechaEsp((string)($dsp['proxima_aplicacion'] ?? ''))) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="tarjeta">
            <h2>Vacunas de la mascota</h2>
            <div class="tabla-envoltura">
              <table>
                <thead>
                    <tr>
                        <th>Vacuna</th>
                        <th>Fecha</th>
                        <th>Veterinario</th>
                    </tr>
                </thead>
                <tbody id="tablaVacunas"><!--Estas recuerda que se sacan de la tabla vacunas siempre que tengan el id de la mascota seleccionada-->
                    <?php if (empty($vacunas_mascota)): ?>
                        <tr>
                            <td colspan="3">
                                <?php echo $idMascota > 0 ? 'Esta mascota no tiene vacunas registradas' : 'Primero seleccione una mascota' ?>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php foreach ($vacunas_mascota as $vm): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($vm['vacuna']) ?></td>
                            <td><?php echo !empty($vm['fecha_aplicacion']) ? htmlspecialchars(formatearFechaEsp((string)$vm['fecha_aplicacion'])) : 'Sin fecha' ?></td>
                            <td><?php echo htmlspecialchars($vm['veterinario'] ?? 'Externo') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <div class="barra-acciones">
              <a href="veterinaria_vacunas.php<?= $idMascota > 0 ? '?id_mascota=' . (int)$idMascota : '' ?>" class="btn">
                Gestionar vacunas
              </a>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>
  <script src="js/visor_imagen.js?v=20261206"></script>
</body>
</html>
