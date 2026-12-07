<?php
  require_once __DIR__ . '/../models/Cliente.php';
  $listaClientes = Cliente::obtenerTodos();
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
  $puedeEliminarClientes = in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente'], true);
  // Mostrar nombre del usuario
?>


<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Clientes</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>

  <div class="layout">

    <?php
      $paginaActiva = 'clientes';
      include __DIR__ . '/layout/sidebar.php';
    ?>


  <main>
      <div class="migaja">Gestión de clientes /</div>
      <div class="encabezado-pagina">
        <h1>Clientes</h1>
      </div>

      <?php if (isset($_SESSION['error'])): ?>
        <div class="msg-error">
          <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
      <?php endif; ?>
      <?php if (isset($_SESSION['exito_cliente'])): ?>
        <div class="alerta-exito" role="status">
          <?php echo htmlspecialchars($_SESSION['exito_cliente']); unset($_SESSION['exito_cliente']); ?>
        </div>
      <?php endif; ?>

      <div class="tarjeta">

        <div class="barra-acciones-busqueda">
          <div class="busqueda-barra" role="search">
            <label class="visualmente-oculto" for="buscarCliente">Buscar cliente</label>
            <input class="campo buscador-inteligente" id="buscarCliente" type="search" placeholder="Buscar por datos del cliente..." autocomplete="off">
          </div>
          <div class="barra-acciones">
            <button type="button" class="btn btn-secundario" id="btnHistorialEliminados">Clientes eliminados</button>
            <a class="btn" href="agregar_cliente.php">+ Agregar cliente</a>
          </div>
        </div>

        <?php
        $listaClientes = Cliente::obtenerTodos();
        $listaEliminados = Cliente::obtenerEliminados();
        if (empty($listaClientes)): ?>
          <div class="vacio">
            <p>No hay clientes registrados en la base de datos.</p>
            <a class="btn" href="agregar_cliente.php">+ Registrar el primer cliente</a>
          </div>
        <?php else: ?>

          <!-- INICIA CONTENEDOR RESPONSIVE -->
          <div class="tabla-envoltura">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Nombre</th>
                  <th>Teléfono</th>
                  <th>Correo</th>
                  <th>Ciudad / Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php $mascotasCliente = Cliente::mascotasPorCliente(); ?>
                <?php foreach ($listaClientes as $c): ?>
                  <?php
                    // Datos del detalle: sin contrasena ni token, con sus mascotas
                    $detalleCliente = $c;
                    unset($detalleCliente['contrasena'], $detalleCliente['token_recuperacion'], $detalleCliente['token_expiracion']);
                    $detalleCliente['mascotas'] = $mascotasCliente[$c['id_cliente']] ?? '';
                  ?>
                  <tr class="fila-clic" data-registro="<?= htmlspecialchars(json_encode($detalleCliente), ENT_QUOTES) ?>">
                    <td><strong>#<?php echo htmlspecialchars((string)$c['id_cliente']); ?></strong></td>
                    <td><?php echo htmlspecialchars($c['nombre'] . ' ' . $c['apellido']); ?></td>
                    <td><?php echo htmlspecialchars($c['telefono']); ?></td>
                    <td><?php echo htmlspecialchars($c['correo']); ?></td>
                    <td><?php echo htmlspecialchars($c['ciudad'] . ', ' . $c['estado']); ?></td>

                    <!-- Celda de acciones con white-space: nowrap; -->
                    <td class="acciones">
                      <a class="btn btn-chico" href="editar_cliente.php?id=<?php echo urlencode((string)$c['id_cliente']); ?>">Editar</a>
                      <a class="btn btn-chico btn-info" href="agregar_mascota.php?id_cliente=<?php echo urlencode((string)$c['id_cliente']); ?>">+ Mascota</a>
                      <!--<a class="btn btn-chico btn-aviso" href="agendarCita.php?claveCliente= <?php echo urlencode((string)$c['id_cliente']); ?>">+ Cita</a> -->
                      <a class="btn btn-chico btn-aviso" href="nueva_consulta_cliente_mascota.php?claveCliente=<?php echo urlencode((string)$c['id_cliente']); ?>">+ Cita</a>
                      <?php if ($puedeEliminarClientes): ?>
                      <a class="btn btn-chico btn-eliminar btn-peligro" href="eliminar_cliente.php?id=<?php echo urlencode((string)$c['id_cliente']); ?>&amp;nombre=<?php echo urlencode($c['nombre']); ?>&amp;apellido=<?php echo urlencode($c['apellido']); ?>">Eliminar</a>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <!-- TERMINA CONTENEDOR RESPONSIVE -->

        <?php endif; ?>

      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

  <dialog class="producto-dialog" id="modalDetalle">
  <div class="producto-dialog-encabezado">
    <h1>Detalle del cliente</h1>
    <form method="dialog"><button class="producto-dialog-cerrar" aria-label="Cerrar">&times;</button></form>
  </div>

  <div class="detalle-cuerpo grid-formulario">
    <div><span class="label-campo">Nombre</span><span data-campo="nombre"></span></div>
    <div><span class="label-campo">Apellido</span><span data-campo="apellido"></span></div>
    <div><span class="label-campo">Fecha de nacimiento</span><span data-campo="fecha_nacimiento"></span></div>
    <div><span class="label-campo">Sexo</span><span data-campo="sexo"></span></div>
    <div><span class="label-campo">RFC</span><span data-campo="rfc"></span></div>
    <div><span class="label-campo">Teléfono</span><span data-campo="telefono"></span></div>
    <div><span class="label-campo">Teléfono alternativo</span><span data-campo="telefono_alternativo"></span></div>
    <div><span class="label-campo">Correo</span><span data-campo="correo"></span></div>
    <div class="campo-completo"><span class="label-campo">Calle</span><span data-campo="calle"></span></div>
    <div><span class="label-campo">Número exterior</span><span data-campo="numero_exterior"></span></div>
    <div><span class="label-campo">Número interior</span><span data-campo="numero_interior"></span></div>
    <div><span class="label-campo">Colonia</span><span data-campo="colonia"></span></div>
    <div><span class="label-campo">Código postal</span><span data-campo="codigo_postal"></span></div>
    <div><span class="label-campo">Ciudad</span><span data-campo="ciudad"></span></div>
    <div><span class="label-campo">Estado</span><span data-campo="estado"></span></div>
    <div><span class="label-campo">Contacto de emergencia</span><span data-campo="contacto_emergencia"></span></div>
    <div><span class="label-campo">Teléfono de emergencia</span><span data-campo="telefono_emergencia"></span></div>
    <div class="campo-completo"><span class="label-campo">Mascotas</span><span data-campo="mascotas"></span></div>
    <div class="campo-completo"><span class="label-campo">Observaciones</span><span data-campo="observaciones"></span></div>
  </div>
