<?php
date_default_timezone_set('America/Mexico_City');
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
       (css, imagenes, links del sidebar) se calculan desde /views/ -->
  <base href="../views/">
  <title>Veterinaria PetCare - Desparasitación</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
  <script src="js/desparasitacion.js?v=20261207"></script>

</head>
<body>

  <div class="layout">

  <?php $paginaActiva = 'citas';
    include __DIR__ . '/layout/sidebar.php'; ?>


  <main>
      <div class="migaja"><a href="citas.php" class="link-tenue">Gestión de citas</a> / Desparasitación</div>
      <div class="encabezado-pagina">
        <h1>Desparasitación</h1>
      </div>

      <?php if (isset($_SESSION['error'])): ?>
        <div class="msg-error">
          <?php echo nl2br(htmlspecialchars($_SESSION['error'])); unset($_SESSION['error']); ?>
        </div>
      <?php endif; ?>

      <div class="tarjeta">

      <?php
        $id_consulta = $_GET['id_consulta'] ?? '';
        $id_cita = (int)$id_consulta;
      ?>

    <form action="../controllers/servicioDesparacitacion.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="id_cita" value="<?= (int)$id_consulta ?>">

      <fieldset>
        <legend>Datos de la consulta</legend>
        <div class="grid-formulario">

        <div>
            <label class="label-campo" for="Tipo">Tipo de desparasitación *:</label>
            <select class="campo" name="Tipo" id="Tipo" required>

              <?php if (!empty($_SESSION['oldTipo'])) { ?>
              <option value="<?php echo htmlspecialchars((string)($_SESSION['oldTipo'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldTipo'] ?? '')); unset($_SESSION['oldTipo']); ?></option>
              <?php } else { ?> <option value="">Selecciona un tipo</option> <?php }?> 

              
              <option value="Interno">Interno</option>
              <option value="Externo">Externo</option>
            </select>
          </div>

          
          <div>
            <label class="label-campo" for="ProductoUtilizado">Producto utilizado *:</label>
            <select class="campo" name="ProductoUtilizado" id="ProductoUtilizado" data-old="<?= old('oldProductoUtilizado') ?>" required>
              <option value="">Selecciona un producto</option>
            </select>
            <div class="msg-error" id="avisoSinProductos" hidden>No hay productos activos con existencia en la categoría Desparasitante. Registra o surte uno en Inventario para poder terminar la consulta.</div>
          </div>
      </fieldset>

      <fieldset>
        <div class="grid-formulario">
          <div>
            <label class="label-campo" for="Dicis">Dosis (mg por kg) *:</label>
            <input type="number" class="campo" id="Dicis" name="Dicis" min="0.1" max="1000" step="0.1"
              placeholder="Ej. 10.5" required value="<?= old('oldDicis') ?>">
          </div>

          <div>
            <label class="label-campo" for="Piezas">Piezas usadas *:</label>
            <input type="number" class="campo" id="Piezas" name="Piezas" min="1" max="99" step="1"
              placeholder="Ej. 1" required value="<?php $oldPiezas = old('oldPiezas'); echo $oldPiezas !== '' ? $oldPiezas : '1'; ?>">
            <small id="costoPiezas">Incluido en el precio del servicio.</small><!-- Antes: Se suma al total de la cita. -->
          </div>

           <div>
            <label class="label-campo" for="fecha">Próxima aplicación *:</label>
            <input type="date" class="campo" id="fecha" name="fecha" 
              min="<?= date('Y-m-d', strtotime('+1 day')) ?>" max="<?= date('Y-m-d', strtotime('+2 years')) ?>" value="<?= old('oldFecha') ?>" required>
          </div>
        </div>
      </fieldset>

      <fieldset>
          <div class="campo-completo">
            <label class="label-campo" for="observaciones">Observaciones:</label>
            <textarea class="campo" id="observaciones" name="observaciones" rows="3" maxlength="1000"
              placeholder="Notas u observaciones adicionales"><?= old('oldObservaciones') ?></textarea>
          </div>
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
</html>
