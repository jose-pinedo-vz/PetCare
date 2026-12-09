<?php

declare(strict_types = 1);

require_once __DIR__ . '/seguridad_mascotas.php';
exigirPersonalMascotas();
require_once __DIR__ . '/../controllers/validar_mascota.php';
require_once __DIR__ . '/../models/Mascota.php';

date_default_timezone_set('America/Mexico_City');

try {

    // verifica si el formulario fue enviado
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        // valida que el id sea un entero y si no llego o es invalido se va al if
        $idMascota = filter_input(INPUT_POST, 'id_mascota', FILTER_VALIDATE_INT);

        if ($idMascota === false || $idMascota === null) {
            echo "Error: no se recibió un ID de mascota válido";
            exit();
        }

        if (!csrfMascotasValido($_POST['csrf'] ?? null)) {
            $_SESSION['errores'] = ["La sesión del formulario expiró. Vuelve a intentarlo."];
            header("Location: ../views/editar_mascota.php?id_mascota=" . $idMascota);
            exit();
        }

        $datosActuales = Mascota::obtenerPorId($idMascota);

        // verifica que exita el id de la mascota
        if (!$datosActuales) {
            echo "Error: no existe una mascota con ese ID";
            exit();
        }

        $datos = [
            'nombre' => trim($_POST['nombre'] ?? ''),
            'especie' => trim($_POST['especie'] ?? ''),
            'raza' => trim($_POST['raza'] ?? ''),
            'sexo' => trim($_POST['sexo'] ?? ''),
            'edad' => trim($_POST['edad'] ?? ''),
            'color' => trim($_POST['color'] ?? ''),
            'color_espec' => trim($_POST['color_espec'] ?? ''),
            'peso' => trim($_POST['peso'] ?? ''),
            'tamanio' => trim($_POST['tamanio'] ?? ''),
            'fotografia' => $_FILES['fotografia'] ?? null,
            'fotografia_temporal' => trim($_POST['fotografia_temporal'] ?? ''),
            'id_cliente' => trim($_POST['id_cliente'] ?? ''),
            'id_veterinario' => trim($_POST['id_veterinario'] ?? ''),
            'alergias' => trim($_POST['alergias'] ?? ''),
            'enfermedades' => trim($_POST['enfermedades'] ?? ''),
            'medicamentos' => trim($_POST['medicamentos'] ?? ''),
            'condiciones_especiales' => trim($_POST['condiciones_especiales'] ?? ''),
            'temperamento' => trim($_POST['temperamento'] ?? ''),
            'restricciones_para_manejo' => trim($_POST['restricciones_para_manejo'] ?? ''),
            'observaciones' => trim($_POST['observaciones'] ?? '')
        ];
        if (puedeEditarSeguroMascota()) {
            $datos['seguro'] = trim((string)($_POST['seguro'] ?? ''));
        }

        if (array_key_exists('ultima_desparasitacion', $_POST)) {
            $datos['ultima_desparasitacion'] = $_POST['ultima_desparasitacion'];
        }

        /* if (isset($_POST['vacunas']) && is_array($_POST['vacunas'])) { */
        /*     $datos['vacunas'] = $_POST['vacunas']; */
        /*     $datos['fechas_vacunas'] = (array)($_POST['fechas_vacunas'] ?? []); */
        /* } */

        $norm = static fn(string $t): string => strtr(mb_strtolower(trim($t)), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u']);

        $cambioEspecie = $norm((string)($datosActuales['especie'] ?? '')) !== $norm($datos['especie']);
        $cambioFecha = $datos['edad'] !== substr((string)($datosActuales['edad'] ?? ''), 0, 10);

        $tineVacunasClinica = Mascota::tieneVacunasPetCare($idMascota);

        if ($cambioEspecie && $tineVacunasClinica) {
            $_SESSION['errores'] = ["No se puede cambiar la especie por que la mascota ya tiene vacunas puestas en la veterinaria."];
            header("Location: ../views/editar_mascota.php?id_mascota=" . $idMascota);
            exit();
        }

        if ($cambioFecha && $tineVacunasClinica) {
            $_SESSION['errores'] = ["No se puede cambiar la fecha de nacimiento por que la mascota ya tiene vacunas puestas en la veterinaria."];
            header("Location: ../views/editar_mascota.php?id_mascota=" . $idMascota);
            exit();
        }

        if ($cambioEspecie) {
            $datos['vacunas'] = array_values((array)($_POST['vacunas'] ?? []));
            $datos['fechas_vacunas'] = (array)($_POST['fechas_vacunas'] ?? []);
        }

        if (isset($_POST['activo'])) {
            // $camposEditables[] = 'esta_activo';
            $datos['esta_activo'] = (int) $_POST['activo'];
        }

        // Campos editables "llegan como texto/numero desde $_POST "
        $camposEditables = [
            'nombre', 'especie', 'raza', 'sexo', 'edad', 'color', 'peso',
            'tamanio', 'id_cliente', 'id_veterinario',
            'alergias', 'enfermedades', 'medicamentos', 'condiciones_especiales',
            'temperamento', 'restricciones_para_manejo', 'vacunas',
            'ultima_desparasitacion', 'observaciones', 'fotografia'
        ];

        if (isset($_POST['activo'])) {
            /* $camposEditables[] = 'esta_activo'; */
            $datos['esta_activo'] = (int) $_POST['activo'];
        }

        $sets = implode(', ', array_map(fn($camposEdi) => "$camposEdi = ?", $camposEditables));

        validacion($datos, true, $idMascota, $sets);

    }
}

catch (\Throwable $error) {
    // \Throwable detecta Excepciones y Errores

    error_log("Error en actualizar_mascota.php: " . $error -> getMessage()); // esto no se muestra al usuario

    if (!empty($idMascota)) {
        $_SESSION['errores'] = ["Ocurrió un error al actualizar los datos. Intente de nuevo más tarde."];
        header("Location: ../views/editar_mascota.php?id_mascota=" . $idMascota);
        exit();
    }

    /* echo "Ocurrió un error al actualizar los datos. Intente de nuevo más tarde."; */
}
