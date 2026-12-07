<?php  require_once __DIR__ . '/../controllers/citas.php';
if (session_status() === PHP_SESSION_NONE)
{
  session_start();
}
// El rol Cajero solo entra a Clientes, Corte de caja, Ventas y Adopcion y venta
if (strtolower(trim((string)($_SESSION['rol'] ?? ''))) === 'cajero') {
    header('Location: inicio.php');
    exit();
}
// "+ Agendar cita" solo para quien puede cobrar el anticipo en caja
require_once __DIR__ . '/../models/CorteCaja.php';
$puedeOperarCajaSesion = CorteCaja::puedeOperarCaja(ConexionDB::obtenerConexion(), (int)($_SESSION['id_empleado'] ?? 0), (string)($_SESSION['rol'] ?? ''));

?>

<!-- se encrga de mostrar todas las citas pendientes -->
<?php
  // unicamente llama a funciones dentro de cotroller, de ahi saca los datos
  // y los muestra dentro de otro div
  // $empleado_asociado = $_SESSION['empleado_asociado'] ?? null;
  // echo "Empleado: " . $empleado_asociado;

  // echo $usuario="User: " . $_SESSION['usuario'];

  // $consultarEmpleado = consultarEmpleado($usuario);
  $datos = estraerDatosConsultas();
  $servicios = serviciosIdYNombre();
  $miNombre = strtolower(nombreDelUsuario((string)($_SESSION['usuario'] ?? '')));


  function mostrarProximasCitas(array $datos,array $servicios,string $miNombre)
  {
    $responsables = responsablesNombreEId();
    $ahora = date('Y-m-d H:i:s');
    foreach ($datos as $d)
    {
      $estadocita = trim($d['estado_cita'] ?? '');
      if ($estadocita == "pendiente")
      {
        $esVencida = !empty($d['fecha']) && ($d['fecha'] < $ahora);
        $esFutura = !empty($d['fecha']) && (strtotime((string)$d['fecha']) > time());
        $onclickConsulta = $esFutura ? 'onclick="return confirm(\'Esta cita está programada para una fecha futura (' . htmlspecialchars($d['fecha']) . '). ¿Desea iniciar la atención ahora?\');"' : '';
      ?>
        <tr data-nombre="<?php echo htmlspecialchars(mb_strtolower((string)$d['nombre'])); ?>" data-fecha="<?php echo htmlspecialchars(strtolower((string)$d['fecha'])); ?>">
          <td><?php echo htmlspecialchars($d['nombre']); ?> </td>
          <td><?php echo htmlspecialchars($d['mascota']); ?> </td>
          <td>
            <?php echo htmlspecialchars($d['fecha']); ?>
            <?php if ($esVencida): ?>
              <span class="estado-chip" style="background:#dc3545; color:#fff; font-size:11px; padding:2px 6px; border-radius:4px; margin-left:6px;">Vencida</span>
            <?php endif; ?>
          </td>
          <td><?php echo htmlspecialchars($d['motivo']); ?></td>
          <td><?php echo htmlspecialchars($servicios[$d['servicio']] ?? 'Sin servicio'); ?></td>
          <td><?php echo htmlspecialchars($responsables[$d['empleado']] ?? 'Sin Responsable'); ?></td>

          <?php if (($miNombre !== '' && strtolower($responsables[$d['empleado']] ?? '') === $miNombre) || strtolower((string)($_SESSION['rol'] ?? '')) === 'admin') { ?>
          <td>
            <a class="btn btn-chico" href="../controllers/atender_cita.php?id_consulta=<?php echo urlencode((string)$d['id_consulta']); ?>" <?php echo $onclickConsulta; ?>>Consulta</a>
            <a class="btn btn-chico btn-peligro" onclick="cancelarCita(<?php echo $d['id_consulta']; ?>, event)">Cancelar</a>
            <a class="btn btn-chico btn-aviso btn-chico" href="reprogramar_cita.php?id_consulta=<?php echo urlencode((string)$d['id_consulta']); ?>">Reprogramar</a>
            <?php if ($esVencida): // solo cuando la hora de la cita ya paso ?>
            <a class="btn btn-chico btn-peligro" onclick="noAsistioCita(<?php echo $d['id_consulta']; ?>, event)">No asistió</a>
            <?php endif; ?>
          </td>
          <?php
          }else
              {
                ?><td><h3>Solo el responsable puede ejecutar esta acción.</h3></td><?php
              }
          ?>
        </tr>
      <?php }
    }
  }

  // unicamente llama a funciones dentro de cotroller, de ahi saca los datos
  // y los muestra dentro de otro div
  function mostrarCitasAtendidas(array $datos,array $servicios)
  {
    // $datos = estraerDatosConsultas();

    // arregl oque traiga todos los servicios del servidor, una sola consluta
    // junto con los servidores sera tambine el id, con esos 2 datos
    //$responsables = responsablesNombreEId();
    $porCobrar = array_column(PagosAdmin::citasPorCobrar(ConexionDB::obtenerConexion()), 'id');
    foreach ($datos as $d)
    {
      $estadocita = trim($d['estado_cita'] ?? '');
      if ($estadocita == "atendida" && in_array((int)$d['id_consulta'], $porCobrar))
      {?>
        <tr data-nombre="<?php echo htmlspecialchars(mb_strtolower((string)$d['nombre'])); ?>" data-fecha="<?php echo htmlspecialchars(strtolower((string)$d['fecha'])); ?>">
          <td><?php echo htmlspecialchars($d['nombre']); ?> </td>
          <td><?php echo htmlspecialchars($d['mascota']); ?> </td>
          <td><?php echo htmlspecialchars($d['fecha']); ?> </td>
          <td><?php echo htmlspecialchars($d['motivo']); ?></td>
          <td><?php echo htmlspecialchars($servicios[$d['servicio']] ?? 'Sin servicio'); ?></td>
          
          <td>
            <a class="btn" href="Ventas.php?cita=<?php echo (int)$d['id_consulta']; ?>#pagos">Pagar</a>
          </td>

        </tr>
      <?php }
    }
  }

  function mostrarCanseladas(array $datos,array $servicios, string $miNombre)
  {
    $responsables = responsablesNombreEId();
    foreach ($datos as $d)
    {
      $estadocita = trim($d['estado_cita'] ?? '');
      if ($estadocita == "cancelada" && $d['estado'] !== 'No asistio' && $d['estado'] !== 'No asistió')
      {?>
        <tr data-nombre="<?php echo htmlspecialchars(mb_strtolower((string)$d['nombre'])); ?>" data-fecha="<?php echo htmlspecialchars(strtolower((string)$d['fecha'])); ?>">
          <td><?php echo htmlspecialchars($d['nombre']); ?> </td>
          <td><?php echo htmlspecialchars($d['mascota']); ?> </td>
          <td><?php echo htmlspecialchars($d['fecha']); ?> </td>
          <td><?php echo htmlspecialchars($d['motivo']); ?></td>
          <td><?php echo htmlspecialchars($servicios[$d['servicio']] ?? 'Sin servicio'); ?></td>
          <td><?php echo htmlspecialchars($responsables[$d['empleado']] ?? 'Sin Responsable'); ?></td>

        </tr>
      <?php }
    }
  }

    function mostrarInAsistidas(array $datos,array $servicios)
    {
      $responsables = responsablesNombreEId();
      foreach ($datos as $d)
      {
        if ($d['estado'] === 'No asistio' || $d['estado'] === 'No asistió')
        {?>
          <tr data-nombre="<?php echo htmlspecialchars(mb_strtolower((string)$d['nombre'])); ?>" data-fecha="<?php echo htmlspecialchars(strtolower((string)$d['fecha'])); ?>">
            <td><?php echo htmlspecialchars($d['nombre']); ?> </td>
            <td><?php echo htmlspecialchars($d['mascota']); ?> </td>
            <td><?php echo htmlspecialchars($d['fecha']); ?> </td>
            <td><?php echo htmlspecialchars($d['motivo']); ?></td>
            <td><?php echo htmlspecialchars($servicios[$d['servicio']] ?? 'Sin servicio'); ?></td>
            <td><?php echo htmlspecialchars($responsables[$d['empleado']] ?? 'Sin Responsable'); ?></td>

          </tr>
        <?php }
      }
    }
  
