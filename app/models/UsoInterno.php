<?php
require_once __DIR__ . '/conexion_db.php';

// Productos que la veterinaria saca del inventario para su propio uso
class UsoInterno
{
    // Juguetes y accesorios con existencia, para regalar en el corte de pelo
    public static function cortesias(): array
    {
        try {
            return ConexionDB::obtenerConexion()->query(
                "SELECT p.id_producto, p.nombre, SUM(l.cantidad) AS existencia
                 FROM productos p
                 JOIN categoria_productos c ON c.id_categoria = p.id_categoria
                 JOIN lote_productos l ON l.id_producto = p.id_producto
                   AND l.cantidad > 0 AND (l.fecha_caducidad IS NULL OR l.fecha_caducidad >= CURDATE())
                 WHERE p.estado = 1 AND (c.nombre LIKE '%juguete%' OR c.nombre LIKE '%accesorio%')
                 GROUP BY p.id_producto, p.nombre
                 HAVING existencia > 0
                 ORDER BY p.nombre"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Cortesias: ' . $e->getMessage());
            return [];
        }
    }

    // Descuenta piezas de los lotes (primero el que caduca antes) y registra la salida
    public static function extraer(int $idProducto, int $piezas, string $motivo, int $empleado): array
    {
        if ($piezas < 1) {
            return ['ok' => false, 'error' => 'Captura una cantidad mayor a cero.'];
        }
        $db = ConexionDB::obtenerConexion();
        try {
            $db->beginTransaction();
            $s = $db->prepare("SELECT nombre FROM productos WHERE id_producto = ? AND estado = 1");
            $s->execute([$idProducto]);
            $nombre = $s->fetchColumn();
            if ($nombre === false) {
                $db->rollBack();
                return ['ok' => false, 'error' => 'El producto ya no está disponible.'];
            }

            $s = $db->prepare(
                "SELECT lote, cantidad, precio_compra FROM lote_productos
                 WHERE id_producto = ? AND cantidad > 0
                   AND (fecha_caducidad IS NULL OR fecha_caducidad >= CURDATE())
                 ORDER BY fecha_caducidad IS NULL, fecha_caducidad ASC, lote ASC
                 FOR UPDATE"
            );
            $s->execute([$idProducto]);
            $lotes = $s->fetchAll(PDO::FETCH_ASSOC);
            $existencia = array_sum(array_map(fn($l) => (int)$l['cantidad'], $lotes));
            if ($existencia < $piezas) {
                $db->rollBack();
                return ['ok' => false, 'error' => 'Solo hay ' . $existencia . ' pieza(s) disponibles de ' . $nombre . '.'];
            }

            $desc = $db->prepare("UPDATE lote_productos SET cantidad = cantidad - ? WHERE id_producto = ? AND lote = ?");
            $faltan = $piezas;
            $costo = 0.0;
            $usados = [];
            foreach ($lotes as $l) {
                if ($faltan <= 0) {
                    break;
                }
                $tomar = min($faltan, (int)$l['cantidad']);
                $desc->execute([$tomar, $idProducto, $l['lote']]);
                // El costo es el precio de compra del lote
                $costo += $tomar * (float)$l['precio_compra'];
                $usados[] = $l['lote'] . ' (' . $tomar . ')';
                $faltan -= $tomar;
            }
            $costo = round($costo, 2);

            $obs = trim($motivo) . ' · Lote ' . implode(', ', $usados);
            $db->prepare(
                "INSERT INTO movimientos_inventario
                 (producto, fecha, tipo_movimiento, cantidad, existencia_anterior, existencia_posterior, motivo, empleado_responsable, numero_factura, observaciones, venta_origen)
                 VALUES (?, CURDATE(), 'salida', ?, ?, ?, 'Uso interno', ?, ?, ?, NULL)"
            )->execute([$idProducto, $piezas, $existencia, $existencia - $piezas, $empleado, 'Costo $' . number_format($costo, 2), $obs]);

            $db->commit();
            return ['ok' => true, 'nombre' => $nombre, 'costo' => $costo];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Uso interno: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo registrar la salida. Intenta de nuevo.'];
        }
    }
}
