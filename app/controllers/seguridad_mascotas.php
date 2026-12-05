<?php
// Acceso y protección CSRF del módulo de mascotas (lado del personal)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Solo personal con sesión iniciada; los clientes tienen su propio portal
function exigirPersonalMascotas(): void
{
    $rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
    if (!isset($_SESSION['usuario']) || $rol === 'cliente') {
        header('Location: ../views/login.php');
        exit();
    }
    // El rol Cajero no entra a Mascotas
    if ($rol === 'cajero') {
        header('Location: ../views/inicio.php');
        exit();
    }
}

function tokenCsrfMascotas(): string
{
    if (empty($_SESSION['csrf_mascotas'])) {
        $_SESSION['csrf_mascotas'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_mascotas'];
}

function csrfMascotasValido($token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf_mascotas'])
        && hash_equals($_SESSION['csrf_mascotas'], $token);
}
