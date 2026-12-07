<?php
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../controllers/requiere_rol.php';
requiereRol(['admin', 'gerente', 'vendedor', 'recepcionista', 'cajero']);
require_once __DIR__ . '/../controllers/adopcion_venta_editar.php';

if ($_SERVER["REQUEST_METHOD"] === "POST")
{
    $id=trim($_POST['id'] ?? '');

    if (empty($id)) {
        $_SESSION['errores'] = ['El identificador del registro no es válido.'];
        header("Location: ../views/adopcion_venta.php");
        exit();
    }

    $color = trim($_POST['color'] ?? '');
    if ($color === 'Otro' && !empty(trim($_POST['color_espec'] ?? ''))) {
        $color = trim($_POST['color_espec']);
    }

    $datos = [
        'id_animal'             => $id,
        'especie'               => trim($_POST['especie'] ?? ''),
        'raza'                  => trim($_POST['raza'] ?? ''),
        'sexo'                  => trim($_POST['sexo'] ?? ''),
        'fecha_de_nacimiento'   => trim($_POST['fecha_de_nacimiento'] ?? ''),
        'color'                 => $color,
        'peso'                  => trim($_POST['peso'] ?? ''),
        'fecha_de_ingreso'      => trim($_POST['fecha_de_ingreso'] ?? ''),
        'costo_de_adquisicion'  => trim($_POST['costo_de_adquisicion'] ?? ''),
        'precio_de_venta'       => trim($_POST['precio_de_venta'] ?? ''),
        'estado'                => trim($_POST['estado'] ?? ''),
        'caracteristicas'       => trim($_POST['caracteristicas'] ?? ''),
        'procedencia'           => trim($_POST['procedencia'] ?? ''),
        'vacunas'               => $_POST['vacunas'] ?? [],
        'fechas_vacunas'        => $_POST['fechas_vacunas'] ?? [],
        'desparasitacion'       => trim($_POST['desparasitacion'] ?? ''),
        'observaciones'         => trim($_POST['observaciones'] ?? ''),
        'fotografia_actual'     => trim($_POST['fotografia_actual'] ?? '')
    ];

    if (isset($_FILES['fotografia']) && is_array($_FILES['fotografia']) && $_FILES['fotografia']['error'] !== UPLOAD_ERR_NO_FILE)
    {
        $datos['fotografia'] = $_FILES['fotografia'];
    }
    validar_datos($datos);

} else {
    header("Location: ../views/adopcion_venta.php");
    exit();
}