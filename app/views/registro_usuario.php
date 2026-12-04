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

require_once __DIR__ . '/../models/usuarios_db.php';
$empleados_disponibles = UsuariosDB::empleados_disponibles();

$mensaje = $_SESSION['mensaje'] ?? '';
$error = $_SESSION['error'] ?? '';
$formData = $_SESSION['form_data'] ?? [];
unset($_SESSION['mensaje'], $_SESSION['error'], $_SESSION['form_data']);

$oldUsuario = $formData['nuevo_usuario'] ?? '';
$oldEmpleado = $formData['empleado_asociado'] ?? '';
$oldRol = $formData['rol'] ?? '';
$oldEstado = $formData['estado'] ?? 'activo';
$tieneDatosPrevios = !empty($formData);

$usuario = $_SESSION['usuario'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Usuarios</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css">
</head>
<body>
    <div class="layout">
        <?php $paginaActiva = 'usuarios';
        include __DIR__ . '/layout/sidebar.php'; ?>
  
        <main>
            <div class="migaja"><a href="usuarios.php" class="link-tenue">Gestión de usuarios</a> / Agregar usuarios</div>
            <div class="encabezado-pagina">
                <h1>Registrar nuevo usuario</h1>
            </div>

            <div class="tarjeta">
                <?php if (!empty($mensaje)): ?>
                    <p class='msg-success'><?= htmlspecialchars($mensaje) ?></p>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <p class='msg-error'><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <form action="../controllers/Registro.php" method="POST" enctype="multipart/form-data">
                    <div style="margin-bottom: 12px;">
                        <label class="label-campo">Usuario (Obligatorio):</label>
                        <input
                            type="text"
                            name="nuevo_usuario"
                            class="campo"
                            value="<?= htmlspecialchars($oldUsuario) ?>"
                            maxlength="50"
                            required
                        >
                    </div>

                    <div style="margin-bottom: 12px;">
                        <label class="label-campo">Contraseña (Obligatorio):</label>
                        <input type="password" name="nueva_password" class="campo" minlength="6" maxlength="20" required>
                    </div>

                    <div style="margin-bottom: 12px;">
                        <label class="label-campo">Empleado asociado:</label>
                        <select name="empleado_asociado" class="campo" required>
                            <option value="">Seleccione un empleado</option>
                            <?php if (!empty($empleados_disponibles)): ?>
                                <?php foreach ($empleados_disponibles as $emp): ?>
                                    <?php $idEmp = (string)$emp['id_empleado']; ?>
                                    <option
                                        value="<?= htmlspecialchars($idEmp); ?>"
                                        data-puesto="<?= htmlspecialchars($emp['puesto']); ?>"
                                        <?= $oldEmpleado === $idEmp ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($emp['nombre']); ?> — <?= htmlspecialchars($emp['puesto']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="" disabled>No hay empleados disponibles sin usuario</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div style="margin-bottom: 12px;">
                        <label class="label-campo">Rol:</label>
                        <select name="rol" class="campo">
                            <option value="admin" <?= $oldRol === 'admin' ? 'selected' : ''; ?>>Administrador</option>
                            <option value="gerente" <?= $oldRol === 'gerente' ? 'selected' : ''; ?>>Gerente</option>
                            <option value="veterinario" <?= $oldRol === 'veterinario' ? 'selected' : ''; ?>>Veterinario</option>
                            <option value="vendedor" <?= $oldRol === 'vendedor' ? 'selected' : ''; ?>>Vendedor</option>
                            <option value="estilista" <?= $oldRol === 'estilista' ? 'selected' : ''; ?>>Estilista</option>
                            <option value="recepcionista" <?= $oldRol === 'recepcionista' ? 'selected' : ''; ?>>Recepcionista</option>
                            <option value="hotelero" <?= $oldRol === 'hotelero' ? 'selected' : ''; ?>>Hotelero</option>
                            <option value="cajero" <?= $oldRol === 'cajero' ? 'selected' : ''; ?>>Cajero</option>
                        </select>
                    </div>
                    
                    <div style="margin-bottom: 20px;">
                        <label class="label-campo">Estado:</label>
                        <select name="estado" class="campo">
                            <option value="activo" <?= $oldEstado === 'activo' ? 'selected' : ''; ?>>Activo</option>
                            <option value="inactivo" <?= $oldEstado === 'inactivo' ? 'selected' : ''; ?>>Inactivo</option>
                        </select>
                    </div>

                    <button type="submit">Guardar Usuario</button>
                    <a class="btn" href="../views/usuarios.php" style="background: #757575; margin-left: 8px;">Cancelar</a>
                </form>
            </div>
        </main> 
    </div>
  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>
  <script>
    (() => {
      const rol = document.querySelector('[name="rol"]');
      const empleado = document.querySelector('[name="empleado_asociado"]');
      const tieneDatosPrevios = <?= json_encode($tieneDatosPrevios); ?>;
      if (!rol || !empleado) return;

      const rolPorPuesto = {
        'administrador': ['admin'],
        'gerente': ['gerente', 'admin'],
        'veterinario': ['veterinario'],
        'veterinario/a': ['veterinario'],
        'vendedor': ['vendedor'],
        'estilista': ['estilista'],
        'recepcionista': ['recepcionista'],
        'hotelero': ['hotelero'],
        'cajero': ['cajero']
      };

      function sincronizarRolConEmpleado() {
        const opcionSeleccionada = empleado.options[empleado.selectedIndex];
        const puesto = (opcionSeleccionada?.dataset?.puesto || '').trim().toLowerCase();
        const rolesPermitidos = rolPorPuesto[puesto];

        // Si el rol actual ya es válido para el puesto, se respeta
        if (!rolesPermitidos || rolesPermitidos.includes(rol.value)) return;

        const rolDetectado = rolesPermitidos[0];
        if (rol.querySelector(`option[value="${rolDetectado}"]`)) {
          rol.value = rolDetectado;
        }
      }

      empleado.addEventListener('change', sincronizarRolConEmpleado);

      if (!tieneDatosPrevios && empleado.value) {
        sincronizarRolConEmpleado();
      }
    })();
  </script>
</body>
</html>