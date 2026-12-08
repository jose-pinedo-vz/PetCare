<?php
require_once __DIR__ . '/../controllers/citas.php';
require_once __DIR__ . '/../models/PagosAdmin.php';
require_once __DIR__ . '/../models/CorteCaja.php';
include __DIR__ . '/pagar_vents.php'; 

// Mostrar nombre del usuario
if (session_status() === PHP_SESSION_NONE)
{
  session_start();
}
if (!isset($_SESSION['usuario']))
{
  header("Location: ../views/login.php");
  exit();
}
$usuario=$_SESSION['usuario'];
$idEmpCaja = (int)($_SESSION['id_empleado'] ?? 0);
$tieneCajaAbierta = $idEmpCaja > 0 && CorteCaja::obtenerCorteAbierto(ConexionDB::obtenerConexion(), $idEmpCaja) !== null;
// Veterinario, estilista u hotelero no manejan caja: no pueden cobrar el anticipo
$puedeOperarCajaSesion = CorteCaja::puedeOperarCaja(ConexionDB::obtenerConexion(), $idEmpCaja, (string)($_SESSION['rol'] ?? ''));
// Mostrar nombre del usuario

if (empty($_SESSION['oldClave']) && empty($_SESSION['error'])) {
    unset($_SESSION['origen_agendar_cita']);
}
$vieneDeVeterinaria = ($_SESSION['origen_agendar_cita'] ?? '') === 'veterinaria';

?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Agendar cita</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <script src="js/agendarCitas.js?v=<?= filemtime(__DIR__ . '/js/agendarCitas.js') ?>"></script>
</head>


<!-- <dialog id="modalAnticipo">
  <h2>Cobrar anticipo</h2>
  <p>Cita #<span id="antIdCita"></span> — Total: $<span id="antTotal"></span></p>
  <label>Método</label>
  <select id="antMetodo">
    <option value="efectivo">Efectivo</option>
    <option value="tarjeta">Tarjeta</option>
  </select>
  <label>Monto</label>
  <input type="number" id="antMonto" step="0.01">
  <button type="button" id="btnConfirmarAnticipo">Confirmar</button>
  <button type="button" id="btnCerrarAnticipo">Cancelar</button>
</dialog> -->