?>




<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Citas</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <script src="js/citas.js?v=20261207"></script>
</head>

<body>

  <header>
    </div>
  </header>
  <div class="layout">

    <?php $paginaActiva = 'citas';
    include __DIR__ . '/layout/sidebar.php'; ?>

    
  <main>
    
    <div id="contenedor-modal"></div>
    <div id="mainAOcultar">

        <div class="migaja">Gestión de citas /</div>
        <div class="encabezado-pagina">
          <h1>Citas</h1>
        </div>

        <div class="tarjeta">
      
      <?php if ($puedeOperarCajaSesion): ?>
      <div class="barra-acciones">
        <a class="btn" href="agendarCita.php">+ Agendar cita</a>
      </div>
      <?php endif; ?>

      <?php if (isset($_SESSION['error'])): ?>
        <div class="msg-error">
          <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
      <?php endif; ?>

      
      <?php 
        $exito = $_GET['exito'] ?? '';
        if ($exito === '1')
        {
          unset($_SESSION['error']);
          ?> <div class="msg-success" role="status">La cita se agendó correctamente.</div> <?php
        } 
        elseif ($exito === '2')
        {
          unset($_SESSION['error']);
          ?> <div class="msg-success" role="status">La consulta se guardó correctamente.</div> <?php
        }
        elseif ($exito === '3')
        {
          ?> <div class="msg-success" role="status">La cita se canceló. Lo pagado no se devuelve.</div> <?php
        }
        elseif ($exito === '4')
        {
          ?> <div class="msg-success" role="status">La cita se marcó como No asistió.</div> <?php
        }
        elseif ($exito === '5')
        {
          ?> <div class="msg-success" role="status">La cita se reprogramó correctamente.</div> <?php
        }
        elseif ($exito === '0')
        {
          ?> <div class="msg-error" role="alert">No se pudo completar la acción. Recarga la página e inténtalo de nuevo.</div> <?php
        }
      ?>

      

      <div class="contenedor_citas">
        <!-- <div class="boton_control">
          <button type="button" onclick="mostrarSeccion('espera', event)" class="btn btn_active active">En espera</button>
          <button type="button" onclick="mostrarSeccion('atendidas', event)" class="btn btn_active">Atendidas</button>
        </div> -->
        <div></div>

        <style>
          .contenedor-busqueda {
            display: flex;
            align-items: center;
            gap: 15px; /* Espacio de separación entre cada elemento */
            width: 100%;
        }

        .contenedor-busqueda input.campo {
            flex: 1; /* Hace que el campo de texto crezca y ocupe el espacio del centro */
        }
        </style>


        <div class="contenedor-busqueda">
          <h3>Buscar</h3>
          <input type="text" class="campo" id="buscarNombre" name="motivoConsulta" placeholder="Nombre Ej. Juan Pérez">
          <select class="select" id="fecha">
            <option value="todos">Todas</option>
            <option value="hoy">Hoy</option>
            <option value="semana">Esta semana</option>
            <option value="mes">Este mes</option>
          </select>
      </div>
        

        <div class="panel_contenido">
          <!-- Sección de espera  -->
          

          <div class="contenedor_citas">
            <div class="boton_control">
              <button type="button" onclick="mostrarSeccion('espera', event)" class="btn btn_active active btn-chico">En espera</button>
              <button type="button" onclick="mostrarSeccion('atendidas', event)" class="btn btn_active btn-chico">Atendidas</button>
              <button type="button" onclick="mostrarSeccion('canseladas', event)" class="btn btn_active btn-chico">Canceladas</button>
              <button type="button" onclick="mostrarSeccion('no_asistio', event)" class="btn btn_active btn-chico">No asistió</button>

            </div>

            <div id="seccion_espera" class="seccion-panel">
              <h3>Citas en espera</h3>
              <div class="tabla-envoltura"> 
                <table>
                  <thead>
                    <tr>
                      <th>Nombre del dueño:</th>
                      <th>Mascota:</th>
                      <th>Fecha:</th>
                      <th>Observaciones del cliente:</th>
                      <th>Servicio:</th>
                      <th>Responsable:</th>
                      <th>Acciones:</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php mostrarProximasCitas($datos, $servicios, $miNombre); ?>
                  </tbody>
                </table>
              </div>
              
            </div>
              
              <!-- Sección de atendidos-->
              <div id="seccion_atendidos" class="seccion-panel oculto">
                <h3>Citas atendidas (pendientes de pago)</h3>
                <div class="tabla-envoltura"> 
                <table>
                  <thead>
                    <tr>
                      <th>Nombre del dueño:</th>
                      <th>Mascota:</th>
                      <th>Fecha:</th>
                      <th>Observaciones del cliente:</th>
                      <th>Servicio:</th>
                      <th>Acciones:</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php mostrarCitasAtendidas($datos, $servicios, $miNombre); ?>
                  </tbody>
                </table>
              </div>
              </div>

              <div id="seccion_canselado" class="seccion-panel oculto">
              <h3>Citas canceladas</h3>
              <div class="tabla-envoltura"> 
                <table>
                  <thead>
                    <tr>
                      <th>Nombre del dueño:</th>
                      <th>Mascota:</th>
                      <th>Fecha:</th>
                      <th>Observaciones del cliente:</th>
                      <th>Servicio:</th>
                      <th>Responsable:</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php mostrarCanseladas($datos, $servicios, $miNombre); ?>
                  </tbody>
                </table>
              </div>
              </div>

              <div id="seccion_no_asitio" class="seccion-panel oculto">
              <h3>No asistió a la cita</h3>
              <div class="tabla-envoltura"> 
                <table>
                  <thead>
                    <tr>
                      <th>Nombre del dueño:</th>
                      <th>Mascota:</th>
                      <th>Fecha:</th>
                      <th>Observaciones del cliente:</th>
                      <th>Servicio:</th>
                      <th>Responsable:</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php mostrarInAsistidas($datos, $servicios); ?>
                  </tbody>
                </table>
              </div>

            </div>
          </div>

        </div>
      </div>
    
        </div>
      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

</body>

</html>
