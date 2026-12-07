<?php
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../controllers/requiere_rol.php';
requiereRol(['admin', 'gerente', 'vendedor']);
require_once __DIR__ . '/../models/Productos.php';
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $id_producto = (int)($_POST['id_producto'] ?? 0);
    $productoActual = Productos::obtenerProductoPorId($id_producto);

    $archivo = $_FILES['imagen'] ?? null;
    $imagen = Productos::obtenerimagen($id_producto);

    if ($archivo && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        // Se recibió una imagen nueva
        $imagen = $archivo;
    }

    $datos = [
        'id'                    => $id_producto,
        'codigo'                => trim($_POST['codigo'] ?? ''),
        'nombre'                => trim($_POST['nombre'] ?? ''),
        'id_categoria'          => trim($_POST['id_categoria'] ?? ''),
        'id_proveedor'          => trim($_POST['id_proveedor'] ?? ''),
        'descripcion'           => trim($_POST['descripcion'] ?? ''),
        'contenido'             => trim($_POST['contenido'] ?? ''),
        'unidad_medida'         => trim($_POST['unidad_medida'] ?? ''),
        'precio_venta'          => trim($_POST['precio_venta'] ?? ''),
        'existencia_minima'     => trim($_POST['existencia_minima'] ?? ''),
        'existencia_maxima'     => trim($_POST['existencia_maxima'] ?? ''),
        'fecha_ingreso'         => trim((string)($productoActual['fecha_ingreso'] ?? '')),
        'imagen'                => $imagen,
        'estado'                => trim($_POST['estado'] ?? '')
    ];

    validar_datos($datos,$id_producto);


} else {
    // Si intentan entrar directo a este archivo sin pasar por el formulario
    header("Location: agregar_producto.php");
    exit();
}