</dialog>

  <dialog class="producto-dialog" id="modalEliminados">
    <div class="producto-dialog-encabezado">
      <h1>Clientes eliminados</h1>
      <form method="dialog"><button class="producto-dialog-cerrar" aria-label="Cerrar">&times;</button></form>
    </div>
    <div class="detalle-cuerpo">
      <?php if (empty($listaEliminados)): ?>
        <p>No hay clientes eliminados.</p>
      <?php else: ?>
        <div class="tabla-envoltura">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Teléfono</th>
                <th>Correo</th>
                <th>Ciudad / Estado</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($listaEliminados as $ce): ?>
                <tr>
                  <td><strong>#<?= htmlspecialchars((string)$ce['id_cliente']) ?></strong></td>
                  <td><?= htmlspecialchars($ce['nombre'] . ' ' . $ce['apellido']) ?></td>
                  <td><?= htmlspecialchars($ce['telefono']) ?></td>
                  <td><?= htmlspecialchars($ce['correo']) ?></td>
                  <td><?= htmlspecialchars(($ce['ciudad'] ?? '') . ', ' . ($ce['estado'] ?? '')) ?></td>
                  <td>
                    <form action="../controllers/reactivar_cliente.php" method="POST" onsubmit="return confirm('¿Reactivar a este cliente?');">
                      <input type="hidden" name="id_cliente" value="<?= (int)$ce['id_cliente'] ?>">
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
  document.getElementById('btnHistorialEliminados')?.addEventListener('click', () => {
    document.getElementById('modalEliminados').showModal();
  });

  const cuerpoTablaClientes = document.querySelector('.tabla-envoltura tbody');
  const buscarCliente = document.getElementById('buscarCliente');

  const normalizarTexto = (texto) => (texto || '').normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();

  if (cuerpoTablaClientes && buscarCliente) {
    const filaSinResultados = document.createElement('tr');
    filaSinResultados.innerHTML = '<td colspan="6">No se encontró ningún cliente con eso.</td>';
    filaSinResultados.hidden = true;
    cuerpoTablaClientes.appendChild(filaSinResultados);

    buscarCliente.addEventListener('input', () => {
      const termino = normalizarTexto(buscarCliente.value);
      let coincidencias = 0;

      cuerpoTablaClientes.querySelectorAll('tr[data-registro]').forEach((fila) => {
        const texto = normalizarTexto(
          Array.from(fila.cells)
            .slice(0, -1)
            .map((celda) => celda.textContent)
            .join(' ')
        );
        fila.hidden = !texto.includes(termino);
        if (!fila.hidden) coincidencias++;
      });

      filaSinResultados.hidden = coincidencias > 0;
    });

    cuerpoTablaClientes.addEventListener('click', (e) => {
      if (e.target.closest('a, button')) return;
      const fila = e.target.closest('tr[data-registro]');
      if (!fila) return;

      const datos = JSON.parse(fila.dataset.registro);
      document.querySelectorAll('#modalDetalle [data-campo]').forEach((el) => {
        el.textContent = datos[el.dataset.campo] || '—';
      });
      document.getElementById('modalDetalle').showModal();
    });
  }
</script>

<!-- <script>  
  const cuerpoTablaClientes = document.querySelector('.tabla-envoltura tbody');
  const buscarCliente = document.getElementById('buscarCliente');

  const normalizarTexto = (texto) => (texto || '').normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();

  if (cuerpoTablaClientes && buscarCliente) {
    buscarCliente.addEventListener('input', () => {
      const termino = normalizarTexto(buscarCliente.value);
      cuerpoTablaClientes.querySelectorAll('tr[data-registro]').forEach((fila) => {
        const texto = normalizarTexto(
          Array.from(fila.cells)
            .slice(0, -1)
            .map((celda) => celda.textContent)
            .join(' ')
        );
        fila.hidden = !texto.includes(termino);
      });
    });

    cuerpoTablaClientes.addEventListener('click', (e) => {
      if (e.target.closest('a, button')) return;
      const fila = e.target.closest('tr[data-registro]');
      if (!fila) return;

      const datos = JSON.parse(fila.dataset.registro);
      document.querySelectorAll('#modalDetalle [data-campo]').forEach((el) => {
        el.textContent = datos[el.dataset.campo] || '—';
      });
      document.getElementById('modalDetalle').showModal();
    });
  }
</script> -->

</body>

</html>
