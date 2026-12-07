<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header("Location: ../views/login.php");
    exit();
}
if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
    header("Location: inicio.php");
    exit();
}

require_once __DIR__ . '/../models/Empleados.php';
$empleados = Empleados::Listar_empleados_activos();
$empleadosEliminados = Empleados::listarEliminados();
if (empty($_SESSION['csrf_empleados'])) {
    $_SESSION['csrf_empleados'] = bin2hex(random_bytes(32));
}
$mensaje = $_SESSION['mensaje'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['mensaje'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Empleados</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>

  <div class="layout">

    <?php $paginaActiva = 'empleados';
    include __DIR__ . '/layout/sidebar.php'; ?>

  <main>
      <div class="migaja">Gestión de empleados /</div>
      <div class="encabezado-pagina">
        <h1>Empleados</h1>
      </div>

      <div class="tarjeta">

        <?php if ($mensaje !== ''): ?>
          <p class="msg-success"><?= htmlspecialchars($mensaje) ?></p>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <p class="msg-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <div class="barra-acciones-busqueda">
          <div class="busqueda-barra" role="search">
            <label class="visualmente-oculto" for="buscarEmpleado">Buscar empleado</label>
            <input class="campo buscador-inteligente" id="buscarEmpleado" type="search" placeholder="Buscar..." autocomplete="off">
          </div>
          <div class="barra-acciones">
            <button type="button" class="btn btn-secundario" id="btnEliminados">Empleados eliminados</button>
            <a class="btn" href="agregar_empleado.php">+ Agregar empleado</a>
          </div>
        </div>

    <!-- Esta tabla omite intencionalmente la dirección; sincroniza sus columnas con Listar_empleados_activos(). -->
    <div class="tabla-envoltura">
    <table class="tabla-ancha">
      <thead>
        <tr>
          <th>ID</th>
          <th>Nombre</th>
          <th>Apellido</th>
          <th>Teléfono</th>
          <th>Correo</th>
          <th>Puesto</th>
          <th>Especialidad</th>
          <th>Cédula profesional</th>
          <th>Fecha de contratación</th>
          <th>Horario</th>
          <th>Acciones</th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($empleados as $e): ?>
        <tr>
          <td><?= (int)$e['id_empleado'] ?></td>
          <td><?= htmlspecialchars($e['nombre']) ?></td>
          <td><?= htmlspecialchars($e['apellido']) ?></td>
          <td><?= htmlspecialchars($e['telefono']) ?></td>
          <td><?= htmlspecialchars($e['correo']) ?></td>
          <td><?= htmlspecialchars($e['puesto']) ?></td>
          <td><?= htmlspecialchars($e['especialidad'] ?? '') ?></td>
          <td><?= htmlspecialchars((string)($e['num_cedula_profesional'] ?? '')) ?></td>
          <td><?= htmlspecialchars(substr((string)($e['Fecha_de_contratacion'] ?? ''), 0, 10)) ?></td>
          <td><?= htmlspecialchars($e['horario']) ?></td>
          <td class="acciones">
            <a class="btn btn-chico" href="editar_empleado.php?id_empleado=<?= (int)$e['id_empleado'] ?>">Editar</a>
            <a class="btn btn-chico btn-peligro" href="eliminar_empleado.php?id=<?= (int)$e['id_empleado'] ?>&nombre=<?= urlencode($e['nombre']) ?>&apellido=<?= urlencode($e['apellido']) ?>">Eliminar</a>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
    </div>

      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

  <dialog class="producto-dialog" id="modalEliminados">
    <div class="producto-dialog-encabezado">
      <h1>Empleados eliminados</h1>
      <form method="dialog"><button class="producto-dialog-cerrar" aria-label="Cerrar">&times;</button></form>
    </div>
    <div class="detalle-cuerpo">
      <?php if (empty($empleadosEliminados)): ?>
        <p>No hay empleados eliminados.</p>
      <?php else: ?>
        <div class="tabla-envoltura">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Teléfono</th>
                <th>Correo</th>
                <th>Puesto</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($empleadosEliminados as $ee): ?>
                <tr>
                  <td><strong>#<?= (int)$ee['id_empleado'] ?></strong></td>
                  <td><?= htmlspecialchars($ee['nombre'] . ' ' . $ee['apellido']) ?></td>
                  <td><?= htmlspecialchars((string)$ee['telefono']) ?></td>
                  <td><?= htmlspecialchars((string)$ee['correo']) ?></td>
                  <td><?= htmlspecialchars((string)$ee['puesto']) ?></td>
                  <td>
                    <form action="../controllers/reactivar_empleado.php" method="POST" onsubmit="return confirm('¿Reactivar a este empleado?');">
                      <input type="hidden" name="id_empleado" value="<?= (int)$ee['id_empleado'] ?>">
                      <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_empleados'], ENT_QUOTES, 'UTF-8') ?>">
                      <button type="submit" class="btn btn-chico">Reactivar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </dialog>

  <script>
    document.getElementById('btnEliminados')?.addEventListener('click', () => {
      document.getElementById('modalEliminados').showModal();
    });

    const buscarEmpleado = document.getElementById('buscarEmpleado');
    const tablaEmpleados = document.querySelector('.tabla-envoltura tbody');

    if (buscarEmpleado && tablaEmpleados) {
      buscarEmpleado.addEventListener('input', () => {
        const termino = buscarEmpleado.value.trim().toLocaleLowerCase();
        // Filtra las columnas visibles, excluyendo Acciones; la dirección no forma parte del listado.
        tablaEmpleados.querySelectorAll('tr').forEach((fila) => {
          const texto = Array.from(fila.cells)
            .slice(0, -1)
            .map((celda) => celda.textContent)
            .join(' ')
            .toLocaleLowerCase();
          fila.hidden = !texto.includes(termino);
        });
        // Aviso cuando ninguna fila coincide
        let aviso = tablaEmpleados.querySelector('tr.sin-coincidencias');
        if (!aviso) {
          aviso = document.createElement('tr');
          aviso.className = 'sin-coincidencias';
          const celda = document.createElement('td');
          celda.colSpan = tablaEmpleados.closest('table').querySelectorAll('thead th').length || 1;
          celda.textContent = 'No se encontró ningún empleado con eso.';
          aviso.appendChild(celda);
          tablaEmpleados.appendChild(aviso);
        }
        const filas = [...tablaEmpleados.querySelectorAll('tr:not(.sin-coincidencias)')];
        aviso.hidden = filas.some((fila) => !fila.hidden);
      });
    }
  </script>
</body>
</html>
