<?php
declare(strict_types=1);
// Reactiva una mascota desde "Mascotas desactivadas"

require_once __DIR__ . '/seguridad_mascotas.php';
exigirPersonalMascotas();
require_once __DIR__ . '/../models/Mascota.php';

function volverMascotas(string $clave, string $mensaje): void
{
    $_SESSION[$clave] = $mensaje;
    header('Location: ../views/mascotas.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/mascotas.php');
    exit;
}

if (!csrfMascotasValido($_POST['csrf'] ?? null)) {
    volverMascotas('error_mascota', 'La sesión del formulario expiró. Vuelve a intentarlo.');
}

$id = filter_input(INPUT_POST, 'id_mascota', FILTER_VALIDATE_INT);
$mascota = ($id !== false && $id !== null && $id > 0) ? Mascota::obtenerPorId($id) : null;
if ($mascota === null) {
    volverMascotas('error_mascota', 'La mascota no existe.');
}

// No duplicar una mascota activa igual del mismo dueño
if (Mascota::existeMascotaActiva((string)$mascota['nombre'], (int)$mascota['id_cliente'], (string)$mascota['especie'])) {
    volverMascotas('error_mascota', 'El dueño ya tiene una mascota activa con ese nombre y especie.');
}

if (!Mascota::reactivar((int)$id)) {
    volverMascotas('error_mascota', 'No se puede reactivar: ya está activa, falleció, pasó a adopción o su dueño está eliminado.');
}

volverMascotas('exito_mascota', 'Mascota reactivada.');
