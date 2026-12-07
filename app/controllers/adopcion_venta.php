<?php
require_once __DIR__ . '/../models/adopcion_venta.php';
require_once __DIR__ . '/ImagenController.php';

// Foto temporal de Agregar adopcion y venta: ya subida en un intento con errores, aun no guardada en la BD.
// Solo se acepta la ruta que el servidor guardo en la sesion.
// $rutaEnviada: la que trae el formulario (null = solo consultar para mostrarla en la vista).
function fotoTemporalAdopcion(?string $rutaEnviada = null): ?string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $rutaSesion = (string)($_SESSION['foto_temporal_adopcion'] ?? '');
    if ($rutaSesion === '' || ($rutaEnviada !== null && !hash_equals($rutaSesion, $rutaEnviada))) {
        return null;
    }
    return is_file(__DIR__ . '/../../' . $rutaSesion) ? $rutaSesion : null;
}

// $borrarArchivo = false cuando la foto ya quedo guardada en la BD
function descartarFotoTemporalAdopcion(bool $borrarArchivo): void
{
    $ruta = (string)($_SESSION['foto_temporal_adopcion'] ?? '');
    unset($_SESSION['foto_temporal_adopcion']);
    if ($borrarArchivo && strpos($ruta, 'uploads/') === 0 && strpos($ruta, '..') === false) {
        $archivo = __DIR__ . '/../../' . $ruta;
        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }
}

