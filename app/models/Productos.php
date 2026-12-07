<?php
/*codigo aqui*/
if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}

function IDproducto(PDO $conexion): int {
    try {
        // Consultamos el ID máximo actual y le sumamos 1
        $stmt = $conexion->query("SELECT COALESCE(MAX(id_producto), 0) + 1 FROM productos");
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 1;
    }
}

function existeCodigoProducto(string $codigo): bool {
    $conexion = ConexionDB::obtenerConexion();
    $consulta = $conexion->prepare(
        "SELECT 1 FROM productos WHERE LOWER(codigo) = LOWER(?) LIMIT 1"
    );
    $consulta->execute([$codigo]);

    return $consulta->fetchColumn() !== false;
}


function insertarProducto(array $datos) {
    try {
        $conexion = ConexionDB::obtenerConexion();
    } catch (Exception $e) {
        error_log("Error al conectar para insertar producto: " . $e->getMessage());
        return ["Error al aguardar", "No fue posible conectar con la base de datos."];
    }

    try {
        $id = IDproducto($conexion);

        $insertProd = "INSERT INTO productos (
            id_producto, codigo, nombre, id_categoria, id_proveedor, descripcion, contenido,
            unidad_medida, precio_venta, existencia_minima, existencia_maxima, fecha_ingreso, imagen, estado
        ) VALUES (
            :id_producto, :codigo, :nombre, :id_categoria, :id_proveedor, :descripcion, :contenido,
            :unidad_medida, :precio_venta, :existencia_minima, :existencia_maxima, :fecha_ingreso, :imagen, :estado
        )";

        $stmtProd = $conexion->prepare($insertProd);
        $stmtProd->bindParam(":id_producto",      $id,                         PDO::PARAM_INT);
        $stmtProd->bindParam(":codigo",           $datos['codigo'],            PDO::PARAM_STR);
        $stmtProd->bindParam(":nombre",           $datos['nombre'],            PDO::PARAM_STR);
        $stmtProd->bindParam(":id_categoria",     $datos['id_categoria'],      PDO::PARAM_INT);
        $stmtProd->bindParam(":id_proveedor",     $datos['id_proveedor'],      PDO::PARAM_INT);
        $stmtProd->bindParam(":descripcion",      $datos['descripcion'],       PDO::PARAM_STR);
        $stmtProd->bindParam(":contenido",        $datos['contenido'],         PDO::PARAM_STR);
        $stmtProd->bindParam(":unidad_medida",    $datos['unidad_medida'],     PDO::PARAM_STR);
        $stmtProd->bindParam(":precio_venta",     $datos['precio_venta'],      PDO::PARAM_STR);
        $stmtProd->bindParam(":existencia_minima",$datos['existencia_minima'], PDO::PARAM_INT);
        $stmtProd->bindParam(":existencia_maxima",$datos['existencia_maxima'], PDO::PARAM_INT);
        $stmtProd->bindParam(":fecha_ingreso",    $datos['fecha_ingreso'],     PDO::PARAM_STR);
        $stmtProd->bindParam(":imagen",           $datos['imagen'],            PDO::PARAM_STR);
        $stmtProd->bindParam(":estado",           $datos['estado'],            PDO::PARAM_INT);
        $stmtProd->execute();
    }catch(PDOException $e){
        if (isset($e->errorInfo[1]) && $e->errorInfo[1] === 1452) {
            return ["Error ID"];
        } else {
            error_log("Error al insertar producto: " . $e->getMessage());
            return ["Error al aguardar", "No fue posible guardar el producto."];
        }
    }
}


