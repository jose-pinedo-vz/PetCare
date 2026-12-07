<?php
// Login unico: lo usan clientes y empleados (lo procesa controllers/Login.php)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$errores = $_SESSION['errores'] ?? [];
$exito = $_SESSION['exito'] ?? '';
$old = $_SESSION['old'] ?? [];
unset($_SESSION['errores'], $_SESSION['exito'], $_SESSION['old']);

// Aviso que llega por la URL al cambiar la contraseña de un empleado
if ($exito === '' && ($_GET['exito'] ?? '') === 'password_actualizado') {
    $exito = 'Tu contraseña se actualizó. Ya puedes iniciar sesión.';
}

// Valor anterior del formulario, ya escapado
$usuarioAnterior = htmlspecialchars(is_string($old['usuario'] ?? null) ? $old['usuario'] : '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión</title>
    <link rel="stylesheet" href="css/v2/cliente.css?v=20261206">
</head>
<body>
    <header class="barra-navegacion">
        <a class="barra-navegacion__marca" href="cliente/inicio.php">
            <span class="barra-navegacion__logo">
                <img src="img/logo3.svg" alt="Veterinaria PetCare">
            </span>
            PetCare
        </a>
    </header>

    <main class="contenedor contenedor--angosto">
        <div class="tarjeta tarjeta--formulario">
            <h1 class="tarjeta__titulo">Iniciar sesión</h1>
            <p class="tarjeta__subtitulo">Entra a tu cuenta de PetCare.</p>
            <?php if ($errores): ?>
                <div class="aviso aviso--error">
                    <?php foreach ($errores as $error): ?>
                        <p><?= htmlspecialchars($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($exito !== ''): ?>
                <div class="aviso aviso--exito">
                    <p><?= htmlspecialchars($exito) ?></p>
                </div>
            <?php endif; ?>

            <form action="../controllers/Login.php" method="post">
                <div class="formulario-rejilla">
                    <div class="campo campo--ancho-completo">
                        <label class="campo__etiqueta" for="usuario">Usuario</label>
                        <input class="campo__entrada" type="text" id="usuario" name="usuario" value="<?= $usuarioAnterior ?>" required>
                    </div>

                    <div class="campo campo--ancho-completo">
                        <label class="campo__etiqueta" for="contrasena">Contraseña</label>
                        <div class="campo__contrasena">
                            <input class="campo__entrada" type="password" id="contrasena" name="password" placeholder="••••••••" required>
                            <button class="campo__ver" type="button" data-ver="contrasena" aria-label="Mostrar contraseña"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                </div>

                <div class="grupo-botones">
                    <button class="boton" type="submit">Entrar</button>
                </div>
            </form>

            <p class="texto-enlace">¿Olvidaste tu contraseña? Recupérala como <a href="cliente/recuperar_contrasena.php">cliente</a> o como <a href="recuperar_contraseña.php">empleado</a>.</p>
            <p class="texto-enlace">¿Aún no tienes cuenta? <a href="cliente/crear_cuenta.php">Crea tu cuenta</a></p>
            <p class="texto-enlace">¿Te registraste en sucursal? <a href="cliente/recuperar_contrasena.php">Activa tu cuenta</a></p>
        </div>
    </main>

    <footer class="pie-pagina">
        <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
    </footer>

    <script>
        document.querySelectorAll('.campo__ver').forEach((boton) => {
            boton.addEventListener('click', () => {
                const entrada = document.getElementById(boton.dataset.ver);
                const visible = entrada.type === 'text';
                entrada.type = visible ? 'password' : 'text';
                boton.setAttribute('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña');
            });
        });
    </script>
</body>
</html>
