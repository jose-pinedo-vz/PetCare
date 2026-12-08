<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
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

$citas = extraerCitasHoy();


?>



<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Inicio</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>

  <div class="layout">

  <?php $paginaActiva = 'veterinaria'; include __DIR__ . '/layout/sidebar.php'; ?>

    <main>
      <div class="migaja">Veterinaria /</div>
      <div class="encabezado-pagina">
        <h1>Veterinaria</h1>
      </div>

      <div class="panel-inicio">
        <div class="tarjeta columna-principal">
          <h2>Citas de hoy</h2>
          <div class="tabla-envoltura">
            <table> <!-- En esta tabla se muestran las citas del veterinario, no se si eso tambien me tocaba a mi desde front, si fuera asi avisame porfas -->
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Dueño</th>
                  <th>Motivo</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody id="tablaCitas">
                <?php if (count($citas) > 0) { ?>
                    <?php foreach ($citas as $c): ?>
                        <?php $atendida = (int)$c['atendido'] === 1; ?>
                          <tr>
                            <td><?= htmlspecialchars($c['fecha']) ?></td>
                            <td><?= htmlspecialchars($c['cliente']) ?></td>
                            <td><?= htmlspecialchars($c['motivo_de_consulta']) ?></td>
                            <td>
                                <span class="estado-chip <?= $atendida ? 'estado-atendida' : 'estado-espera' ?>">
                                    <?= $atendida ? 'Atendida' : 'Pendiente' ?>
                                </span>
                            </td>
                          </tr>
                    <?php endforeach; ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="4" style="text-align: center;">No hay citas para el día de hoy en este momento</td>
                    </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        <a class="enlace-pie" href="citas.php">Ver todas las citas</a>
        </div>

        <div class="columna-lateral">
          <div class="tarjeta">
            <h2>Accesos rápidos</h2>
            <?php if (!empty($_SESSION['error_generar'])): ?>          
                <div class="msg-error">
                    <?= htmlspecialchars($_SESSION['error_generar']) ?>
                </div>                        
                <?php unset($_SESSION['error_generar']); ?>          
            <?php endif; ?>

            <div class="lista-accesos">
              <?php
                // "Nueva consulta" agenda con anticipo: solo para quien puede operar caja
                require_once __DIR__ . '/../models/CorteCaja.php';
                if (CorteCaja::puedeOperarCaja(ConexionDB::obtenerConexion(), (int)($_SESSION['id_empleado'] ?? 0), (string)($_SESSION['rol'] ?? ''))):
              ?>
              <a class="btn" href="agendarCita.php">Nueva consulta</a>
              <?php endif; ?>
              <a class="btn" href="citas.php">Ver citas</a>
              <a class="btn" href="veterinaria_mascota.php">Ver mis pacientes</a>
              <a class="btn" href="veterinaria_vacunas.php">Agregar vacuna</a>
              
              <button type="button" class="btn" onclick="abrirAcceso()">Acceder como otro veterinario</button>

              <form method="POST" action="../controllers/veterinaria_acceso.php">
                <input type="hidden" name="accion" value="generarCodigo">
                <button type="submit" class="btn">Compartir acceso temporal</button>
              </form>

              <input type="text" class="campo" id="codigo"
                  value="<?= htmlspecialchars($_SESSION['codigo_generado'] ?? '') ?>"
                  placeholder="Código de acceso" readonly>

              <?php unset($_SESSION['codigo_generado']); ?>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>

  <dialog id="modalAcceso" class="inventario-dialog">
    <h2>Acceder como otro veterinario</h2>
    <form method="POST" action="../controllers/veterinaria_acceso.php">
      <input type="hidden" name="accion" value="validarCodigo">
          <?php if (!empty($_SESSION['error_acceso'])): ?>
            <div class="msg-error">
              <?= htmlspecialchars($_SESSION['error_acceso']) ?>
            </div>
          <?php endif; ?>

          <label class="label-campo">Código de acceso:</label>
          <input type="text" class="campo" name="codigo" placeholder="Introduce el código" maxlength="8" minlength="8" pattern="[0-9]{8}" inputmode="numeric" required>
          <?php if (!empty($_SESSION['error_generar'])): ?>
              <div class="msg-error">
                  <?= htmlspecialchars($_SESSION['error_generar']) ?>
              </div>
            <?php unset($_SESSION['error_generar']); ?>
          <?php endif; ?>
          <div class="inventario-dialog-acciones">
              <button type="button" class="btn-secundario" onclick="cerrarAcceso()">Cancelar</button>
              <button type="submit" class="btn">Acceder</button>
          </div>
    </form>        
  </dialog>
<script>

function abrirAcceso() {
    document.getElementById('modalAcceso').showModal();
}

function cerrarAcceso() {
    document.getElementById('modalAcceso').close();
}

<?php if (!empty($_SESSION['error_acceso'])): ?>

    abrirAcceso();

    <?php unset($_SESSION['error_acceso']); ?>

<?php endif; ?>

</script>

</body>
</html>