// Funcion para obtener todos los productos
function obtenerDatosProductos(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT p.id_producto, p.codigo, p.nombre, p.id_categoria, p.id_proveedor,
                       p.descripcion, p.contenido, p.unidad_medida, p.precio_venta,
                       COALESCE(l.existencia, 0) AS existencia,
                       p.existencia_minima, p.existencia_maxima, p.fecha_ingreso, p.imagen, p.estado
                FROM productos AS p
                LEFT JOIN (
                    SELECT id_producto, SUM(cantidad) AS existencia
                    FROM lote_productos
                    WHERE fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE()
                    GROUP BY id_producto
                ) AS l ON l.id_producto = p.id_producto
                ORDER BY p.id_producto DESC";

        $resultado = $conexion->query($sql);
        if (!$resultado) {
            return [];
        }

        return $resultado->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Error en obtenerDatosProductos: " . $e->getMessage());
        return [];
    }
}

// Condicion SQL: el ultimo pedido del producto sigue pendiente (no entregado, cancelado ni pagado).
// Mientras este pendiente no se puede hacer otra orden de compra de ese producto.
function sqlPedidoPendiente(string $alias = 'p'): string {
    return "COALESCE((
                           SELECT LOWER(TRIM(COALESCE(o.estado, '')))
                           FROM detalle_orden_compra AS d
                           INNER JOIN orden_compra AS o ON o.clave_compra = d.clave_compra
                           WHERE d.id_producto = {$alias}.id_producto
                           ORDER BY o.clave_compra DESC
                           LIMIT 1
                       ), 'cancelado') NOT IN ('entregado', 'cancelado', 'pagado')";
}

// true si el producto ya tiene una orden de compra pendiente
function productoTienePedidoPendiente(int $id_producto): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $consulta = $conexion -> prepare("SELECT " . sqlPedidoPendiente('p') . " FROM productos AS p WHERE p.id_producto = ?");
        $consulta -> execute([$id_producto]);
        return (bool) $consulta -> fetchColumn();
    } catch (Exception $error) {
        error_log("Error al revisar pedidos pendientes del producto " . $error -> getMessage());
        return false;
    }
}

// Funcion para obtener todos los productos ctivos
function obtenerDatosProductosActivos(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT p.id_producto, p.codigo, p.nombre, p.id_categoria, p.id_proveedor,
                       p.descripcion, p.contenido, p.unidad_medida, p.precio_venta,
                       COALESCE((
                           SELECT MAX(lp.precio_compra)
                           FROM lote_productos AS lp
                           WHERE lp.id_producto = p.id_producto
                       ), 0) AS precio_compra,
                       COALESCE(l.existencia, 0) AS existencia,
                       " . sqlPedidoPendiente('p') . " AS tiene_pedido_bloqueante,
                       p.existencia_minima, p.existencia_maxima, p.fecha_ingreso, p.imagen, p.estado
                FROM productos AS p
                LEFT JOIN (
                    SELECT id_producto, SUM(cantidad) AS existencia
                    FROM lote_productos
                    WHERE fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE()
                    GROUP BY id_producto
                ) AS l ON l.id_producto = p.id_producto
                WHERE p.estado = 1
                ORDER BY p.id_producto DESC";

        $resultado = $conexion->query($sql);
        if (!$resultado) {
            return [];
        }

        return $resultado->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Error en obtenerDatosProductos: " . $e->getMessage());
        return [];
    }
}

//Obtenemos la imagen
function obtenerImagen($id) {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT  imagen
                FROM productos
                WHERE id_producto = ?";

        $resultado = $conexion->prepare($sql);
        $resultado->execute([$id]);
        
        $imagen = $resultado->fetchColumn();
        
        return $imagen !== false ? $imagen : null;
        
    } catch (Exception $e) {
        error_log("Error en obtenerImagen: " . $e->getMessage());
        return null;
    }
}


// Funcion para obtener todos los productos inactivos
function obtenerDatosProductosInactivos(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT p.id_producto, p.codigo, p.nombre, p.id_categoria, p.id_proveedor,
                       p.descripcion, p.contenido, p.unidad_medida, p.precio_venta,
                       COALESCE(l.existencia, 0) AS existencia,
                       p.existencia_minima, p.existencia_maxima, p.fecha_ingreso, p.imagen, p.estado
                FROM productos AS p
                LEFT JOIN (
                    SELECT id_producto, SUM(cantidad) AS existencia
                    FROM lote_productos
                    WHERE fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE()
                    GROUP BY id_producto
                ) AS l ON l.id_producto = p.id_producto
                WHERE p.estado = 0
                ORDER BY p.id_producto DESC";

        $resultado = $conexion->query($sql);
        if (!$resultado) {
            return [];
        }

        return $resultado->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Error en obtenerDatosProductos: " . $e->getMessage());
        return [];
    }
}

