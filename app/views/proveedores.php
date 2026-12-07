<?php
// Mostrar nombre del usuario
session_start();
if (!isset($_SESSION['usuario']))
{
    header("Location: ../views/login.php");
    exit();
}
$usuario=$_SESSION['usuario'];
// Mostrar nombre del usuario
$rolSesion = strtolower(trim((string)($_SESSION['rol'] ?? '')));
if (!in_array($rolSesion, ['admin', 'gerente'], true)) {
    header("Location: inicio.php");
    exit();
}
require_once __DIR__ . '/../controllers/proveedor.php';
$proveedores = listar_proveedores();
require_once __DIR__ . '/../models/proveedores.php';
$proveedoresInactivos = obtenerProveedoresInactivos();
if (empty($_SESSION['csrf_proveedores'])) {
    $_SESSION['csrf_proveedores'] = bin2hex(random_bytes(32));
}
// Aviso de exito al agregar o editar
$mensajeProveedores = (string)($_SESSION['mensaje_proveedores'] ?? '');
unset($_SESSION['mensaje_proveedores']);
$errorProveedores = (string)($_SESSION['error_proveedores'] ?? '');
unset($_SESSION['error_proveedores']);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veterinaria PetCare - Proveedores</title>
    <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>

<body>
    <div class="layout">
         <?php $paginaActiva = 'proveedores'; include __DIR__ . '/layout/sidebar.php'; ?>
        <main>
            <div class="migaja">Gestión de proveedores /</div>
            <div class="encabezado-pagina">
            <h1>Proveedores</h1>
            </div>
            <?php if ($errorProveedores !== ''): ?>
                <p class="msg-error" role="alert"><?= htmlspecialchars($errorProveedores, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($mensajeProveedores !== ''): ?>
                <p class="msg-success" role="status"><?= htmlspecialchars($mensajeProveedores, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <div class="tarjeta">
            <div class="barra-acciones-busqueda">
                <div class="busqueda-barra" role="search">
                    <label class="visualmente-oculto" for="buscarProveedor">Buscar proveedor</label>
                    <input class="campo buscador-inteligente" id="buscarProveedor" data-sin-resultados="sinResultadosProveedor" type="search" placeholder="Buscar por datos del proveedor..." autocomplete="off">
                </div>
                <div class="barra-acciones">
                    <button type="button" class="btn btn-secundario" id="btnEliminados">Proveedores eliminados</button>
                    <a class="btn" href="agregar_proveedor.php">+ Agregar proveedor</a>
                </div>
            </div>
            <div class="tabla-envoltura">
            <table class="tabla-ancha">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Razón social</th>
                    <th>Teléfono</th>
                    <th>Correo</th>
                    <th>Ciudad</th>
                    <th>Estado</th>
                    <th>Tiempo de entrega</th>
                    <th>Acciones</th>
                </tr>
            </thead>
                <tbody>
                            <?php if (!empty($proveedores)): ?>
                                <?php foreach ($proveedores as $proveedor): ?>
                                    <tr data-proveedor>
                                        <td><?= htmlspecialchars((string)$proveedor['id_proveedor']) ?></td>
                                        <td><?= htmlspecialchars((string)$proveedor['razon_social']) ?></td>
                                        <td><?= htmlspecialchars((string)$proveedor['telefono']) ?></td>
                                        <td><?= htmlspecialchars((string)($proveedor['correo'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars((string)($proveedor['ciudad'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars((string)($proveedor['estado'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars((string)$proveedor['tiempo_entrega']) ?> días hábiles</td>
                                        <td class="acciones">
                                            <a class="btn btn-chico" href="editar_proveedor.php?id=<?= (int)$proveedor['id_proveedor'] ?>">Editar</a>
                                            <a class="btn btn-chico btn-peligro" href="eliminar_proveedor.php?id=<?= (int)$proveedor['id_proveedor'] ?>&razon_social=<?= urlencode($proveedor['razon_social']) ?>">Eliminar</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="8">No hay proveedores registrados.</td></tr>
                            <?php endif; ?>
                            <tr id="sinResultadosProveedor" hidden>
                                <td colspan="8">No se encontró ningún proveedor con eso.</td>
                            </tr>
                    </tbody>
                </table>
            </div>
            </div>
        </main>
    </div>

    <dialog class="producto-dialog" id="modalEliminados">
        <div class="producto-dialog-encabezado">
            <h1>Proveedores eliminados</h1>
            <form method="dialog"><button class="producto-dialog-cerrar" aria-label="Cerrar">&times;</button></form>
        </div>
        <div class="detalle-cuerpo">
            <?php if (empty($proveedoresInactivos)): ?>
                <p>No hay proveedores eliminados.</p>
            <?php else: ?>
                <div class="tabla-envoltura">
                    <table>
                        <thead>
                            <tr><th>ID</th><th>Razón social</th><th>Teléfono</th><th>Correo</th><th>Acción</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($proveedoresInactivos as $inactivo): ?>
                                <tr>
                                    <td><strong>#<?= (int)$inactivo['id_proveedor'] ?></strong></td>
                                    <td><?= htmlspecialchars((string)$inactivo['razon_social']) ?></td>
                                    <td><?= htmlspecialchars((string)$inactivo['telefono']) ?></td>
                                    <td><?= htmlspecialchars((string)($inactivo['correo'] ?? '')) ?></td>
                                    <td>
                                        <form action="../controllers/reactivar_proveedor.php" method="POST" onsubmit="return confirm('¿Reactivar a este proveedor?');">
                                            <input type="hidden" name="id_proveedor" value="<?= (int)$inactivo['id_proveedor'] ?>">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_proveedores'], ENT_QUOTES, 'UTF-8') ?>">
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

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>
  <script src="js/buscador_inteligente.js?v=20261207"></script>
  <script>
    const buscarProveedor = document.getElementById('buscarProveedor');
    document.getElementById('btnEliminados')?.addEventListener('click', () => {
        document.getElementById('modalEliminados').showModal();
    });
    const cuerpoTablaProveedores = document.querySelector('.tabla-envoltura tbody');

    if (buscarProveedor && cuerpoTablaProveedores) {
        const filasProveedor = cuerpoTablaProveedores.querySelectorAll('tr[data-proveedor]');
        const sinResultadosProveedor = document.getElementById('sinResultadosProveedor');

        buscarProveedor.addEventListener('input', () => {
            const termino = buscarProveedor.value.trim().toLocaleLowerCase();
            let resultados = 0;

            filasProveedor.forEach((fila) => {
                const texto = Array.from(fila.cells)
                    .slice(0, -1)
                    .map((celda) => celda.textContent)
                    .join(' ')
                    .toLocaleLowerCase();
                const coincide = texto.includes(termino);
                fila.hidden = !coincide;
                resultados += coincide ? 1 : 0;
            });

            sinResultadosProveedor.hidden = filasProveedor.length === 0 || resultados > 0;
        });
    }
  </script>
</body>
</html>
