<?php 

declare(strict_types=1);
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion

require_once __DIR__ . '/../models/Veterinaria.php';
require_once __DIR__ . '/fecha.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function errorSessionMascota(string $error) {
    $_SESSION['error'] = $error;
    $_SESSION['oldMascota'] = $_POST['id_mascota'] ?? '';

    header("Location: ../views/veterinaria_mascota.php");
    exit();
}

function veterinarioConsultado(): ?int {
    $rol = strtolower(trim((string) ($_SESSION['rol'] ?? '')));

    // Administrador y gerente pueden ver todas las mascotas
    if (in_array($rol, ['admin', 'gerente'], true)) {
        return null;
    }

    if ($rol !== 'veterinario') {
        http_response_code(403);
        exit('No tienes permisos para consultar mascotas');
    }

    $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

    $idVeterinario = Veterinaria::obtenerIdVeterinario($idUsuario);

    if ($idVeterinario <= 0) {
        http_response_code(403);
        exit('No se pudo identificar al veterinario');
    }

    // Comprobar si existe un acceso compartido
    $idAcceso = (int) ($_SESSION['acceso_veterinario'] ?? 0);

    if ($idAcceso > 0) {

        $acceso = Veterinaria::obtenerAccesoVeterinario(
            $idAcceso,
            $idVeterinario
        );

        if ($acceso) {
            return (int) $acceso['veterinario'];
        }

        unset($_SESSION['acceso_veterinario']);

        $_SESSION['error'] =
            'El acceso compartido ya no es válido';
    }

    return $idVeterinario;
}

function extraerDatosMascota(): array {
    $idMascota = filter_input(INPUT_GET, 'id_mascota', FILTER_VALIDATE_INT);

    if (!$idMascota) {
        $idMascota = (int) ($_SESSION['mascotaSeleccionada'] ?? 0);
    }
    if (!$idMascota) {
        $idMascota = (int) ($_SESSION['oldMascota'] ?? 0);
    }

    unset($_SESSION['mascotaSeleccionada'], $_SESSION['oldMascota']);

    $idVeterinario=veterinarioConsultado();
    $listaMascotas=Veterinaria::listaMascotas($idVeterinario);
    $detMascotas = [];
    $detProp = [];
    $edad = '';
    $vacunas = [];
    $imagenes = [];
    $fichas = [];
    $desparasitaciones = [];
    $desparasitacion = ['fecha' => '', 'producto' => '', 'proxima' => ''];
    $idsPermitidos=array_map('intval',array_column($listaMascotas,'id_mascota'));

    if ($idMascota > 0 && !in_array($idMascota, $idsPermitidos, true)) {
        $_SESSION['error'] ='No tienes permiso para consultar esta mascota';
        $idMascota = 0;
    }

    if ($idMascota > 0) {
        $detMascotas = Veterinaria::obtenerNombreMascota($idMascota);

        if (!$detMascotas) {
            unset($_SESSION['mascotaSeleccionada']);
            $idMascota = 0;
        } else {
            $detProp = Veterinaria::obtenerDatosPropietario($idMascota);
            $edad = calcularEdad((string) ($detMascotas['edad'] ?? ''));
            $vacunas = Veterinaria::historialVacunasMascota($idMascota);
            $imagenes = Veterinaria::historialImagenesMascota($idMascota);
            $fichas = Veterinaria::historialFichasMascota($idMascota);
            $desparasitaciones = Veterinaria::historialDesparasitacionesMascota($idMascota);

            $desparasitacion['fecha'] = (string) ($detMascotas['ultima_desparasitacion'] ?? '');

            $ultimaDesServicio = Veterinaria::ultimaDesparasitacionMascota($idMascota);

            if ($ultimaDesServicio && ($desparasitacion['fecha'] === '' || $ultimaDesServicio['fecha'] >= $desparasitacion['fecha'])) {
                $desparasitacion = [
                    'fecha' => $ultimaDesServicio['fecha'],
                    'producto' => (string) ($ultimaDesServicio['producto_utilizado'] ?? ''),
                    'proxima' => (string) ($ultimaDesServicio['proxima_aplicacion'] ?? '') 
                ];
            }
        }
    } 

    return [
        'idMascota' => $idMascota,
        'listaMascotas' => $listaMascotas,
        'detMascotas' => $detMascotas, 
        'detProp' => $detProp,
        'edad' => $edad,
        'vacunas' => $vacunas,
        'imagenes' => $imagenes,
        'fichas' => $fichas,
        'desparasitacion' => $desparasitacion,
        'desparasitaciones' => $desparasitaciones
    ];
}

/* function extraerCitasHoy(): array { */
/*     return Veterinaria::citasHoyVeterinaria(date('Y-m-d')); */
/* } */

function extraerCitasHoy(): array {
    return Veterinaria::citasHoyVeterinaria(date('Y-m-d'), veterinarioConsultado());
}

/* function historialDesparasitaciones(): array { */
/*     return Veterinaria::conseguirHistorialDesparasitacion(); */
/* } */


if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $idMascota = trim($_POST['id_mascota'] ?? '');

    if ($idMascota === "") {
        unset($_SESSION["mascotaSeleccionada"]);
        header("Location: ../views/veterinaria_mascota.php");
        exit();
    }

    if (!ctype_digit($idMascota) || (int)$idMascota <= 0) {
        errorSessionMascota("El id de la mascota debe ser un número válido mayor a 0");
    }

    $listaPermitida = Veterinaria::listaMascotas(
        veterinarioConsultado()
    );

    $idsPermitidos = array_map('intval',array_column($listaPermitida, 'id_mascota'));

    if (!in_array((int) $idMascota, $idsPermitidos, true)) {
        errorSessionMascota("No tienes permiso para consultar esta mascota");
    }

    $_SESSION['mascotaSeleccionada'] = (int) $idMascota;
    header("Location: ../views/veterinaria_mascota.php");

    exit();
}

?>
