<?php

declare(strict_types=1);

require_once __DIR__ . '/../models/Veterinaria.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function regresarInicio(): void {
    header('Location: ../views/veterinaria_Inicio.php');
    exit();
}

function veterinarioAccesoActual(): int {
    $accion = $_POST['accion'] ?? '';

    $campoError = $accion === 'validarCodigo' ? 'error_acceso' : 'error_generar';

    $rol = strtolower(trim((string) ($_SESSION['rol'] ?? '')));
    $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

    // Validar permisos sin consultar la base de datos
    if ($rol !== 'veterinario' || $idUsuario <= 0) {

        $_SESSION[$campoError] = 'No tienes permisos de veterinario';

        regresarInicio();
    }

    // Consultar únicamente si tiene el rol de veterinario
    $idVeterinario = Veterinaria::obtenerIdVeterinario($idUsuario);

    if ($idVeterinario <= 0) {

        $_SESSION[$campoError] = 'No tienes permisos de veterinario';

        regresarInicio();
    }

    return $idVeterinario;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idVeterinario = veterinarioAccesoActual();

    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'generarCodigo') {

            $_SESSION['codigo_generado']=Veterinaria::generarCodigoVeterinario($idVeterinario);
            regresarInicio();
        }

        elseif ($accion === 'validarCodigo') {

            $codigo = trim((string) ($_POST['codigo'] ?? ''));

            // Limitar intentos durante 5 minutos
            $ahora = time();

            if ($ahora >= ($_SESSION['fin_intentos'] ?? 0)) {
                $_SESSION['intentos_acceso'] = 0;
                $_SESSION['fin_intentos'] = $ahora + 300;
            }

            if ($_SESSION['intentos_acceso'] >= 5) {

                $_SESSION['error_acceso'] =
                    'Demasiados intentos. Intenta más tarde.';

                regresarInicio();
            }

            $_SESSION['intentos_acceso']++;

            if (!preg_match('/^[0-9]{8}$/', $codigo)) {

                $_SESSION['error_acceso'] =
                    'El código debe tener 8 números';

                regresarInicio();
            }

            $idAcceso = Veterinaria::validarCodigoVeterinario(
                $codigo,
                $idVeterinario
            );

            if ($idAcceso === null) {

                $_SESSION['error_acceso'] =
                    'El código no es válido, expiró o pertenece a otro acceso';

                regresarInicio();
            }

            $_SESSION['acceso_veterinario'] = $idAcceso;

            unset(
                $_SESSION['intentos_acceso'],
                $_SESSION['fin_intentos'],
                $_SESSION['mascotaSeleccionada'],
                $_SESSION['oldMascota']
            );

            header('Location: ../views/veterinaria_mascota.php');
            

            exit();
        }

        elseif ($accion === 'cerrarAcceso') {
        
            unset(
                $_SESSION['acceso_veterinario'],
                $_SESSION['mascotaSeleccionada'],
                $_SESSION['oldMascota']
            );
        
            regresarInicio();
        }

        else {
            $_SESSION['error_generar'] = 'Acción no válida';
            regresarInicio();
        }

    } catch (Throwable $error) {

        error_log($error->getMessage());
    
        if ($accion === 'generarCodigo') {
            $_SESSION['error_generar'] =
                'No se pudo generar el código';
        } else {
            $_SESSION['error_acceso'] =
                'No se pudo realizar la operación';
        }
    
        regresarInicio();
    }
}
?>