function obtenerProductoPorId(int $id): ?array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT * FROM productos WHERE id_producto = ?";
        $consulta = $conexion->prepare($sql);
        $consulta->execute([$id]);
        $producto = $consulta->fetch(PDO::FETCH_ASSOC);

        return $producto ?: null;
    } catch (Exception $e) {
        error_log("Error en obtenerMascotaPorId: " . $e->getMessage());
        return null;
    }
}

function obtenerProductoPorIdNew(int $id): ?array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT p.*, COALESCE(l.existencia, 0) AS existencia
            FROM productos AS p
            LEFT JOIN (
                SELECT id_producto, SUM(cantidad) AS existencia
                FROM lote_productos
                WHERE fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE()
                GROUP BY id_producto
            ) AS l ON l.id_producto = p.id_producto
            WHERE p.id_producto = ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id]);
        $producto = $consulta -> fetch(PDO::FETCH_ASSOC);

        return $producto ?: null;

    } catch (Exception $error) {
        error_log("Error en obtenerMascotaPorIdNew: " . $error -> getMessage());
        return null;
    }
}

function obtenerNombreProveedor(int $id): ?string {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT nombre_comercial 
            FROM proveedores 
            WHERE id_proveedor = ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id]);
        $nombre = $consulta -> fetchColumn();

        return $nombre !== false ? $nombre : null;
    } catch (Exception $error) {
        error_log("Error al obtener el nombre del proveedor: " . $error -> getMessage());
        return null;
    }
}

function obtenerCorreoProveedor(int $id): ?string {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT correo
            FROM proveedores
            WHERE id_proveedor = ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id]);

        $correo = $consulta -> fetchColumn();

        return $correo !== false ? $correo : null;

    } catch (Exception $error) {
        error_log("Error al obtener el correo del proveedor " . $error -> getMessage());
        return null;
    }
}

function obtenerProductosPorProveedor(int $id_proveedor): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT p.id_producto, p.codigo, p.nombre,
                   COALESCE(l.existencia, 0) AS existencia, p.imagen
            FROM productos AS p
            LEFT JOIN (
                SELECT id_producto, SUM(cantidad) AS existencia
                FROM lote_productos
                WHERE fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE()
                GROUP BY id_producto
            ) AS l ON l.id_producto = p.id_producto
            WHERE p.id_proveedor = ? AND p.estado = 1
              AND NOT " . sqlPedidoPendiente('p') . "
            ORDER BY p.nombre
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_proveedor]);

        return $consulta -> fetchAll(PDO::FETCH_ASSOC) ? : [];

    } catch (Exception $error) {
        error_log("Error al obtener los productos del proveedor " . $error -> getMessage());
        return [];
    }
}

function obtenerTiempoEntregaProveedor(int $id): int {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT tiempo_entrega 
            FROM proveedores
            WHERE id_proveedor = ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id]);

        $dias = $consulta -> fetchColumn();

        return $dias !== false ? (int) $dias : 0;
    } catch (Exception $error) {
        error_log("Error al obtener los días de entrega " . $error -> getMessage());
        return 0;
    }
}

function obtenerPrecioCompra(int $id_producto): float {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT MAX(precio_compra) 
            FROM lote_productos 
            WHERE id_producto = ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_producto]);
        $precio = $consulta -> fetchColumn();

        return $precio !== false && $precio !== null ? (float) $precio : 0.0;
    } catch (Exception $error) {
        error_log("Error al obtener el precio " . $error->getMessage());
        return 0.0;
    }
}

