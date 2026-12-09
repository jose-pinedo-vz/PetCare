<?php
require_once __DIR__ . '/../controllers/seguridad_mascotas.php';
exigirPersonalMascotas();
$csrfMascotas = tokenCsrfMascotas();

require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Mascota.php';
require_once __DIR__ . '/../controllers/validar_mascota.php';
require_once __DIR__ . '/../models/Parametros.php';

// Obtener errores y datos enviados previamente (si existen)
$errores = $_SESSION['errores'] ?? [];
$old     = $_SESSION['old'] ?? [];

// Limpiar la sesión para que las alertas no reaparezcan al recargar
unset($_SESSION['errores']);
unset($_SESSION['old']);

// Foto ya subida en el intento anterior; si se entra de nuevo al formulario se descarta y se borra
$fotoTemporal = fotoTemporalMascota('registro') ?? '';
if ($fotoTemporal === '' || !$old || ($old['fotografia'] ?? null) !== $fotoTemporal) {
  descartarFotoTemporalMascota('registro', true);
  $fotoTemporal = '';
}

$clientes = Cliente::obtenerTodos();
$veterinarios = Mascota::obtenerVeterinariosActivos();
$especies = Mascota::obtenerEspecies();
$razas = Mascota::obtenerRazas();
$catalogoVacunas = Mascota::catalogoVacunasMascota();
$escapar = static fn($valor) => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

$clienteIdAnterior = (string) ($old['id_cliente'] ?? $_GET['id_cliente'] ?? '');
$clienteSeleccionado = null;
foreach ($clientes as $registroCliente) {
  if ((string) $registroCliente['id_cliente'] === $clienteIdAnterior) {
    $clienteSeleccionado = $registroCliente;
    break;
  }
}

$veterinarioIdAnterior = (string) ($old['id_veterinario'] ?? '');
$veterinarioSeleccionado = null;
foreach ($veterinarios as $registroVeterinario) {
  if ((string) $registroVeterinario['id_empleado'] === $veterinarioIdAnterior) {
    $veterinarioSeleccionado = $registroVeterinario;
    break;
  }
}

