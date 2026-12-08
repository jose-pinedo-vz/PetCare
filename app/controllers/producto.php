<?php
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../models/Productos.php';
date_default_timezone_set('America/Mexico_City');

function validar_datos(array $datos) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];
    $imagenPendiente = $_SESSION['imagen_producto_pendiente'] ?? null;
    $directorioImagenes = realpath(__DIR__ . '/../../uploads/mascotas');
    $rutaImagenPendiente = is_string($imagenPendiente)
        ? realpath(__DIR__ . '/../../' . $imagenPendiente)
        : false;
    $imagenPendienteValida = $directorioImagenes !== false
        && $rutaImagenPendiente !== false
        && strpos($rutaImagenPendiente, $directorioImagenes . DIRECTORY_SEPARATOR) === 0
        && is_file($rutaImagenPendiente);
    if (!$imagenPendienteValida) {
        unset($_SESSION['imagen_producto_pendiente']);
    }

    $foto = $datos['imagen'];
    if (is_array($foto) && !empty($foto['name']) && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        require_once __DIR__ . '/../controllers/ImagenController.php';
        $resultadoImagen = ImagenController::subir($foto);
        if ($resultadoImagen['exito']) {
            $datos['imagen'] = $resultadoImagen['ruta'];
            $_SESSION['imagen_producto_pendiente'] = $resultadoImagen['ruta'];
            $imagenPendienteValida = true;
        } else {
            $errores[] = "Error en la foto: " . $resultadoImagen['mensaje'];
            $datos['imagen'] = $imagenPendienteValida ? $imagenPendiente : null;
        }
    } elseif ($imagenPendienteValida) {
        $datos['imagen'] = $imagenPendiente;
    } else {
        $datos['imagen'] = null;
    }

    if (is_string($datos['imagen']) && strlen($datos['imagen']) > 50) {
        $errores[] = "La imagen no puede tener más de 50 caracteres.";
    }

    if (empty($datos['imagen'])) {
        $errores[] = "La imagen es obligatoria.";
    }

    // El codigo es obligatorio
    if (empty($datos['codigo'])) {
        $errores[] = "El código es obligatorio.";
    } else if (!preg_match('/^(\d+|(?=.*[a-zA-ZñÑ])(?=.*\d)[a-zA-ZñÑ0-9\-_]+)$/', $datos['codigo'])) {
        $errores[] = "El código debe tener solo números (ej. 123) o letras con al menos un número (ej. PRD-01); los únicos símbolos permitidos son el guion (-) y el guion bajo (_).";
    }else if (Productos::existeCodigo($datos['codigo'])) {
        $errores[] = "El código del producto ya está registrado.";
    }

    //El nombre es obligatorio
    if (empty($datos['nombre'])) {
        $errores[] = "El nombre es obligatorio.";
    }else if (strlen($datos['nombre']) > 50) {
        $errores[] = "El nombre no puede tener más de 50 letras.";
    }else if (is_numeric($datos['nombre'])) {
        $errores[] = "El nombre no puede ser solo números.";
    }else if (!preg_match('/^[a-zA-ZñÑáéíóúÁÉÍÓÚ0-9\s]+$/', $datos['nombre'])) {
        $errores[] = "El nombre solo puede contener letras, números y espacios.";
    }

    //El id_categoria es obligatorio
    if (empty($datos['id_categoria'])) {
        $errores[] = "El id de la categoría es obligatorio.";
    }else if(!(int)$datos['id_categoria']){
        $errores[] = "El id de la categoría debe ser un valor numérico.";
    }else if ((int)$datos['id_categoria'] < 1) {
        $errores[] = "El id de la categoría debe ser un valor mayor a 0.";
    }else{
        $datos['id_categoria']=(int)$datos['id_categoria'];
    }

    //EL id_proveedor es obligatorio
    if (empty($datos['id_proveedor'])) {
        $errores[] = "El id del proveedor es obligatorio.";
    }else if(!(int)$datos['id_proveedor']){
        $errores[] = "El id del proveedor debe ser un valor numérico."; 
    }else if ((int)$datos['id_proveedor'] < 1) {
        $errores[] = "El id del proveedor debe ser un valor mayor a 0.";
    }else{
        $datos['id_proveedor']=(int)$datos['id_proveedor'];
    }

    //La descripcion es obligatorio
    if (empty($datos['descripcion'])) {
        $errores[] = "La descripción es obligatoria.";
    }else if(is_numeric($datos['descripcion'])){
        $errores[] = "La descripción no puede ser solo números.";
    }

    //El contenido es obligatorio
    if (empty($datos['contenido'])) {
        $errores[] = "El contenido es obligatorio.";
    }else if(!(float)$datos['contenido']){
        $errores[] = "El contenido debe ser un valor numérico.";
    }else {
        $contenidoLimpio = str_replace(',', '.', $datos['contenido'] ?? '');
        $datos['contenido'] = (float)$contenidoLimpio;
        if ((float)$datos['contenido'] < 0) {
            $errores[] = "El contenido debe ser un valor mayor a 0.";
        }else{
            $datos['contenido']=(float)$datos['contenido'];
        }
    }


    //La unidad de medida es obligatorio
    if (empty($datos['unidad_medida'])) {
        $errores[] = "La unidad de medida es obligatoria.";
    }else if (strlen($datos['unidad_medida']) > 5) {
        $errores[] = "La unidad de medida no puede tener más de 5 caracteres.";
    }

    if (isset($datos['contenido']) && isset($datos['unidad_medida'])) {
        if (filter_var($datos['contenido'], FILTER_VALIDATE_INT) === false && $datos['unidad_medida'] === 'pza') {
            $errores[] = "El contenido debe ser entero si la unidad de medida es 'Pieza'.";
        }else if (filter_var($datos['contenido'], FILTER_VALIDATE_INT) === false && $datos['unidad_medida'] === 'paq') {
            $errores[] = "El contenido debe ser entero si la unidad de medida es 'Paquete'.";
        }else if (filter_var($datos['contenido'], FILTER_VALIDATE_INT) === false && $datos['unidad_medida'] === 'caja') {
            $errores[] = "El contenido debe ser entero si la unidad de medida es 'Caja'.";
        }
    }

    //El precio de venta es obligatorio
    if ($datos['precio_venta'] === '') {
        $errores[] = "El precio de venta es obligatorio.";
    }  else if (!is_numeric($datos['precio_venta'])) {
        $errores[] = "El precio de venta debe ser un valor numérico.";
    } else if ((float)$datos['precio_venta'] <= 0 || (float)$datos['precio_venta'] >= 10000.00) {
        $errores[] = "El precio de venta debe ser un valor mayor a 0 y menor a 10,000.";
    } else if (!preg_match('/^\d+(\.\d{1,2})?$/', (string)$datos['precio_venta'])) {
        $errores[] = "El precio de venta no puede tener más de 2 decimales.";

    }else {
        $datos['precio_venta'] = (float)$datos['precio_venta'];
        $partesPrecio = explode('.', (string)$datos['precio_venta']);
        if (isset($partesPrecio[1]) && strlen($partesPrecio[1]) > 2) {
            $errores[] = "El precio de venta no puede tener más de 2 decimales.";
        }
    }

    // Los límites de inventario pueden ser cero, pero deben ser enteros no negativos.
    if ($datos['existencia_minima'] === '') {
        $errores[] = "La existencia mínima es obligatoria.";
    }else if (filter_var($datos['existencia_minima'], FILTER_VALIDATE_INT) === false) {
        $errores[] = "La existencia mínima debe ser un número entero.";
    }else if ((int)$datos['existencia_minima'] < 0) {
        $errores[] = "La existencia mínima no puede ser negativa.";
    }else{
        $datos['existencia_minima']=(int)$datos['existencia_minima'];
    }

    if ($datos['existencia_maxima'] === '') {
        $errores[] = "La existencia máxima es obligatoria.";
    }else if (filter_var($datos['existencia_maxima'], FILTER_VALIDATE_INT) === false) {
        $errores[] = "La existencia máxima debe ser un número entero.";
    }else if ((int)$datos['existencia_maxima'] < 0) {
        $errores[] = "La existencia máxima no puede ser negativa.";
    }else if ((int)$datos['existencia_maxima'] <= (int)$datos['existencia_minima']) {
        $errores[] = "La existencia máxima debe ser mayor a la existencia mínima.";
    }else if ((int)$datos['existencia_maxima'] > 1000) {
        $errores[] = "La existencia máxima no puede ser mayor a 1,000.";
    }else{
        $datos['existencia_maxima']=(int)$datos['existencia_maxima'];
    }

    if (!in_array((string)$datos['estado'], ['0', '1'], true)) {
        $errores[] = "El estado es obligatorio.";
    }else{
        $datos['estado'] = (int)$datos['estado'];
    }

    if (count($errores) > 0) {
        // se muestra errores de que campos no se llenaron
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;

        header("Location: ../views/agregar_producto.php");
        exit;

    } else {
        require_once __DIR__ . '/../models/Productos.php';
        $datos['fecha_ingreso'] = date('Y-m-d');

        try {
            if (Productos::existeCodigo($datos['codigo'])) {
                $_SESSION['errores'] = ["El código del producto ya está registrado."];
                $_SESSION['old'] = $datos;

                header("Location: ../views/agregar_producto.php");
                exit;
            }
        } catch (Throwable $e) {
            error_log("Error al validar el código del producto: " . $e->getMessage());
            $_SESSION['errores'] = ["No fue posible validar si el código del producto ya existe. Inténtalo nuevamente."];
            $_SESSION['old'] = $datos;

            header("Location: ../views/agregar_producto.php");
            exit;
        }

        if (count($errores) > 0) {
            // se muestra errores de que campos no se llenaron
            $_SESSION['errores'] = $errores;
            $_SESSION['old']     = $datos;

            header("Location: ../views/agregar_producto.php");
            exit;
        }else{
            $advert = Productos::insertarProducto($datos);

            if (is_array($advert) && count($advert) > 0) {
                if ($advert[0] === "Error ID") {
                    $_SESSION['errores'] = ["El id de categoría (ID: " . htmlspecialchars((string)$datos['id_categoria']) . ") o el id de proveedor (ID: " . htmlspecialchars((string)$datos['id_proveedor']) . ") no se encontraron."];
                } else {
                    $_SESSION['errores'] = ["Error al guardar en la base de datos: " . $advert[1]];
                }
                $_SESSION['old'] = $datos;

                header("Location: ../views/agregar_producto.php");
                exit;
            } else {
                // Éxito: redirige a la lista de productos
                unset($_SESSION['imagen_producto_pendiente']);
                $_SESSION['exito_producto'] = 'Producto registrado con éxito.';
                header('Location: ../views/inventario.php');
                exit;
            }


    }
    }

}