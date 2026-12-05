<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario'])) {
    header("Location: ../views/login.php");
    exit();
}
if (strtolower((string)($_SESSION['rol'] ?? '')) !== 'admin') {
    header("Location: inicio.php");
    exit();
}

require_once __DIR__ . '/../models/Empleados.php';

$idEmpleado = filter_input(INPUT_GET, 'id_empleado', FILTER_VALIDATE_INT);

if ($idEmpleado === false || $idEmpleado === null) {
    header('Location: empleados.php');
    exit();
}

$empleado = Empleados::obtenerporId($idEmpleado);

if (!$empleado) {
    header('Location: empleados.php');
    exit();
}

// Si no venimos de un error, borra restos de intentos anteriores (por ejemplo de "agregar")
if (!isset($_SESSION['error'])) {
    $camposOld = [
        'oldnombre_empleado', 'oldapellido', 'oldtelefono', 'oldcorreo',
        'oldcalle', 'oldnumero_exterior', 'oldnumero_interior', 'oldcolonia',
        'oldciudad', 'oldestado', 'oldcodigo_postal', 'oldpuesto',
        'oldespecialidad', 'oldnum_cedula_profesional', 'oldFecha_de_contratacion', 'oldhorario'
    ];
    foreach ($camposOld as $campo) {
        unset($_SESSION[$campo]);
    }
}

// Valor del formulario: lo escrito antes del error o, si no hay, el de la BD
function dato(array $empleado, string $campoBD, string $claveSesion): string
{
    if (array_key_exists($claveSesion, $_SESSION)) {
        $valor = $_SESSION[$claveSesion];
        unset($_SESSION[$claveSesion]);
    } else {
        $valor = $empleado[$campoBD] ?? '';
    }
    return (string)($valor ?? '');
}

function e($texto): string
{
    return htmlspecialchars((string)$texto);
}

$nombre      = trim(dato($empleado, 'nombre', 'oldnombre_empleado'));
$apellido    = trim(dato($empleado, 'apellido', 'oldapellido'));
$telefono    = dato($empleado, 'telefono', 'oldtelefono');
$correo      = dato($empleado, 'correo', 'oldcorreo');
$calle       = dato($empleado, 'calle', 'oldcalle');
$numExterior = dato($empleado, 'numero_exterior', 'oldnumero_exterior');
$numInterior = dato($empleado, 'numero_interior', 'oldnumero_interior');
$colonia     = dato($empleado, 'colonia', 'oldcolonia');
$ciudad      = dato($empleado, 'ciudad', 'oldciudad');
$estado      = dato($empleado, 'estado', 'oldestado');
$codigoPost  = dato($empleado, 'codigo_postal', 'oldcodigo_postal');
$especialidad = dato($empleado, 'especialidad', 'oldespecialidad');
$cedula      = dato($empleado, 'num_cedula_profesional', 'oldnum_cedula_profesional');
$fecha       = substr(dato($empleado, 'Fecha_de_contratacion', 'oldFecha_de_contratacion'), 0, 10);
$horario     = dato($empleado, 'horario', 'oldhorario');
$puesto = dato($empleado, 'puesto', 'oldpuesto');

