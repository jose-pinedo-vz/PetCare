<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header("Location: ../views/login.php");
    exit();
}
$rolSesion = strtolower(trim((string)($_SESSION['rol'] ?? '')));
if (!in_array($rolSesion, ['admin', 'gerente', 'vendedor'], true)) {
    header("Location: inicio.php");
    exit();
}
$usuario = $_SESSION['usuario'];
$empleado_asociado = $_SESSION['empleado_asociado'] ?? null;
$horario_empleado = $_SESSION['horario_empleado'] ?? null;
$id_empleado = $_SESSION['id_empleado'] ?? null;
$errorEliminarProducto = $_SESSION['error_eliminar_producto'] ?? null;
unset($_SESSION['error_eliminar_producto']);
$exitoProducto = (string)($_SESSION['exito_producto'] ?? '');
unset($_SESSION['exito_producto']);

require_once __DIR__ . '/../models/Productos.php';
require_once __DIR__ . '/../models/Movimientos.php';

$productos = Productos::obtenerDatosProductosActivos();
$productosConPerdida = array_values(array_filter(
  $productos,
  static fn ($producto): bool => (float) ($producto['precio_compra'] ?? 0) > (float) $producto['precio_venta']
));
$productosEnRiesgo = array_values(array_filter(
  $productos,
  static fn ($producto): bool => (int) $producto['existencia'] <= (int) $producto['existencia_minima']
));
$movimientosHoy = null;

$movimientosHoy = Movimientos::movimientosHoy();
$totalMovimientos = Movimientos::totalMovimientos();

