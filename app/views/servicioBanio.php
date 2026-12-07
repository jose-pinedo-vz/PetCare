<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}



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
  <title>Veterinaria PetCare - Baño</title>
  <link rel="stylesheet" href="css/estilos_base_v2.css?v=20261206">
</head>
<body>

  <div class="layout">

  <?php $paginaActiva = 'citas';
    include __DIR__ . '/layout/sidebar.php'; ?>


  <main>
      <div class="migaja"><a href="citas.php" class="link-tenue">Gestión de citas</a> / Servicio de baño</div>
      <div class="encabezado-pagina">
        <h1>Baño</h1>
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

    <form action="../controllers/servicioBanio.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="id_cita" value="<?= (int)$id_consulta ?>">

      <fieldset>
        <legend>Datos de la consulta</legend>
        <div class="grid-formulario">

        <div>
            <label class="label-campo" for="Tipo">Tipo de baño *:</label>
            <select class="campo" name="Tipo" id="Tipo" data-otro required>

              <?php if (!empty($_SESSION['oldTipoBanio'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldTipoBanio'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldTipoBanio'] ?? '')); unset($_SESSION['oldTipoBanio']); ?></option>
              <?php } else { ?> <option value="">Selecciona un tipo</option> <?php }?> 

              <option value="Baño normal">Baño normal</option>
              <option value="Baño antipulga">Baño antipulgas</option>
              <option value="Baño medicado">Baño medicado</option>
              <option value="Otro">Otro</option>

            </select>
          </div>

          
          <div>
            <label class="label-campo" for="Shampoo">Tipo de Shampoo *:</label>
            <select class="campo" name="Shampoo" id="Shampoo" data-otro required>

              <?php if (!empty($_SESSION['oldShanpoo'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldShanpoo'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldShanpoo'] ?? '')); unset($_SESSION['oldShanpoo']); ?></option>
              <?php } else { ?> <option value="">Selecciona un producto</option> <?php }?>

              <option value="Shampoo hipoalergénico">Shampoo hipoalergénico</option>
              <option value="Shampoo para pelo corto">Shampoo para pelo corto</option>
              <option value="Shampoo para pelo largo">Shampoo para pelo largo</option>
              <option value="Shampoo antipulgas">Shampoo antipulgas</option>
              <option value="Otro">Otro</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="TratamientoAdicional">Tratamiento Adicional *:</label>
            <select class="campo" name="TratamientoAdicional" id="TratamientoAdicional" data-otro required>

              <?php if (!empty($_SESSION['oldTratamientoAdicional'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldTratamientoAdicional'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldTratamientoAdicional'] ?? '')); unset($_SESSION['oldTratamientoAdicional']); ?></option>
              <?php } else { ?> <option value="">Selecciona un tratamiento adicional</option> <?php }?>

              <option value="Ninguno">Ninguno</option>
              <option value="Hidratación de cojinetes y nariz">Hidratación de cojinetes y nariz</option>
              <option value="Limpieza profunda de oídos">Limpieza profunda de oídos</option>
              <option value="Otro">Otro</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="Cepillado">Cepillado *:</label>
            <select class="campo" name="Cepillado" id="Cepillado" data-otro required>

              <?php if (!empty($_SESSION['oldCepillado'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldCepillado'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldCepillado'] ?? '')); unset($_SESSION['oldCepillado']); ?></option>
              <?php } else { ?> <option value="">Selecciona un cepillado</option> <?php }?>

              <option value="Cepillado básico">Cepillado básico</option>
              <option value="Desenredado">Desenredado</option>
              <option value="Cepillado para pelo corto">Cepillado para pelo corto</option>
              <option value="Otro">Otro</option>
            </select>
          </div>

          <div>
            <label class="label-campo" for="Secado">Secado *:</label>
            <select class="campo" name="Secado" id="Secado" data-otro required>

              <?php if (!empty($_SESSION['oldSecado'])) { ?>
                <option value="<?php echo htmlspecialchars((string)($_SESSION['oldSecado'] ?? ''));?>"><?php echo htmlspecialchars((string)($_SESSION['oldSecado'] ?? '')); unset($_SESSION['oldSecado']); ?></option>
              <?php } else { ?> <option value="">Selecciona un tipo de secado</option> <?php }?>

              <!-- <option value="">Selecciona un tipo de secado</option> -->
              <option value="Secado a toalla y aire tibio">Secado a toalla y aire tibio</option>
              <option value="Secado rápido">Secado rápido</option>
              <option value="No aplica">No aplica</option>
              <option value="Otro">Otro</option>

            </select>
          </div>
      </fieldset>

      <fieldset>
          <div class="campo-completo">
            <label class="label-campo" for="observaciones">Observaciones *:</label>
            <textarea class="campo" id="observaciones" name="observaciones" rows="3" maxlength="1000" required
              placeholder="Notas u observaciones adicionales"><?= old('oldObservaciones'); unset($_SESSION['oldObservaciones']); ?></textarea>
          </div>
            

        <div class="campo-completo">
            <label class="label-campo" for="Condiciones_recibidas">Condiciones recibidas *:</label>
            <textarea class="campo" id="Condiciones_recibidas" name="Condiciones_recibidas" rows="3" maxlength="1000" required
              placeholder="Condiciones en las que se recibió"><?= old('oldCondiciones_recibidas'); unset($_SESSION['oldCondiciones_recibidas']); ?></textarea>
          </div>


        <div class="campo-completo">
            <label class="label-campo" for="Condiciones_entrega">Condiciones de entrega *:</label>
            <textarea class="campo" id="Condiciones_entrega" name="Condiciones_entrega" rows="3" maxlength="1000" required
              placeholder="Condiciones en las que se entregó"><?= old('oldCondiciones_entrega'); unset($_SESSION['oldCondiciones_entrega']); ?></textarea>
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
