<?php
require_once __DIR__ . '/../controllers/requiere_rol.php';
requiereRol(['admin', 'gerente', 'vendedor', 'recepcionista', 'cajero']);
require_once __DIR__ . '/../models/adopcion_venta.php';
require_once __DIR__ . '/../models/Mascota.php';

$razas = Mascota::obtenerRazas();
$catalogoVacunas = Mascota::catalogoVacunasMascota();
$escapar = static fn($valor) => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

$errores=$_SESSION['errores'] ?? [];
$old=$_SESSION['old'] ?? [];
unset($_SESSION['errores']);
unset($_SESSION['old']);
$id=$_GET['id'] ?? ($old['id'] ?? ($old['id_animal'] ?? null));
if (!$id)
{
    header('Location: ../views/adopcion_venta.php');
    exit;
}
$registro=obtenerPorId((int)$id);
if (!$registro)
{
    header('Location: ../views/adopcion_venta.php');
    exit;
}

$fotoActual = trim((string)($old['fotografia_actual'] ?? $registro['fotografia'] ?? ''));
$rutaFotoActual = '';
if ($fotoActual !== '' && $fotoActual !== 'Sin foto') {
    if (str_starts_with($fotoActual, 'http://') || str_starts_with($fotoActual, 'https://') || str_starts_with($fotoActual, '/')) {
        $rutaFotoActual = $fotoActual;
    } elseif (str_starts_with($fotoActual, '../../')) {
        $rutaFotoActual = $fotoActual;
    } elseif (str_starts_with($fotoActual, '../')) {
        $rutaFotoActual = '../' . $fotoActual;
    } elseif (str_starts_with($fotoActual, 'uploads/')) {
        $rutaFotoActual = '../../' . $fotoActual;
    } else {
        $rutaFotoActual = '../../uploads/mascotas/' . ltrim($fotoActual, '/');
    }
}

$especieActual = (string) ($old['especie'] ?? $registro['especie'] ?? 'Perro');
$razaActual = (string) ($old['raza'] ?? $registro['raza'] ?? '');

$mapaEspecieId = [
    'Perro' => '1',
    'Gato' => '2',
    'Conejo' => '3',
    'Hamster' => '4',
    'Hurón' => '',
    'Erizo' => '',
    'Tortuga' => '',
    'Ave' => '6'
];
$especieIdActual = $mapaEspecieId[$especieActual] ?? '';
$vacunasGuardadas = isset($old['vacunas'])
    ? ['ids' => array_map('strval', (array)$old['vacunas']), 'fechas' => (array)($old['fechas_vacunas'] ?? [])]
    : parsearVacunasAdopcion((string)($registro['vacunas'] ?? ''), $catalogoVacunas, $especieIdActual !== '' ? (int)$especieIdActual : null);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Editar adopción y venta</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css">
  <style>
    .rejilla-vacunas { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 12px 16px; margin-top: 8px; }
    .tarjeta-vacuna { display: flex; flex-direction: column; gap: 8px; padding: 10px 12px; border: 1px solid var(--border-light); border-radius: 6px; }
    .tarjeta-vacuna .titulo-vacuna { display: flex; align-items: center; gap: 8px; font-size: 14px; }
    .tarjeta-vacuna input[type="date"] { padding: 6px 10px; }
  </style>
