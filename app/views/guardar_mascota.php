<?php
require_once __DIR__ . '/../controllers/seguridad_mascotas.php';
exigirPersonalMascotas();
require_once __DIR__ . '/../controllers/validar_mascota.php';
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrfMascotasValido($_POST['csrf'] ?? null)) {
        $_SESSION['errores'] = ["La sesión del formulario expiró. Vuelve a llenarlo e intenta de nuevo."];
        header("Location: agregar_mascota.php");
        exit();
    }

    $datos = [
        'nombre'                 => trim($_POST['nombre'] ?? ''),
        'especie'                => trim($_POST['especie'] ?? ''),
        'raza'                   => trim($_POST['raza'] ?? ''),
        'sexo'                   => trim($_POST['sexo'] ?? ''),
        'edad'                   => trim($_POST['edad'] ?? ''),
        'color'                  => trim($_POST['color'] ?? ''),
        'color_espec'            => trim($_POST['color_espec'] ?? ''), 
        'peso'                   => trim($_POST['peso'] ?? ''),
        'tamanio'                => trim($_POST['tamanio'] ?? ''),
        'fotografia'             => $_FILES['fotografia'] ?? null,
        'fotografia_temporal'    => trim($_POST['fotografia_temporal'] ?? ''),
        'id_cliente'             => trim($_POST['id_cliente'] ?? ''),
        'id_veterinario'         => trim($_POST['id_veterinario'] ?? ''),
        'alergias'               => trim($_POST['alergias'] ?? ''),
        'enfermedades'           => trim($_POST['enfermedades'] ?? ''),
        'medicamentos'           => trim($_POST['medicamentos'] ?? ''),
        'condiciones_especiales' => trim($_POST['condiciones_especiales'] ?? ''),
        /* 'vacunas'                => trim($_POST['vacunas'] ?? ''), */
        'vacunas'                => (array)($_POST['vacunas'] ?? []),
        'fechas_vacunas'         => (array)($_POST['fechas_vacunas'] ?? []),
        'ultima_desparasitacion' => $_POST['ultima_desparasitacion'] ?? '',
        'temperamento'           => trim($_POST['temperamento'] ?? ''),
        'restricciones_para_manejo' => trim($_POST['restricciones_para_manejo'] ?? ''),
        'observaciones'          => trim($_POST['observaciones'] ?? '')
    ];
    if (puedeEditarSeguroMascota()) {
        $datos['seguro'] = trim((string)($_POST['seguro'] ?? ''));
    }

    if (!isset($_POST['Guardar'])) {
        // Recarga por cambio de color: conserva la foto elegida
        $fotoRegistro = resolverFotoMascota('registro', $datos['fotografia'], $datos['fotografia_temporal']);
        $datos['fotografia'] = $fotoRegistro['ruta'];
        unset($datos['fotografia_temporal']);
        if ($fotoRegistro['ruta'] !== null) {
            guardarFotoTemporalMascota('registro', $fotoRegistro['ruta']);
        }
        if ($fotoRegistro['error'] !== null) {
            $_SESSION['errores'] = [$fotoRegistro['error']];
        }
        $_SESSION['old'] = $datos;
        header("Location: agregar_mascota.php");
        exit();
    }else{
        validacion($datos, false, 0, '');
    }

} else {
    // Si intentan entrar directo a este archivo sin pasar por el formulario
    header("Location: agregar_mascota.php");
    exit();
}

?>
