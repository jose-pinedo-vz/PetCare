<?php
// hola
// hola 2
declare(strict_types=1);
date_default_timezone_set('America/Mexico_City');

require_once __DIR__ . '/../models/citas.php';
require_once __DIR__ . '/../models/PagosAdmin.php';
require_once __DIR__ . '/../models/CitasCliente.php';
// session_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario'])) {
    http_response_code(401);
    exit();
}
// Solo los puestos que tienen el modulo Citas en el menu (vendedor y cajero no)
require_once __DIR__ . '/requiere_rol.php';
requiereRol(['admin', 'gerente', 'veterinario', 'estilista', 'recepcionista', 'hotelero']);


// intermediario entre front y base de datos
function estraerDatosConsultas(): array
{
    $resultados = [];
    $consultasCitas = new ConexionesClientes();
    $datos = $consultasCitas->datosCitas();

    foreach ($datos as $cita)
    {
        $resultados[] = [
            'id_consulta' => (int)$cita['id_cita'],         
            'nombre' => $cita['nombre'] . ' ' . $cita['apellido'],
            'mascota' => $cita['nombre_mascota'] ?? 'Sin mascota',
            'fecha' => $cita['fecha'],
            'motivo' => $cita['observacion'],           
            'estado_cita' => $cita['estado_cita'],
            'servicio' => $cita['servicio'],
            'empleado' => $cita['empleado'],
            'estado' => $cita['estado'],     

        ];
    }
    return $resultados;
}