</head>
<body>

  <div class="layout">

  <?php $paginaActiva = 'adopcion'; include __DIR__ . '/layout/sidebar.php'; ?>


  <main>
      <div class="migaja"><a href="adopcion_venta.php" class="link-tenue">Gestión de adopción y venta</a> / Editar</div>
      <div class="encabezado-pagina">
        <h1>Editar adopción y venta</h1>
      </div>

      <div class="tarjeta">
    
    <?php if (!empty($errores)): ?>
      <div class="msg-error">
        <h4>Por favor corrige los siguientes errores:</h4>
        <ul>
          <?php foreach ($errores as $error): ?>
            <li><?= htmlspecialchars($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <form action="../controllers/actualizar_adopcion_venta.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="id" value="<?= htmlspecialchars($registro['id_animal']) ?>">
        <input type="hidden" name="fotografia_actual" value="<?= htmlspecialchars($fotoActual) ?>">

<fieldset>
  <legend> Datos generales</legend>

  <div class="grid-formulario">
    <div>
        <label class="label-campo" for="especie">Especie:</label>
        <select class="campo" id="especie" name="especie" required>
          <option value="Perro" data-especie-id="1" <?= ($especieActual === 'Perro') ? 'selected' : '' ?>>Perro</option>
          <option value="Gato" data-especie-id="2" <?= ($especieActual === 'Gato') ? 'selected' : '' ?>>Gato</option>
          <option value="Conejo" data-especie-id="3" <?= ($especieActual === 'Conejo') ? 'selected' : '' ?>>Conejo</option>
          <option value="Hamster" data-especie-id="4" <?= ($especieActual === 'Hamster') ? 'selected' : '' ?>>Hámster</option>
          <option value="Hurón" data-especie-id="" <?= ($especieActual === 'Hurón') ? 'selected' : '' ?>>Hurón</option>
          <option value="Erizo" data-especie-id="" <?= ($especieActual === 'Erizo') ? 'selected' : '' ?>>Erizo</option>
          <option value="Tortuga" data-especie-id="" <?= ($especieActual === 'Tortuga') ? 'selected' : '' ?>>Tortuga</option>
          <option value="Ave" data-especie-id="6" <?= ($especieActual === 'Ave') ? 'selected' : '' ?>>Ave</option>
        </select>
    </div>

    <div>
        <label class="label-campo" for="raza">Raza:</label>
        <select class="campo" id="raza" name="raza">
          <option value="">Seleccionar raza...</option>
          <?php foreach ($razas as $registroRaza): 
            $razaCoincideConEspecie = $especieIdActual !== ''
              && (string) $registroRaza['especie'] === $especieIdActual;
            $razaSeleccionada = $razaCoincideConEspecie
              && $razaActual === (string) $registroRaza['raza'];
          ?>
            <option
              value="<?= $escapar($registroRaza['raza']) ?>"
              data-especie-id="<?= (int) $registroRaza['especie'] ?>"
              <?= $razaSeleccionada ? 'selected' : '' ?>
              <?= $razaCoincideConEspecie ? '' : 'hidden disabled' ?>
            ><?= $escapar($registroRaza['raza']) ?></option>
          <?php endforeach; ?>
        </select>
    </div>

    <div>
        <label class="label-campo" for="sexo">Sexo:</label>
        <select class="campo" id="sexo" name="sexo">
            <?php $sexoActual = $old['sexo'] ?? $registro['sexo'] ?? ''; ?>
            <option value="Macho" <?= ($sexoActual === 'Macho') ? 'selected' : '' ?>>Macho</option>
            <option value="Hembra" <?= ($sexoActual === 'Hembra') ? 'selected' : '' ?>>Hembra</option>
        </select>
    </div>

    <div>
        <label class="label-campo" for="fecha_de_nacimiento">Fecha de nacimiento *:</label>
        <input type="date" class="campo" id="fecha_de_nacimiento" name="fecha_de_nacimiento"
          min="<?= date('Y-m-d', strtotime('-35 years')) ?>" max="<?= date('Y-m-d') ?>"
          value="<?= htmlspecialchars(!empty($old['fecha_de_nacimiento']) ? $old['fecha_de_nacimiento'] : substr((string)($registro['fecha_de_nacimiento'] ?? ''), 0, 10)) ?>" required>
    </div>

    <div>
        <label class="label-campo" for="color">Color *:</label>
        <?php 
          $coloresDisponibles = [
            'Blanco', 'Negro', 'Gris', 'Café', 'Amarillo', 'Verde', 'Rojo',
            'Blanco y negro', 'Café y blanco', 'Café y amarillo', 'Blanco y gris',
            'Verde y amarillo', 'Blanco, amarillo y negro'
          ];
          $colorActual = $old['color'] ?? $registro['color'] ?? '';
          $colorEspecActual = $old['color_espec'] ?? '';
          $esOtroColor = ($colorActual === 'Otro') || (!empty($colorActual) && !in_array(mb_strtolower($colorActual), array_map('mb_strtolower', $coloresDisponibles)));
          if ($esOtroColor && empty($colorEspecActual) && $colorActual !== 'Otro') {
            $colorEspecActual = $colorActual;
          }
        ?>
        <select class="campo" id="color" name="color" required>
          <option value="">Seleccionar...</option>
          <?php foreach ($coloresDisponibles as $opcionColor): ?>
            <option value="<?= htmlspecialchars($opcionColor) ?>" <?= (!$esOtroColor && strcasecmp($colorActual, $opcionColor) === 0) ? 'selected' : '' ?>>
              <?= htmlspecialchars($opcionColor) ?>
            </option>
          <?php endforeach; ?>
          <option value="Otro" <?= $esOtroColor ? 'selected' : '' ?>>Otro (Especificar)</option>
        </select>
    </div>

    <div id="contenedor-color-espec" style="<?= $esOtroColor ? '' : 'display: none;' ?>">
        <label class="label-campo" for="color_espec">Especifique el color *:</label>
        <input type="text" class="campo" id="color_espec" name="color_espec" maxlength="50" placeholder="Ej. Marrón rojizo" value="<?= htmlspecialchars($colorEspecActual) ?>">
    </div>

    <div>
        <label class="label-campo" for="peso">Peso (kg) *:</label>
        <input type="number" step="0.01" min="0.01" max="150" class="campo" id="peso" name="peso" value="<?= htmlspecialchars($old['peso'] ?? $registro['peso'] ?? '') ?>" required>
    </div>

    <div>
        <label class="label-campo" for="fecha_de_ingreso">Fecha de ingreso *:</label>
        <?php
          $fechaIngresoValor = !empty($old['fecha_de_ingreso']) 
            ? $old['fecha_de_ingreso'] 
            : (!empty($registro['fecha_de_ingreso']) ? date('Y-m-d\TH:i', strtotime($registro['fecha_de_ingreso'])) : '');
        ?>
        <input type="datetime-local" class="campo" id="fecha_de_ingreso" name="fecha_de_ingreso" max="<?= date('Y-m-d\TH:i') ?>" value="<?= htmlspecialchars($fechaIngresoValor) ?>" required>
    </div>

    <div>
        <label class="label-campo" for="costo_de_adquisicion">Costo de adquisición *:</label>
        <input type="number" step="0.01" min="0" max="500000" class="campo" id="costo_de_adquisicion" name="costo_de_adquisicion" value="<?= htmlspecialchars($old['costo_de_adquisicion'] ?? $registro['costo_de_adquisicion'] ?? '') ?>" required>
    </div>

    <div>
        <label class="label-campo" for="precio_de_venta">Precio de venta *:</label>
        <input type="number" step="0.01" min="0" max="500000" class="campo" id="precio_de_venta" name="precio_de_venta" placeholder="Ej. 1500.00" value="<?= htmlspecialchars($old['precio_de_venta'] ?? $registro['precio_de_venta'] ?? '') ?>" required>
    </div>

    <div>
        <label class="label-campo" for="estado">Estado:</label>
        <select class="campo" id="estado" name="estado">
            <?php $estadoActual = $old['estado'] ?? $registro['estado'] ?? ''; ?>
            <option value="Disponible" <?= in_array($estadoActual, ['Disponible', 'Venta legal', 'Venta Legal']) ? 'selected' : '' ?>>Venta legal</option>
            <option value="Adopcion" <?= in_array($estadoActual, ['Adopcion', 'Adopción', 'Reservado']) ? 'selected' : '' ?>>Adopción</option>
        </select>
    </div>

    <div class="campo-completo">
      <label class="label-campo" for="caracteristicas">Características *:</label>
      <textarea class="campo" id="caracteristicas" name="caracteristicas" rows="2" minlength="5" maxlength="500" required placeholder="Describe temperamento, aspecto y detalles de la mascota"><?= htmlspecialchars($old['caracteristicas'] ?? $registro['caracteristicas'] ?? '') ?></textarea>
    </div>

    <div class="campo-completo">
      <label class="label-campo" for="procedencia">Procedencia *:</label>
      <textarea class="campo" id="procedencia" name="procedencia" rows="2" minlength="5" maxlength="500" required placeholder="Origen o criadero"><?= htmlspecialchars($old['procedencia'] ?? $registro['procedencia'] ?? '') ?></textarea>
    </div>
  </div>

  <div class="campo-completo-sep">
    <label class="label-campo" for="fotografia">Fotografía:</label>
    <?php if (!empty($rutaFotoActual)): ?>
        <div style="margin-bottom: 10px;">
          <p class="nota-campo">Imagen actual:</p>
          <img src="<?= htmlspecialchars($rutaFotoActual) ?>" alt="Foto actual" style="max-width: 120px; border-radius: 4px;" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
          <span class="nota-campo" style="display:none; color: #8c7b6c;">Imagen no disponible</span>
        </div>
    <?php endif;?>
    <input type="file" class="campo" id="fotografia" name="fotografia" accept="image/*">
    <img id="preview-crop" alt="Vista previa recortada (cuadrado)" style="display: none; max-width: 120px; border-radius: 4px; margin-top: 10px;">
    <p class="nota-campo">Al elegir una foto nueva se abrirá el cuadrado de recorte.</p>
  </div>

  <div id="modal-crop">
    <div class="caja">
      <h3>Recortar foto (cuadrado)</h3>
      <img id="imagen-a-recortar" alt="Imagen a recortar">
      <div class="crop-acciones">
        <button type="button" id="btn-cancelar-crop" class="btn-secundario">Cancelar</button>
        <button type="button" id="btn-recortar">Recortar y usar</button>
      </div>
    </div>
  </div>
</fieldset>

<fieldset>
  <legend> Datos clínicos</legend>

  <div class="grid-formulario">
    <div class="campo-completo" id="contenedorVacunas">
      <label class="label-campo">Vacunas:</label>
      <small class="nota-campo" id="notaVacunas">Selecciona primero una especie...</small>
      <small class="nota-campo">Marca las que ya tiene. La fecha es opcional: déjala vacía si no se sabe o si se la pusieron en otra veterinaria.</small>

      <div class="rejilla-vacunas">
        <?php foreach ($catalogoVacunas as $vac): ?>
          <label class="oculto tarjeta-vacuna" data-especie-id="<?= (int)$vac['especie'] ?>">
            <span class="titulo-vacuna">
              <input type="checkbox" name="vacunas[]" value="<?= (int)$vac['id'] ?>" disabled
                <?= in_array((string)$vac['id'], $vacunasGuardadas['ids'], true) ? 'checked' : '' ?>>
              <?= $escapar($vac['nombre']) ?>
            </span>
            <input type="date" class="campo" name="fechas_vacunas[<?= (int)$vac['id'] ?>]" max="<?= date('Y-m-d') ?>"
              value="<?= $escapar($vacunasGuardadas['fechas'][$vac['id']] ?? '') ?>" disabled>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div>
        <label class="label-campo" for="desparasitacion">Desparasitación:</label>
        <input type="date" class="campo" id="desparasitacion" name="desparasitacion"
          min="<?= date('Y-m-d', strtotime('-35 years')) ?>" max="<?= date('Y-m-d') ?>"
          value="<?= htmlspecialchars(!empty($old['desparasitacion']) ? $old['desparasitacion'] : substr((string)($registro['desparasitacion'] ?? ''), 0, 10)) ?>">
    </div>

    <div class="campo-completo">
        <label class="label-campo" for="observaciones">Observaciones *:</label>
        <textarea class="campo" id="observaciones" name="observaciones" rows="2" minlength="5" maxlength="500" required placeholder="Observaciones generales"><?= htmlspecialchars($old['observaciones'] ?? $registro['observaciones'] ?? '') ?></textarea>
    </div>
  </div>
</fieldset>

            <div class="acciones-formulario">
        <a class="btn btn-secundario btn-chico" href="adopcion_venta.php">Cancelar</a>
        <button type="submit" class="btn btn-chico">Guardar</button>
      </div>
    </form>
  
      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js"></script>
  <script src="js/crop-adopcion_venta.js?v=20261206"></script>
  <script>
    (function() {
      const selectColor = document.getElementById('color');
      const contenedorColorEspec = document.getElementById('contenedor-color-espec');
      const inputColorEspec = document.getElementById('color_espec');

      if (selectColor && contenedorColorEspec) {
        function toggleColorEspec() {
          if (selectColor.value === 'Otro') {
            contenedorColorEspec.style.display = 'block';
            if (inputColorEspec) inputColorEspec.required = true;
          } else {
            contenedorColorEspec.style.display = 'none';
            if (inputColorEspec) {
              inputColorEspec.required = false;
            }
          }
        }
        selectColor.addEventListener('change', toggleColorEspec);
        toggleColorEspec();
      }

      const fechaNacInput = document.getElementById('fecha_de_nacimiento');
      const fechaDespInput = document.getElementById('desparasitacion');
      if (fechaNacInput && fechaDespInput) {
        function sincronizarFechasDesp() {
          const minFecha = fechaNacInput.value || '<?= date('Y-m-d', strtotime('-35 years')) ?>';
          fechaDespInput.min = minFecha;
          document.querySelectorAll('#contenedorVacunas input[type="date"]').forEach((el) => {
            el.min = minFecha;
          });
        }
        fechaNacInput.addEventListener('change', sincronizarFechasDesp);
        sincronizarFechasDesp();
      }

      const selectEstado = document.getElementById('estado');
      const inputPrecio = document.getElementById('precio_de_venta');
      if (selectEstado && inputPrecio) {
        function sincronizarPrecioEstado() {
          if (selectEstado.value === 'Adopcion') {
            inputPrecio.value = '0';
            inputPrecio.readOnly = true;
            inputPrecio.required = false;
          } else {
            inputPrecio.readOnly = false;
            inputPrecio.required = true;
          }
        }
        selectEstado.addEventListener('change', sincronizarPrecioEstado);
        sincronizarPrecioEstado();
      }

      const selectEspecie = document.getElementById('especie');
      const selectRaza = document.getElementById('raza');
      if (selectEspecie && selectRaza) {
        function actualizarTextoRaza() {
          selectRaza.options[0].textContent = selectRaza.disabled ? 'No aplica para esta especie' : 'Seleccionar raza...';
        }
        document.addEventListener('DOMContentLoaded', actualizarTextoRaza);
        selectEspecie.addEventListener('change', actualizarTextoRaza);
      }
    })();
  </script>
  <script src="js/mascota.js?v=20261206"></script>

</body>
</html>