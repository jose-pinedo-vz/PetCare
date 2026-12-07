<?php
if (session_status() === PHP_SESSION_NONE)
{
    session_start();
}
if (!isset($_SESSION['usuario']))
{
  header("Location: ../views/login.php");
  exit();
}
if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin')
{
  header("Location: inicio.php");
  exit();
}
require_once __DIR__ . '/../models/usuarios_db.php';
$usuario=$_SESSION['usuario'];
$mensaje=$_SESSION['mensaje']??'';
$error=$_SESSION['error']??'';
unset($_SESSION['mensaje'],$_SESSION['error']);
// Token para desactivar usuarios
if (empty($_SESSION['csrf_usuarios'])) {
    $_SESSION['csrf_usuarios'] = bin2hex(random_bytes(32));
}

$filtroTipo     = $_GET['tipo'] ?? 'todos';
$filtroRol      = $_GET['rol'] ?? 'todos';
$filtroEstado   = $_GET['estado'] ?? 'todos';
$filtroBusqueda = trim((string)($_GET['q'] ?? ''));
$listaUsuarios = UsuariosDB::obtenerTodosUsuarios(ConexionDB::obtenerConexion());
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Usuarios</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>
<body>

  <div class="layout">
  <?php $paginaActiva = 'usuarios'; include __DIR__ . '/layout/sidebar.php'; ?>

    <main>
      <div class="migaja">Gestión de usuarios /</div>
      <div class="encabezado-pagina">
          <h1>Módulo de usuarios</h1>
      </div>
      <?php if (!empty($mensaje)): ?>
        <p class='msg-success'><?= htmlspecialchars($mensaje) ?></p>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <p class='msg-error'><?= htmlspecialchars($error) ?></p>
      <?php endif; ?>
      <?php
      if (empty($listaUsuarios)): ?>
        <div style="background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); text-align: center;">
          <p style="font-size: 16px; color: #666; margin-bottom: 15px;">No hay usuarios registrados en la base de datos.</p>
          <a class="btn" href="registro_usuario.php">+ Registrar el primer usuario</a>
        </div>
      <?php else: ?>
        
        <div class="tarjeta">
          <div class="barra-acciones">
            <a class="btn" href="registro_usuario.php">+ Agregar usuario</a>
          </div>
          <style>
              .panel-filtros {position: relative;background: #f5e6be;border: 2px solid #c5a86b; border-radius: 8px;padding: 14px 16px;margin-bottom: 18px;animation: cambiarBorde 3s ease-in-out infinite alternate;}
              @keyframes cambiarBorde {0% {border-color: #c5a86b;box-shadow: 0 0 0 rgba(74, 46, 22, 0);} 100% {border-color: #4a2e16;box-shadow: 0 0 8px rgba(74, 46, 22, 0.25);}}
              .filtros-campos {display: flex;flex-wrap: wrap;align-items: flex-end;gap: 12px;flex: 1 1 auto;}
              .filtro-grupo {display: flex;flex-direction: column;gap: 5px;min-width: 145px;}
              .filtro-grupo.filtro-buscar {flex: 1 1 210px;min-width: 190px;}
              .filtro-grupo label {font-size: 12px;font-weight: 700;color: #4a2e16;letter-spacing: 0.2px;}
              .filtro-grupo select,
              .filtro-grupo input {height: 36px;padding: 0 10px;border: 1px solid #c5a86b;border-radius: 6px;background-color: #fffdf7;color: #2f1e10;font-size: 13px;outline: none;transition: border-color 0.15s ease, box-shadow 0.15s ease;}
              .filtro-grupo select:focus,
              .filtro-grupo input:focus {border-color: #6b3e19;box-shadow: 0 0 0 3px rgba(107, 62, 25, 0.14);}
              .filtros-acciones {display: flex;align-items: center;gap: 10px;height: 36px;}
              .contador-resultados {font-size: 12.5px;font-weight: 600;color: #5a3a1e;white-space: nowrap;padding: 6px 10px;background: rgba(255, 253, 247, 0.75);border: 1px solid #d8be84;border-radius: 6px;}
              .btn-limpiar-filtro {height: 26px;padding: 0 14px;border: 1px solid #8c5828;border-radius: 6px;background: #a67342;color: #fff;font-size: 13px;font-weight: 600;cursor: pointer;transition: background-color 0.15s ease;}
              .btn-limpiar-filtro:hover {background: #8c5d30;}
          </style>
          <div class="panel-filtros" id="barra-filtros">
            <div class="filtros-campos">
              <div class="filtro-grupo">
                <label for="filtro-origen">Origen</label>
                <select id="filtro-origen">
                  <option value="todos">Todos</option>
                  <option value="sistema">Sistema (Personal)</option>
                  <option value="cliente">Clientes</option>
                </select>
              </div>

              <div class="filtro-grupo">
                <label for="filtro-rol">Rol</label>
                <select id="filtro-rol">
                  <option value="todos">Todos los roles</option>
                  <option value="cliente">Cliente</option>
                  <option value="admin">Admin</option>
                  <option value="veterinario">Veterinario</option>
                  <option value="vendedor">Vendedor</option>
                  <option value="estilista">Estilista</option>
                  <option value="recepcionista">Recepcionista</option>
                  <option value="hotelero">Hotelero</option>
                </select>
              </div>

              <div class="filtro-grupo">
                <label for="filtro-estado">Estado</label>
                <select id="filtro-estado">
                  <option value="todos">Todos</option>
                  <option value="activo">Activo</option>
                  <option value="inactivo">Inactivo</option>
                </select>
              </div>

              <div class="filtro-grupo filtro-buscar">
                <label for="filtro-busqueda">Buscar</label>
                <input
                  type="search"
                  id="filtro-busqueda"
                  placeholder="Usuario o nombre..."
                  autocomplete="off"
                >
              </div>
            </div>

            <div class="filtros-acciones">
              <span class="contador-resultados" id="contador-resultados">
                Mostrando <?= count($listaUsuarios) ?> de <?= count($listaUsuarios) ?>
              </span>
              <button type="button" id="btn-limpiar-filtros" class="btn-limpiar-filtro">
                Limpiar
              </button>
            </div>
        </div>

          <div class="tabla-envoltura">
            <table id="tabla-usuarios" border="1" style="width: 100%; border-collapse: collapse; text-align: left; background: #fff;">
              <thead>
                <tr style="background: #f5f5f5;">
                  <th style="padding: 10px;">ID</th>
                  <th style="padding: 10px;">Usuario</th>
                  <th style="padding: 10px;">Empleado / Cliente</th>
                  <th style="padding: 10px;">Rol</th>
                  <th style="padding: 10px;">Fecha de creación</th>
                  <th style="padding: 10px;">Último acceso</th>
                  <th style="padding: 10px;">Estado</th>
                  <th style="padding: 10px; text-align: center;">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($listaUsuarios as $u): ?>
                  <?php
                    $origen = strtolower((string)($u['origen'] ?? 'sistema'));
                    $rol    = strtolower((string)($u['rol'] ?? ''));
                    $estado = strtolower((string)($u['estado'] ?? ''));
                    $textoBuscar = mb_strtolower(
                        trim(($u['usuario'] ?? '') . ' ' . ($u['nombre_asociado'] ?? '') . ' ' . ($u['id_registro'] ?? '')),
                        'UTF-8'
                    );
                    $esCliente = ($origen === 'cliente');
                  ?>
                  <tr
                    data-origen="<?= htmlspecialchars($origen) ?>"
                    data-rol="<?= htmlspecialchars($rol) ?>"
                    data-estado="<?= htmlspecialchars($estado) ?>"
                    data-texto="<?= htmlspecialchars($textoBuscar) ?>"
                  >
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['id_registro'] ?? '')) ?></td>
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['usuario'] ?? '')) ?></td>
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['nombre_asociado'] ?? '')) ?></td>
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['rol'] ?? '')) ?></td>
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['fecha_creacion'] ?? '')) ?></td>
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['ultimo_acceso'] ?? '—')) ?></td>
                    <td style="padding: 10px;"><?= htmlspecialchars((string)($u['estado'] ?? '')) ?></td>

                    <td style="padding: 10px; text-align: center; white-space: nowrap;">
                      <?php if (!$esCliente): ?>
                        <a class="btn btn-chico" href="editar_usuarios.php?id_usuario=<?= urlencode((string)$u['id_registro']) ?>">Editar</a>
                        <?php if ($estado === 'activo'): ?>
                          <form action="../controllers/eliminar_usuario.php" method="POST" style="display:inline;" onsubmit="return confirm('¿Seguro que quieres desactivar este usuario? Ya no podrá iniciar sesión y, si tiene empleado, el empleado también se dará de baja.');">
                            <input type="hidden" name="id" value="<?= (int)$u['id_registro'] ?>">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_usuarios'], ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="btn btn-chico btn-peligro" style="margin-left: 6px;">Desactivar</button>
                          </form>
                        <?php endif; ?>
                      <?php elseif ($estado !== 'activo'): ?>
                        <form action="../controllers/reactivar_cliente.php" method="POST" style="display:inline;" onsubmit="return confirm('¿Reactivar la cuenta de este cliente?');">
                          <input type="hidden" name="id_cliente" value="<?= (int)$u['id_registro'] ?>">
                          <input type="hidden" name="volver" value="usuarios">
                          <button type="submit" class="btn btn-chico">Reactivar</button>
                        </form>
                      <?php else: ?>
                        <span style="font-size: 12px; opacity: 0.75;">Cuenta de cliente</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <p id="sin-coincidencias" style="display: none; padding: 14px; text-align: center; color: #666;">
              No hay registros que coincidan con los filtros seleccionados.
            </p>
          </div> 
        </div>  

      <?php endif; ?>
    </main>
  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

  <script>
    (function () {
      const filtroOrigen = document.getElementById('filtro-origen');
      const filtroRol = document.getElementById('filtro-rol');
      const filtroEstado = document.getElementById('filtro-estado');
      const filtroBusqueda = document.getElementById('filtro-busqueda');
      const btnLimpiar = document.getElementById('btn-limpiar-filtros');
      const contadorResultados = document.getElementById('contador-resultados');
      const filas = Array.from(document.querySelectorAll('#tabla-usuarios tbody tr'));
      const totalFilas = filas.length;
      const sinCoincidencias = document.getElementById('sin-coincidencias');

      const normalizar = (s) => (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

      function aplicarFiltros() {
        const origenVal = (filtroOrigen?.value || 'todos').toLowerCase();
        const rolVal = (filtroRol?.value || 'todos').toLowerCase();
        const estadoVal = (filtroEstado?.value || 'todos').toLowerCase();
        const palabras = normalizar(filtroBusqueda?.value || '').split(/\s+/).filter(Boolean);

        let visibles = 0;

        filas.forEach((fila) => {
          const fOrigen = (fila.dataset.origen || '').toLowerCase();
          const fRol = (fila.dataset.rol || '').toLowerCase();
          const fEstado = (fila.dataset.estado || '').toLowerCase();
          const fTexto = normalizar(fila.dataset.texto || '');

          const coincideOrigen = (origenVal === 'todos') || (fOrigen === origenVal);
          const coincideRol = (rolVal === 'todos') || (fRol === rolVal);
          const coincideEstado = (estadoVal === 'todos') || (fEstado === estadoVal);
          const coincideTexto = (palabras.length === 0) || palabras.every((p) => fTexto.includes(p));

          const mostrar = coincideOrigen && coincideRol && coincideEstado && coincideTexto;
          fila.style.display = mostrar ? '' : 'none';
          if (mostrar) visibles++;
        });

        if (contadorResultados) {
          contadorResultados.textContent = `Mostrando ${visibles} de ${totalFilas}`;
        }
        if (sinCoincidencias) {
          sinCoincidencias.style.display = visibles === 0 ? 'block' : 'none';
        }
      }

      [filtroOrigen, filtroRol, filtroEstado].forEach((el) => {
        el?.addEventListener('change', aplicarFiltros);
      });
      filtroBusqueda?.addEventListener('input', aplicarFiltros);

      btnLimpiar?.addEventListener('click', () => {
        if (filtroOrigen) filtroOrigen.value = 'todos';
        if (filtroRol) filtroRol.value = 'todos';
        if (filtroEstado) filtroEstado.value = 'todos';
        if (filtroBusqueda) filtroBusqueda.value = '';
        aplicarFiltros();
      });
    })();
  </script>

</body>
</html>