<body>

  <div class="layout">
  <?php $paginaActiva = 'citas'; include __DIR__ . '/layout/sidebar.php'; ?>
  <main>
      <div class="migaja"><a href="citas.php" class="link-tenue">Gestión de citas</a> / Agendar</div>
      <div class="encabezado-pagina">
        <h1>Agendar cita</h1>
      </div>

      <div class="tarjeta">

    <?php if (!$puedeOperarCajaSesion): ?>
      <div class="msg-error">Tu puesto no maneja caja; pide a recepción o caja que agende la cita.</div>
    <?php elseif (!$tieneCajaAbierta): ?>
      <div class="msg-error">Debes abrir caja en <a href="corte_caja.php">Corte de caja</a> antes de agendar una cita con anticipo.</div>
    <?php endif; ?>

    <!-- mensaje en caso de algun error o mostrar informaicon nesesaria -->
    <?php if (isset($_SESSION['error'])): ?>
      <div class="msg-error">
        <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
      </div>
    <?php endif; ?>

    <!-- // mensaje de exito -->
    <?php if (($_GET['exito'] ?? '') === '1'): ?>
      <div class="alerta-exito">La cita se agendó correctamente.</div>
    <?php endif; ?>


    <!-- <form id="formCita" action="../controllers/citas.php" method="POST"> -->
    <!-- <form action="../controllers/citas.php?accion=agendar_cita" method="POST"> -->
    <form id="formCita" action="../controllers/citas.php?accion=agendar_cita" method="POST">
      <fieldset>
        <div id="datosSesion" data-id-empleado="<?php echo htmlspecialchars((string)($_SESSION['id_empleado'] ?? $_SESSION['id_usuario'] ?? '')); ?>"></div>
        <legend>Datos de la cita</legend>

          <!-- datos inviciles -->
        <input type="hidden" name="metodo_pago" id="hMetodoPago">
        <input type="hidden" name="monto_recibido" id="hMontoRecibido">
        <input type="hidden" name="referencia" id="hReferencia">
        <input type="hidden" name="numero_tarjeta" id="hNumeroTarjeta">
        <input type="hidden" name="vencimiento" id="hVencimiento">
        <input type="hidden" name="cvv" id="hCvv">
        <input type="hidden" name="titular" id="hTitular">



        <!-- demas codigo -->
        <div class="grid-formulario">
          <div>
            <label class="label-campo" for="claveCliente">Clave del cliente *:</label>
            <select class="campo" name="cliente" id="cliente" required>
              <?php
              if (!empty($_SESSION['oldClave'])) {
                  $idOld = $_SESSION['oldClave'];
                  unset($_SESSION['oldClave']);

                  $res = MostrarnombreCliente($idOld);
                  $fila = $res[0] ?? [];
                  $textoOpcion = $idOld . " - " . ($fila['nombre'] ?? '') . " " . ($fila['apellido'] ?? '');
                  ?>
                  <option value="<?= htmlspecialchars((string)$idOld) ?>"><?= htmlspecialchars($textoOpcion) ?></option>
              <?php } else { ?>
                  <option value="">Seleccione un Cliente</option>
              <?php } ?>
          </select>

              
          </div>

          <div>
            <label class="label-campo" for="fecha">Mascota *:</label>
            <select class="campo" name="mascota" id="mascota" required>
              <?php 
                $valorOldMascota = $_SESSION['oldMascota'] ?? '';
                unset($_SESSION['oldMascota']);
                $mascota = consultarMascota((int)$valorOldMascota);
                $mascota = $mascota['nombre'] ?? '';

                if (!empty($valorOldMascota))
                { ?> 
                  <option value="<?php echo htmlspecialchars((int)$valorOldMascota); ?>" selected>
                    <?php echo htmlspecialchars((string)$mascota); ?>
                  </option>
                <?php } 
                else 
                  { ?>
                    <option value="">Seleccione un cliente primero</option>
                  <?php } 
                ?>
            </select>
          </div>

          <div>
            <label class="label-campo" for="fecha">Fecha *:</label>
            <input type="date" class="campo" id="fecha" name="fecha" data-fecha="fecha" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
              max="<?php echo date('Y-m-d', strtotime('+1 year')); ?>"
              value="<?php echo htmlspecialchars((string)($_SESSION['oldFecha'] ?? '')); unset($_SESSION['oldFecha']); ?>">
          </div>

          <div>
            <label class="label-campo" for="duracion">Duración estimada (minutos) *:</label>
            <input type="number" class="campo" id="duracion" name="duracion" required min="1" max="480" placeholder="Elija primero un servicio." readonly
              value="<?php echo htmlspecialchars((string)($_SESSION['oldDuracion'] ?? '')); unset($_SESSION['oldDuracion']); ?>">
          </div>

          <div>
            <label class="label-campo" for="fecha">Servicio *:</label>
            <select class="campo" name="servicio" id="servicio" required>
              <?php 
                $valorOldServicio = $_SESSION['oldServicio'] ?? '';
                unset($_SESSION['oldServicio']); 
                // lo unico que tengo que hacer es sacar que servicio es el que me traigo
                $servicio = consultarServicio((int)$valorOldServicio);
                if (!empty($servicio) && !empty($valorOldServicio))
                { ?> 
                  <option value="<?php echo htmlspecialchars((string)$valorOldServicio); ?>" selected>
                    <?php echo htmlspecialchars($servicio['nombre']); ?>
                  </option>
                <?php } 
                else 
                  { ?>
                    <option value="">Seleccione un servicio</option>
                  <?php } 
                ?>
            </select>
          </div>

          <div class="campo-completo">
            <label class="label-campo" for="motivoConsulta">Observación *:</label>
            <input type="text" class="campo" id="motivoConsulta" name="motivoConsulta" placeholder="Ej. Revisión general, vacunación, malestar estomacal" required

              value="<?php echo htmlspecialchars((string)($_SESSION['oldMotivo'] ?? '')); unset($_SESSION['oldMotivo']); ?>">

          </div>

          <div>
            <label class="label-campo" for="responsable">Responsable *:</label>
            <select class="campo" name="responsable" id="responsable" required>
              <?php 
                $valorOldResponsable = $_SESSION['oldResponsable'] ?? '';
                unset($_SESSION['oldResponsable']); 
                

                $datosOldResponsable = !empty($valorOldResponsable) ? consultarResponsable((int)$valorOldResponsable) : false;
                if (is_array($datosOldResponsable))
                { 
                  $responsable = $datosOldResponsable['nombre'] . " " . $datosOldResponsable['apellido'];
                  ?> 
                  <option value="<?php echo htmlspecialchars((string)$valorOldResponsable); ?>" selected>
                    <?php echo htmlspecialchars($responsable); ?>
                  </option>
                <?php } 
                else 
                  { ?>
                    <option value="">Seleccione un responsable</option>
                  <?php } 
                ?>
            </select>
          </div>

          <div>
            <label class="label-campo" for="horarioConsulta">Horario de consulta *:</label>

            <select class="campo" name="horarioConsulta" id="horarioConsulta" required>
              <?php 
                $valorOldHorario = $_SESSION['oldHorario'] ?? '';
                unset($_SESSION['oldHorario']); 
                if (!empty($valorOldHorario))
                { ?> 
                  <option value="<?php echo htmlspecialchars((string)$valorOldHorario); ?>" selected>
                    <?php echo htmlspecialchars($valorOldHorario); ?>
                  </option>
                <?php } 
                else 
                  { ?>
                    <option value="">Seleccione una fecha y responsable primero</option>
                  <?php } 
                ?>
            </select>
          </div>



        </div>
       
      </fieldset>

      <div class="acciones-formulario">
        <?php if ($vieneDeVeterinaria): ?>
            <a class="btn btn-secundario btn-chico" href="veterinaria_mascota.php">Regresar</a>
        <?php else: ?>
            <a class="btn btn-secundario btn-chico" href="citas.php">Cancelar</a>
        <?php endif; ?>

        <!-- <button type="submit" class="btn btn-chico">Guardar cita</button> -->
        <button type="button" class="btn btn-chico" id="btnAnticipo" <?= !$tieneCajaAbierta ? 'disabled' : '' ?>>Agendar cita y anticipo</button>
        
      </div>
    </form>

      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

</body>
</html>