function errorSession(string $error)
{
    $_SESSION['error'] = $error;

    $_SESSION['oldClave'] = $_POST['cliente'] ?? '';
    $_SESSION['oldFecha'] = $_POST['fecha'] ?? '';
    $_SESSION['oldMotivo'] = $_POST['motivoConsulta'] ?? '';
    $_SESSION['oldHorario'] = $_POST['horarioConsulta'] ?? '';
    $_SESSION['oldMascota'] = $_POST['mascota'] ?? '';
    $_SESSION['oldDuracion'] = $_POST['duracion'] ?? '';
    $_SESSION['oldServicio'] = $_POST['servicio'] ?? '';
    $_SESSION['oldResponsable'] = $_POST['responsable'] ?? '';


    // aqui se teiene que poner los datos del pago, ne caso de que alla algun error
    $_SESSION['old_hMetodoPago'] = trim($_POST['hMetodoPago'] ?? '');
    $_SESSION['old_hMontoRecibido'] = trim($_POST['hMontoRecibido'] ?? '');
    $_SESSION['old_hReferencia'] = trim($_POST['hReferencia'] ?? '');
    $_SESSION['old_hNumeroTarjeta'] = trim($_POST['hNumeroTarjeta'] ?? '');
    $_SESSION['old_hVencimiento'] = trim($_POST['hVencimiento'] ?? '');
    $_SESSION['old_hCvv'] = trim($_POST['hCvv'] ?? '');

    header("Location: ../views/agendarCita.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && (($_GET['accion'] ?? '') === 'agendar_cita'))
{
    // echo "<pre>";
    // print_r($_POST);
    // echo "</pre>";
    // exit(); // Detiene la ejecución aquí para ver qué datos llegaron realmente del formulario

    
    // datos 
    $claveCliente = trim($_POST['cliente'] ?? '');
    $mascota = trim($_POST['mascota'] ?? '');
    $fecha = trim($_POST['fecha'] ?? '');
    $duracion = trim($_POST['duracion'] ?? '');
    $servicio = trim($_POST['servicio'] ?? '');
    $motivoConsulta = trim($_POST['motivoConsulta'] ?? '');
    $responsable = trim($_POST['responsable'] ?? '');
    $horarioConsulta = trim($_POST['horarioConsulta'] ?? '');
    //$orararioConsulta = trim($_POST['horarioConsulta'] ?? $_POST['orararioConsulta'] ?? ''); 


    // aqui hay que recojer los nuevos datos
    // $hMetodoPago = trim($_POST['hMetodoPago'] ?? '');
    // $hMontoRecibido = trim($_POST['hMontoRecibido'] ?? '');
    // $hReferencia = trim($_POST['hReferencia'] ?? '');
    // $hNumeroTarjeta = trim($_POST['hNumeroTarjeta'] ?? '');
    // $hVencimiento = trim($_POST['hVencimiento'] ?? '');
    // $hCvv = trim($_POST['hCvv'] ?? '');

    $metodoPago    = trim($_POST['metodo_pago'] ?? '');
    $referencia    = trim($_POST['referencia'] ?? '');
    $numeroTarjeta = preg_replace('/\D/', '', (string)($_POST['numero_tarjeta'] ?? ''));
    $titular       = trim($_POST['titular'] ?? '');
    $vencimiento   = trim($_POST['vencimiento'] ?? '');
    $cvv           = trim($_POST['cvv'] ?? '');

    // hay que validar datos nuevos

    if ($metodoPago === '')
    {
        errorSession("Los datos de pago tienen que estar completos.");
        exit(); 
    }

    if ($metodoPago === "Tarjeta")
    {
        if ($numeroTarjeta === '' || $vencimiento === "" || $cvv === '' || $titular === '')
        {
            errorSession("Completa los datos de la tarjeta.");
            exit(); 
        }
    }





    


    // validar campos obligatorios
    if ($claveCliente === "" || $fecha === "" || $motivoConsulta === "" || $horarioConsulta === "")
    {
        errorSession("Todos los campos marcados con asterisco son obligatorios.");
    }

    if ($mascota === "" || $duracion === "" || $servicio === "" || $responsable === "" || $horarioConsulta === "")
    {
        errorSession("Todos los campos marcados con asterisco son obligatorios.");
    }

    // validar que la clave de cliente sea numerica
    if (!ctype_digit($claveCliente) || (int)$claveCliente <= 0)
    {
        errorSession("La clave del cliente debe ser un número válido mayor a 0.");
    }

    $manana = date('Y-m-d', strtotime('+1 day'));
    if ($fecha < $manana)
    {
        errorSession("La cita se tiene que agendar con mínimo un día de anticipación.");
    }

    // validar formato correcto de la fecha (YYYY-MM-DD)
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$d || $d->format('Y-m-d') !== $fecha)
    {
        errorSession("El formato de la fecha no es válido.");
    }

    // validar que no sea fecha pasada
    $fechaActual = date('Y-m-d');
    if ($fecha < $fechaActual)
    {
        errorSession("Verifique la fecha por favor. Debe ingresar una fecha de hoy en adelante.");
    }

    $fechaMaxima = date('Y-m-d', strtotime('+1 year'));
    if ($fecha > $fechaMaxima)
    {
        errorSession("La fecha no puede ser mayor a un año en adelante.");
    }

    // verificar que el cliente exista en la base de datos
    $consultasCitas = new ConexionesClientes();
    $clienteExiste = $consultasCitas->consultarIdCliente((int)$claveCliente);
    if (!$clienteExiste)
    {
        errorSession("El cliente con clave #$claveCliente no se encuentra registrado en el sistema.");
    }

    // Longitud minima y maxima
    $longitud = mb_strlen($motivoConsulta);
    if ($longitud < 5 || $longitud > 250)
    {
        errorSession("La observación debe tener entre 5 y 250 caracteres.");
    }


    // validacion de fecha
    try
    {
        $objetoHora = DateTime::createFromFormat('g:i A', $horarioConsulta);
        if (!$objetoHora || $objetoHora->format('g:i A') !== $horarioConsulta)
        {
            errorSession("El horario elegido no es válido. Elige uno de la lista.");
        }
        $horaLimpia = $objetoHora->format('H:i:s');
        $fechaHoraFinal = $fecha . ' ' . $horaLimpia;
    }
    catch (Exception $e)
    {
        errorSession("La fecha ingresada no es válida. Revise el formato.");
    }
    

    $servicioActivo = ConexionDB::obtenerConexion()->prepare("SELECT categoria FROM servicios WHERE id_servicio = ? AND estado = 1");
    $servicioActivo->execute([(int)$servicio]);
    $categoriaServicio = $servicioActivo->fetchColumn();
    if ($categoriaServicio === false)
    {
        errorSession("El servicio elegido no existe o ya no está disponible.");
    }
    $puestoResponsable = $categoriaServicio === 'Estética' ? 'Estilista' : ($categoriaServicio === 'Salud' ? 'Veterinario' : '');
    $idsResponsables = array_map('intval', array_column(ConexionesClientes::consultarEmpleadoPorPuesto($puestoResponsable), 'id_empleado'));
    if (!in_array((int)$responsable, $idsResponsables, true))
    {
        errorSession("El responsable elegido no puede atender este servicio.");
    }

    // La duracion es la del catalogo de servicios (igual que en el portal), no la que llega del formulario
    $duracionCatalogo = (int)ConexionesClientes::consutltarDuracinoServicio((int)$servicio);
    if ($duracionCatalogo > 0)
    {
        $duracion = (string)$duracionCatalogo;
    }

    // Mismas reglas de horario que el portal: dentro del horario (domingo 10 a 16) y sin encimarse
    $errorHorario = CitasCliente::validarHorario((int)$servicio, $fecha, substr($horaLimpia, 0, 5), 0, (int)$responsable);
    if ($errorHorario !== '')
    {
        errorSession($errorHorario);
        exit();
    }

    // misma regla que el portal: la mascota no puede tener el mismo servicio el mismo dia
    if (CitasCliente::mismoServicioMismoDia((int)$mascota, (int)$servicio, $fecha))
    {
        errorSession("Esta mascota ya tiene ese mismo servicio ese día. Elige otro día.");
        exit();
    }

    // echo "hola " . $fecha . "<br>". $horaLimpia . "<br>";

    //$HayMasHoras = $consultasCitas->hayMasCitas((int)$responsable, $fechaHoraFinal, (int)$mascota, (int)$claveCliente, (int)$duracino);
    $HayMasHoras = $consultasCitas->hayMasCitas((int)$responsable, $fechaHoraFinal, (int)$mascota, (int)$claveCliente, null, (int)$duracion);
    //$HayMasHoras = $consultasCitas->hayMasCitas((int)$responsable, $fechaHoraFinal, (int)$mascota, (int)$claveCliente, (int)$duracino);
    if ($HayMasHoras === true)
    {
        errorSession("Ya hay una consulta registrada para este horario (el responsable, el cliente o la mascota ya tienen cita a esta hora).");
        exit();
    }



    // Publico en general (cliente 11) solo es para el punto de venta
    if ((int)$claveCliente === 11)
    {
        errorSession("Elige un cliente registrado; Público en general no puede tener citas.");
    }

    // La mascota tiene que ser del cliente elegido y estar activa
    $duenoMascota = ConexionDB::obtenerConexion()->prepare("SELECT id_cliente FROM mascotas WHERE id_mascota = ? AND esta_activo + 0 = 1");
    $duenoMascota->execute([(int)$mascota]);
    if ((int)$duenoMascota->fetchColumn() !== (int)$claveCliente)
    {
        errorSession("La mascota no pertenece al cliente seleccionado.");
    }

    // En efectivo, lo recibido tiene que cubrir el anticipo (10 % del servicio)
    if (strtolower($metodoPago) === 'efectivo')
    {
        $anticipoMinimo = round((float)ConexionesClientes::datosServicio((int)$servicio) * 0.10, 2);
        $efectivoRecibido = (float)str_replace(',', '', (string)($_POST['monto_recibido'] ?? '0'));
        if ($efectivoRecibido + 0.001 < $anticipoMinimo)
        {
            errorSession("El efectivo recibido no cubre el anticipo de $" . number_format($anticipoMinimo, 2) . ".");
        }
    }

    // transaccino completa
    try
    {
        $consultasCitas->insertarCita((int)$claveCliente,(int)$mascota,(int)$servicio, (int)$responsable, "pendiente",(int)$duracion, $motivoConsulta, "sin atender", $fechaHoraFinal, $motivoConsulta,(string)0);
    }
    catch (Throwable $e)
    {
        errorSession("Se encontró un error al guardar la cita, intente de nuevo.");
    }

    // cobrar el anticipo de la cita recién guardada
    $db = ConexionDB::obtenerConexion();
    $idCita = (int)$db->lastInsertId();

    $precio = (float)ConexionesClientes::datosServicio((int)$servicio);
    $anticipo = round($precio * 0.10, 2);

    $tarjeta = [];
    if ($metodoPago === 'Tarjeta') {
        $tarjeta = ['numero' => $numeroTarjeta, 'titular' => $titular, 'vencimiento' => $vencimiento, 'cvv' => $cvv];
    }

    $res = PagosAdmin::registrarPagoServicio($db, 'cita', $idCita, $anticipo, $metodoPago, $tarjeta, $referencia, (int)($_SESSION['id_empleado'] ?? 0));

    if (!$res['ok']) {
        $db->prepare("DELETE FROM citas WHERE id_cita = ?")->execute([$idCita]);
        errorSession($res['error']);
    }

    header("Location: ../views/citas.php?exito=1");
    exit();

}


$accion = $_GET['accion'] ?? '';
if ($accion === 'horario' || $accion === 'orario')
{
    horarios();
}
function horarios()
{
    // Mismas reglas que el portal del cliente (CitasCliente::horasOcupadas):
    // horas fijas (domingo 10 a 16), dentro del horario, con la duracion del servicio del catalogo
    // y sin encimarse con otras citas del empleado.
    $fechaSeleccionada = (string)($_GET['fecha'] ?? '');
    $empleado = (int)($_GET['responsable'] ?? 0);
    $servicio = (int)($_GET['servicio'] ?? 0);
    $idConsulta = (int)($_GET['id_consulta'] ?? 0);

    // Reprogramar: el servicio y el empleado son los de la cita
    if ($idConsulta > 0) {
        $cita = ConexionesClientes::obtenerDetalleCita($idConsulta);
        if ($cita) {
            $servicio = (int)$cita['servicio'];
            $empleado = (int)$cita['empleado'];
        }
    }

    $Horarios = [];
    $d = DateTime::createFromFormat('Y-m-d', $fechaSeleccionada);
    if ($d && $d->format('Y-m-d') === $fechaSeleccionada && $servicio > 0 && $empleado > 0) {
        $ocupadas = CitasCliente::horasOcupadas($servicio, $fechaSeleccionada, $idConsulta, $empleado);
        foreach (CitasCliente::horasDelDia($fechaSeleccionada) as $h) {
            if (!in_array($h, $ocupadas, true)) {
                $Horarios[] = DateTime::createFromFormat('H:i', $h)->format('g:i A');
            }
        }
    }

    header('Content-Type: application/json');
    echo json_encode($Horarios);
    exit();
}



// mostrar mascotas segun el cliente que se inserto

$accion = $_GET['accion'] ?? '';
if ($accion === "mostrarMascota")
{
    mostrarMascotas();
}
function mostrarMascotas()
{
    $id_cliente = (int)($_GET['id_cliente'] ?? 0);
    $consultasCitas = new ConexionesClientes();
    $clienteExiste = $consultasCitas->consultarIdCliente($id_cliente);
    if (!$clienteExiste)
    {
        echo json_encode(['error' => 'cliente_no_existe']);
        exit();
    }
    $mascotas = ConexionesClientes::consultaMascota($id_cliente);

    echo json_encode($mascotas);
    exit();
}


// mostrar servicio existente
$accion = $_GET['accion'] ?? '';
if ($accion === "mostrarServicio")
{
    mostrarServicios();
}

function mostrarServicios()
{
    $servicios = ConexionesClientes::mostrarServicios();
    echo json_encode($servicios);
    exit();
}


$accion = $_GET['accion'] ?? '';
if ($accion === "mostrarResponsable")
{
    mostrarResponsable();
}
// editar para mostrar servicio
function mostrarResponsable()
{
    $servicio = $_GET['servicio'];

    $servicio = ConexionesClientes::consultarServicioPorCategoria($servicio);
    $equivalente = '';

    $servicio = $servicio['categoria'] ?? '';

    if ($servicio === 'Estética') $equivalente = 'Estilista';
    if ($servicio === 'Salud') $equivalente = 'Veterinario';

    $responsables = ConexionesClientes::consultarEmpleadoPorPuesto($equivalente);

    echo json_encode($responsables);
    exit();
}



// a tratar
$accion = $_GET['accion'] ?? '';
if ($accion === "cancelarCita")
{
    cancelarCita();
}
// Misma regla que la tabla de citas: solo el responsable de la cita o un admin
function puedeModificarCita(int $idCita): bool
{
    if (strtolower((string)($_SESSION['rol'] ?? '')) === 'admin') {
        return true;
    }
    $cita = ConexionesClientes::obtenerDetalleCita($idCita);
    return $cita && (int)$cita['empleado'] > 0 && (int)$cita['empleado'] === (int)($_SESSION['id_empleado'] ?? 0);
}

function cancelarCita()
{
    $idCita = (int)($_GET['id_cita'] ?? 0);
    if (!puedeModificarCita($idCita)) {
        http_response_code(403);
        echo json_encode(false);
        exit();
    }
    $res = ConexionesClientes::cancelarCita($idCita);
    if (!$res) { http_response_code(409); }

    echo json_encode($res);
    exit();
}

$accion = $_GET['accion'] ?? '';
if ($accion === "noAsistio")
{
    noAsistio();
}
function noAsistio()
{
    $idCita = (int)($_GET['id_cita'] ?? 0);              
    if (!puedeModificarCita($idCita)) {
        http_response_code(403);
        echo json_encode(false);
        exit();
    }
    $res = ConexionesClientes::noAsistioCita($idCita);

    if (!$res) { http_response_code(500); }            
    echo json_encode($res);
    exit();
}



function consultarServicio(int $idServicio)
{
    $servicio = ConexionesClientes::consultarServicio($idServicio);
    return $servicio;
}

function consultarResponsable(int $idResponsable)
{
    $responsable = ConexionesClientes::consultarResponsable($idResponsable);
    return $responsable;
}

function consultarMascota(int $idMascota)
{
    $mascota = ConexionesClientes::consultarMascota($idMascota);
    return $mascota;
}


function obtenerNombreResponsable($idCita)
{
    $datosCita = ConexionesClientes::obtenerResponsable((int)$idCita);
    if (!$datosCita || empty($datosCita['empleado'])) {
        return null;
    }
    $idEmpleado = (int)$datosCita['empleado'];
    $persona = ConexionesClientes::consultarResponsable($idEmpleado);

    if (!$persona || !is_array($persona)) {
        return null;
    }

    return $persona['nombre'] . " " . $persona["apellido"];
}


function erroresDeReprogramarCitas(string $error, $nuevaFecha, $responsable, $nuevoHorario, $idConsulta)
{
    $_SESSION['error'] = $error;

    $_SESSION['oldFecha'] = $nuevaFecha;
    $_SESSION['oldResponsable'] = $responsable;
    $_SESSION['oldHorario'] = $nuevoHorario;

    

    header("Location: ../views/reprogramar_cita.php?id_consulta=" . $idConsulta);
    exit();
}

function actualizarConsulta($idConsulta, $nuevaFecha, $responsable, $nuevoHorario)
{
    // validaciones 
    // if ($idConsulta === '' || $nuevaFecha === '' || $responsable === '' || $nuevoHorario === '')
    if ($idConsulta === '' || $nuevaFecha === '' || $nuevoHorario === '')
    {
        erroresDeReprogramarCitas("Todos los campos son obligatorios.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
    }

    $manana = date('Y-m-d', strtotime('+1 day'));
    if ($nuevaFecha < $manana)
    {
        //erroresDeReprogramarCitas("La cita se tiene que agendar con mínimo un día de anticipación.");
        erroresDeReprogramarCitas("La cita se tiene que agendar con mínimo un día de anticipación.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
    }

    $objetoHora = DateTime::createFromFormat('g:i A', $nuevoHorario);
    if (!$objetoHora) 
    {
        erroresDeReprogramarCitas("Formato de hora inválido.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
    }

    $fechaActual = date('Y-m-d');
    if ($nuevaFecha < $fechaActual)
    {
        erroresDeReprogramarCitas("Verifique la fecha por favor. Debe ingresar una fecha de hoy en adelante.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
    }

    $fechaMaxima = date('Y-m-d', strtotime('+1 year'));
    if ($nuevaFecha > $fechaMaxima)
    {
        erroresDeReprogramarCitas("La fecha no puede ser mayor a un año en adelante.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
    }

    // juntar fecha con horas 
    $horaLimpia = $objetoHora->format('H:i:s');
    $fechaHoraFinal = $nuevaFecha . ' ' . $horaLimpia;  

    
    $consultasCitas = new ConexionesClientes();
    $citaDetalle = ConexionesClientes::obtenerDetalleCita((int)$idConsulta);
    $idMascota = $citaDetalle ? (int)$citaDetalle['mascota'] : null;
    $idCliente = $citaDetalle ? (int)$citaDetalle['cliente'] : null;
    //$HayMasHoras = $consultasCitas->hayMasCitas((int)($citaDetalle['empleado'] ?? 0), $fechaHoraFinal, $idMascota, $idCliente, (int)$idConsulta);
    $HayMasHoras = $consultasCitas->hayMasCitas((int)($citaDetalle['empleado'] ?? 0), $fechaHoraFinal, $idMascota, $idCliente, (int)$idConsulta, (int)($citaDetalle['duracion_estimada'] ?? 60));
    //$HayMasHoras = $consultasCitas->hayMasCitas((int)$responsable, $fechaHoraFinal, $idMascota, $idCliente, (int)$idConsulta);
    if ($HayMasHoras)
    {
        erroresDeReprogramarCitas("Ya hay una consulta registrada para este horario (el responsable, el cliente o la mascota ya tienen cita a esta hora).", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
        exit();
    }

    // Mismas reglas de horario que el portal: dentro del horario (domingo 10 a 16) y sin encimarse
    if ($citaDetalle)
    {
        $errorHorario = CitasCliente::validarHorario((int)$citaDetalle['servicio'], $nuevaFecha, substr($horaLimpia, 0, 5), (int)$idConsulta, (int)$citaDetalle['empleado']);
        if ($errorHorario !== '')
        {
            erroresDeReprogramarCitas($errorHorario, $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
            exit();
        }
    }

    // misma regla que el portal: la mascota no puede tener el mismo servicio el mismo dia
    if ($citaDetalle && CitasCliente::mismoServicioMismoDia((int)$citaDetalle['mascota'], (int)$citaDetalle['servicio'], $nuevaFecha, (int)$idConsulta))
    {
        erroresDeReprogramarCitas("Esta mascota ya tiene ese mismo servicio ese día. Elige otro día.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
        exit();
    }

    // actualisar en base  datos
    $resultado = ConexionesClientes::actualizarCita((int)$idConsulta, (string)$fechaHoraFinal);

    if (!$resultado) 
    {
        erroresDeReprogramarCitas("Error al actualizar la cita en la base de datos.", $nuevaFecha, $responsable, $nuevoHorario, $idConsulta);
    }
    header("Location: ../views/citas.php?exito=5");
    exit();
}


$accion = $_GET['accion'] ?? '';
if ($accion === "mostrarDuracion")
{
    duracionServicio();
}

function duracionServicio()
{
    $idServicio = $_GET['servicio' ?? ''];
    $res = ConexionesClientes::consutltarDuracinoServicio($idServicio);
    header('Content-Type: application/json');
    echo json_encode(['duracion' => $res]);
    exit();
}


function serviciosIdYNombre()
{
    return ConexionesClientes::serviciosIdYNombreModel();
}

function responsablesNombreEId()
{
    return ConexionesClientes::ReponsableIdNombre();
}

function nombreDelUsuario(string $usuario)
{
    return ConexionesClientes::empleadoDelUsuario($usuario);
}

function MostrarnombreCliente(int $id_cliente)
{
    return ConexionesClientes::nombreCliente($id_cliente);
}


$accion = $_GET['accion'] ?? '';

if ($accion === "datos_Servicio")
{
    $id = (int)$_GET['id_Servicio'] ?? '';
    echo json_encode(ConexionesClientes::datosServicio($id));
    exit();
}


$accion = $_GET['accion'] ?? '';

if ($accion === "mostrarCliente")
{
    //$id = (int)$_GET['id_Servicio'] ?? '';
    echo json_encode(ConexionesClientes::idConCliente());
    exit();
}

if ($accion === "datosIniciales")
{
    header('Content-Type: application/json');
    echo json_encode([
        'clientes' => ConexionesClientes::idConCliente(),
        'servicios' => ConexionesClientes::mostrarServicios()
    ]);
    exit();
}

if ($accion === "infoServicio")
{
    $idServicio = $_GET['servicio'] ?? '';
    $servicioCat = ConexionesClientes::consultarServicioPorCategoria($idServicio);
    $categoria = $servicioCat['categoria'] ?? '';
    $equivalente = '';
    if ($categoria === 'Estética') $equivalente = 'Estilista';
    if ($categoria === 'Salud') $equivalente = 'Veterinario';
    header('Content-Type: application/json');
    echo json_encode([
        'responsables' => ConexionesClientes::consultarEmpleadoPorPuesto($equivalente),
        'duracion' => ConexionesClientes::consutltarDuracinoServicio($idServicio),
        'datos' => ConexionesClientes::datosServicio((int)$idServicio)
    ]);
    exit();
}



function obtenerdatoscita(int $idCita)
{
    return ConexionesClientes::obtenerDetalleCita($idCita);
}

?>