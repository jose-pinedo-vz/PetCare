<?php
require_once __DIR__ . '/../controllers/veterinaria_vacunas.php';
require_once __DIR__ . '/../controllers/fecha.php';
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

$lista_vacunas=listado_Vacunas()['listaVacunas'];
$vacunas = listado_HistorialVacunas();
$especies = listado_Especies();
$desparasitaciones = listado_HistorialDesparasitaciones();

// Con una mascota elegida solo se ven las vacunas de su especie y su propio historial
// (de todos los veterinarios); sin mascota se ve el catalogo completo como antes.
$idMascotaVac = (int)($_GET['id_mascota'] ?? 0);
$mascotaVac = null;
$conexionVac = ConexionDB::obtenerConexion();
$mascotasVac = $conexionVac->query("SELECT id_mascota, nombre, especie FROM mascotas WHERE esta_activo + 0 = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC) ?: [];
if ($idMascotaVac > 0) {
    $consultaVac = $conexionVac->prepare("
        SELECT m.id_mascota, m.nombre, m.especie, e.id AS id_especie
        FROM mascotas m
        LEFT JOIN especies e
            ON LOWER(TRIM(e.especie)) COLLATE utf8mb4_general_ci = LOWER(TRIM(m.especie)) COLLATE utf8mb4_general_ci
        WHERE m.id_mascota = ?
    ");
    $consultaVac->execute([$idMascotaVac]);
    $mascotaVac = $consultaVac->fetch(PDO::FETCH_ASSOC) ?: null;
}
if ($mascotaVac) {
    $lista_vacunas = array_values(array_filter($lista_vacunas, function ($v) use ($mascotaVac) {
        return (int)$v['especie'] === (int)$mascotaVac['id_especie'];
    }));
    $vacunas = array_values(array_filter(Veterinaria::historialVacunas(0), function ($v) use ($idMascotaVac) {
        return (int)$v['id_mascota'] === $idMascotaVac;
    }));
    $desparasitaciones = array_values(array_filter(Veterinaria::historialDesparasitaciones(0), function ($d) use ($idMascotaVac) {
        return (int)$d['id_mascota'] === $idMascotaVac;
    }));
}

/* $desparasitaciones = historialDesparasitaciones(); */
$catalogoVacunas = $catalogoVacunas ?? [];


$modalError = $_SESSION['modalError'] ?? '';
$mensajeError = $_SESSION['error'] ?? '';
$oldNombre = $_SESSION['oldNombre_vacunas'] ?? '';
$oldEspecie = $_SESSION['oldEspecie_vacunas'] ?? '';
$oldId = $_SESSION['oldId_vacunas'] ?? '';

unset(
    $_SESSION['modalError'],
    $_SESSION['error'],
    $_SESSION['oldNombre_vacunas'],
    $_SESSION['oldEspecie_vacunas'],
    $_SESSION['oldId_vacunas']
);

$nombreEliminar = '';
if ($modalError === 'eliminar') {
    foreach ($lista_vacunas as $v) {
        if ((string)$v['id'] === (string)$oldId) {
            $nombreEliminar = $v['nombre'];
            break;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Vacunas</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">

  <style>
        #modalAgregar input.campo,
        #modalEditar input.campo {
            margin-bottom: 14px;
        }

        .columna-lateral .tarjeta > .btn {
            margin-top: 12px;
            align-self: flex-start;
            flex-shrink: 0;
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

            .columna-lateral,
            .columna-principal {
                min-height: 0;
            }

            .columna-lateral .tarjeta,
            .columna-principal .tarjeta {
                flex: 0 1 auto;
                display: flex;
                flex-direction: column;
                min-height: 0;
            }

            .columna-lateral .tarjeta {
                max-height: 100%;
            }
            .columna-principal .tarjeta {
                max-height: calc(50% - 8px);
                /* flex: 1 1 0; */
                /* min-height: 0; */
                /* display: flex; */
                /* flex-direction: column; */
            }

            .tarjeta .tabla-envoltura {
                /* flex: 1; */
                flex: 0 1 auto;
                min-height: 0;
            }
        }

        @media (max-width: 768px) {
            .tarjeta .tabla-envoltura {
                max-height: 360px;
            }
        }
        #modalEliminar .jaula-dialog-contenido p:first-child { 
            margin-top: -8px; 
        }
  </style>
</head>

<body>
<div class="layout">

  <?php $paginaActiva = 'veterinaria'; include __DIR__ . '/layout/sidebar.php'; ?>

    <main>
    <div class="migaja"><a href="veterinaria_Inicio.php" class="link-tenue">Veterinaria</a> / Vacunas</div>
    <?php if (!empty($_SESSION['exito_vacunas'])): ?>
      <div class="msg-success" role="status"><?= htmlspecialchars((string)$_SESSION['exito_vacunas'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php unset($_SESSION['exito_vacunas']); ?>
    <?php endif; ?>

    <form class="barra-acciones" method="get" action="veterinaria_vacunas.php" style="margin-bottom: 12px; align-items: flex-end;">
      <div>
        <label class="label-campo" for="filtroMascotaVacunas">Mascota</label>
        <select class="campo" id="filtroMascotaVacunas" name="id_mascota" onchange="this.form.submit()">
          <option value="">Todas las mascotas</option>
          <?php foreach ($mascotasVac as $mv): ?>
            <option value="<?= (int)$mv['id_mascota'] ?>" <?= (int)$mv['id_mascota'] === $idMascotaVac ? 'selected' : '' ?>><?= htmlspecialchars($mv['nombre'] . ' (' . $mv['especie'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($mascotaVac): ?>
        <p class="nota-campo" style="margin: 0;">Se muestran solo las vacunas de <?= htmlspecialchars((string)$mascotaVac['especie']) ?> y el historial de <?= htmlspecialchars((string)$mascotaVac['nombre']) ?>.</p>
      <?php endif; ?>
    </form>

    <div class="panel-inicio">
    <!-- Columna Izquierda -->
        <div class="columna-lateral">
          <div class="tarjeta"> <!-- Al darle clic en agregar te va a abrir un text ahi pones el nombre de la nueva vacuna y ya, despues veo como se hace eso-->
            <h2>Lista de Vacunas</h2>

            <div class="barra-acciones-busqueda">           
                <div class="busqueda-barra" role="search">
                    <label class="visualmente-oculto" for="buscarVacuna">Buscar vacuna</label>
                    <input class="campo buscador-inteligente" id="buscarVacuna" type="search" placeholder="Buscar vacunas" autocomplete="off">
                </div>

                <button type="button" class="btn" onclick="abrirAgregar()">Agregar vacuna</button>    
            </div>
            
            <div class="tabla-envoltura">
                <table id="listaVacuna">
                  <thead>
                    <tr>
                      <th>Vacunas</th>
                      <th>Especie</th>
                      <th>Acciones</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($lista_vacunas as $v): ?>
                          <tr class="fila-vacuna">
                            <td><?= htmlspecialchars($v['nombre']) ?></td>
                            <td><?= htmlspecialchars($v['nombre_especie']) ?></td>
                            <td> 
                              <button type="button" class="btn" onclick='abrirEditar(<?= (int)$v["id"] ?>,<?= json_encode($v["nombre"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>,<?= (int)$v["especie"] ?>)'>Editar</button>
                              <button type="button" class="btn" onclick='abrirEliminar(<?= (int)$v["id"] ?>,<?= json_encode($v["nombre"] . " (" . ($v["nombre_especie"] ?? "") . ")", JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Eliminar</button>
                            </td>
                          </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>  
            </div>          
          </div>
        </div>

      <!-- Columna Derecha -->
        <div class="columna-principal">
            <div class="tarjeta">
              <h2>Historial de vacunas</h2> 
              <div class="tabla-envoltura">
                <table> <!-- Tabla de historial de vacunas -->
                  <thead>
                    <tr>
                      <th>Mascota</th>
                      <th>Fecha</th>
                      <th>Vacuna</th>
                      <th>Próxima aplicación</th>
                    </tr>
                  </thead>
                  <tbody id="tablaMascotas">
                    <?php if (count($vacunas) > 0) : ?>
                        <?php foreach ($vacunas as $v): ?>
                            <tr>
                                <td><?= htmlspecialchars($v['mascota']) ?></td>
                                <td><?= !empty($v['fecha_aplicacion']) ? formatearFechaEsp(htmlspecialchars((string)$v['fecha_aplicacion'])) : 'Sin fecha' ?></td>
                                <td><?= htmlspecialchars($v['tipo_vacunas']) ?></td>
                                <td><?= !empty($v['fecha_proxima']) ? formatearFechaEsp(htmlspecialchars((string)$v['fecha_proxima'])) : 'Sin fecha' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center;">
                                No hay vacunas registradas
                            </td>
                        </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <div class="tarjeta">   
                <h2>Historial de desparasitaciones</h2>
                <div class="tabla-envoltura"> <!-- Tabla de desparacitaciones -->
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
                    <tbody id="tablaDespara">
                      <?php if (count($desparasitaciones) > 0): ?>
                        <?php foreach ($desparasitaciones as $d): ?>
                            <tr>
                              <td><?= htmlspecialchars($d['mascota']) ?></td>                        
                              <td><?= date('d/m/Y', strtotime($d['fecha'])) ?></td>                        
                              <td><?= htmlspecialchars($d['tipo']) ?></td>                        
                              <td><?= htmlspecialchars($d['producto_utilizado']) ?></td>                        
                              <td><?= htmlspecialchars((string)$d['dosis']) ?></td>                        
                              <td><?= date('d/m/Y', strtotime($d['proxima_aplicacion'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                      <?php else: ?>
                        <tr>
                          <td colspan="7" style="text-align: center;">
                            No hay desparasitaciones registradas
                          </td>
                        </tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                </div>
            </div>
        </div>
    </div>
    </main>
</div>


<!-- Modal para agregar -->
<!--<dialog id="modalAgregar" class="inventario-dialog"> -->
<dialog class="jaula-dialog" id="modalAgregar" aria-labelledby="titulo-agregar">
    <div class="jaula-dialog-encabezado">
        <h2 id="titulo-agregar">Nueva vacuna</h2>
        <button type="button" class="jaula-dialog-cerrar" onclick="cerrarAgregar()" aria-label="Cerrar">×</button>
    </div>

    <div class="jaula-dialog-contenido">
        <form id="formAgregar" method="POST" action="../controllers/veterinaria_vacunas.php">
          <input type="hidden" name="accion" value="agregarVacuna">

            <?php if ($modalError === 'agregar' && $mensajeError !== ''): ?>
                <div class="msg-error"> <?php echo htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>

              <label class="label-campo">Nombre:</label>
              <input type="text" class="campo" id="nombreAgregar" name="nombre" maxlength="50" placeholder="Nombre de la vacuna" required value="<?php echo $modalError === 'agregar' ? htmlspecialchars($oldNombre) : '' ?>">

              <label class="label-campo">Especie:</label>
              <select class="campo" id="especieAgregar" name="especie" required>
                  <option value="" selected disabled>Elige una especie</option>

                  <?php foreach ($especies as $e): ?>
                  <option value="<?= (int)$e['id'] ?>" <?php echo ($modalError === 'agregar' && (string)$oldEspecie === (string)$e['id']) ? 'selected' : '' ?>> 
                        <?= htmlspecialchars($e['nombre']) ?>
                    </option>
                  <?php endforeach; ?>
              </select>

              <!--<div class="inventario-dialog-acciones"> -->
              <div class="jaula-dialog-acciones">
                <button type="button" class="btn-secundario" onclick="cerrarAgregar()">Cancelar</button>
                <button type="submit" class="btn">Guardar vacuna</button>
              </div>
        </form>
</dialog>


<!-- Modal para editar -->
<!--<dialog id="modalEditar" class="inventario-dialog"> --> 
<dialog class="jaula-dialog" id="modalEditar" aria-labelledby="titulo-editar">

    <div class="jaula-dialog-encabezado">
        <h2 id="titulo-editar">Editar vacuna</h2>
        <button type="button" class="jaula-dialog-cerrar" onclick="cerrarEditar()" aria-label="Cerrar">×</button>
    </div>

    <div class="jaula-dialog-contenido"> 
        <form id="formEditar" method="POST" action="../controllers/veterinaria_vacunas.php">
          <input type="hidden" name="accion" value="editarVacuna">
          <input type="hidden" name="id" id="idEditar" value="<?php echo $modalError === 'editar' ? htmlspecialchars($oldId) : '' ?>">

          <?php if ($modalError === 'editar' && $mensajeError !== ''): ?>
            <div class="msg-error"> <?php echo htmlspecialchars($mensajeError) ?> </div>
          <?php endif; ?>

          <label class="label-campo">Nombre:</label>
              <input type="text" class="campo" id="nombreEditar" name="nombre" maxlength="50" value="<?php echo $modalError === 'editar' ? htmlspecialchars($oldNombre) : '' ?>" required>

          <label class="label-campo">Especie:</label>
          <select class="campo" id="especieEditar" name="especie" required>
              <option value="" selected disabled>Elige una especie</option>
              <?php foreach ($especies as $e): ?>
                  <option value="<?= (int)$e['id'] ?>" <?php echo ($modalError === 'editar' && (string)$oldEspecie === (string)$e['id']) ? 'selected' : '' ?>>
                      <?= htmlspecialchars($e['nombre']) ?>
                  </option>
              <?php endforeach; ?>
          </select>

          <!--<div class="inventario-dialog-acciones"> -->
            <div class="jaula-dialog-acciones">
            <button type="button" class="btn-secundario" onclick="cerrarEditar()"> Cancelar </button>
            <button type="submit" class="btn">Guardar cambios</button>
          </div>
        </form>
    </div>
</dialog>


<!-- Modal para eliminar -->
<!-- <dialog id="modalEliminar" class="inventario-dialog"> --> 
 <dialog class="jaula-dialog" id="modalEliminar" aria-labelledby="titulo-eliminar">
    <div class="jaula-dialog-encabezado">
        <h2 id="titulo-eliminar">Eliminar vacuna</h2>
        <button type="button" class="jaula-dialog-cerrar" onclick="cerrarEliminar()" aria-label="Cerrar">×</button>
    </div>

    <div class="jaula-dialog-contenido">
        <?php if ($modalError === 'eliminar' && $mensajeError !== ''):  ?>
            <div class="msg-error"> <?php echo htmlspecialchars($mensajeError) ?> </div>
        <?php endif; ?>

        <p>¿Seguro que deseas eliminar esta vacuna?</p>
        <strong id="vacunaEliminar"> <?php echo htmlspecialchars($nombreEliminar)?> </strong>
      
        <form method="POST" action="../controllers/veterinaria_vacunas.php">
            <input type="hidden" name="accion" value="eliminarVacuna">
            <input type="hidden" name="id" id="idEliminar" value="<?php echo $modalError === 'eliminar' ? htmlspecialchars($oldId) : '' ?>">
            <!--<div class="inventario-dialog-acciones"> -->
            <div class="jaula-dialog-acciones">
              <button type="button" class="btn-secundario" onclick="cerrarEliminar()">No</button>
              <button type="submit" class="btn btn-eliminar">Sí, eliminar</button>
            </div>
        </form>
    </div>
</dialog>





<script>
    
const cuerpoTablaVacunas = document.querySelector('#listaVacuna tbody');
const buscarVacuna = document.getElementById('buscarVacuna');

const normalizarTexto = (texto) => (texto || '')
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .trim();

if (cuerpoTablaVacunas && buscarVacuna) {

    const filaSinResultados = document.createElement('tr');

    filaSinResultados.innerHTML = `
        <td colspan="3" style="text-align: center;">
            No se encontraron vacunas con esa búsqueda.
        </td>
    `;

    filaSinResultados.hidden = true;
    cuerpoTablaVacunas.appendChild(filaSinResultados);

    buscarVacuna.addEventListener('input', () => {

        const termino = normalizarTexto(buscarVacuna.value);
        let coincidencias = 0;

        cuerpoTablaVacunas.querySelectorAll('tr.fila-vacuna').forEach((fila) => {

            const texto = normalizarTexto(
                Array.from(fila.cells)
                    .slice(0, 2)
                    .map(celda => celda.textContent)
                    .join(' ')
            );

            fila.hidden = !texto.includes(termino);

            if (!fila.hidden) coincidencias++;
        });

        filaSinResultados.hidden = coincidencias > 0;
    });
}

function limpiarError(idModal) {
    const msj_error = document.querySelector('#' + idModal + ' .msg-error');
    if (msj_error) {
        msj_error.remove();
    }
}

//agregar
function abrirAgregar() {
    limpiarError('modalAgregar');
    document.getElementById('nombreAgregar').value = '';
    document.getElementById('especieAgregar').value = '';
    document.getElementById('modalAgregar').showModal();
}

function cerrarAgregar() {document.getElementById('modalAgregar').close();}


// editar
function abrirEditar(id, nombre, especie) {
    limpiarError('modalEditar');
    document.getElementById('idEditar').value = id;
    document.getElementById('nombreEditar').value = nombre;
    document.getElementById('especieEditar').value = especie;

    document.getElementById('modalEditar').showModal();
}

function cerrarEditar() {document.getElementById('modalEditar').close();}


//eliminar
function abrirEliminar(id, nombre) {
    limpiarError('modalEliminar');
    document.getElementById('idEliminar').value = id;
    document.getElementById('vacunaEliminar').textContent = nombre;

    document.getElementById('modalEliminar').showModal();
}

function cerrarEliminar() {
    document.getElementById('modalEliminar').close();
}

<?php if ($modalError === 'agregar'): ?>
    document.getElementById('modalAgregar').showModal();
<?php elseif ($modalError === 'editar'): ?>
    document.getElementById('modalEditar').showModal();
<?php elseif ($modalError === 'eliminar'): ?>
    document.getElementById('modalEliminar').showModal();
<?php endif; ?>

</script>

</body>
</html>
