<?php
//Punto de guardado

date_default_timezone_set('America/Mexico_City');
require_once __DIR__ . '/../models/Mascota.php';

// Fotos temporales: ya subidas en un intento con errores, pero aún no guardadas en la BD.
// Se guardan en sesión por formulario ('registro' o 'editar_ID'); solo se acepta la ruta que guardó el servidor.
function fotoTemporalMascota(string $contexto, string $rutaEnviada = ''): ?string
{
    $rutaSesion = (string)($_SESSION['fotos_temporales_mascota'][$contexto] ?? '');
    if ($rutaSesion === '' || ($rutaEnviada !== '' && !hash_equals($rutaSesion, $rutaEnviada))) {
        return null;
    }
    return is_file(__DIR__ . '/../../' . $rutaSesion) ? $rutaSesion : null;
}

function guardarFotoTemporalMascota(string $contexto, string $ruta): void
{
    $_SESSION['fotos_temporales_mascota'][$contexto] = $ruta;
}

// $borrarArchivo = false cuando la foto ya quedó guardada en la BD
function descartarFotoTemporalMascota(string $contexto, bool $borrarArchivo): void
{
    $ruta = (string)($_SESSION['fotos_temporales_mascota'][$contexto] ?? '');
    unset($_SESSION['fotos_temporales_mascota'][$contexto]);

    if ($borrarArchivo && strpos($ruta, 'uploads/mascotas/') === 0 && strpos($ruta, '..') === false) {
        $archivo = __DIR__ . '/../../' . $ruta;
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }
}

// Sube la foto nueva o conserva la temporal enviada; devuelve ['ruta' => ?string, 'error' => ?string]
function resolverFotoMascota(string $contexto, $foto, string $rutaTemporal): array
{
    $temporal = $rutaTemporal !== '' ? fotoTemporalMascota($contexto, $rutaTemporal) : null;

    if (is_array($foto) && !empty($foto['name']) && $foto['error'] !== UPLOAD_ERR_NO_FILE) {
        require_once __DIR__ . '/../controllers/ImagenController.php';
        $resultado = ImagenController::subir($foto);
        if ($resultado['exito']) {
            // La foto nueva reemplaza a la temporal anterior
            descartarFotoTemporalMascota($contexto, true);
            return ['ruta' => $resultado['ruta'], 'error' => null];
        }
        return ['ruta' => $temporal, 'error' => "Error en la foto: " . $resultado['mensaje']];
    }

    if ($temporal === null) {
        // El formulario ya no la trae (se quitó o la sesión cambió): se borra
        descartarFotoTemporalMascota($contexto, true);
    }
    return ['ruta' => $temporal, 'error' => null];
}

