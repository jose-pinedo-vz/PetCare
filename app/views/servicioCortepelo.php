<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Esta vista se carga desde controllers/FichaMedicaController.php,
// asi que puede que estas variables no existan si se entra directo.


// Devuelve el valor viejo guardado en sesion (si hubo error) y lo borra
function old(string $clave): string
{
    $valor = (string)($_SESSION[$clave] ?? '');
    unset($_SESSION[$clave]);
    return htmlspecialchars($valor);
}

//El controlador usa 'error' (texto) en un lado y 'errores' (arreglo) en otro
// ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <!-- Esta vista se muestra desde /controllers/, asi que las rutas relativas
       (css, imagenes, links del sidebar) se cal`culan desde /views/ -->
  <base href="../views/">
  <title>Veterinaria PetCare - Corte de pelo</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>
<body>

  <div class="layout">

  <?php $paginaActiva = 'citas';
    include __DIR__ . '/layout/sidebar.php'; ?>


  <main>
      <div class="migaja"><a href="citas.php" class="link-tenue">Gestión de citas</a> / Corte de pelo</div>
      <div class="encabezado-pagina">
        <h1>Corte de pelo</h1>
      </div>

      <?php if (isset($_SESSION['error'])): ?>
        <div class="msg-error">
          <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
      <?php endif; ?>

      <div class="tarjeta">

      <?php
        $id_consulta = $_GET['id_consulta'] ?? '';
        $id_cita = (int)$id_consulta;
      ?>

    <form action="../controllers/servicioCortePelo.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="id_cita" value="<?= (int)$id_consulta ?>">

      <fieldset>
        <legend>Datos de la consulta</legend>
        <div class="grid-formulario">

        <div>
            <label class="label-campo" for="Tipo">Tipo de corte *:</label>
            <select class="campo" name="Tipo" id="Tipo" data-otro required>

              <?php if (!empty($_SESSION['oldTipo'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldTipo'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldTipo'] ?? '')); unset($_SESSION['oldTipo']); ?></option>
              <?php } else { ?> <option value="">Selecciona un tipo de corte</option> <?php }?>

              <option value="Corte león">Corte león</option>
              <option value="Corte de mantenimiento">Corte de mantenimiento</option>
              <option value="Rapado">Rapado</option>
              <option value="Corte sanitario / higiénico">Corte sanitario / higiénico</option>
              <option value="Sin corte solo mantenimiento">Sin corte solo mantenimiento</option>
              <option value="Otro">Otro</option>
            </select>
          </div>

          
          <div>
            <label class="label-campo" for="Longitud">Longitud de corte (cm) *:</label>
            <input type="number" class="campo" id="Longitud" name="Longitud" step="0.01" min="0" max="30" placeholder="Ej. 5.50" value="<?= old('oldLongitud'); unset($_SESSION['oldLongitud']);?>">
          </div>

          <div>
            <label class="label-campo" for="corte_higienico">Corte higiénico *:</label>
            <select class="campo" name="corte_higienico" id="corte_higienico" required>

              <?php if (!empty($_SESSION['oldCorte_higienico'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldCorte_higienico'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldCorte_higienico'] ?? '')); unset($_SESSION['oldCorte_higienico']); ?></option>
              <?php } else { ?> <option value="">Selecciona una opción</option> <?php }?>

              <option value="Si">Sí</option>
              <option value="No">No</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="corteCara">Corte de la cara *:</label>
            <select class="campo" name="corteCara" id="corteCara" data-otro required>

              <?php if (!empty($_SESSION['oldCorteCara'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldCorteCara'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldCorteCara'] ?? '')); unset($_SESSION['oldCorteCara']); ?></option>
              <?php } else { ?> <option value="">Selecciona una opción</option> <?php }?>

              <option value="No requerido">No requerido</option>
              <option value="Despeje de pelo alrededor de los ojos">Despeje de pelo alrededor de los ojos</option>
              <option value="Limpieza y recorte estético general">Limpieza y recorte estético general</option>
              <option value="Otro">Otro</option>
              
            </select>
          </div>
          


          <div>
            <label class="label-campo" for="cortePatas">Corte de las patas *:</label>
            <select class="campo" name="cortePatas" id="cortePatas" data-otro required>

              <?php if (!empty($_SESSION['oldCortePatas'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldCortePatas'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldCortePatas'] ?? '')); unset($_SESSION['oldCortePatas']); ?></option>
              <?php } else { ?> <option value="">Selecciona una opción</option> <?php }?>

              <option value="No requerido">No requerido</option>
              <option value="Despeje de pelo en cojinetes y entre los dedos">Despeje de pelo en cojinetes y entre los dedos</option>
              <option value="Recorte estético de contorno de patas">Recorte estético de contorno de patas</option>
              <option value="Otro">Otro</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="Cepillado">Cepillado *:</label>
            <select class="campo" name="Cepillado" id="Cepillado" required>

              <?php if (!empty($_SESSION['oldCepillado'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldCepillado'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldCepillado'] ?? '')); unset($_SESSION['oldCepillado']); ?></option>
              <?php } else { ?> <option value="">Selecciona cepillado</option> <?php }?>

              <option value="Si">Sí</option>
              <option value="No">No</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="Deslanado">Deslanado *:</label>
            <select class="campo" name="Deslanado" id="Deslanado" required>

              <?php if (!empty($_SESSION['oldDeslanado'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldDeslanado'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldDeslanado'] ?? '')); unset($_SESSION['oldDeslanado']); ?></option>
              <?php } else { ?> <option value="">Selecciona una opción</option> <?php }?>

              <option value="Si">Sí</option>
              <option value="No">No</option>
            </select>
          </div>

      </fieldset>

      <fieldset>
          <div class="campo-completo">
            <?php
              // Accesorio de cortesia: se descuenta una pieza del inventario
              require_once __DIR__ . '/../models/UsoInterno.php';
              $cortesias = UsoInterno::cortesias();
              $accesorioPrevio = (int)($_SESSION['oldAccesorios'] ?? 0);
              unset($_SESSION['oldAccesorios']);
            ?>
            <label class="label-campo" for="accesorios">Accesorio de cortesía: *</label>
            <select class="campo" id="accesorios" name="accesorios" required>
              <option value="0">Ninguno</option>
              <?php foreach ($cortesias as $c): ?>
                <option value="<?= (int)$c['id_producto'] ?>" <?= $accesorioPrevio === (int)$c['id_producto'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nombre']) ?> (<?= (int)$c['existencia'] ?> disp.)</option>
              <?php endforeach; ?>
            </select>
            <small class="nota-campo">Se regala una pieza y se descuenta del inventario.</small>
          </div>

        <div class="campo-completo">
            <label class="label-campo" for="Observaciones">Observaciones: *</label>
            <textarea class="campo" id="Observaciones" name="Observaciones" rows="3" maxlength="1000"
              placeholder="Observaciones"><?= old('oldObservaciones'); unset($_SESSION['oldObservaciones']);?></textarea>
          </div>

         <div class="acciones-formulario">
          <a class="btn-secundario" href="citas.php">Cancelar</a>
          <button type="submit" class="btn">Terminar consulta</button>
        </div>
      </fieldset>
    </form>

      </div>
    </main>

  </div>

  <footer>
    <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
  </footer>

</body>
<script src="js/servicios.js?v=20261206"></script>
</html>