$mensajeError = $_SESSION['error'] ?? null;
unset($_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Editar empleado</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css">
  <script src="js/codigo_Postal.js"></script>
  <style>
    .campo:disabled {
        opacity: 0.9;
        cursor: not-allowed;
    }
  </style>
</head>
<body>

  <div class="layout">

  <?php $paginaActiva = 'empleados'; include __DIR__ . '/layout/sidebar.php'; ?>

  <main>
      <div class="migaja"><a href="empleados.php" class="link-tenue">Gestión de Empleados</a> / Editar</div>
      <div class="encabezado-pagina">
        <h1>Editar empleado</h1>
      </div>

      <div class="tarjeta">

    <?php if ($mensajeError): ?>
      <div class="msg-error">
        <?php foreach (explode("\n\n", $mensajeError) as $error): ?>
          <div>• <?= e($error) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form action="../controllers/guardar_empleado.php" method="POST">

      <input type="hidden" id="id_empleado" name="id_empleado" value="<?= (int)$empleado['id_empleado'] ?>">

      <fieldset>
        <legend>Datos personales</legend>
        <div class="grid-formulario">
          <div>
            <label class="label-campo" for="nombre">Nombre *:</label>
            <input type="text" class="campo" id="nombre" name="nombre" minlength="2" maxlength="20" required
              pattern="^(?:[A-Za-zÁÉÍÓÚáéíóúÑñ]{2,}\.?|[A-Za-zÁÉÍÓÚáéíóúÑñ]\.)(?: (?:[A-Za-zÁÉÍÓÚáéíóúÑñ]{2,}\.?|[A-Za-zÁÉÍÓÚáéíóúÑñ]\.))*$"
              title="Solo letras y un espacio simple entre palabras. Se permite punto en abreviaturas (ej: Ma. Luisa, J. Carlos). Mínimo 2 letras por palabra."
              value="<?= e($nombre) ?>">
          </div>

          <div>
            <label class="label-campo" for="apellido">Apellido *:</label>
            <input type="text" class="campo" id="apellido" name="apellido" minlength="2" maxlength="40" required
              pattern="^[A-Za-zÁÉÍÓÚáéíóúÑñ]{2,}( [A-Za-zÁÉÍÓÚáéíóúÑñ]{2,})*$"
              title="Solo letras y un espacio simple entre palabras (mínimo 2 letras por palabra)"
              value="<?= e($apellido) ?>">
          </div>
        </div>
      </fieldset>

      <fieldset>
        <legend>Datos de contacto</legend>
        <div class="grid-formulario">
          <div>
            <label class="label-campo" for="telefono">Teléfono *:</label>
            <input type="tel" class="campo" id="telefono" name="telefono" maxlength="15" required
              pattern="^[0-9]{10}$|^[0-9]{3}[\-\s]?[0-9]{3}[\-\s]?[0-9]{4}$"
              title="10 dígitos numéricos (ej. 3312345678 o 345-103-2345)"
              value="<?= e($telefono) ?>">
          </div>

          <div>
            <label class="label-campo" for="correo">Correo electrónico *:</label>
            <input type="email" class="campo" id="correo" name="correo" maxlength="100" required
              value="<?= e($correo) ?>">
          </div>
        </div>
      </fieldset>

      <fieldset>
        <legend>Domicilio</legend>
        <div class="grid-formulario">
          <div>
            <label class="label-campo" for="codigo_postal">Código postal *:</label>
            <input type="text" class="campo" id="codigo_postal" name="codigo_postal" maxlength="5" required
              pattern="^[0-9]{5}$" title="Código postal de exactamente 5 dígitos numéricos"
              value="<?= e($codigoPost) ?>">
          </div>

          <div>
            <label class="label-campo">&nbsp;</label>
            <button type="button" class="btn" id="validar_codigo_postal" onclick="codigoPostalEmpleados(event)">Validar código postal</button>
          </div>

          <div>
            <label class="label-campo" for="calle">Calle *:</label>
            <input type="text" class="campo" id="calle" name="calle" minlength="3" maxlength="100" required
              title="Debe incluir el nombre de la calle (mínimo 3 caracteres)"
              value="<?= e($calle) ?>">
          </div>

          <div>
            <label class="label-campo" for="numero_exterior">Número exterior *:</label>
            <input type="text" class="campo" id="numero_exterior" name="numero_exterior" maxlength="15" required
              pattern="^[a-zA-Z0-9\-\/]{1,15}$" title="Solo números, letras y guiones (sin espacios)"
              value="<?= e($numExterior) ?>">
          </div>

          <div>
            <label class="label-campo" for="numero_interior">Número interior:</label>
            <input type="text" class="campo" id="numero_interior" name="numero_interior" maxlength="15"
              pattern="^[a-zA-Z0-9\s.\-\/]{1,15}$" title="Número interior válido"
              value="<?= e($numInterior) ?>">
          </div>

          <div>
            <label class="label-campo" for="colonia">Colonia *:</label>
            <select class="campo" id="colonia" name="colonia" required>
              <?php if (!empty($colonia)): ?>
                <option value="<?= e($colonia) ?>" selected><?= e($colonia) ?></option>
              <?php else: ?>
                <option value="">Valide su código postal...</option>
              <?php endif; ?>
            </select>
          </div>

          <div>
            <label class="label-campo" for="ciudad">Ciudad *:</label>
            <input type="text" class="campo" id="ciudad" name="ciudad" maxlength="60" required readonly placeholder="Se completa automáticamente"
              value="<?= e($ciudad) ?>">
          </div>

          <div>
            <label class="label-campo" for="estado">Estado *:</label>
            <input type="text" class="campo" id="estado" name="estado" maxlength="60" required readonly placeholder="Se completa automáticamente"
              value="<?= e($estado) ?>">
          </div>
        </div>
      </fieldset>

      <fieldset>
        <legend>Información laboral</legend>
        <div class="grid-formulario">
          <div>
            <label class="label-campo" for="puesto">Puesto *:</label>
            <select class="campo" id="puesto" name="puesto" required>
              <option value="" selected disabled>Selecciona un puesto</option>
              <option value="Gerente"       <?= $puesto === 'Gerente'       ? 'selected' : '' ?>>Gerente</option>
              <option value="Veterinario" <?= $puesto === 'Veterinario' ? 'selected' : '' ?>>Veterinario</option>
              <option value="Vendedor"      <?= $puesto === 'Vendedor'      ? 'selected' : '' ?>>Vendedor</option>
              <option value="Estilista"     <?= $puesto === 'Estilista'     ? 'selected' : '' ?>>Estilista</option>
              <option value="Recepcionista" <?= $puesto === 'Recepcionista' ? 'selected' : '' ?>>Recepcionista</option>
              <option value="Hotelero"      <?= $puesto === 'Hotelero'      ? 'selected' : '' ?>>Hotelero</option>
              <option value="Cajero"        <?= $puesto === 'Cajero'        ? 'selected' : '' ?>>Cajero</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="especialidad">Especialidad<span id="ast_especialidad"></span>:</label>
            <input type="text" class="campo" id="especialidad" name="especialidad" minlength="3" maxlength="50"
              pattern="^[A-Za-zÁÉÍÓÚáéíóúÑñ]{2,}([\s\-][A-Za-zÁÉÍÓÚáéíóúÑñ]{2,})*$"
              title="Solo letras y espacios (sin números ni símbolos especiales)"
              value="<?= e($especialidad) ?>">
          </div>

          <div>
            <label class="label-campo" for="num_cedula_profesional">Número de cédula profesional<span id="ast_num_cedula"></span>:</label>
            <input type="text" class="campo" id="num_cedula_profesional" name="num_cedula_profesional" minlength="6" maxlength="8"
              pattern="^[0-9]{6,8}$" title="Entre 6 y 8 dígitos numéricos"
              value="<?= e($cedula) ?>">
          </div>

          <div>
            <label class="label-campo" for="Fecha_de_contratacion">Fecha de contratación:</label>
            <input type="date" class="campo" id="Fecha_de_contratacion" name="Fecha_de_contratacion"
              max="<?= date('Y-m-d') ?>" value="<?= e($fecha) ?>">
          </div>

          <div>
            <label class="label-campo" for="horario">Horario *:</label>
            <select class="campo" id="horario" name="horario" required>
              <option value="">Selecciona un horario</option>
              <option value="Matutino"   <?= $horario === 'Matutino'   ? 'selected' : '' ?>>Matutino</option>
              <option value="Vespertino" <?= $horario === 'Vespertino' ? 'selected' : '' ?>>Vespertino</option>
            </select>
          </div>
        </div>
      </fieldset>

      <div class="acciones-formulario">
        <a class="btn btn-secundario btn-chico" href="empleados.php">Cancelar</a>
        <button type="submit" class="btn btn-chico">Guardar cambios</button>
      </div>

    </form>

      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const puesto = document.getElementById('puesto');
    const especialidad = document.getElementById('especialidad');
    const cedula = document.getElementById('num_cedula_profesional');
    const astEsp = document.getElementById('ast_especialidad');
    const astCedu = document.getElementById('ast_num_cedula');

    function actualizarCamposVeterinario(){
        const esVet = puesto.value === 'Veterinario';

        especialidad.required = esVet;
        cedula.required = esVet;

        especialidad.disabled = !esVet;
        cedula.disabled = !esVet;

        if (!esVet) {
            especialidad.value = '';
            cedula.value = '';
        }

        astEsp.textContent = esVet ? ' *' : '';
        astCedu.textContent = esVet ? ' *' : '';

        especialidad.placeholder = esVet ? 'Obligatorio' : 'Solo aplica para veterinarios';
        cedula.placeholder = esVet ? 'Obligatorio' : 'Solo aplica para veterinarios';
    }
    puesto.addEventListener('change', actualizarCamposVeterinario);
    actualizarCamposVeterinario();
});

const formulario = document.querySelector('form');
const botonGuardar = formulario.querySelector('button[type="submit"]');

const inputNombre = document.getElementById('nombre');
const inputApellido = document.getElementById('apellido');

function limpiarEspacios(campo) {
    let texto = campo.value;
    texto = texto.replace(/\s+/g, ' ');
    texto = texto.trim();
    campo.value = texto;
}

function manejarSalidaDelCampo() {
    limpiarEspacios(this);
}

function manejarTeclaPresionada(evento) {
    if (evento.key === 'Enter') {
        limpiarEspacios(this);
    }
}

function manejarClicGuardar() {
    limpiarEspacios(inputNombre);
    limpiarEspacios(inputApellido);
}

limpiarEspacios(inputNombre);
limpiarEspacios(inputApellido);

inputNombre.addEventListener('blur', manejarSalidaDelCampo);
inputApellido.addEventListener('blur', manejarSalidaDelCampo);

inputNombre.addEventListener('keydown', manejarTeclaPresionada);
inputApellido.addEventListener('keydown', manejarTeclaPresionada);

botonGuardar.addEventListener('click', manejarClicGuardar);

</script>

</body>
</html>