function validar_datos($datos) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];

    $especie = preg_replace('/\s+/u', ' ', trim($datos['especie'] ?? ''));
    if ($especie === '') {
        $errores[] = "Debe especificar la especie.";
    } else {
        if (mb_strlen($especie) < 2 || mb_strlen($especie) > 30) {
            $errores[] = "La especie debe tener entre 2 y 30 caracteres.";
        } else if (preg_match('/\d/', $especie)) {
            $errores[] = "La especie no puede contener números.";
        } else if (!preg_match('/^[\p{L}]{2,}(?: [\p{L}]{2,})*$/u', $especie)) {
            $errores[] = "La especie solo puede contener letras y espacios válidos (sin símbolos ni caracteres especiales).";
        } else {
            $datos['especie'] = $especie;
        }
    }

    $raza = preg_replace('/\s+/u', ' ', trim($datos['raza'] ?? ''));
    if ($raza === '') {
        $datos['raza'] = null;
    } else {
        if (mb_strlen($raza) < 2 || mb_strlen($raza) > 30) {
            $errores[] = "La raza debe tener entre 2 y 30 caracteres.";
        } else if (preg_match('/\d/', $raza)) {
            $errores[] = "La raza no puede contener números.";
        } else if (!preg_match('/^[\p{L}]{2,}(?:[\s\-][\p{L}]+)*$/u', $raza)) {
            $errores[] = "La raza solo puede contener letras, guiones y espacios válidos (sin símbolos ni espacios repetidos).";
        } else {
            $datos['raza'] = $raza;
        }
    }

    // Validar sexo
    $sexo = trim($datos['sexo'] ?? '');
    if ($sexo === '') {
        $datos['sexo'] = null;
    } else {
        if (!in_array($sexo, ['Macho', 'Hembra'], true)) {
            $errores[] = "El sexo seleccionado no es válido.";
        } else {
            $datos['sexo'] = $sexo;
        }
    }

    // Validar fecha de nacimiento
    $fechaNacRaw = trim($datos['fecha_de_nacimiento'] ?? '');
    $fechaNacObj = null;
    if ($fechaNacRaw === '') {
        $errores[] = "Debe especificar la fecha de nacimiento.";
    } else {
        try {
            $fechaActual = new DateTime('today');
            $fechaNac = new DateTime($fechaNacRaw);
            $limitePasado = new DateTime('-35 years');
            if ($fechaNac > $fechaActual) {
                $errores[] = "Fecha de nacimiento: No puede ser una fecha posterior a hoy.";
            } else if ($fechaNac < $limitePasado) {
                $errores[] = "Fecha de nacimiento: La fecha no puede tener más de 35 años de antigüedad.";
            } else {
                $fechaNacObj = $fechaNac;
                $datos['fecha_de_nacimiento'] = $fechaNac->format('Y-m-d H:i:s');
            }
        } catch (Exception $e) {
            $errores[] = "Fecha de nacimiento: Formato de fecha no válido.";
        }
    }

    $color = preg_replace('/\s+/u', ' ', trim($datos['color'] ?? ''));
    if ($color === '' || $color === 'Otro') {
        $errores[] = ($color === 'Otro') ? "Debe especificar el color si selecciona 'Otro'." : "El color es obligatorio.";
    } else {
        if (mb_strlen($color) > 50) {
            $errores[] = "El color no puede tener más de 50 caracteres.";
        } else if (preg_match('/\d/', $color)) {
            $errores[] = "El color no puede contener números.";
        } else if (!preg_match('/^[\p{L}]+(?:(?:,\s*|\s*-\s*|\s+)[\p{L}]+)*$/u', $color)) {
            $errores[] = "El color solo puede contener letras y espacios válidos (sin símbolos ni caracteres especiales).";
        } else {
            $datos['color'] = $color;
        }
    }

    $pesosMaximos = [
        'Hamster' => 0.5,
        'Hámster' => 0.5,
        'Erizo' => 2.0,
        'Hurón' => 3.0,
        'Ave' => 10.0,
        'Conejo' => 10.0,
        'Gato' => 15.0,
        'Tortuga' => 50.0,
        'Perro' => 150.0
    ];
    $pesoMax = $pesosMaximos[$datos['especie'] ?? ''] ?? 150.00;
    $pesoLimpio = str_replace(',', '.', trim($datos['peso'] ?? ''));
    if ($pesoLimpio === '' || !is_numeric($pesoLimpio)) {
        $errores[] = "El peso debe ser un valor numérico.";
    } else {
        $peso = (float)$pesoLimpio;
        if ($peso < 0.01) {
            $errores[] = "El peso debe ser de al menos 0.01 kg.";
        } else if ($peso > $pesoMax) {
            $errores[] = "El peso no puede exceder los {$pesoMax} kg para la especie seleccionada.";
        } else if ($fechaNacObj && $fechaNacObj->diff(new DateTime('today'))->days < 7 && $peso > 2.0) {
            $errores[] = "El peso no es coherente para un animal recién nacido.";
        } else {
            $datos['peso'] = $peso;
        }
    }

    // Validar fecha de ingreso
    $fechaIngRaw = trim($datos['fecha_de_ingreso'] ?? '');
    if ($fechaIngRaw === '') {
        $errores[] = "Debe especificar la fecha de ingreso.";
    } else {
        try {
            $fechaIng = new DateTime($fechaIngRaw);
            $ahoraMasMargen = (new DateTime())->modify('+10 minutes');
            if ($fechaIng > $ahoraMasMargen) {
                $errores[] = "Fecha de ingreso: No puede ser una fecha futura.";
            } else if ($fechaNacObj && $fechaIng < $fechaNacObj) {
                $errores[] = "Fecha de ingreso: No puede ser anterior a la fecha de nacimiento del animal.";
            } else {
                $datos['fecha_de_ingreso'] = $fechaIng->format('Y-m-d H:i:s');
            }
        } catch (Exception $e) {
            $errores[] = "Fecha de ingreso: Formato de fecha no válido.";
        }
    }

    // Validar costo de adquisición
    $costoLimpio = str_replace(',', '.', trim($datos['costo_de_adquisicion'] ?? ''));
    if ($costoLimpio === '') {
        $datos['costo_de_adquisicion'] = null;
    } else if (!is_numeric($costoLimpio)) {
        $errores[] = "El costo de adquisición debe ser un valor numérico.";
    } else {
        $costo = (float)$costoLimpio;
        if ($costo < 0) {
            $errores[] = "El costo de adquisición no puede ser negativo.";
        } else if ($costo > 500000.00) {
            $errores[] = "El costo de adquisición excede el límite permitido ($500,000.00).";
        } else {
            $datos['costo_de_adquisicion'] = $costo;
        }
    }

    $estado = trim($datos['estado'] ?? '');
    $precioLimpio = str_replace(',', '.', trim($datos['precio_de_venta'] ?? ''));
    if ($estado === 'Adopcion' && $precioLimpio === '') {
        $datos['precio_de_venta'] = 0;
    } else if ($precioLimpio === '' || !is_numeric($precioLimpio)) {
        $errores[] = "El precio de venta debe ser un valor numérico.";
    } else {
        $precio = (float)$precioLimpio;
        if ($precio < 0) {
            $errores[] = "El precio de venta no puede ser negativo.";
        } else if ($precio > 500000.00) {
            $errores[] = "El precio de venta excede el límite permitido ($500,000.00).";
        } else {
            $datos['precio_de_venta'] = $precio;
        }
    }

    // Validar estado
    $estadosValidos = ['Disponible', 'Venta legal', 'Adopcion', 'Vendido', 'Adoptado', 'Reservado'];
    if ($estado === '') {
        $datos['estado'] = 'Disponible';
    } else if (!in_array($estado, $estadosValidos, true)) {
        $errores[] = "El estado seleccionado no es válido.";
    } else {
        $datos['estado'] = $estado;
    }
    if ($datos['estado'] === 'Adopcion') {
        if ((float)($datos['precio_de_venta'] ?? 0) > 0) {
            $errores[] = "Si el estado es Adopción, el precio de venta debe ser $0.00.";
        }
        $datos['precio_de_venta'] = 0;
    }

    if ($datos['estado'] === 'Disponible' && (float)($datos['precio_de_venta'] ?? 0) <= 0) 
    {
        $errores[] = "El precio es $0 y lo estás registrando como venta. Ponle un precio real o cámbialo a Adopción.";
    }

    if ($datos['estado'] !== 'Adopcion' && ($datos['costo_de_adquisicion'] ?? null) !== null && is_numeric($datos['precio_de_venta'] ?? null) && (float)$datos['precio_de_venta'] > 0 && (float)$datos['precio_de_venta'] < (float)$datos['costo_de_adquisicion']) {
        $errores[] = "El precio de venta no puede ser menor al costo de adquisición ($" . number_format((float)$datos['costo_de_adquisicion'], 2) . ").";
    }

    $validarTextoLibre = function(string $campo, string $nombreCampo, int $min, int $max) use (&$errores): ?string {
        $limpio = preg_replace('/\s+/u', ' ', trim($campo));
        if ($limpio === '') {
            $errores[] = "El campo {$nombreCampo} es obligatorio.";
            return null;
        }
        if (mb_strlen($limpio) < $min || mb_strlen($limpio) > $max) {
            $errores[] = "El campo {$nombreCampo} debe tener entre {$min} y {$max} caracteres.";
            return null;
        }
        if (strip_tags($limpio) !== $limpio || preg_match('/[<>]/', $limpio)) {
            $errores[] = "El campo {$nombreCampo} no puede contener etiquetas HTML ni símbolos < o >.";
            return null;
        }
        if (!preg_match('/[\p{L}]{2,}/u', $limpio)) {
            $errores[] = "El campo {$nombreCampo} debe incluir texto explicativo con palabras reales.";
            return null;
        }
        return $limpio;
    };

    $caract = $validarTextoLibre($datos['caracteristicas'] ?? '', 'Características', 5, 500);
    if ($caract !== null) $datos['caracteristicas'] = $caract;

    $proc = $validarTextoLibre($datos['procedencia'] ?? '', 'Procedencia', 5, 500);
    if ($proc !== null) $datos['procedencia'] = $proc;

    $datos['vacunas'] = formatearVacunasAdopcion($datos['vacunas'] ?? [], $datos['fechas_vacunas'] ?? [], $errores, $fechaNacObj ? $fechaNacObj->format('Y-m-d') : '');

    // Desparasitación (fecha)
    $despRaw = trim($datos['desparasitacion'] ?? '');
    if ($despRaw === '') {
        // Opcional: sin fecha se guarda vacia
        $datos['desparasitacion'] = null;
    } else {
        try {
            $fechaDesp = new DateTime($despRaw);
            $fechaActual = new DateTime('today');
            $limitePasado = new DateTime('-35 years');
            if ($fechaDesp > $fechaActual) {
                $errores[] = "Desparasitación: No puede ser una fecha posterior a hoy.";
            } else if ($fechaNacObj && $fechaDesp < $fechaNacObj) {
                $errores[] = "Desparasitación: No puede ser anterior a la fecha de nacimiento del animal.";
            } else if ($fechaDesp < $limitePasado) {
                $errores[] = "Desparasitación: La fecha no puede tener más de 35 años de antigüedad.";
            } else {
                $datos['desparasitacion'] = $fechaDesp->format('Y-m-d 00:00:00');
            }
        } catch (Exception $e) {
            $errores[] = "Desparasitación: Formato de fecha no válido.";
        }
    }

    $obs = $validarTextoLibre($datos['observaciones'] ?? '', 'Observaciones', 5, 500);
    if ($obs !== null) $datos['observaciones'] = $obs;

    // Foto: si hubo errores de validacion se conserva la que ya se subio (igual que en Agregar mascota)
    $foto = $_FILES['fotografia'] ?? null;
    $datos['fotografia'] = fotoTemporalAdopcion((string)($_POST['fotografia_temporal'] ?? ''));
    unset($datos['fotografia_temporal']);
    if (is_array($foto) && !empty($foto['name']) && $foto['error'] !== UPLOAD_ERR_NO_FILE) {
        $resultadoImagen = ImagenController::subir($foto);
        if ($resultadoImagen['exito']) {
            // La foto nueva reemplaza a la que se habia conservado
            descartarFotoTemporalAdopcion(true);
            $datos['fotografia'] = $resultadoImagen['ruta'];
        } else {
            $errores[] = "Error en la foto: " . $resultadoImagen['mensaje'];
        }
    } elseif ($datos['fotografia'] === null) {
        descartarFotoTemporalAdopcion(true);
    }

    if (count($errores) > 0) {
        if ($datos['fotografia'] !== null) {
            $_SESSION['foto_temporal_adopcion'] = $datos['fotografia'];
        }
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $_POST;
        header("Location: ../views/agregar_adopcion_venta.php");
        exit;
    } else {
        $advert = insertar_adopcion($datos);
        if (is_array($advert) && count($advert) > 0) {
            if ($advert[0] === "Error BD") {
                $_SESSION['errores'] = ["No se pudo conectar a la base de datos: " . $advert[1]];
            } else if ($advert[0] === "Error al Insertar") {
                $_SESSION['errores'] = ["Error al guardar en la base de datos: " . $advert[1]];
            }
            if ($datos['fotografia'] !== null) {
                $_SESSION['foto_temporal_adopcion'] = $datos['fotografia'];
            }
            $_SESSION['old'] = $_POST;
            header("Location: ../views/agregar_adopcion_venta.php");
            exit;
        } else {
            // La foto ya quedo guardada en la BD: deja de ser temporal
            descartarFotoTemporalAdopcion(false);
            $_SESSION['exito_adopcion_venta'] = "Registro guardado correctamente.";
            header('Location: ../views/adopcion_venta.php');
            exit;
        }
    }
    
}

function listar_adopciones_ventas(): array {
    require_once __DIR__ . '/../models/adopcion_venta.php';
    return obtenerTodos();
}
