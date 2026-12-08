<?php
  if (!isset($_SESSION)) {
    session_start();
  }

  // posible codigo sensible
  if (!isset($_SESSION['usuario']))
  {
    header("Location: ../views/login.php");
    exit();
  }
  // "+ Agendar cita" solo para quien puede cobrar el anticipo en caja
  require_once __DIR__ . '/../models/conexion_db.php';
  require_once __DIR__ . '/../models/CorteCaja.php';
  require_once __DIR__ . '/../models/inicio.php';
  $puedeOperarCajaSesion = CorteCaja::puedeOperarCaja(ConexionDB::obtenerConexion(), (int)($_SESSION['id_empleado'] ?? 0), (string)($_SESSION['rol'] ?? ''));
  $fechaHoyInicio = (new DateTime())->format('Y-m-d');
  $datosInicio = [
    'citas' => inicio::cantidadCitas($fechaHoyInicio),
    'numCitasPagos' => inicio::cantidadCitasPorCobrar(),
    'numMascotas' => inicio::cantidaDeMascotas(),
    'numProductosStockBajo' => inicio::cantidadProductosStockBajo(),
    'citasHoy' => inicio::citasDeHoy($fechaHoyInicio),
  ];
?>

<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Inicio</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <script>window.__INICIO_DATOS__ = <?= json_encode($datosInicio, JSON_UNESCAPED_UNICODE) ?>;</script>
  <script src="js/inicio.js?v=20261206"></script>
</head>

<body>

  <div class="layout">

  <?php $paginaActiva = 'inicio'; include __DIR__ . '/layout/sidebar.php'; ?>

    <main>
      <div class="migaja">Panel principal /</div>
      <div class="encabezado-pagina">
        <h1>Inicio</h1>
      </div>

      <div class="resumen">
        <div class="resumen-item">
          <span class="resumen-titulo">Citas de hoy</span>
          <span class="resumen-cifra" id="citas-hoy"></span>
        </div>
        <div class="resumen-item">
          <span class="resumen-titulo">Citas por cobrar</span>
          <span class="resumen-cifra" id="citasPorCobrar"></span>
        </div>
        <div class="resumen-item">
          <span class="resumen-titulo">Mascotas registradas</span>
          <span class="resumen-cifra" id='numMascotas'></span>
        </div>
        <div class="resumen-item">
          <span class="resumen-titulo">Productos con stock bajo</span>
          <span class="resumen-cifra" id='StockBajo'></span>
        </div>
      </div>

      <div class="panel-inicio">

        <div class="tarjeta columna-principal">
          <h2>Citas de hoy</h2>
          <div class="tabla-envoltura">
            <table>
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Dueño</th>
                  <th>Motivo</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody id="tablaCitas">


              <!-- <tr>
                <td>2026-10-11 10:30</td>
                <td>Nombre del dueño</td>
                <td>Revisión general</td>
                <td><span class="estado-chip estado-atendida">Atendida</span></td>
              </tr>
                <td>2026-10-11 13:30</td>
                <td>Nombre del dueño</td>
                <td>Control de peso</td>
                <td><span class="estado-chip estado-atendida">Atendida</span></td>
              </tr>
         -->

              </tbody>
            </table>
          </div>
          <a class="enlace-pie" href="citas.php">Ver todas las citas</a>
        </div>

        <div class="columna-lateral">

          <div class="tarjeta">
            <h2>Accesos rápidos</h2>
            <div class="lista-accesos">
              <?php if ($puedeOperarCajaSesion): ?>
              <a class="btn btn-chico" href="agendarCita.php">+ Agendar cita</a>
              <?php endif; ?>
              <a class="btn btn-chico" href="agregar_mascota.php">+ Agregar mascota</a>
              <a class="btn btn-chico" href="agregar_cliente.php">+ Agregar cliente</a>
              <a class="btn btn-secundario btn-chico" href="inventario.php">Ver inventario</a>
            </div>
          </div>

          <div class="tarjeta" id="targeta">
            <h2>Alertas</h2>
            <!-- <div class="alerta-item">5 productos por debajo del stock mínimo</div>
            <div class="alerta-item">3 citas atendidas pendientes de pago</div> -->
          </div>

        </div>

      </div>

      <div style="margin-top: 20px; text-align: right;">
        <a href="../../banca_simulada/banca_cliente.php" target="_blank" rel="noopener noreferrer">
          Banca simulada
        </a>
      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

</body>

</html>