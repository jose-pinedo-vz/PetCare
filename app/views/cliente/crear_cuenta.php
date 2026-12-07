<?php
session_start();

$errores = $_SESSION['errores'] ?? [];
$old = $_SESSION['old'] ?? [];
$yaRegistrado = !empty($_SESSION['ya_registrado']);
unset($_SESSION['errores'], $_SESSION['old'], $_SESSION['nombre'], $_SESSION['ya_registrado']);

if (empty($_SESSION['registro_token'])) {
    $_SESSION['registro_token'] = bin2hex(random_bytes(16));
}

// Valor anterior del formulario, ya escapado (las contraseñas nunca se guardan)
$v = function (string $clave) use ($old): string {
    return htmlspecialchars(is_string($old[$clave] ?? null) ? $old[$clave] : '');
};

$paginaActiva = '';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear mi cuenta</title>
    <link rel="stylesheet" href="../css/v2/cliente.css?v=20261206">
</head>

<body>
    <?php include __DIR__ . '/../layout/menu_cliente.php'; ?>

    <main class="contenedor contenedor--medio">
        <div class="tarjeta tarjeta--formulario">
            <h1 class="tarjeta__titulo">Crear mi cuenta</h1>
            <p class="tarjeta__subtitulo">Los campos con <span class="campo__obligatorio">*</span> son obligatorios.</p>
            <?php if ($errores): ?>
                <div class="aviso aviso--error">
                    <?php foreach ($errores as $error): ?>
                        <p><?= htmlspecialchars($error) ?></p>
                    <?php endforeach; ?>
                    <?php if ($yaRegistrado): ?>
                        <p>¿Ya tienes cuenta? <a href="../login.php">Inicia sesión</a> o <a href="recuperar_contrasena.php">recupera tu contraseña</a>.</p>
                        <p>¿Te registraste en sucursal? <a href="recuperar_contrasena.php">Activa tu cuenta</a> con tu correo.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form action="../../controllers/cliente_registrar_cuenta.php" method="post">
                <input type="hidden" name="registro_token" value="<?= htmlspecialchars($_SESSION['registro_token']) ?>">

                <fieldset class="grupo-campos">
                    <legend class="tarjeta__seccion">Datos de acceso</legend>

                    <div class="formulario-rejilla">
                        <div class="campo">
                            <label class="campo__etiqueta" for="usuario">Usuario <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="text" id="usuario" name="usuario" maxlength="30" placeholder="Ej. maria.lopez" value="<?= $v('usuario') ?>" required>
                        </div>

                        <div class="campo">
                            <label class="campo__etiqueta" for="correo">Correo electrónico <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="email" id="correo" name="correo" maxlength="100" placeholder="correo@ejemplo.com" value="<?= $v('correo') ?>" required>
                        </div>

                        <div class="campo">
                            <label class="campo__etiqueta" for="contrasena">Contraseña <span class="campo__obligatorio">*</span></label>
                            <div class="campo__contrasena">
                                <input class="campo__entrada" type="password" id="contrasena" name="contrasena" minlength="6" maxlength="20" placeholder="••••••••" required>
                                <button class="campo__ver" type="button" data-ver="contrasena" aria-label="Mostrar contraseña"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                        </div>

                        <div class="campo">
                            <label class="campo__etiqueta" for="confirmar_contrasena">Confirmar contraseña <span class="campo__obligatorio">*</span></label>
                            <div class="campo__contrasena">
                                <input class="campo__entrada" type="password" id="confirmar_contrasena" name="confirmar_contrasena" minlength="6" maxlength="20" placeholder="••••••••" required>
                                <button class="campo__ver" type="button" data-ver="confirmar_contrasena" aria-label="Mostrar contraseña"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                            </div>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="grupo-campos">
                    <legend class="tarjeta__seccion">Tus datos</legend>

                    <div class="formulario-rejilla">
                        <div class="campo">
                            <label class="campo__etiqueta" for="nombres">Nombre(s) <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="text" id="nombres" name="nombres" minlength="3" maxlength="50" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ][A-Za-zÁÉÍÓÚÜÑáéíóúüñ .'\-]*" title="Letras, espacios, punto, apóstrofo o guion" value="<?= $v('nombres') ?>" required>
                        </div>

                        <div class="campo">
                            <label class="campo__etiqueta" for="apellidos">Apellidos <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="text" id="apellidos" name="apellidos" maxlength="100" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ][A-Za-zÁÉÍÓÚÜÑáéíóúüñ .'\-]*" title="Letras, espacios, punto, apóstrofo o guion" value="<?= $v('apellidos') ?>" required>
                        </div>

                        <div class="campo">
                            <label class="campo__etiqueta" for="telefono">Teléfono <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="tel" id="telefono" name="telefono" placeholder="10 dígitos" maxlength="10" pattern="[0-9]{10}" value="<?= $v('telefono') ?>" required>
                        </div>
                        <!-- La dirección se llena en Mi perfil -->
                    </div>
                </fieldset>

                <fieldset class="grupo-campos">
                    <legend class="tarjeta__seccion">Contacto de emergencia</legend>

                    <div class="formulario-rejilla">
                        <div class="campo">
                            <label class="campo__etiqueta" for="emergencia_nombre">Nombre <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="text" id="emergencia_nombre" name="emergencia_nombre" maxlength="100" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ][A-Za-zÁÉÍÓÚÜÑáéíóúüñ .'\-]*" title="Letras, espacios, punto, apóstrofo o guion" value="<?= $v('emergencia_nombre') ?>" required>
                        </div>

                        <div class="campo">
                            <label class="campo__etiqueta" for="emergencia_telefono">Teléfono <span class="campo__obligatorio">*</span></label>
                            <input class="campo__entrada" type="tel" id="emergencia_telefono" name="emergencia_telefono" maxlength="10" pattern="[0-9]{10}" value="<?= $v('emergencia_telefono') ?>" required>
                        </div>
                    </div>
                </fieldset>

                <div class="grupo-botones">
                    <button class="boton" type="submit">Crear cuenta</button>
                    <a class="boton boton--contorno" href="inicio.php">Cancelar</a>
                </div>
            </form>

            <p class="texto-enlace">¿Ya tienes cuenta? <a href="iniciar_sesion.php">Inicia sesión</a></p>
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
        document.querySelector('form').addEventListener('submit', (evento) => {
            const boton = evento.target.querySelector('button[type="submit"]');
            if (boton) boton.disabled = true;
        });
    </script>
</body>
</html>
