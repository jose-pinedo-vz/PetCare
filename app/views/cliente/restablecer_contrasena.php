<?php
session_start();

require_once __DIR__ . '/../../models/Cliente.php';

$errores = $_SESSION['errores'] ?? [];
$old = $_SESSION['old'] ?? [];
unset($_SESSION['errores'], $_SESSION['old']);

$token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
$cliente = $token !== '' ? Cliente::obtenerPorTokenRecuperacion($token) : null;
$tokenValido = $cliente !== null;
// Ficha creada en sucursal: todavia no tiene usuario, aqui lo elige
$activar = $tokenValido && trim((string) ($cliente['usuario'] ?? '')) === '';

$paginaActiva = '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $activar ? 'Activar cuenta' : 'Restablecer contraseña' ?></title>
    <link rel="stylesheet" href="../css/v2/cliente.css?v=20261206">
</head>
<body>
    <?php include __DIR__ . '/../layout/menu_cliente.php'; ?>

    <main class="contenedor contenedor--angosto">
        <div class="tarjeta tarjeta--formulario">
            <h1 class="tarjeta__titulo"><?= $activar ? 'Activa tu cuenta' : 'Restablecer contraseña' ?></h1>

            <?php if (!$tokenValido): ?>
                <div class="aviso aviso--error">
                    <p>El enlace no es válido o ya expiró</p>
                </div>

                <p class="texto-enlace"><a href="recuperar_contrasena.php">Solicitar un nuevo enlace</a></p>
            <?php else: ?>
                <?php if ($activar): ?>
                    <p class="tarjeta__subtitulo">Ya estás registrado en sucursal. Elige un usuario y una contraseña (de 6 a 20 caracteres) para entrar al portal y ver a tus mascotas.</p>
                <?php else: ?>
                    <p class="tarjeta__subtitulo">Escribe tu nueva contraseña (de 6 a 20 caracteres).</p>
                <?php endif; ?>

                <?php if ($errores): ?>
                    <div class="aviso aviso--error">
                        <?php foreach ($errores as $error): ?>
                            <p><?= htmlspecialchars($error) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form action="../../controllers/cliente_restablecer.php" method="post">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                    <div class="formulario-rejilla">
                        <?php if ($activar): ?>
                        <div class="campo campo--ancho-completo">
                            <label class="campo__etiqueta" for="usuario">Usuario</label>
                            <input class="campo__entrada" type="text" id="usuario" name="usuario" maxlength="30" pattern="[a-zA-Z0-9_]+" title="Letras sin acentos, números y guion bajo" value="<?= htmlspecialchars((string) ($old['usuario'] ?? '')) ?>" autocomplete="username" required>
                        </div>
                        <?php endif; ?>
                        <div class="campo campo--ancho-completo">
                            <label class="campo__etiqueta" for="contrasena">Nueva contraseña</label>
                            <input class="campo__entrada" type="password" id="contrasena" name="contrasena" minlength="6" maxlength="20" autocomplete="new-password" required>
                        </div>

                        <div class="campo campo--ancho-completo">
                            <label class="campo__etiqueta" for="confirmar_contrasena">Confirmar contraseña</label>
                            <input class="campo__entrada" type="password" id="confirmar_contrasena" name="confirmar_contrasena" minlength="6" maxlength="20" autocomplete="new-password" required>
                        </div>
                    </div>

                    <div class="grupo-botones">
                        <button class="boton" type="submit"><?= $activar ? 'Activar cuenta' : 'Guardar contraseña' ?></button>
                        <a class="boton boton--contorno" href="iniciar_sesion.php">Cancelar</a>
                    </div>
                </form>
            <?php endif; ?>

            <p class="texto-enlace">¿Recordaste tu contraseña? <a href="iniciar_sesion.php">Inicia sesión</a></p>
        </div>
    </main>

    <footer class="pie-pagina">
        <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
    </footer>
</body>
</html>
