<?php
//Punto de guardado

date_default_timezone_set('America/Mexico_City');
require_once __DIR__ . '/../models/Mascota.php';

const LIMITE_TEXTO_MASCOTA = 500;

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

// El seguro de cada mascota (lo que se paga si fallece en el hotel) solo lo capturan admin y gerente
function puedeEditarSeguroMascota(): bool
{
    return in_array(strtolower(trim((string)($_SESSION['rol'] ?? ''))), ['admin', 'gerente'], true);
}

function validacion(array $datos, bool $actualizacion, int $idMascota, string $sets){

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];
    $mascotaActual = $actualizacion ? Mascota::obtenerPorId($idMascota) : null;

    // Nombre obligatorio (la columna es varchar(20); se cuentan letras, no bytes)
    if (empty(trim($datos['nombre']))) {
        $errores[] = "El nombre de la mascota es obligatorio.";
    }else if (mb_strlen($datos['nombre'], 'UTF-8') > 20) {
        $errores[] = "El nombre no puede tener más de 20 letras.";
    } else if (!preg_match("/^\p{L}[\p{L} .'\-]*$/u", trim($datos['nombre'] ?? ''))){
        $errores[] = "El nombre solo puede llevar letras, espacios, punto, apóstrofo o guion.";
    }

    // Especie obligatorio
    if (empty(trim($datos['especie']))) {
        $errores[] = "Debe especificar la especie.";
    }else if (mb_strlen($datos['especie'], 'UTF-8') > 20) {
        $errores[] = "La especie no puede tener más de 20 caracteres.";
    }else if (preg_match('/\d/', $datos['especie'])) {
        $errores[] = "La especie no puede contener números.";
    }

    // Raza obligatorio
    if (empty(trim($datos['raza']))) {
        $errores[] = "Debe especificar la raza.";
    }else if (mb_strlen($datos['raza'], 'UTF-8') > 30) {
        // Mismo largo que el catalogo de razas (hay razas de hasta 25 letras)
        $errores[] = "La raza no puede tener más de 30 caracteres.";
    }else if (preg_match('/\d/', $datos['raza'])) {
        $errores[] = "La raza no puede contener números.";
    }

    // La raza debe pertenecer a la especie, también al editar
    if (
        !empty($datos['especie']) &&
        !empty($datos['raza']) &&
        !Mascota::especieRazaExiste($datos['especie'], $datos['raza'])
    ) {
        $errores[] = "La raza seleccionada no corresponde a la especie.";
    }

    // Sexo obligatorio
    if (empty(trim($datos['sexo']))) {
        $errores[] = "Debe seleccionar el sexo.";
    } elseif (!in_array($datos['sexo'], ['Macho', 'Hembra'], true)) {
        $errores[] = "El sexo seleccionado no es válido.";
    }
    // Edad obligatoria
    if (empty(trim($datos['edad']))) {
        $errores[] = "Debe especificar la fecha de nacimiento.";
    } else {
        try {
            $fechaActual    = new DateTime('today');
            $fechaIngresada = new DateTime($datos['edad']);
            if ($fechaIngresada > $fechaActual) {
                $errores[] = "Fecha de nacimiento: no puede ser posterior a hoy.";
            }
        } catch (Exception $e) {
            $errores[] = "Fecha de nacimiento: formato de fecha no válido.";
        }

        // Edad máxima según la especie (la misma regla que el portal del cliente)
        $fechaNacimiento = DateTime::createFromFormat('!Y-m-d', $datos['edad']);
        if ($fechaNacimiento && trim($datos['especie']) !== '') {
            $edadMaxima = Mascota::edadMaxima($datos['especie']);
            if ($datos['edad'] < Mascota::fechaNacimientoMinima($datos['especie'])) {
                $errores[] = "Fecha de nacimiento: la edad máxima para " . $datos['especie'] . " es de " . $edadMaxima . " años.";
            }
        }
    }
    // Color obligatorio: uno de la lista u "Otro" con el color escrito
    if (empty(trim($datos['color']))) {
        $errores[] = "Debe seleccionar el color.";
    } else if ($datos['color'] !== 'Otro' && !in_array($datos['color'], Mascota::coloresDisponibles(), true)) {
        $errores[] = "El color seleccionado no es válido.";
    } else if ($datos['color'] === 'Otro' && empty(trim($datos['color_espec']))) {
        $errores[] = "Debe especificar el color si selecciona 'Otro'.";
    } else if ($datos['color'] === 'Otro' && mb_strlen($datos['color_espec'], 'UTF-8') > 50) {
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
        } elseif (round($datos['peso'], 2) < 0.1) {
            // Se guarda con 2 decimales: menos de 0.01 quedaria en 0.00
            $errores[] = "El peso mínimo es 0.1 kg.";
        }
        if ($datos['peso'] > 100) {
          $errores[] = "El peso no puede ser mayor a 100 kg.";
        }
    }
    // Tamanio obligatorio
    if (empty(trim($datos['tamanio']))) {
        $errores[] = "Debe especificar el Tamaño.";
    } elseif (!in_array($datos['tamanio'], ['Pequeño', 'Mediano', 'Grande', 'Gigante'], true)) {
        $errores[] = "El tamaño seleccionado no es válido.";
    }
    // Id cliente obligatorio; debe estar activo (al editar se respeta el dueño que ya tenía)
    if (empty(trim((string)$datos['id_cliente']))) {
        $errores[] = "Debe asociar un cliente válido.";
    }else {
        $datos['id_cliente'] = (int)$datos['id_cliente'];
        $mismoCliente = $mascotaActual !== null && (int)$mascotaActual['id_cliente'] === $datos['id_cliente'];

        if ($datos['id_cliente'] <= 0) {
            $errores[] = "El cliente seleccionado no es válido.";
        } elseif ((int)$datos['id_cliente'] === 11) {
            // 11 = Publico en general, solo para el punto de venta
            $errores[] = "Elige un cliente registrado; Público en general no puede tener mascotas.";
        } elseif (!$mismoCliente && !Mascota::clienteActivo($datos['id_cliente'])) {
            $errores[] = "El cliente seleccionado no existe o está dado de baja.";
        }
    }

    // Id veterinario opcional; debe estar activo (al editar se respeta el que ya tenía asignado)
    if (empty(trim((string)$datos['id_veterinario']))) {
        $datos['id_veterinario'] = NULL;
    }else {
        $idVeterinario = (int) $datos['id_veterinario'];
        $mismoVeterinario = $mascotaActual !== null && (int)($mascotaActual['id_veterinario'] ?? 0) === $idVeterinario;

        if ($idVeterinario <= 0) {
            $errores[] = "El veterinario seleccionado no es válido.";
        } elseif (!$mismoVeterinario && !Mascota::esVeterinarioActivo($idVeterinario)) {
            $errores[] = "El veterinario debe estar activo y tener el puesto de veterinario.";
        } else {
            $datos['id_veterinario'] = $idVeterinario;
        }
    }

    // Mascota repetida para el mismo dueño (por ejemplo, por doble clic en Guardar)
    if (!$actualizacion && !$errores
        && Mascota::existeMascotaActiva($datos['nombre'], (int)$datos['id_cliente'], $datos['especie'])) {
        $errores[] = "Este cliente ya tiene una mascota activa llamada " . $datos['nombre'] . " (" . $datos['especie'] . ").";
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
    if (isset($datos['vacunas']) && is_array($datos['vacunas'])) {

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

    } elseif (array_key_exists('vacunas', $datos) && empty(trim((string)$datos['vacunas']))) {
        $datos['vacunas'] = null;
    }

    // Validar desparasitación solo cuando el formulario incluye ese campo.
    $desparasitacionEnviada = array_key_exists('ultima_desparasitacion', $datos);
    if (!$desparasitacionEnviada) {
        $datos['ultima_desparasitacion'] = $actualizacion
            ? ($mascotaActual['ultima_desparasitacion'] ?? '')
            : '';
    }

    if ($desparasitacionEnviada || !$actualizacion) {
        // Ultima Desaparasitacion obligatorio
        if (empty(trim($datos['ultima_desparasitacion']))) {
            $datos['ultima_desparasitacion'] = Null;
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


    // Límite de los textos clínicos (deben coincidir con el maxlength de los formularios)
    $limitesTexto = [
        'alergias' => 'Las alergias no pueden',
        'enfermedades' => 'Las enfermedades no pueden',
        'medicamentos' => 'Los medicamentos no pueden',
        'condiciones_especiales' => 'Las condiciones especiales no pueden',
        'temperamento' => 'El temperamento no puede',
        'restricciones_para_manejo' => 'Las restricciones de manejo no pueden',
        'observaciones' => 'Las observaciones no pueden',
    ];
    foreach ($limitesTexto as $campo => $inicioMensaje) {
        if (mb_strlen((string)($datos[$campo] ?? ''), 'UTF-8') > LIMITE_TEXTO_MASCOTA) {
            $errores[] = $inicioMensaje . " pasar de " . LIMITE_TEXTO_MASCOTA . " caracteres.";
        }
    }


    // Seguro de la mascota: opcional (vacio = sin capturar); solo admin y gerente lo mandan
    if (array_key_exists('seguro', $datos)) {
        if (!puedeEditarSeguroMascota()) {
            unset($datos['seguro']);
        } else {
            $seguroTexto = trim((string)$datos['seguro']);
            if ($seguroTexto === '') {
                $datos['seguro'] = null;
            } elseif (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $seguroTexto)) {
                $errores[] = "El seguro debe ser un monto entre $0.00 y $999,999.99 con máximo dos decimales.";
            } else {
                $datos['seguro'] = round((float)$seguroTexto, 2);
            }
        }
    }

    // subida de la imagen usando el controlador ImagenController
    require_once __DIR__ . '/../controllers/ImagenController.php';

    $foto = $datos['fotografia'];
    $contextoFoto = $actualizacion ? 'editar_' . $idMascota : 'registro';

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

            // Solo si lo mando admin o gerente (si no, el seguro se queda como estaba)
            if (array_key_exists('seguro', $datos)) {
                $sets .= ", seguro = ?";
                $valoresFinales[] = $datos['seguro'];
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
                    $_SESSION['errores'] = ["El Cliente (ID: " . (int)$datos['id_cliente'] . ") o el Veterinario no existen en el sistema."];
                } else if ($advert[0] === "Error conexion") {
                    $_SESSION['errores'] = ["No se pudo conectar a la base de datos. La mascota no se guardó; intenta de nuevo."];
                } else if ($advert[0] === "Error esquema") {
                    $_SESSION['errores'] = ["La base de datos de mascotas está desactualizada. Aplica la migración para agregar la columna seguro y vuelve a intentar."];
                } else {
                    $_SESSION['errores'] = ["No se pudo guardar la mascota. Intenta de nuevo."];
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