$escaparInventario = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
// Token para sacar productos de uso interno
if (empty($_SESSION['csrf_inventario'])) {
  $_SESSION['csrf_inventario'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Inventario</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>

  <div class="layout">
    <?php $paginaActiva = 'inventario'; include __DIR__ . '/layout/sidebar.php'; ?>

    <main class="">
      <div class="migaja">Gestión de inventario</div>
      <div class="encabezado-pagina">
        <h1>Control de inventario</h1>
      </div>

      <?php if ($exitoProducto !== ''): ?>
        <div class="msg-success" role="status"><?= htmlspecialchars($exitoProducto, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if (is_string($errorEliminarProducto) && $errorEliminarProducto !== ''): ?>
        <div class="msg-error" role="alert">
          <?= htmlspecialchars($errorEliminarProducto, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <nav class="inventario-pestanas" aria-label="Secciones de inventario">
        <a href="#catalogo" class="activa" aria-current="page">1. Catálogo de productos</a>
        <a href="lotes.php">2. Gestión de lotes</a>
        <a href="pedidos.php#pedidos">3. Pedidos pendientes</a>
      </nav>

      <?php if ($productosConPerdida !== []): ?>
        <div class="msg-error" role="alert">
          <h2>Productos con posible pérdida</h2>
          <p>El precio de compra de estos productos supera su precio de venta. Cambia el precio de venta para evitar pérdidas:</p>
          <ul>
            <?php foreach ($productosConPerdida as $productoConPerdida): ?>
              <li>
                <?= $escaparInventario($productoConPerdida['nombre']) ?>:
                compra $<?= number_format((float) $productoConPerdida['precio_compra'], 2, '.', ',') ?>,
                venta $<?= number_format((float) $productoConPerdida['precio_venta'], 2, '.', ',') ?>.
                <a href="editar_producto.php?id=<?= (int) $productoConPerdida['id_producto'] ?>">Cambiar precio de venta</a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <section id="catalogo" aria-label="Catálogo de productos">
        <div class="inventario-resumen">
          <div class="inventario-tarjeta">
            <h3>Riesgo de desabasto</h3>
            <p><?= count($productosEnRiesgo) ?> productos</p>
            <button class="btn inventario-btn-contactar btn-chico" type="button" data-abrir-agotados>Detalles</button>
          </div>

          <div class="inventario-tarjeta">
            <h3>Total catálogo</h3>
            <p><?= count($productos) ?> productos</p>
          </div>

          <div class="inventario-tarjeta">
            <h3>Movimientos hoy</h3>
            <p><?= $movimientosHoy === null ? 'No disponible' : $movimientosHoy . ' registros' ?></p>
            <a class="btn btn-secundario btn-chico" href="movimientos_inventario.php">Ver movimientos</a>
          </div>
        </div>

        <h2 class="subtitulo">Productos</h2>

        <div class="inventario-toolbar agregar-buscar">
          <label class="visualmente-oculto" for="buscar-producto">Buscar producto</label>
          <input id="buscar-producto" type="search" class="campo inventario-buscador buscador-inteligente" data-filas="#tablaInventario > tr:not(#sinResultadosInventario)" data-sin-resultados="sinResultadosInventario" placeholder="Buscar por nombre o código de barras...">
          <a class="btn" href="agregar_producto.php">+ Agregar producto</a>
        </div>

        <div class="tabla-envoltura">
          <table>
            <thead>
              <tr>
                <th>Imagen</th>
                <th>Código</th>
                <th>Nombre</th>
                <th>Existencia</th>
                <th>Precio venta</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody id="tablaInventario">
              <?php if (!empty($productos)): ?>
                  <?php foreach ($productos as $producto): ?>
                      <?php
                        $nombreProducto = (string) $producto['nombre'];
                        $rutaImagen = trim((string) ($producto['imagen'] ?? ''));
                        $imagenProducto = $rutaImagen !== '' ? '../../' . ltrim($rutaImagen, '/') : '';
                        $pedidoBloqueaNuevaOrden = (bool) ($producto['tiene_pedido_bloqueante'] ?? false);
                      ?>
                      <?php if ($producto['existencia'] <= $producto['existencia_minima']): ?>
                        <tr>
                          <td>
                            <div class="foto-miniatura-celda inventario-imagen-celda">
                              <?php if ($imagenProducto !== ''): ?>
                                <img
                                  class="producto-imagen foto-miniatura"
                                  src="<?= $escaparInventario($imagenProducto) ?>"
                                  alt="<?= $escaparInventario($nombreProducto) ?>"
                                  title="Click para ampliar imagen"
                                  data-full="<?= $escaparInventario($imagenProducto) ?>"
                                  data-title="<?= $escaparInventario($nombreProducto) ?>"
                                  role="button"
                                  tabindex="0"
                                  aria-label="Ampliar imagen de <?= $escaparInventario($nombreProducto) ?>"
                                  onerror="this.hidden = true; this.nextElementSibling.hidden = false;"
                                >
                              <?php endif; ?>
                              <span class="sin-foto" <?= $imagenProducto !== '' ? 'hidden' : '' ?>>Imagen no disponible</span>
                            </div>
                            </div>
                          </td>
                          <td><?= htmlspecialchars((string)$producto['codigo']) ?></td>
                          <td><?= htmlspecialchars((string)$producto['nombre']) ?></td>
                          <td><span class="estado-chip estado-espera"><?= $producto['existencia'] ?> (bajo)</span></td>
                          <td>$<?= $producto['precio_venta'] ?></td>
                          <td class="acciones">
                            <?php if (!$pedidoBloqueaNuevaOrden): ?>
                              <a class="btn btn-chico btn-info" href="orden_compra.php?id=<?= $producto['id_producto'] ?>">Nueva orden de compra</a>
                            <?php endif; ?>
                            <button class="btn btn-chico btn-secundario" type="button" data-uso-interno data-id="<?= (int) $producto['id_producto'] ?>" data-nombre="<?= $escaparInventario($nombreProducto) ?>" data-existencia="<?= (int) $producto['existencia'] ?>">Extraer</button>
                            <a class="btn btn-chico" href="editar_producto.php?id=<?= $producto['id_producto'] ?>">Editar</a>
                            <a class="btn btn-chico btn-peligro" href="eliminar_producto.php?id=<?= (int) $producto['id_producto'] ?>">Eliminar</a>
                          </td>
                        </tr>
                      <?php else: ?>
                        <tr>
                          <td>
                            <div class="foto-miniatura-celda inventario-imagen-celda">
                              <?php if ($imagenProducto !== ''): ?>
                                <img
                                  class="producto-imagen foto-miniatura"
                                  src="<?= $escaparInventario($imagenProducto) ?>"
                                  alt="<?= urlencode($escaparInventario($nombreProducto)) ?>"
                                  title="Click para ampliar imagen"
                                  data-full="<?= urlencode($escaparInventario($imagenProducto)) ?>"
                                  data-title="<?= urlencode($escaparInventario($nombreProducto)) ?>"
                                  role="button"
                                  tabindex="0"
                                  aria-label="Ampliar imagen de <?= $escaparInventario($nombreProducto) ?>"
                                  onerror="this.hidden = true; this.nextElementSibling.hidden = false;"
                                >
                              <?php endif; ?>
                              <span class="sin-foto" <?= $imagenProducto !== '' ? 'hidden' : '' ?>>Imagen no disponible</span>
                            </div>
                            </div>
                          </td>
                          <td><?= $escaparInventario($producto['codigo']) ?></td>
                          <td><?= $escaparInventario($producto['nombre']) ?></td>
                          <td><span class="estado-chip estado-atendida"><?= $producto['existencia'] ?> (normal)</span></td>
                          <td>$<?= $producto['precio_venta'] ?></td>
                          <td class="acciones">
                            <?php if (!$pedidoBloqueaNuevaOrden): ?>
                              <a class="btn btn-chico btn-info" href="orden_compra.php?id=<?= (int)$producto['id_producto'] ?>">Nueva orden de compra</a>
                            <?php endif; ?>
                            <button class="btn btn-chico btn-secundario" type="button" data-uso-interno data-id="<?= (int) $producto['id_producto'] ?>" data-nombre="<?= $escaparInventario($nombreProducto) ?>" data-existencia="<?= (int) $producto['existencia'] ?>">Extraer</button>
                            <a class="btn btn-chico" href="editar_producto.php?id=<?= (int)$producto['id_producto'] ?>">Editar</a>
                            <a class="btn btn-chico btn-peligro" href="eliminar_producto.php?id=<?= (int)$producto['id_producto'] ?>">Eliminar</a>
                          </td>
                        </tr>
                      <?php endif; ?>
                  <?php endforeach; ?>
                  <tr id="sinResultadosInventario" hidden><td colspan="6">No se encontró ningún producto con eso.</td></tr>
              <?php else: ?>
                  <tr><td colspan="6">No hay productos registrados.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

  <div id="modal-visor-imagen" class="modal-visor" role="dialog" aria-modal="true" aria-label="Visor de imagen" aria-hidden="true">
    <button class="btn-cerrar-visor" type="button" aria-label="Cerrar visor de imagen">&times;</button>
    <div class="visor-contenido">
      <img id="imagen-ampliada" src="" alt="Imagen ampliada" title="Haz clic para cerrar">
      <div id="pie-imagen-ampliada" class="pie-visor"></div>
    </div>
  </div>

  <dialog id="ventana-agotados" class="inventario-dialog" aria-labelledby="titulo-agotados">
    <h2 id="titulo-agotados">Productos agotados</h2>
    <div class="tabla-envoltura">
      <table>
        <thead>
          <tr>
            <th>Producto</th>
            <th>Existencia</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($productosEnRiesgo !== []): ?>
            <?php foreach ($productosEnRiesgo as $productoRiesgo): ?>
              <tr>
                <td><?= $escaparInventario($productoRiesgo['nombre']) ?></td>
                <td><?= (int) $productoRiesgo['existencia'] ?> (bajo)</td>
                <td class="acciones">
                  <?php if (!(bool) ($productoRiesgo['tiene_pedido_bloqueante'] ?? false)): ?>
                    <a class="btn btn-chico btn-info" href="orden_compra.php?id=<?= (int) $productoRiesgo['id_producto'] ?>">Nueva orden</a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="3">No hay productos con riesgo de desabasto.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="inventario-dialog-acciones">
      <button id="cerrar-agotados" class="btn btn-chico" type="button">Cerrar</button>
    </div>
  </dialog>

  <dialog id="ventana-uso-interno" class="inventario-dialog" aria-labelledby="titulo-uso-interno">
    <h2 id="titulo-uso-interno">Extraer producto</h2>
    <form action="../controllers/extraer_producto.php" method="POST" data-envio-unico>
      <input type="hidden" name="csrf" value="<?= $escaparInventario($_SESSION['csrf_inventario']) ?>">
      <input type="hidden" name="id_producto" id="uso-id">
      <p>Producto: <strong id="uso-nombre"></strong> · Disponibles: <strong id="uso-existencia"></strong></p>
      <p>Las piezas salen del inventario sin cobro en caja; su costo de compra se carga a la veterinaria.</p>
      <label class="label-campo" for="uso-cantidad">Cantidad *</label>
      <input class="campo" type="number" id="uso-cantidad" name="cantidad" min="1" step="1" required>
      <label class="label-campo" for="uso-motivo">Para qué se usa *</label>
      <input class="campo" type="text" id="uso-motivo" name="motivo" maxlength="150" required placeholder="Ej. Curación de paciente en consulta">
      <div class="inventario-dialog-acciones">
        <button class="btn btn-chico btn-secundario" type="button" id="cerrar-uso-interno">Cancelar</button>
        <button class="btn btn-chico" type="submit">Extraer</button>
      </div>
    </form>
  </dialog>

    <script>
        // Ventana para sacar productos de uso interno
        const ventanaUso = document.getElementById('ventana-uso-interno');
        document.querySelectorAll('[data-uso-interno]').forEach((boton) => {
            boton.addEventListener('click', () => {
                document.getElementById('uso-id').value = boton.dataset.id;
                document.getElementById('uso-nombre').textContent = boton.dataset.nombre;
                document.getElementById('uso-existencia').textContent = boton.dataset.existencia;
                const cantidad = document.getElementById('uso-cantidad');
                cantidad.value = '';
                cantidad.max = boton.dataset.existencia;
                document.getElementById('uso-motivo').value = '';
                ventanaUso.showModal();
            });
        });
        document.getElementById('cerrar-uso-interno').addEventListener('click', () => ventanaUso.close());
    </script>

    <script>
        const ventanaAgotados = document.getElementById('ventana-agotados');
        document.querySelectorAll('[data-abrir-agotados]').forEach((boton) => {
            boton.addEventListener('click', () => ventanaAgotados.showModal());
        });
        document.getElementById('cerrar-agotados').addEventListener('click', () => ventanaAgotados.close());
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && ventanaAgotados.open) ventanaAgotados.close();
        });
    </script>

    <script>
        const modalVisorImagen = document.getElementById('modal-visor-imagen');
        const imagenAmpliada = document.getElementById('imagen-ampliada');
        const pieImagenAmpliada = document.getElementById('pie-imagen-ampliada');
        const cerrarVisorImagen = modalVisorImagen.querySelector('.btn-cerrar-visor');
        let miniaturaActiva = null;
        let overflowAnterior = '';

        const abrirVisorImagen = (miniatura) => {
            miniaturaActiva = miniatura;
            overflowAnterior = document.body.style.overflow;
            imagenAmpliada.src = miniatura.dataset.full || miniatura.src;
            imagenAmpliada.alt = miniatura.alt;
            pieImagenAmpliada.textContent = miniatura.dataset.title || '';
            modalVisorImagen.classList.add('activo');
            modalVisorImagen.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            cerrarVisorImagen.focus();
        };

        const cerrarVisor = () => {
            modalVisorImagen.classList.remove('activo');
            modalVisorImagen.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = overflowAnterior;
            imagenAmpliada.src = '';
            if (miniaturaActiva) miniaturaActiva.focus();
        };

        document.querySelectorAll('.foto-miniatura').forEach((miniatura) => {
            miniatura.addEventListener('click', () => abrirVisorImagen(miniatura));
            miniatura.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    abrirVisorImagen(miniatura);
                }
            });
        });

        cerrarVisorImagen.addEventListener('click', cerrarVisor);
        modalVisorImagen.addEventListener('click', (event) => {
            if (event.target === modalVisorImagen || event.target === imagenAmpliada) {
                cerrarVisor();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && modalVisorImagen.classList.contains('activo')) {
                cerrarVisor();
            }
        });
    </script>

    <script src="js/buscador_inteligente.js?v=20261207"></script>
</body>

</html>
