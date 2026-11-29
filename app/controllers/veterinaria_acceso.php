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

    $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

    if ($idUsuario <= 0) {
        http_response_code(403);
        exit('Debes iniciar sesión');
    }

    $idVeterinario = Veterinaria::obtenerIdVeterinario($idUsuario);

    if ($idVeterinario <= 0) {
        http_response_code(403);
        exit('No tienes permisos de veterinario');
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
                $_SESSION['fin_intentos']
            );

            header(
                'Location: ../views/veterinaria_historial_compartido.php'
            );

            exit();
        }

        // SALIR DEL HISTORIAL COMPARTIDO
        elseif ($accion === 'cerrarAcceso') {

            unset($_SESSION['acceso_veterinario']);

            regresarInicio();
        }

        else {
            http_response_code(400);
            exit('Acción no válida');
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