function validar_datos(array $datos, $id) {
if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $errores = [];
    if (!is_array($_SESSION['imagen_producto_pendiente_editar'] ?? null)) {
        $_SESSION['imagen_producto_pendiente_editar'] = [];
    }
    $imagenesPendientes = $_SESSION['imagen_producto_pendiente_editar'] ?? [];
    $imagenPendiente = is_array($imagenesPendientes)
        ? ($imagenesPendientes[$id] ?? null)
        : null;
    $directorioImagenes = realpath(__DIR__ . '/../../uploads/mascotas');
    $rutaImagenPendiente = is_string($imagenPendiente)
        ? realpath(__DIR__ . '/../../' . $imagenPendiente)
        : false;
    $imagenPendienteValida = $directorioImagenes !== false
        && $rutaImagenPendiente !== false
        && strpos($rutaImagenPendiente, $directorioImagenes . DIRECTORY_SEPARATOR) === 0
        && is_file($rutaImagenPendiente);

    if (!$imagenPendienteValida && isset($_SESSION['imagen_producto_pendiente_editar'][$id])) {
        unset($_SESSION['imagen_producto_pendiente_editar'][$id]);
    }

    $foto = $datos['imagen'] ?? null;
    $archivoNuevo = is_array($foto)
        && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($archivoNuevo) {
        if (($foto['error'] ?? null) !== UPLOAD_ERR_OK) {
            $errores[] = "No se pudo subir la imagen. Código de error: " . htmlspecialchars((string)$foto['error']);
            $datos['imagen'] = $imagenPendienteValida
                ? $imagenPendiente
                : Productos::obtenerimagen((int)$id);
        } else {
            require_once __DIR__ . '/../controllers/ImagenController.php';
            $resultadoImagen = ImagenController::subir($foto);

            if ($resultadoImagen['exito'] && is_string($resultadoImagen['ruta']) && $resultadoImagen['ruta'] !== '') {
                $datos['imagen'] = $resultadoImagen['ruta'];
                $_SESSION['imagen_producto_pendiente_editar'][$id] = $resultadoImagen['ruta'];
            } else {
                $errores[] = $resultadoImagen['exito']
                    ? "No se obtuvo una ruta válida para la imagen."
                    : "Error en la foto: " . $resultadoImagen['mensaje'];
                $datos['imagen'] = $imagenPendienteValida
                    ? $imagenPendiente
                    : Productos::obtenerimagen((int)$id);
            }
        }
    } elseif ($imagenPendienteValida) {
        $datos['imagen'] = $imagenPendiente;
    } elseif (!is_string($foto) || $foto === '') {
        $datos['imagen'] = Productos::obtenerimagen((int)$id);
    }

    if (is_string($datos['imagen']) && strlen($datos['imagen']) > 50) {
        $errores[] = "La imagen no puede tener más de 50 caracteres.";
    }
    if (!is_string($datos['imagen']) || trim($datos['imagen']) === '') {
        $errores[] = "La imagen es obligatoria.";
    }

    // El codigo es obligatorio
    if (empty($datos['codigo'])) {
        $errores[] = "El código es obligatorio.";
    } else if (!preg_match('/^(\d+|(?=.*[a-zA-ZñÑ])(?=.*\d)[a-zA-ZñÑ0-9\-_]+)$/', $datos['codigo'])) {
        $errores[] = "El código debe tener solo números (ej. 123) o letras con al menos un número (ej. PRD-01); los únicos símbolos permitidos son el guion (-) y el guion bajo (_).";
    }else if (Productos::existeCodigoProductoActualizar($datos['codigo'], $id)) {
        $errores[] = "El código del producto ya está registrado.";
    }

    //El nombre es obligatorio
    if (empty($datos['nombre'])) {
        $errores[] = "El nombre es obligatorio.";
    }else if (strlen($datos['nombre']) > 50) {
        $errores[] = "El nombre no puede tener más de 50 letras.";
    }else if (is_numeric($datos['nombre'])) {
        $errores[] = "El nombre no puede ser solo números.";
    }

    //El id_categoria es obligatorio
    if ($datos['id_categoria'] === '') {
        $errores[] = "La categoría no existe.";
    }else if(!(int)$datos['id_categoria']){
        $errores[] = "El id de la categoría debe ser un valor numérico.";
    }else if ((int)$datos['id_categoria'] < 1) {
        $errores[] = "El id de la categoría debe ser un valor mayor a 0.";
    }else{
        $datos['id_categoria']=(int)$datos['id_categoria'];
    }

    //EL id_proveedor es obligatorio
    if ($datos['id_proveedor'] === '') {
        $errores[] = "El proveedor no existe.";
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
    }else if(!(float)$datos['precio_venta']){
        $errores[] = "El precio de venta debe ser un valor numérico.";
    }else {
        $precioVentaLimpio = str_replace(',', '.', $datos['precio_venta'] ?? '');
        $datos['precio_venta'] = (float)$precioVentaLimpio;
        list(,$digitosDecimales) = explode('.', $datos['precio_venta'] . '.');
        if (strlen($digitosDecimales) > 2) {
            $errores[] = "El precio de venta no puede tener más de 2 decimales.";
        }else if ((float)$datos['precio_venta'] < 0) {
            $errores[] = "El precio de venta debe ser un valor mayor a 0.";
        }

        else if ((float)$datos['precio_venta'] > 10000.00)
        {
            $errores[] = "El precio de venta tiene que ser menor a 10,000.";
        }
    }

    $precioCompraLote = Productos::obtenerPrecioCompra((int) $id);
    if (
        $precioCompraLote > 0
        && is_numeric($datos['precio_venta'])
        && (float) $datos['precio_venta'] < $precioCompraLote
    ) {
        $errores[] = "El precio de venta no puede ser menor que el precio de compra registrado en lotes ($"
            . number_format($precioCompraLote, 2, '.', ',') . ").";
    }

    // Mismas reglas que al registrar (la minima puede ser 0)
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
    }else if ((int)$datos['existencia_maxima'] <= (int)$datos['existencia_minima']) {
        $errores[] = "La existencia máxima debe ser mayor a la existencia mínima.";
    }else if ((int)$datos['existencia_maxima'] > 1000) {
        $errores[] = "La existencia máxima no puede ser mayor a 1,000.";
    }else{
        $datos['existencia_maxima']=(int)$datos['existencia_maxima'];
    }

    //La fecha de ingreso es obligatorio
    if (empty($datos['fecha_ingreso'])) {
        $errores[] = "La fecha de ingreso es obligatoria.";
    }else {
        try {
            $fechaActual    = new DateTime('today');
            $fechaIngresada = new DateTime($datos['fecha_ingreso']);
            if ($fechaIngresada > $fechaActual) {
                $errores[] = "Fecha de ingreso: No puede ser una fecha posterior a hoy o  anterior.";
            }
        } catch (Exception $e) {
            $errores[] = "Fecha de ingreso: Formato de fecha no válido.";
        }
    }

    
    //El estado es obligatorio
    if (!isset($datos['estado'])) {
        $errores[] = "El estado es obligatorio.";
    }else{
        $estado = $datos['estado'];
        $datos['estado'] = (int)$estado;
    }



    if (count($errores) > 0) {
        // se muestra errores de que campos no se llenaron
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;

        header("Location: ../views/editar_producto.php");
        exit;

    } else {
        if (count($errores) > 0) {
        // se muestra errores de que campos no se llenaron
        $_SESSION['errores'] = $errores;
        $_SESSION['old']     = $datos;

        header("Location: ../views/editar_producto.php");
        exit;
        }else{
            require_once __DIR__ . '/../models/Productos.php';
            $advert = Productos::ActualizarProducto($datos, $id);

            if (is_array($advert) && count($advert) > 0) {
                if ($advert[0] === "Error ID") {
                    $_SESSION['errores'] = ["El id de categoría (ID: " . htmlspecialchars((string)$datos['id_categoria']) . ") o el id de proveedor (ID: " . htmlspecialchars((string)$datos['id_proveedor']) . ") no se encontraron."];
                } else if($advert[0] === "Error al aguardar") {
                    $_SESSION['errores'] = ["Error al guardar en la base de datos: " . $advert[1]];
                }
                $_SESSION['old'] = $datos;

                header("Location: ../views/editar_producto.php");
                exit;
            } else {
                // Éxito: redirige a la lista de productos
                unset($_SESSION['imagen_producto_pendiente_editar'][$id]);
                $_SESSION['exito_producto'] = 'Producto actualizado con éxito.';
                header('Location: ../views/inventario.php');
                exit;
            }
        }


    }
}