function obtenerExistenciaMinima(int $id_proveedor): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT p.id_producto, p.nombre, p.codigo,
                   COALESCE(l.existencia, 0) AS existencia,
                   p.existencia_minima, p.unidad_medida
            FROM productos AS p
            LEFT JOIN (
                SELECT id_producto, SUM(cantidad) AS existencia
                FROM lote_productos
                WHERE fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE()
                GROUP BY id_producto
            ) AS l ON l.id_producto = p.id_producto
            WHERE p.id_proveedor = ?
              AND COALESCE(l.existencia, 0) <= p.existencia_minima
              AND p.estado = 1
              AND NOT " . sqlPedidoPendiente('p') . "
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_proveedor]);

        $resultado = $consulta -> fetchAll(PDO::FETCH_ASSOC);

        if ($resultado) {
            return $resultado;
        } else {
            return [];
        }

    } catch (Exception $error) {
        error_log("Error al obtener la existencia mínima de un producto: " . $error -> getMessage());
        return [];
    }
}

function ActualizarProducto(array $datos, $id){
    try{
        $conexion = ConexionDB::obtenerConexion();
        $updateProd = "UPDATE productos SET 
            codigo = :codigo,
            nombre = :nombre,
            id_categoria = :id_categoria,
            id_proveedor = :id_proveedor,
            descripcion = :descripcion,
            contenido = :contenido,
            unidad_medida = :unidad_medida,
            precio_venta = :precio_venta,
            existencia_minima = :existencia_minima,
            existencia_maxima = :existencia_maxima,
            fecha_ingreso = :fecha_ingreso,
            imagen = :imagen,
            estado = :estado
            WHERE id_producto = :id_producto";

        $stmtProd = $conexion->prepare($updateProd);
        $stmtProd->bindParam(":codigo",            $datos['codigo'],            PDO::PARAM_STR);
        $stmtProd->bindParam(":nombre",            $datos['nombre'],            PDO::PARAM_STR);
        $stmtProd->bindParam(":id_categoria",      $datos['id_categoria'],      PDO::PARAM_INT);
        $stmtProd->bindParam(":id_proveedor",      $datos['id_proveedor'],      PDO::PARAM_INT);
        $stmtProd->bindParam(":descripcion",       $datos['descripcion'],      PDO::PARAM_STR);
        $stmtProd->bindParam(":contenido",         $datos['contenido'],       PDO::PARAM_STR);
        $stmtProd->bindParam(":unidad_medida",     $datos['unidad_medida'],    PDO::PARAM_STR);
        $stmtProd->bindParam(":precio_venta",      $datos['precio_venta'],     PDO::PARAM_STR);
        $stmtProd->bindParam(":existencia_minima", $datos['existencia_minima'], PDO::PARAM_INT);
        $stmtProd->bindParam(":existencia_maxima", $datos['existencia_maxima'], PDO::PARAM_INT);
        $stmtProd->bindParam(":fecha_ingreso",     $datos['fecha_ingreso'],     PDO::PARAM_STR);
        $stmtProd->bindParam(":imagen",            $datos['imagen'],            PDO::PARAM_STR);
        $stmtProd->bindParam(":estado",            $datos['estado'],            PDO::PARAM_INT);
        $stmtProd->bindParam(":id_producto",       $id,                         PDO::PARAM_INT);

        // Ejecutar la consulta
        $stmtProd->execute();
    }catch(PDOException $e){
        if (isset($e->errorInfo[1]) && $e->errorInfo[1] === 1452) {
            return ["Error ID"];
        } else {
            return["Error al aguardar",htmlspecialchars($e->getMessage())];
        }
    }
    }

