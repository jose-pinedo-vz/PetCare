<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Solo personal con sesion y con el mismo rol que puede ver la lista
if (!isset($_SESSION['usuario'])) {
    header('Location: login.php');
    exit();
}
if (!in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente', 'vendedor'], true)) {
    header('Location: inicio.php');
    exit();
}
require_once __DIR__ . '/../models/Productos.php';

$id_producto = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id_producto === false || $id_producto === null || $id_producto <= 0) {
    header("Location: inventario.php");
    exit();
}

$producto = Productos::obtenerProductoPorId((int) $id_producto);
if ($producto === null) {
    header("Location: inventario.php");
    exit();
}

$nombre = (string) $producto['nombre'];
$codigo = (string) $producto['codigo'];
?>

<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Eliminar producto</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>

  <div class="layout">

  <?php $paginaActiva = 'inventario'; include __DIR__ . '/layout/sidebar.php'; ?>

    <main>
      <div class="migaja"><a href="inventario.php" class="link-tenue">Gestión de inventario</a> / Eliminar</div>
      <div class="encabezado-pagina">
        <h1>Eliminar producto</h1>
      </div>
      <form action="../controllers/eliminar_producto.php" method="POST">

      <input type="hidden" id="id_producto" name="id_producto" value="<?= (int)$id_producto ?>">

      <div class="tarjeta">
        <div class="confirmacion">
          <p>¿Está seguro de que desea eliminar este producto?
            <strong><?= htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') ?> — Código: <?= htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8') ?></strong>
            Esta acción no se puede deshacer.
          </p>

          <div class="acciones-formulario">
            <a class="btn btn-secundario btn-chico" href="inventario.php">Cancelar</a>
            <button type="submit" class="btn btn-chico btn-peligro">Eliminar producto</button>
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