$especieAnterior = (string) ($old['especie'] ?? '');
$razaAnterior = (string) ($old['raza'] ?? '');
$especieIdAnterior = '';
foreach ($especies as $registroEspecie) {
  if ((string) $registroEspecie['especie'] === $especieAnterior) {
    $especieIdAnterior = (string) $registroEspecie['id'];
    break;
  }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Veterinaria PetCare - Agregar mascota</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <link rel="stylesheet" href="js/libs/cropperjs/cropper.min.css">
    <style>
      .rejilla-vacunas {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 12px 16px;
        margin-top: 8px;
      }

      .tarjeta-vacuna {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 10px 12px;
        border: 1px solid var(--border-light);
        border-radius: 6px;
      }

      .tarjeta-vacuna .titulo-vacuna {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14px;
      }

      .tarjeta-vacuna input[type="date"] {
        padding: 6px 10px;
      }
    </style>
</head>
<body>

  <div class="layout">

  <?php $paginaActiva = 'mascotas'; include __DIR__ . '/layout/sidebar.php'; ?>


  <main>
      <div class="migaja"><a href="mascotas.php" class="link-tenue">Gestión de mascotas</a> / Agregar</div>
      <div class="encabezado-pagina">
        <h1>Registrar mascota</h1>
      </div>

      <div class="tarjeta">


    <!-- BLOQUE DE ALERTAS: Muestra los errores guardados en la sesión -->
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

    <form action="guardar_mascota.php" method="POST" enctype="multipart/form-data" id="formMascota" data-envio-unico>
      <input type="hidden" name="csrf" value="<?= $escapar($csrfMascotas) ?>">

<fieldset>
            <legend> Datos básicos</legend>

            <div class="grid-formulario">
              <div>
                <label class="label-campo" class="label-campo" for="nombre" >Nombre *:</label>
                <input type="text" class="campo" id="nombre" name="nombre" maxlength="20" value="<?= htmlspecialchars($old['nombre'] ?? '') ?>" required >
              </div>

              <div>
                <label class="label-campo" for="especie" >Especie *:</label>
                <select class="campo" id="especie" name="especie" required>
                  <option value="">Seleccionar...</option>
                  <?php foreach ($especies as $registroEspecie): ?>
                    <option
                      value="<?= $escapar($registroEspecie['especie']) ?>"
                      data-especie-id="<?= (int) $registroEspecie['id'] ?>"
                      <?= $especieAnterior === (string) $registroEspecie['especie'] ? 'selected' : '' ?>
                    ><?= $escapar($registroEspecie['especie']) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if (!$especies): ?>
                  <small>No hay especies registradas en el catálogo.</small>
                <?php endif; ?>
              </div>

              <div>
                <label class="label-campo" for="raza" >Raza *:</label>
                <select class="campo" id="raza" name="raza" required <?= $especieIdAnterior === '' ? 'disabled' : '' ?>>
                  <option value="">Selecciona primero una especie...</option>
                  <?php foreach ($razas as $registroRaza):
                    $razaCoincideConEspecie = $especieIdAnterior !== ''
                      && (string) $registroRaza['especie'] === $especieIdAnterior;
                    $razaSeleccionada = $razaCoincideConEspecie
                      && $razaAnterior === (string) $registroRaza['raza'];
                  ?>
                    <option
                      value="<?= $escapar($registroRaza['raza']) ?>"
                      data-especie-id="<?= (int) $registroRaza['especie'] ?>"
                      <?= $razaSeleccionada ? 'selected' : '' ?>
                      <?= $razaCoincideConEspecie ? '' : 'hidden disabled' ?>
                    ><?= $escapar($registroRaza['raza']) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if ($especies && !$razas): ?>
                  <small>No hay razas registradas en el catálogo.</small>
                <?php endif; ?>
              </div>

              <div>
                <label class="label-campo" for="sexo" >Sexo *:</label>
                <select class="campo" id="sexo" name="sexo" required >
                  <option value="">Seleccionar...</option>
                  <option value="Macho" <?= ($old['sexo'] ?? '') === 'Macho' ? 'selected' : '' ?>>Macho</option>
                  <option value="Hembra" <?= ($old['sexo'] ?? '') === 'Hembra' ? 'selected' : '' ?>>Hembra</option>
                </select>
              </div>

              <div>
                <label class="label-campo" for="edad" >Edad / Fecha nacimiento *:</label>
                <input type="date" class="campo" id="edad" name="edad" max="<?=date('Y-m-d') ?>" value="<?= htmlspecialchars($old['edad'] ?? '') ?>" required >
              </div>

              <div>
                <label class="label-campo" for="color" >Color *:</label>
                <!-- <input type="text" class="campo" id="color" name="color" value=""> -->
                 <select class="campo" id="color" name="color" required onchange="this.form.submit()">
                  <option value="">Seleccionar...</option>
                  <option value="Blanco" <?= ($old['color'] ?? '') === 'Blanco' ? 'selected' : '' ?>>Blanco</option>
                  <option value="Negro" <?= ($old['color'] ?? '') === 'Negro' ? 'selected' : '' ?>>Negro</option>
                  <option value="Gris" <?= ($old['color'] ?? '') === 'Gris' ? 'selected' : '' ?>>Gris</option>
                  <option value="Café" <?= ($old['color'] ?? '') === 'Café' ? 'selected' : '' ?>>Café</option>
                  <option value="Amarillo" <?= ($old['color'] ?? '') === 'Amarillo' ? 'selected' : '' ?>>Amarillo</option>
                  <option value="Verde" <?= ($old['color'] ?? '') === 'Verde' ? 'selected' : '' ?>>Verde</option>
                  <option value="Rojo" <?= ($old['color'] ?? '') === 'Rojo' ? 'selected' : '' ?>>Rojo</option>
                  <option value="Blanco y negro" <?= ($old['color'] ?? '') === 'Blanco y negro' ? 'selected' : '' ?>>Blanco y negro</option>
                  <option value="Café y blanco" <?= ($old['color'] ?? '') === 'Café y blanco' ? 'selected' : '' ?>>Café y blanco</option>
                  <option value="Café y amarillo" <?= ($old['color'] ?? '') === 'Café y amarillo' ? 'selected' : '' ?>>Café y amarillo</option>
                  <option value="Blanco y gris" <?= ($old['color'] ?? '') === 'Blanco y gris' ? 'selected' : '' ?>>Blanco y gris</option>
                  <option value="Verde y amarillo" <?= ($old['color'] ?? '') === 'Verde y amarillo' ? 'selected' : '' ?>>Verde y amarillo</option>
                  <option value="Blanco, amarillo y negro" <?= ($old['color'] ?? '') === 'Blanco, amarillo y negro' ? 'selected' : '' ?>>Blanco, amarillo y negro</option>
                  <option value="Otro" <?= ($old['color'] ?? '') === 'Otro' ? 'selected' : '' ?>>Otro (especificar)</option>
                </select>
              </div>

              <!-- PHP decide si imprime este bloque HTML en la pantalla -->
              <?php if (($old['color'] ?? '') === 'Otro'): ?>
                  <div>
                      <label class="label-campo" for="color_espec" >
                          Especifique el color *:</label>
                      <input type="text" class="campo" id="color_espec" name="color_espec" maxlength="50" style="border: 1px solid #3b82f6; background-color: #f9f9f9;"
                             value="<?= htmlspecialchars($old['color_espec'] ?? '') ?>"
                             placeholder="Ej. Marrón rojizo" required>
                  </div>
              <?php endif; ?>

              <div>
                <label class="label-campo" for="peso" >Peso (kg) *:</label>
                <input type="number" step="0.01" min="0.01" max="100" class="campo" id="peso" name="peso" value="<?= htmlspecialchars($old['peso'] ?? '') ?>">
              </div>

              <?php if (puedeEditarSeguroMascota()): ?>
              <div>
                <label class="label-campo" for="seguro">Seguro ($):</label>
                <input type="number" step="0.01" min="0" max="999999.99" class="campo" id="seguro" name="seguro" value="<?= htmlspecialchars((string)(array_key_exists('seguro', $old) ? ($old['seguro'] ?? '') : number_format(Parametros::seguroMascota(), 2, '.', ''))) ?>">
              </div>
              <?php endif; ?>

              <div>
                <label class="label-campo" for="tamanio" >Tamaño *:</label>
                <?php $tam = $old['tamanio'] ?? ''; ?>
                <select class="campo" id="tamanio" name="tamanio" >
                  <option value="">Seleccionar...</option>
                  <option value="Pequeño" <?= $tam === 'Pequeño' ? 'selected' : '' ?>>Pequeño</option>
                  <option value="Mediano" <?= $tam === 'Mediano' ? 'selected' : '' ?>>Mediano</option>
                  <option value="Grande" <?= $tam === 'Grande' ? 'selected' : '' ?>>Grande</option>
                  <option value="Gigante" <?= $tam === 'Gigante' ? 'selected' : '' ?>>Gigante</option>
                </select>
              </div>

              <div class="contenedor-buscador">
                <label class="label-campo" for="cliente_busqueda">Dueño (cliente) *:</label>
                <input
                  type="text"
                  class="campo"
                  id="cliente_busqueda"
                  autocomplete="off"
                  placeholder="Seleccionar cliente..."
                  value="<?= $clienteSeleccionado ? $escapar('Id: ' . $clienteSeleccionado['id_cliente'] . ' - ' . $clienteSeleccionado['nombre'] . ' ' . $clienteSeleccionado['apellido']) : '' ?>"
                  required
                >
                <ul id="lista_clientes_mascota" class="lista-resultados" style="display: none;">
                  <?php foreach ($clientes as $registroCliente): ?>
                    <li data-id="<?= (int) $registroCliente['id_cliente'] ?>">
                      <?= $escapar('Id: ' . $registroCliente['id_cliente'] . ' - ' . $registroCliente['nombre'] . ' ' . $registroCliente['apellido']) ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <input
                  type="hidden"
                  id="id_cliente"
                  name="id_cliente"
                  value="<?= $clienteSeleccionado ? (int) $clienteSeleccionado['id_cliente'] : '' ?>"
                >
              </div>

              <div class="contenedor-buscador">
                <label class="label-campo" for="veterinario_busqueda">Veterinario asignado:</label>
                <input
                  type="text"
                  class="campo"
                  id="veterinario_busqueda"
                  autocomplete="off"
                  placeholder="Seleccionar veterinario..."
                  value="<?= $veterinarioSeleccionado ? $escapar('Id: ' . $veterinarioSeleccionado['id_empleado'] . ' - ' . $veterinarioSeleccionado['nombre'] . ' ' . $veterinarioSeleccionado['apellido']) : '' ?>"
                >
                <ul id="lista_veterinarios_mascota" class="lista-resultados" style="display: none;">
                  <?php foreach ($veterinarios as $registroVeterinario): ?>
                    <li data-id="<?= (int) $registroVeterinario['id_empleado'] ?>">
                      <?= $escapar('Id: ' . $registroVeterinario['id_empleado'] . ' - ' . $registroVeterinario['nombre'] . ' ' . $registroVeterinario['apellido']) ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <input
                  type="hidden"
                  id="id_veterinario"
                  name="id_veterinario"
                  value="<?= $veterinarioSeleccionado ? (int) $veterinarioSeleccionado['id_empleado'] : '' ?>"
                >
              </div>
            </div>

            <div class="campo-completo-sep">
              <label class="label-campo" for="fotografia" >Fotografía:</label>
              <input type="file" class="campo" id="fotografia" name="fotografia" accept="image/*" >
              <?php if ($fotoTemporal !== ''): ?>
                <input type="hidden" name="fotografia_temporal" value="<?= $escapar($fotoTemporal) ?>">
                <img id="preview-crop" alt="Vista previa recortada (cuadrado)" src="../../<?= $escapar($fotoTemporal) ?>" style="display: block;">
                <p style="font-size: 0.95rem; color: #90a4ae;"><br>Se conservará la foto que ya elegiste. Elige otra solo si quieres reemplazarla.</p>
              <?php else: ?>
                <img id="preview-crop" alt="Vista previa recortada (cuadrado)">
                <p style="font-size: 0.95rem; color: #90a4ae;"><br>Al elegir una foto se abrirá el cuadrado de recorte.</p>
              <?php endif; ?>
            </div>

            <div id="modal-crop">
              <div class="caja">
                <h3>Recortar foto (cuadrado)</h3>
                <img id="imagen-a-recortar" alt="Imagen a recortar">
                <div class="crop-acciones">
                  <button type="button" id="btn-cancelar-crop" class="btn btn-secundario btn-chico">Cancelar</button>
                  <button type="button" id="btn-recortar" class="btn btn-chico">Recortar y usar</button>
                </div>
              </div>
            </div>
          </fieldset>

          <!-- 2. Datos clínicos -->
          <fieldset>
            <legend> Datos clínicos</legend>

            <div class="grid-formulario">
              <div>
                <label class="label-campo" for="alergias" >Alergias *:</label>
                <textarea class="campo" id="alergias" name="alergias" rows="2" maxlength="500" required><?= htmlspecialchars($old['alergias'] ?? '') ?></textarea>
              </div>

              <div>
                <label class="label-campo" for="enfermedades" >Enfermedades *:</label>
                <textarea class="campo" id="enfermedades" name="enfermedades" rows="2" maxlength="500" required><?= htmlspecialchars($old['enfermedades'] ?? '') ?></textarea>
              </div>

              <div>
                <label class="label-campo" for="medicamentos" >Medicamentos *:</label>
                <textarea class="campo" id="medicamentos" name="medicamentos" rows="2" maxlength="500" required><?= htmlspecialchars($old['medicamentos'] ?? '') ?></textarea>
              </div>

              <div>
                <label class="label-campo" for="condiciones_especiales" >Condiciones especiales *:</label>
                <textarea class="campo" id="condiciones_especiales" name="condiciones_especiales" rows="2" maxlength="500" required><?= htmlspecialchars($old['condiciones_especiales'] ?? '') ?></textarea>
              </div>

            <div class="campo-completo" id="contenedorVacunas">
              <label class="label-campo">Vacunas:</label>
              <small class="nota-campo" id="notaVacunas">Selecciona primero una especie...</small>
              <small class="nota-campo">Marca las que ya tiene. La fecha es opcional: déjala vacía si no se sabe o si se la pusieron en otra veterinaria.</small>

              <div class="rejilla-vacunas">
                <?php foreach ($catalogoVacunas as $vac): ?>
                  <label class="oculto tarjeta-vacuna" data-especie-id="<?= (int)$vac['especie'] ?>">
                    <span class="titulo-vacuna">
                      <input type="checkbox" name="vacunas[]" value="<?= (int)$vac['id'] ?>" disabled
                        <?= in_array((string)$vac['id'], array_map('strval', (array)($old['vacunas'] ?? [])), true) ? 'checked' : '' ?>>
                      <?= $escapar($vac['nombre']) ?>
                    </span>
                    <input type="date" class="campo" name="fechas_vacunas[<?= (int)$vac['id'] ?>]" max="<?= date('Y-m-d') ?>"
                      value="<?= $escapar($old['fechas_vacunas'][$vac['id']] ?? '') ?>" disabled>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

              <div>
                <label class="label-campo" for="ultima_desparasitacion" >Última desparasitación:</label>
                <input type="date" class="campo" id="ultima_desparasitacion" name="ultima_desparasitacion" max="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($old['ultima_desparasitacion'] ?? '') ?>">
              </div>

              <div>
                <label class="label-campo" for="temperamento">Temperamento:</label>
                <textarea class="campo" id="temperamento" name="temperamento" rows="2" maxlength="500" placeholder="Ej. Dócil, juguetón, tímido"><?= htmlspecialchars($old['temperamento'] ?? '') ?></textarea>
              </div>

              <div>
                <label class="label-campo" for="restricciones_para_manejo">Restricciones para manejo:</label>
                <textarea class="campo" id="restricciones_para_manejo" name="restricciones_para_manejo" rows="2" maxlength="500" placeholder="Ej. Cuidado con las patas"><?= htmlspecialchars($old['restricciones_para_manejo'] ?? '') ?></textarea>
              </div>

              <div class="campo-completo">
                <label class="label-campo" for="observaciones">Observaciones:</label>
                <textarea class="campo" id="observaciones" name="observaciones" rows="2" maxlength="500" placeholder="Observaciones generales"><?= htmlspecialchars($old['observaciones'] ?? '') ?></textarea>
              </div>
            </div>
          </fieldset>

      <div class="acciones-formulario">
        <a class="btn btn-secundario btn-chico" href="mascotas.php">Cancelar</a>
        <button type="submit" name="Guardar" class="btn btn-chico">Guardar</button>
      </div>
    </form>

      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

  <script src="js/libs/cropperjs/cropper.min.js"></script>
  <script src="js/crop-mascota.js?v=20261206"></script>
  <script src="js/mascota.js?v=20261206"></script>

</body>
</html>
