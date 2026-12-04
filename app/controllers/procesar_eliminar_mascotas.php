<?php
declare(strict_types=1);

require_once __DIR__ . '/seguridad_mascotas.php';
exigirPersonalMascotas();

require_once __DIR__ . '/../models/Mascota.php';


function errorSession(string $error, int $id): void
{
    $_SESSION['error'] = $error;
    header('Location: ../views/eliminar_mascota.php?id_mascota=' . $id);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ../views/mascotas.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_mascota', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    header('Location: ../views/mascotas.php');
    exit;
}

if (!csrfMascotasValido($_POST['csrf'] ?? null)) {
    errorSession('La sesión del formulario expiró. Vuelve a intentarlo.', $id);
}

$mascota = Mascota::obtenerPorId($id);
if ($mascota === null || (int)($mascota['esta_activo'] ?? 1) !== 1) {
    errorSession('La mascota no existe o ya fue eliminada.', $id);
}

// No se da de baja si tiene citas o estancias de hotel vigentes
try {
    $pendientes = Mascota::pendientesDeMascota($id);
} catch (Throwable $e) {
    error_log('Error al revisar pendientes de la mascota: ' . $e->getMessage());
    errorSession('No se pudo revisar si la mascota tiene citas pendientes. Intenta de nuevo.', $id);
}

$avisos = [];
if ($pendientes['citas'] > 0) {
    $avisos[] = $pendientes['citas'] . ' cita(s) pendiente(s)';
}
if ($pendientes['hotel'] > 0) {
    $avisos[] = $pendientes['hotel'] . ' reservación(es) de hotel vigente(s)';
}
if ($avisos) {
    errorSession('No se puede eliminar la mascota porque tiene ' . implode(' y ', $avisos) . '. Cancélalas o termínalas primero.', $id);
}

if (!Mascota::eliminar($id)) {
    errorSession('No se pudo eliminar la mascota. Intenta de nuevo.', $id);
}

$_SESSION['exito_mascota'] = 'Mascota eliminada.';
header('Location: ../views/mascotas.php');
exit;