function eliminar_producto(int $id): bool
{
    $db = null;
    try {
        $db = ConexionDB::obtenerConexion();
        $db->beginTransaction();

        $producto = $db->prepare(
            "SELECT id_producto
             FROM productos
             WHERE id_producto = ?
             FOR UPDATE"
        );
        $producto->execute([$id]);
        if ($producto->fetchColumn() === false) {
            $db->rollBack();
            return false;
        }

        $consultaExistencia = $db->prepare(
            "SELECT COALESCE(SUM(cantidad), 0)
             FROM lote_productos
             WHERE id_producto = ?"
        );
        $consultaExistencia->execute([$id]);
        if ((int) $consultaExistencia->fetchColumn() !== 0) {
            throw new DomainException(
                'No puedes eliminar este producto porque todavía tiene existencias. Primero deja sus lotes en 0.'
            );
        }

        $stmt = $db->prepare(
            "UPDATE productos
             SET estado = 0
             WHERE id_producto = ?"
        );
        $stmt->execute([$id]);
        $db->commit();
        return true;
    } catch (DomainException $e) {
        if ($db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Error al eliminar producto: ' . $e->getMessage());
        return false;
    }
}

class Productos {
    public static function existeCodigo(string $codigo): bool {
        return existeCodigoProducto($codigo);
    }

    public static function existeCodigoProductoActualizar(string $codigo, int $id_producto): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta = $conexion->prepare(
                "SELECT 1 FROM productos WHERE LOWER(codigo) = LOWER(?) AND id_producto != ? LIMIT 1"
            );
            $consulta->execute([$codigo, $id_producto]);

            return $consulta->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Error al verificar el código del producto: " . $e->getMessage());
            return false;
        }
    }

    public static function insertarProducto(array $datos){
        return insertarProducto($datos);
    }

    public static function obtenerDatosProductos(): array {
        return obtenerDatosProductos();
    }

    public static function obtenerDatosProductosActivos(): array {
        return obtenerDatosProductosActivos();
    }

    public static function obtenerDatosProductosInactivos(): array {
        return obtenerDatosProductosInactivos();
    }

    public static function obtenerProductoPorId(int $id): ?array{
        return obtenerProductoPorId($id);
    }

    public static function obtenerNombreProveedor(int $id): ?string {
        return obtenerNombreProveedor($id);
    }

    public static function obtenerCorreoProveedor(int $id): ?string {
        return obtenerCorreoProveedor($id);
    }

    public static function obtenerProductosPorProveedor(int $id_proveedor): array {
        return obtenerProductosPorProveedor($id_proveedor);
    }

    public static function obtenerTiempoEntregaProveedor(int $id): int {
        return obtenerTiempoEntregaProveedor($id);
    }

    public static function obtenerExistenciaMinima(int $id_proveedor) : array {
        return obtenerExistenciaMinima($id_proveedor);
    }

    public static function tienePedidoPendiente(int $id_producto): bool {
        return productoTienePedidoPendiente($id_producto);
    }

    public static function obtenerPrecioCompra(int $id_producto): float {
        return obtenerPrecioCompra($id_producto);
    }

    public static function ActualizarProducto(array $datos, $id){
        return ActualizarProducto($datos, $id);
    }

    public static function obtenerimagen(int $id){
        return obtenerImagen($id);
    }

    public static function eliminar_producto(int $id){
       return eliminar_producto($id);
    }

    //catalogo para el cliente (solo lectura). La existencia sale de la suma de los lotes
    //la tabla productos no tiene columna "existencia"
    public static function obtenerCatalogoCliente(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $sql = "SELECT p.id_producto, p.nombre, p.descripcion, p.precio_venta, p.imagen,
                           COALESCE(SUM(l.cantidad), 0) AS existencia
                    FROM productos p
                    LEFT JOIN lote_productos l ON l.id_producto = p.id_producto
                    WHERE p.estado = 1
                    GROUP BY p.id_producto, p.nombre, p.descripcion, p.precio_venta, p.imagen
                    ORDER BY p.nombre";
            return $conexion->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Error en obtenerCatalogoCliente: " . $e->getMessage());
            return [];
        }
    }
}

if (!class_exists('Productos', false)) {
    class_alias('Productos', 'Productos');
}
?>
