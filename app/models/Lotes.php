<?php

if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}

Class Lotes
{
    public static function obtenerProductosActivosConProveedor(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $sql = "SELECT p.id_producto, p.codigo, p.nombre,
                           COALESCE(
                               NULLIF(TRIM(pr.nombre_comercial), ''),
                               NULLIF(TRIM(pr.razon_social), ''),
                               'Sin proveedor asignado'
                           ) AS proveedor
                    FROM productos AS p
                    LEFT JOIN proveedores AS pr ON pr.id_proveedor = p.id_proveedor
                    WHERE p.estado = 1
                    ORDER BY p.id_producto DESC";

            $resultado = $conexion->query($sql);
            return $resultado ? ($resultado->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (Exception $e) {
            error_log("Error en obtenerProductosActivosConProveedor: " . $e->getMessage());
            return [];
        }
    }

    public static function obtenerLotes(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $sql = "SELECT lp.id_producto, p.nombre AS nombre_producto,
                           COALESCE(NULLIF(pr.nombre_comercial, ''), pr.razon_social) AS proveedor,
                           lp.lote, lp.fecha_caducidad, lp.precio_compra, lp.ubicacion, lp.cantidad
                    FROM lote_productos AS lp
                    INNER JOIN productos AS p ON p.id_producto = lp.id_producto
                    LEFT JOIN proveedores AS pr ON pr.id_proveedor = p.id_proveedor
                    ORDER BY lp.id_producto DESC";

            $resultado = $conexion->query($sql);
            if (!$resultado) {
                return [];
            }

            return $resultado->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Error en obtenerLotes: " . $e->getMessage());
            return [];
        }
    }

    public static function existeLote(string $lote): bool {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare(
            "SELECT 1 FROM lote_productos WHERE lote = :lote LIMIT 1"
        );
        $stmt->execute([':lote' => $lote]);

        return $stmt->fetchColumn() !== false;
    }

    public static function eliminarLote(int $idProducto, string $lote): bool {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare(
            "DELETE FROM lote_productos
             WHERE id_producto = :id_producto AND lote = :lote"
        );
        $stmt->execute([
            ':id_producto' => $idProducto,
            ':lote' => $lote,
        ]);

        return $stmt->rowCount() === 1;
    }

    public static function registrarLote(array $datos, int $idEmpleado): bool {
        $conexion = ConexionDB::obtenerConexion();
        if ($idEmpleado < 1) {
            throw new InvalidArgumentException('Se requiere un empleado responsable para registrar el movimiento.');
        }

        try {
            $conexion->beginTransaction();

            $producto = $conexion->prepare(
                "SELECT id_producto FROM productos
                 WHERE id_producto = ? AND estado = 1
                 FOR UPDATE"
            );
            $producto->execute([(int) $datos['id_producto']]);
            if ($producto->fetchColumn() === false) {
                $conexion->rollBack();
                return false;
            }

            $existencia = $conexion->prepare(
                "SELECT COALESCE(SUM(cantidad), 0)
                 FROM lote_productos
                 WHERE id_producto = ?"
            );
            $existencia->execute([(int) $datos['id_producto']]);
            $existenciaAnterior = (int) $existencia->fetchColumn();

            $stmt = $conexion->prepare(
                "INSERT INTO lote_productos (
                    id_producto, lote, fecha_caducidad, precio_compra, ubicacion, cantidad
                 ) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                (int) $datos['id_producto'],
                $datos['lote'],
                $datos['fecha_caducidad'],
                (string) $datos['precio_compra'],
                $datos['ubicacion'],
                (int) $datos['cantidad'],
            ]);

            $existencia->execute([(int) $datos['id_producto']]);
            $existenciaPosterior = (int) $existencia->fetchColumn();

            $movimiento = $conexion->prepare(
                "INSERT INTO movimientos_inventario (
                    producto, fecha, tipo_movimiento, cantidad,
                    existencia_anterior, existencia_posterior, motivo,
                    empleado_responsable, numero_factura, observaciones
                 ) VALUES (?, CURDATE(), 'entrada', ?, ?, ?, 'Registro de lote', ?, ?, ?)"
            );
            $movimiento->execute([
                (int) $datos['id_producto'],
                (int) $datos['cantidad'],
                $existenciaAnterior,
                $existenciaPosterior,
                $idEmpleado,
                'LOTE-' . $datos['lote'],
                'Entrada por registro directo del lote ' . $datos['lote'],
            ]);

            $conexion->commit();
            return true;
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            throw $e;
        }
    }

    public static function generarSiguienteLote(?PDO $conexion = null): string 
        {
            $conexion = $conexion ?? ConexionDB::obtenerConexion();
        
            $anioActual = date('Y');
            $prefijo = "L-" . $anioActual . "-";
        
            // Ordenar numéricamente por el último segmento después del guion
            $sql = "SELECT lote 
                    FROM lote_productos 
                    WHERE lote LIKE :prefijo 
                    ORDER BY CAST(SUBSTRING_INDEX(lote, '-', -1) AS UNSIGNED) DESC 
                    LIMIT 1";
                    
            $stmt = $conexion->prepare($sql);
            $stmt->execute([':prefijo' => $prefijo . '%']);
            $ultimoLote = $stmt->fetchColumn();
        
            if ($ultimoLote) {
                $partes = explode('-', $ultimoLote);
                $numeroActual = (int) end($partes);
                $siguienteNumero = $numeroActual + 1;
            } else {
                $siguienteNumero = 1;
            }
        
            // Mantiene 4 dígitos (0001, 0002, 0003, 0004...)
            $consecutivoFormateado = str_pad((string) $siguienteNumero, 4, '0', STR_PAD_LEFT);
        
            return $prefijo . $consecutivoFormateado;
        }
}