function validacion(array $datos, bool $actualizacion, int $idMascota, string $sets){

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];

    // Nombre obligatorio
    if (empty(trim($datos['nombre']))) {
        $errores[] = "El nombre de la mascota es obligatorio.";
    }else if (strlen($datos['nombre']) > 20) {
        $errores[] = "El nombre no puede tener mas de 20 letras";
    }else if (!preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s]+$/', $datos['nombre'])) {
        $errores[] = "El nombre no puede contener caracteres especiales.";
    }

    // Especie obligatorio
    if (empty(trim($datos['especie']))) {
        $errores[] = "Debe especificar la especie.";
    }else if (mb_strlen($datos['especie'], 'UTF-8') > 100) {
        $errores[] = "La especie no puede tener más de 100 caracteres.";
    }else if (preg_match('/\d/', $datos['especie'])) {
        $errores[] = "La especie no puede contener números.";
    }

    // Raza obligatorio
    if (empty(trim($datos['raza']))) {
        $errores[] = "Debe especificar la raza.";
    }else if (mb_strlen($datos['raza'], 'UTF-8') > 100) {
        $errores[] = "La raza no puede tener más de 100 caracteres.";
    }else if (preg_match('/\d/', $datos['raza'])) {
        $errores[] = "La raza no puede contener números.";
    }

    if (
        !$actualizacion &&
        !empty($datos['especie']) &&
        !empty($datos['raza']) &&
        !Mascota::especieRazaExiste($datos['especie'], $datos['raza'])
    ) {
        $errores[] = "La raza seleccionada no corresponde a la especie.";
    }

    // Sexo obligatorio
    if (empty(trim($datos['sexo']))) {
        $errores[] = "Debe seleccionar el sexo.";
    }
    // Edad obligatoria
    if (empty(trim($datos['edad']))) {
        $errores[] = "Debe especificar la edad.";
    } else {
        try {
            $fechaActual    = new DateTime('today');
            $fechaIngresada = new DateTime($datos['edad']);
            if ($fechaIngresada > $fechaActual) {
                $errores[] = "Edad: No puede ser una fecha posterior a hoy.";
            }
        } catch (Exception $e) {
            $errores[] = "Edad: Formato de fecha no válido.";
        }

        if (!empty($datos['edad'])) {
            $fechaNacimiento = DateTime::createFromFormat('!Y-m-d', $datos['edad']);
            if ($fechaNacimiento) {
                $fechaActual = new DateTime();
                $intervalo = $fechaActual->diff($fechaNacimiento);
                if ($fechaNacimiento <= $fechaActual && $intervalo->y > 30) {
                    $errores[] = "Edad: La mascota no puede tener más de 30 años.";
                }
            }
        }
    }
    // color opcional
    if (empty(trim($datos['color']))) {
        $datos['color'] = NULL;
    }else if (strlen($datos['color']) > 50) {
        $errores[] = "El color no puede tener mas de 50 letras";
    }else if (preg_match('/\d/', $datos['color'])) {
        $errores[] = "El color no puede contener números.";
    }else if ($datos['color'] === 'Otro' && empty(trim($datos['color_espec']))) {
        $errores[] = "Debe especificar el color si selecciona 'Otro'.";
    } else if ($datos['color'] === 'Otro' && strlen($datos['color_espec']) > 50) {
        $errores[] = "El color especificado no puede tener más de 50 letras.";
    } else if ($datos['color'] === 'Otro' && preg_match('/\d/', $datos['color_espec'])) {
        $errores[] = "El color especificado no puede contener números.";
    }

    // Peso obligatorio
    $pesoOriginal = trim((string)($datos['peso'] ?? ''));
    $pesoLimpio = str_replace(',', '.', $pesoOriginal);
    if ($pesoOriginal === '' || !is_numeric($pesoLimpio)) {
        $errores[] = "El peso debe ser un valor numérico.";
    } else {
        $datos['peso'] = (float)$pesoLimpio;
        if ($datos['peso'] <= 0) {
            $errores[] = "El peso debe ser un número mayor a 0 (ejemplo: 5.5).";
        } elseif (round($datos['peso'], 2) < 0.01) {
            // Se guarda con 2 decimales: menos de 0.01 quedaria en 0.00
            $errores[] = "El peso mínimo es 0.01 kg.";
        }
        if ($datos['peso'] > 100) {
          $errores[] = "El peso no puede ser mayor a 100 kg.";
        }
    }
    // Tamanio obligatorio
    if (empty(trim($datos['tamanio']))) {
        $errores[] = "Debe especificar el Tamaño.";
    }
    // Id cliente obligatorio
    if (empty(trim($datos['id_cliente']))) {
        $errores[] = "Debe asociar un cliente válido.";
    }else {
        $datos['id_cliente'] = (int)$datos['id_cliente'];

        if (!is_numeric($datos['id_cliente']) || $datos['id_cliente'] <= 0) {
            $errores[] = "El cliente seleccionado no es valido.";
        }
    }

    // Id veterinario opcional
    if (empty(trim($datos['id_veterinario']))) {
        $datos['id_veterinario'] = NULL;
    }else {
        $idVeterinario = (int) $datos['id_veterinario'];

        if ($idVeterinario <= 0 && !$actualizacion) {
            $errores[] = "El veterinario seleccionado no es válido.";
        } elseif ($idVeterinario <= 0) {
            $errores[] = "El cliente seleccionado no es valido.";
        } elseif (!$actualizacion && !Mascota::esVeterinarioActivo($idVeterinario)) {
            $errores[] = "El veterinario debe estar activo y tener el puesto de veterinario.";
        } else {
            $datos['id_veterinario'] = $idVeterinario;
        }
    }
    // Alergias obligatorio
    if (empty(trim($datos['alergias']))) {
        $errores[] = "Debe especificar las alergias.";
    } else if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['alergias'])) {
        if (preg_match('/\d/', $datos['alergias'])) {
            $errores[] = "Las alergias deben incluir texto explicativo, no solo números.";
        } else {
            $errores[] = "Las alergias deben incluir texto explicativo.";
        }
    }

    // Enfermedades obligatorio
    if (empty(trim($datos['enfermedades']))) {
        $errores[] = "Debe especificar las enfermedades.";
    } else if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['enfermedades'])) {
        if (preg_match('/\d/', $datos['enfermedades'])) {
            $errores[] = "Las enfermedades deben incluir texto explicativo, no solo números.";
        } else {
            $errores[] = "Las enfermedades deben incluir texto explicativo.";
        }
    }

    // Medicamentos obligatorio
    if (empty(trim($datos['medicamentos']))) {
        $errores[] = "Debe especificar los medicamentos.";
    } else if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['medicamentos'])) {
        if (preg_match('/\d/', $datos['medicamentos'])) {
            $errores[] = "Los medicamentos deben incluir texto explicativo, no solo números.";
        } else {
            $errores[] = "Los medicamentos deben incluir texto explicativo.";
        }
    }

    // Condiciones especiales obligatorio
    if (empty(trim($datos['condiciones_especiales']))) {
        $errores[] = "Debe especificar las condiciones especiales.";
    } else if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['condiciones_especiales'])) {
        if (preg_match('/\d/', $datos['condiciones_especiales'])) {
            $errores[] = "Las condiciones especiales deben incluir texto explicativo, no solo números.";
        } else {
            $errores[] = "Las condiciones especiales deben incluir texto explicativo.";
        }
    }

    // Vacunas Opcional
    /* if (empty(trim($datos['vacunas']))) { */
    /*     $datos['vacunas'] = null; */
    /* }//else{ */
     //   if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['vacunas'])) {
     //       $errores[] = "Las vacunas deben incluir el nombre o texto, no solo números.";
     //   }
     //}

    // Vacunas Opcional
    if (is_array($datos['vacunas'])) {

        $idEspecieMascota = null;
        foreach (Mascota::obtenerEspecies() as $registroEspecie) {
            if ($registroEspecie['especie'] === $datos['especie']) {
                $idEspecieMascota = (int)$registroEspecie['id'];
                break;
            }
        }

        $catalogoPermitido = [];
        foreach (Mascota::catalogoVacunasMascota() as $registroVacuna) {
            if ((int)$registroVacuna['especie'] === $idEspecieMascota) {
                $catalogoPermitido[] = (int)$registroVacuna['id'];
            }
        }

        $idsVacunas = [];
        $fechasVacunas = [];

        foreach (array_unique(array_map('intval', $datos['vacunas'])) as $idVacuna) {

            if (!in_array($idVacuna, $catalogoPermitido, true)) {
                $errores[] = "Una de las vacunas seleccionadas no corresponde a la especie de la mascota.";
                continue;
            }

            $idsVacunas[] = $idVacuna;

            // La fecha es opcional: puede haberse puesto en otra veterinaria y no saberse
            $fechaVacuna = $datos['fechas_vacunas'][$idVacuna] ?? '';
            $fechaVacuna = trim(is_string($fechaVacuna) ? $fechaVacuna : '');

            if ($fechaVacuna === '') {
                $fechasVacunas[$idVacuna] = null;
                continue;
            }

            $fechasVacunas[$idVacuna] = $fechaVacuna;
            $objetoFecha = DateTime::createFromFormat('!Y-m-d', $fechaVacuna);

            if (!$objetoFecha || $objetoFecha->format('Y-m-d') !== $fechaVacuna) {
                $errores[] = "La fecha de una vacuna no es válida.";
            } elseif ($objetoFecha > new DateTime('today')) {
                $errores[] = "La fecha de una vacuna no puede ser posterior a hoy.";
            } elseif (!empty($datos['edad']) && $fechaVacuna < $datos['edad']) {
                $errores[] = "La fecha de una vacuna no puede ser anterior al nacimiento de la mascota.";
            }
        }

        $datos['vacunas'] = $idsVacunas;
        $datos['fechas_vacunas'] = $fechasVacunas;

    } elseif (empty(trim($datos['vacunas']))) {
        $datos['vacunas'] = null;
    }

    // Ultima Desaparasitacion obligatorio
    if (empty(trim($datos['ultima_desparasitacion']))) {
        $errores[] = "Debe especificar la última desparasitación.";
    } else {
        try {
            $fechaActual    = new DateTime('today');
            $fechaIngresada = new DateTime($datos['ultima_desparasitacion']);
            if ($fechaIngresada > $fechaActual) {
                $errores[] = "Desparasitación: No puede ser una fecha posterior a hoy.";
            }
        } catch (Exception $e) {
            $errores[] = "Desparasitación: Formato de fecha no válido.";
        }
        if (!empty($datos['edad']) && $datos['ultima_desparasitacion'] < $datos['edad']) {
            $errores[] = "La fecha de la última desparasitación no puede ser anterior al nacimiento de la mascota.";
        }
    }

    //temperamento Opcional
    if (empty(trim($datos['temperamento']))) {
        $datos['temperamento'] = null;
    }else{
        if (preg_match('/\d/', $datos['temperamento'])) {
            $errores[] = "El temperamento no puede contener números.";
        }
    }

    //restricciones para manejo Opcional
    if (empty(trim($datos['restricciones_para_manejo']))) {
        $datos['restricciones_para_manejo'] = null;
    }else{
        if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['restricciones_para_manejo'])) {
            if (preg_match('/\d/', $datos['restricciones_para_manejo'])) {
                $errores[] = "Las restricciones de manejo deben incluir texto explicativo, no solo números.";
            } else {
                $errores[] = "Las restricciones de manejo deben incluir texto explicativo.";
            }
        }
    }

    //observaciones Opcional
    if (empty(trim($datos['observaciones']))) {
        $datos['observaciones'] = null;
    }else{
        if (!preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $datos['observaciones'])) {
            if (preg_match('/\d/', $datos['observaciones'])) {
                $errores[] = "Las observaciones deben incluir texto explicativo, no solo números.";
            } else {
                $errores[] = "Las observaciones deben incluir texto explicativo.";
            }
        }
    }


    //if ($actualizacion) {
    //    return $errores;
    //}


    // subida de la imagen usando el controlador ImagenController
    require_once __DIR__ . '/../controllers/ImagenController.php';

    $foto = $datos['fotografia'];
    $contextoFoto = $actualizacion ? 'editar_' . $idMascota : 'registro';
    $mascotaActual = $actualizacion ? Mascota::obtenerPorId($idMascota) : null;

    // Foto nueva (recién subida o pendiente de un intento anterior); null si no se eligió ninguna
    $fotoResuelta = resolverFotoMascota($contextoFoto, $foto, (string)($datos['fotografia_temporal'] ?? ''));
    $fotoNueva = $fotoResuelta['ruta'];
    if ($fotoResuelta['error'] !== null) {
        $errores[] = $fotoResuelta['error'];
    }
    // En la edición, sin foto nueva se conserva la actual
    $datos['fotografia'] = $fotoNueva ?? ($mascotaActual['fotografia'] ?? null);
    unset($datos['fotografia_temporal']);

    if (count($errores) > 0) {
        // Conserva la foto nueva para no tener que elegirla otra vez
        if ($fotoNueva !== null) {
            guardarFotoTemporalMascota($contextoFoto, $fotoNueva);
        }

        // se muestra errores de que campos no se llenaron
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;

        if ($actualizacion) {
            header("Location: ../views/editar_mascota.php?id_mascota=" . $idMascota);
            exit;
        } else {
            header("Location: ../views/agregar_mascota.php");
            exit;
        }

    } else {
        if($datos['color'] === 'Otro') {
            $datos['color'] = $datos['color_espec'];
        }

        if ($actualizacion == true) {
            $camposEditables = [
                'nombre', 'especie', 'raza', 'sexo', 'edad', 'color', 'peso',
                'tamanio', 'id_cliente', 'id_veterinario',
                'alergias', 'enfermedades', 'medicamentos', 'condiciones_especiales',
                'temperamento', 'restricciones_para_manejo', 'vacunas',
                'ultima_desparasitacion', 'observaciones', 'fotografia'
            ];

            $valoresFinales = [];
            foreach ($camposEditables as $campo) {

                if ($campo === 'vacunas') {
                    $valoresFinales[] = $mascotaActual['vacunas'] ?? null;
                    continue; 
                }

                $valoresFinales[] = $datos[$campo] ?? null;
            }

            if (isset($datos['esta_activo'])) {
                /* $camposEditables[] = 'esta_activo'; */
                $sets .= ", esta_activo = " . ((int)$datos['esta_activo'] === 1 ? 1 : 0);
            }

            $exito = Mascota::actualizar($idMascota, $sets, $valoresFinales);

            if (!$exito) {
              if ($fotoNueva !== null) {
                  guardarFotoTemporalMascota($contextoFoto, $fotoNueva);
              }
              $_SESSION['errores'] = ["No se pudo guardar la mascota. Revisa que el cliente exista e intenta de nuevo."];
              $_SESSION['old'] = $datos;
              header("Location: ../views/editar_mascota.php?id_mascota=" . $idMascota);
              exit;
            }

            // La foto ya quedó guardada en la BD: deja de ser temporal
            descartarFotoTemporalMascota($contextoFoto, false);

            if (is_array($datos['vacunas'] ?? null)) {
                $exitoVacunas = Mascota::sincronizarVacunasMascota($idMascota, $datos['vacunas'], $datos['fechas_vacunas'] ?? []);

                if (!$exitoVacunas) {
                    $_SESSION['errores'] = ["La mascota se actualizo pero no se pudieron guardar sus vacunas."];
                    $_SESSION['old'] = $datos;
                    header('Location: ../views/editar_mascota.php?id_mascota=' . $idMascota);
                    exit;
                }
            }
            
            $_SESSION['exito_mascota'] = 'Cambios guardados.';
            header('Location: ../views/mascotas.php');
            exit;

        } else {
            $advert = Mascota::insertar($datos);

            if (is_array($advert) && count($advert) > 0) {
                if ($advert[0] === "Error ID") {
                    $_SESSION['errores'] = ["El Cliente (ID: " . htmlspecialchars((string)$datos['id_cliente']) . ") o el Veterinario no existen en el sistema."];
                } else if($advert[0] === "Error al aguardar") {
                    $_SESSION['errores'] = ["Error al guardar en la base de datos: " . $advert[1]];
                }
                $_SESSION['old'] = $datos;
                if ($fotoNueva !== null) {
                    guardarFotoTemporalMascota($contextoFoto, $fotoNueva);
                }

                header("Location: ../views/agregar_mascota.php");
                exit;
            } else {
                // Éxito: redirige a la lista de mascotas
                descartarFotoTemporalMascota($contextoFoto, false);
                $_SESSION['exito_mascota'] = 'Mascota registrada.';
                header('Location: ../views/mascotas.php');
                exit;
            }
        }
    }
}
