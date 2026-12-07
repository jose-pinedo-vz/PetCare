<?php
require_once __DIR__ . '/../models/Hotel.php';
date_default_timezone_set('America/Mexico_City');

function esHorarioHotelValido(string $horario): bool {
    $formatoLegado = '/^\s*\d{1,2}(?::[0-5]\d)?\s*(?:a\.?m\.?|p\.?m\.?)(?:\s*(?:,|\/|-|\by\b)\s*\d{1,2}(?::[0-5]\d)?\s*(?:a\.?m\.?|p\.?m\.?))*\s*$/iu';
    $formatoSelector = '/^(?:[01]\d|2[0-3]):[0-5]\d(?:,(?:[01]\d|2[0-3]):[0-5]\d)*$/';

    return preg_match($formatoLegado, $horario) === 1
        || preg_match($formatoSelector, $horario) === 1;
}

function validar_datos_hotel(array $datos) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];
    $zonaHoraria = new DateTimeZone('America/Mexico_City');
    $ahora = new DateTime('now', $zonaHoraria);
    $ahora->setTime((int) $ahora->format('H'), (int) $ahora->format('i'), 0);
    $fechaEntrada = null;
    $fechaSalida = null;

    //El id_cliente es obligatorio
    if (empty($datos['id_cliente'])) {
        $errores[] = "El id del cliente es obligatorio.";
    }else if(!(int)$datos['id_cliente']){
        $errores[] = "El id del cliente debe ser un valor numérico.";
    }else if ((int)$datos['id_cliente'] < 1) {
        $errores[] = "El id del cliente debe ser un valor mayor a 0.";
    }else if (!Hotel::existeCliente((int)$datos['id_cliente'])) {
        $errores[] = "El id del cliente no existe en la base de datos.";
    }

    //El id_mascota es obligatorio
    if (empty($datos['id_mascota'])) {
        $errores[] = "El id de la mascota es obligatorio.";
    }else if(!(int)$datos['id_mascota']){
        $errores[] = "El id de la mascota debe ser un valor numérico.";
    }else if ((int)$datos['id_mascota'] < 1) {
        $errores[] = "El id de la mascota debe ser un valor mayor a 0.";
    }else if (!Hotel::existeMascota((int)$datos['id_mascota'])) {
        $errores[] = "El id de la mascota no existe en la base de datos.";
    }else if ((int)($datos['id_cliente'] ?? 0) === 11) {
        $errores[] = "Elige un cliente registrado; Público en general no puede reservar en el hotel.";
    }else {
        $duenoMascota = ConexionDB::obtenerConexion()->prepare("SELECT id_cliente FROM mascotas WHERE id_mascota = ? AND esta_activo + 0 = 1");
        $duenoMascota->execute([(int)$datos['id_mascota']]);
        if ((int)$duenoMascota->fetchColumn() !== (int)($datos['id_cliente'] ?? 0)) {
            $errores[] = "La mascota no pertenece al cliente seleccionado o ya no está activa.";
        }
    }

    // La mascota puede tener varias reservaciones si las fechas no se empalman
    if (
        !empty($datos['id_cliente']) &&
        !empty($datos['id_mascota']) &&
        !empty($datos['fecha_entrada']) &&
        !empty($datos['fecha_salida']) &&
        Hotel::existeCliente((int)$datos['id_cliente']) &&
        Hotel::existeMascota((int)$datos['id_mascota']) &&
        Hotel::existeReservaActiva((int)$datos['id_cliente'], (int)$datos['id_mascota'], str_replace('T', ' ', (string)$datos['fecha_entrada']), str_replace('T', ' ', (string)$datos['fecha_salida']))
    ) {
        $errores[] = "Esta mascota ya tiene una reservación en esas fechas.";
    }

    //El id_jaula es obligatorio
    if (empty($datos['id_jaula'])) {
        $errores[] = "El id de la jaula es obligatorio.";
    }else if(!(int)$datos['id_jaula']){
        $errores[] = "El id de la jaula debe ser un valor numérico.";
    }else if ((int)$datos['id_jaula'] < 1) {
        $errores[] = "El id de la jaula debe ser un valor mayor a 0.";
    }else if (!Hotel::existeJaula((int)$datos['id_jaula'])) {
        $errores[] = "El id de la jaula no existe en la base de datos.";
    }

    //La fecha de entrada es obligatoria
    if (empty($datos['fecha_entrada'])) {
        $errores[] = "La fecha de entrada es obligatoria.";
    } else {
        $fechaEntrada = DateTime::createFromFormat('!Y-m-d\TH:i', $datos['fecha_entrada'], $zonaHoraria);
        $erroresFormatoEntrada = DateTime::getLastErrors();
        if (
            $fechaEntrada === false
            || ($erroresFormatoEntrada !== false && ($erroresFormatoEntrada['warning_count'] > 0 || $erroresFormatoEntrada['error_count'] > 0))
            || $fechaEntrada->format('Y-m-d\TH:i') !== $datos['fecha_entrada']
        ) {
            $fechaEntrada = null;
            $errores[] = "La fecha y hora de entrada no tienen un formato válido.";
        } elseif ($fechaEntrada < $ahora) {
            $errores[] = "La fecha y hora de entrada no pueden ser anteriores a la fecha y hora actual.";
        }
        // Horario del hotel para recibir mascotas: de 8:00 a.m. a 9:00 p.m.
        if ($fechaEntrada instanceof DateTime) {
            $horaEntrada = (int)$fechaEntrada->format('Hi');
            if ($horaEntrada < 800 || $horaEntrada > 2100) {
                $errores[] = "La mascota solo puede ingresar al hotel de 8:00 a.m. a 9:00 p.m.";
            }
        }
    }

    //La fecha de salida es obligatoria
    if (empty($datos['fecha_salida'])) {
        $errores[] = "La fecha de salida es obligatoria.";
    } else {
        $fechaSalida = DateTime::createFromFormat('!Y-m-d\TH:i', $datos['fecha_salida'], $zonaHoraria);
        $erroresFormatoSalida = DateTime::getLastErrors();
        if (
            $fechaSalida === false
            || ($erroresFormatoSalida !== false && ($erroresFormatoSalida['warning_count'] > 0 || $erroresFormatoSalida['error_count'] > 0))
            || $fechaSalida->format('Y-m-d\TH:i') !== $datos['fecha_salida']
        ) {
            $fechaSalida = null;
            $errores[] = "La fecha y hora de salida no tienen un formato válido.";
        } elseif ($fechaSalida < $ahora) {
            $errores[] = "La fecha y hora de salida no pueden ser anteriores a la fecha y hora actual.";
        }
        // La salida tambien debe ser en horario del hotel: de 8:00 a.m. a 9:00 p.m.
        if ($fechaSalida instanceof DateTime) {
            $horaSalida = (int)$fechaSalida->format('Hi');
            if ($horaSalida < 800 || $horaSalida > 2100) {
                $errores[] = "La mascota solo puede salir del hotel de 8:00 a.m. a 9:00 p.m.";
            }
        }
    }
    if ($fechaEntrada instanceof DateTime && $fechaSalida instanceof DateTime) {
        if ($fechaSalida->format('Y-m-d') <= $fechaEntrada->format('Y-m-d')) {
            $errores[] = "La fecha de salida debe ser al menos un día posterior a la fecha de entrada.";
        }
    }

    if (!empty($datos['fecha_entrada']) || !empty($datos['fecha_salida'])) {
        if ($fechaEntrada instanceof DateTime && $fechaSalida instanceof DateTime) {
            if ($fechaSalida <= $fechaEntrada) {
                $errores[] = "La fecha y hora de salida deben ser posteriores a la fecha y hora de entrada.";
            }
        }
    }

    if (!empty($datos['id_mascota']) && Hotel::existeMascota((int)$datos['id_mascota']) && $fechaSalida instanceof DateTime) {
        $validacionVacunas = Hotel::validarVacunasMascota((int)$datos['id_mascota'], $fechaSalida->format('Y-m-d'));
        if (!$validacionVacunas['consulta_ok'] || !$validacionVacunas['valida']) {
            $errores = array_merge($errores, $validacionVacunas['errores']);
        }
    }

    // Desparasitacion: obligatoria y con menos de 3 meses antes de la fecha de entrada
    if (!empty($datos['id_mascota']) && Hotel::existeMascota((int)$datos['id_mascota']) && $fechaEntrada instanceof DateTime) {
        $ultimaDesp = Hotel::ultimaDesparasitacion((int)$datos['id_mascota']);
        $limiteDesp = (clone $fechaEntrada)->modify('-3 months')->format('Y-m-d');
        if ($ultimaDesp === null) {
            $errores[] = "La mascota no tiene desparasitación registrada. Programa una cita de desparasitación antes de la estadía.";
        } elseif ($ultimaDesp < $limiteDesp) {
            $errores[] = "La mascota tiene más de 3 meses sin desparasitar a la fecha de entrada. Programa una cita de desparasitación antes de la estadía.";
        }
    }

    // Noches y total se calculan aqui; no se toman del navegador
    if ($fechaEntrada instanceof DateTime && $fechaSalida instanceof DateTime) {
        $noches = (int) (new DateTime($fechaEntrada->format('Y-m-d')))
            ->diff(new DateTime($fechaSalida->format('Y-m-d')))->format('%r%a');
        $datos['num_noches'] = (string) max($noches, 0);
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $datos['precio_noche'])) {
            $datos['saldo'] = number_format($noches * (float) $datos['precio_noche'], 2, '.', '');
        }
    }

    //El numero de noches es obligatoria
    if (empty($datos['num_noches'])) {
        $errores[] = "El número de noches es obligatorio.";
    }else if(!(int)$datos['num_noches']){
        $errores[] = "El número de noches debe ser un valor numérico.";
    }else if ((int)$datos['num_noches'] < 1) {
        $errores[] = "El número de noches debe ser un valor mayor a 0.";
    }

    //El precio por noche es obligatorio
    $erroresAntesPrecio = count($errores);
    if (trim((string)$datos['precio_noche']) === '') {
        $errores[] = "El precio por noche es obligatorio.";
    }else if(!is_numeric($datos['precio_noche'])){
        $errores[] = "El precio por noche debe ser un valor numérico.";
    }else if ((float)$datos['precio_noche'] < Hotel::PRECIO_NOCHE_MINIMO) {
        $errores[] = "El precio por noche debe ser mayor a $0.";
    }else if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $datos['precio_noche'])) {
    $errores[] = 'El precio por noche debe ser numérico y no puede tener más de dos decimales.';
    }

    //El saldo es obligatorio (se calcula del precio; si el precio ya tiene error no se repite)
    if (count($errores) > $erroresAntesPrecio) {
        // ya se aviso del precio
    }else if (empty($datos['saldo'])) {
        $errores[] = "El total a pagar es obligatorio.";
    }else if(!(float)$datos['saldo']){
        $errores[] = "El total a pagar debe ser un valor numérico.";
    }else if ((float)$datos['saldo'] <= 0) {
        $errores[] = "El total a pagar debe ser un valor mayor a 0.";
    }else if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $datos['saldo'])) {
    $errores[] = 'El total a pagar debe ser numérico y no puede tener más de dos decimales.';
    }

    //Los Servicios adicionales no son obligatorios
    if (!empty($datos['servicios_adicionales'])) {
        if (mb_strlen($datos['servicios_adicionales']) > 255) {
            $errores[] = "Los servicios adicionales no pueden exceder los 255 caracteres.";
        }else if (!preg_match('/^[\p{L}0-9\s.,;:()\-]*$/u', $datos['servicios_adicionales'])) {
            $errores[] = "Los servicios adicionales contienen caracteres no permitidos.";
        }else if (preg_match('/^\d+(?:\.\d+)?$/', $datos['servicios_adicionales'])){
            $errores[] = "Los servicios adicionales no pueden ser un valor numérico.";
        }
    }

    //La alimentacion habitual no es obligatoria
    if (!empty($datos['alimentacion_habitual'])) {
        if (mb_strlen($datos['alimentacion_habitual']) > 100) {
            $errores[] = "La alimentación habitual no puede exceder los 100 caracteres.";
        }else if (!preg_match('/^[\p{L}0-9\s.,;:()\-]*$/u', $datos['alimentacion_habitual'])) {
            $errores[] = "La alimentación habitual contiene caracteres no permitidos.";
        }else if (preg_match('/^\d+(?:\.\d+)?$/', $datos['alimentacion_habitual'])){
            $errores[] = "La alimentación habitual no puede ser un valor numérico.";
        }
    }

    //La cantidad de alimento no es obligatoria
    if (!empty($datos['cantidad_alimento'])) {
        if (mb_strlen($datos['cantidad_alimento']) > 50) {
            $errores[] = "La cantidad de alimento no puede exceder los 50 caracteres.";
        }else if (!preg_match('/^[\p{L}0-9\s.,;:()\-]*$/u', $datos['cantidad_alimento'])) {
            $errores[] = "La cantidad de alimento contiene caracteres no permitidos.";
        }else if ((int)$datos['cantidad_alimento'] < 0){
            $errores[] = "La cantidad de alimento no puede ser un valor negativo.";
        }else if ((int)$datos['cantidad_alimento'] > 1000){
            $errores[] = "La cantidad de alimento no puede exceder los 1000g.";
        }
    }

    //El horario de alimentación no es obligatorio
    if (($datos['horario_alimentacion_opcion'] ?? '') === 'Otro' && empty(trim($datos['horario_alimentacion'] ?? ''))) {
        $errores[] = "Especifica el horario de alimentación si seleccionas 'Otro'.";
    }
    if (!empty($datos['horario_alimentacion'])) {
        if (mb_strlen($datos['horario_alimentacion']) > 50) {
            $errores[] = "El horario de alimentación no puede exceder los 50 caracteres.";
        }elseif (!esHorarioHotelValido($datos['horario_alimentacion'])) {
            $errores[] = "Ingresa un horario válido, por ejemplo: 8 am, 3 pm y 10 pm.";
        }
    }

    //Los medicamentos no son obligatorios
    if (!empty($datos['medicamentos'])) {
        if (mb_strlen($datos['medicamentos']) > 255) {
            $errores[] = "Los medicamentos no pueden exceder los 255 caracteres.";
        }else if (!preg_match('/^[\p{L}0-9\s.,;:()\-]*$/u', $datos['medicamentos'])) {
            $errores[] = "Los medicamentos contienen caracteres no permitidos.";
        }else if (preg_match('/^\d+(?:\.\d+)?$/', $datos['medicamentos'])){
            $errores[] = "Los medicamentos no pueden ser un valor numérico.";
        }
    }

    //El horario de medicamentos no es obligatorio
    if (($datos['horario_medicamentos_opcion'] ?? '') === 'Otro' && empty(trim($datos['horario_medicamentos'] ?? ''))) {
        $errores[] = "Especifica el horario de medicamentos si seleccionas 'Otro'.";
    }
    if (!empty($datos['horario_medicamentos'])) {
        if (mb_strlen($datos['horario_medicamentos']) > 100) {
            $errores[] = "El horario de medicamentos no puede exceder los 100 caracteres.";
        }else if (!esHorarioHotelValido($datos['horario_medicamentos'])) {
            $errores[] = "Ingresa un horario válido, por ejemplo: 8 am, 3 pm y 10 pm.";
        }
    }

    //La persona que recoge no es obligatoria
    if (!empty($datos['persona_recoge'])) {
        if (mb_strlen($datos['persona_recoge']) > 100) {
            $errores[] = "La persona que recoge no puede exceder los 100 caracteres.";
        }else if (!preg_match('/^[\p{L}\s]+$/u', $datos['persona_recoge'])) {
            $errores[] = "La persona que recoge solo puede contener letras y espacios.";
        }
    }

    //El telefono de emergencia no es obligatorio
    if (!empty($datos['telefono_emergencia'])) {
        if (mb_strlen($datos['telefono_emergencia']) > 15) {
            $errores[] = "El teléfono de emergencia no puede exceder los 15 caracteres.";
        }else if (!preg_match('/^\+?\d{1,3}?[-.\s]?\(?\d{1,4}?\)?[-.\s]?\d{1,4}[-.\s]?\d{1,9}$/', $datos['telefono_emergencia'])) {
            $errores[] = "El teléfono de emergencia no tiene un formato válido.";
        }else {
            // Extraer solo los números ignorando guiones, espacios y paréntesis
            $soloNumerosTel = preg_replace('/\D/', '', $datos['telefono_emergencia']);
            $datos['telefono_emergencia'] = $soloNumerosTel;
            if (mb_strlen($datos['telefono_emergencia']) !== 10) {
                $errores[] = "El teléfono de emergencia debe contener exactamente 10 dígitos (ej: 3312345678).";
            }
        }
    }

    //Las necesidades especiales no son obligatorias
    if (!empty($datos['necesidades_especiales'])) {
        if (mb_strlen($datos['necesidades_especiales']) > 255) {
            $errores[] = "Las necesidades especiales no pueden exceder los 255 caracteres.";
        }else if (!preg_match('/^[\p{L}0-9\s.,;:()\-]*$/u', $datos['necesidades_especiales'])) {
            $errores[] = "Las necesidades especiales contienen caracteres no permitidos.";
        }else if (preg_match('/^\d+(?:\.\d+)?$/', $datos['necesidades_especiales'])){
            $errores[] = "Las necesidades especiales no pueden ser un valor numérico.";
        }
    }

    //Las observaciones no son obligatorias
    if (!empty($datos['observaciones'])) {
        if (mb_strlen($datos['observaciones']) > 255) {
            $errores[] = "Las observaciones no pueden exceder los 255 caracteres.";
        }else if (!preg_match('/^[\p{L}0-9\s.,;:()\-]*$/u', $datos['observaciones'])) {
            $errores[] = "Las observaciones contienen caracteres no permitidos.";
        }else if (preg_match('/^\d+(?:\.\d+)?$/', $datos['observaciones'])){
            $errores[] = "Las observaciones no pueden ser un valor numérico.";
        }
    }

    if (count($errores) > 0) {
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;
        header("Location: reservacion_hotel.php");
        exit();
    } else {
        $datos['fecha_entrada'] = $fechaEntrada->format('Y-m-d H:i:s');
        $datos['fecha_salida'] = $fechaSalida->format('Y-m-d H:i:s');
        $advertencias = Hotel::insertarHotel($datos);
        if (is_array($advertencias) && isset($advertencias['error'])) {
            $_SESSION['errores'] = [$advertencias['error']];
            $_SESSION['old']     = $datos;
            header("Location: reservacion_hotel.php");
            exit();
        }

        if (is_array($advertencias) && count($advertencias) > 0){
            if ($advertencias[0] === "Error BD") {
                $_SESSION['errores'] = ["Error de base de datos: " . $advertencias[1]];
                $_SESSION['old']     = $datos;
                header("Location: reservacion_hotel.php");
                exit();
            } else {
                $_SESSION['advertencias'] = $advertencias;
                $_SESSION['old']          = $datos;
                header("Location: reservacion_hotel.php");
                exit();
            }
        }else {
            $_SESSION['exito_hotel'] = 'Reservación registrada con éxito.';
            header("Location: hotel.php");
            exit();
        }
    }
}