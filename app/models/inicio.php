<?php
    require_once __DIR__ . '/conexion_db.php';
    require_once __DIR__ . '/Productos.php';
    require_once __DIR__ . '/PagosAdmin.php';

    class inicio
    {
        public static function cantidadCitas($fecha)
        {
            try
            {
                $query = 'SELECT COUNT(id_cita) AS citas FROM citas WHERE DATE(fecha) = ?';
                $db = ConexionDB::obtenerConexion();
                $stml = $db->prepare($query);
                $stml->execute([$fecha]);
                return $stml->fetchAll();
            } 
            catch (Exception $e)
            {
                return 0;
            }
        }

        public static function cantidadCitasPorCobrar()
        {
            try
            {
                $n = count(PagosAdmin::citasPorCobrar(ConexionDB::obtenerConexion()));
                return [['numCitasPagos' => $n]];
            }
            catch (Exception $e)
            {
                return [['numCitasPagos' => 0]];
            }
        }

        public static function cantidaDeMascotas()
        {
            try
            {
                $query = 'SELECT COUNT(id_mascota) AS numMascotas FROM mascotas WHERE esta_activo = "1"';
                $db = ConexionDB::obtenerConexion();
                $stml = $db->prepare($query);
                $stml->execute();
                return $stml->fetchAll();
            }
            catch (Exception $e)
            {
                return [['numMascotas' => 0]];
            }
        }

        public static function cantidadProductosStockBajo()
        {
            try
            {
                $productos = Productos::obtenerDatosProductosActivos();
                $n = count(array_filter($productos, fn($p) => (int)$p['existencia'] <= (int)$p['existencia_minima']));
                return [['productoStockBajo' => $n]];
            }
            catch (Exception $e)
            {
                return [['productoStockBajo' => 0, 0 => 0]];
            }
        }

        public static function citasDeHoy($fecha)
        {
            try
            {
                $query = "SELECT citas.fecha, citas.observacion, citas.estado, clientes.nombre
                    FROM citas, clientes WHERE fecha = ? AND citas.cliente = clientes.id_cliente";
                $db = ConexionDB::obtenerConexion();
                $stml = $db->prepare($query);
                $stml->execute([$fecha]);
                return $stml->fetchAll();
            }
            catch (Exception $e)
            {
                return [];
            }
        }
    }
?>