<?php
require_once __DIR__ . '/conexion_db.php';

class MascotaCliente
{
    // Vacunas de la mascota (las que pone el empleado y las que aplica el veterinario)
    public static function vacunas(int $idMascota): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $consulta = $db->prepare(
                "SELECT lv.nombre, v.fecha_aplicacion, v.fecha_proxima
                 FROM vacunas v
                 JOIN lista_vacunas lv ON lv.id = v.vacuna_puesta
                 WHERE v.id_mascota = ?
                 ORDER BY v.fecha_aplicacion DESC, lv.nombre ASC"
            );
            $consulta->execute([$idMascota]);
            return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log('Error en MascotaCliente::vacunas: ' . $e->getMessage());
            return [];
        }
    }
}
