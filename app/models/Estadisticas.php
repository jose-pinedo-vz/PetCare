<?php
declare(strict_types=1);

require_once __DIR__ . '/conexion_db.php';

final class Estadisticas
{
    public static function obtenerResumen(PDO $db): array
    {
        $columnaEstadoCita = self::columnaExiste($db, 'citas', 'estado_cita') ? 'estado_cita' : 'estado';
        $estadoCita = "LOWER(TRIM(c.$columnaEstadoCita))";

        $stmt = $db->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN $estadoCita = 'atendida' THEN 1 ELSE 0 END), 0) AS atendidas
             FROM citas c"
        );
        $resumenCitas = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $sqlServicios = "SELECT s.id_servicio, s.nombre,
                                COUNT(c.id_cita) AS solicitadas,
                                COALESCE(SUM(CASE WHEN $estadoCita = 'atendida' THEN 1 ELSE 0 END), 0) AS atendidas,
                                COALESCE(SUM(CASE WHEN $estadoCita IN ('cancelada', 'cancelado') THEN 1 ELSE 0 END), 0) AS canceladas
                         FROM servicios s
                         LEFT JOIN citas c ON c.servicio = s.id_servicio
                         GROUP BY s.id_servicio, s.nombre";
        $stmt = $db->query($sqlServicios . ' ORDER BY solicitadas DESC, s.nombre ASC LIMIT 5');
        $serviciosMasSolicitados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = $db->query($sqlServicios . ' ORDER BY solicitadas ASC, s.nombre ASC LIMIT 5');
        $serviciosMenosSolicitados = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $ingresosDisponibles = self::tablaExiste($db, 'pagos_cita');
        $ingresosAviso = '';
        $ingresosPorServicio = [];
        if ($ingresosDisponibles) {
            $tieneDevoluciones = self::columnaExiste($db, 'pagos_cita', 'devuelto');
            $filtroDevoluciones = $tieneDevoluciones ? ' AND p.devuelto = 0' : '';
            if (!$tieneDevoluciones) {
                $ingresosAviso = 'La tabla de pagos no registra devoluciones; estos importes no las descuentan.';
            }
            $stmt = $db->query(
                "SELECT s.nombre, COALESCE(SUM(p.monto), 0) AS ingresos
                 FROM servicios s
                 LEFT JOIN citas c ON c.servicio = s.id_servicio
                 LEFT JOIN pagos_cita p ON p.id_cita = c.id_cita$filtroDevoluciones
                 GROUP BY s.id_servicio, s.nombre
                 ORDER BY ingresos DESC, s.nombre ASC
                 LIMIT 5"
            );
            $ingresosPorServicio = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $ingresosAviso = 'No se encontró el registro de pagos de citas en esta base de datos.';
        }

        $stmt = $db->query(
            "SELECT COUNT(*) FROM mascotas
             WHERE esta_activo = 1 AND id_cliente IS NOT NULL"
        );
        $totalMascotas = (int)$stmt->fetchColumn();

        $stmt = $db->query(
            "SELECT especie, COUNT(*) AS mascotas, COUNT(DISTINCT id_cliente) AS clientes
             FROM mascotas
             WHERE esta_activo = 1 AND id_cliente IS NOT NULL
             GROUP BY especie
             ORDER BY mascotas DESC, especie ASC
             LIMIT 8"
        );
        $especiesMascotas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->query(
            "SELECT especie,
                    COALESCE(NULLIF(TRIM(raza), ''), 'Sin especificar') AS raza,
                    COUNT(*) AS mascotas
             FROM mascotas
             WHERE esta_activo = 1 AND id_cliente IS NOT NULL
             GROUP BY especie, COALESCE(NULLIF(TRIM(raza), ''), 'Sin especificar')
             ORDER BY mascotas DESC, especie ASC, raza ASC
             LIMIT 8"
        );
        $razasMascotas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->query(
            "SELECT rango, COUNT(*) AS clientes
             FROM (
                 SELECT CASE
                            WHEN COUNT(m.id_mascota) = 0 THEN '0 mascotas'
                            WHEN COUNT(m.id_mascota) = 1 THEN '1 mascota'
                            WHEN COUNT(m.id_mascota) = 2 THEN '2 mascotas'
                            ELSE '3 o más mascotas'
                        END AS rango
                 FROM clientes c
                 LEFT JOIN mascotas m
                    ON m.id_cliente = c.id_cliente AND m.esta_activo = 1
                 WHERE c.esta_activo = 1 AND c.id_cliente <> 11
                 GROUP BY c.id_cliente
             ) AS clientes_por_mascotas
             GROUP BY rango
             ORDER BY CASE rango
                          WHEN '0 mascotas' THEN 0
                          WHEN '1 mascota' THEN 1
                          WHEN '2 mascotas' THEN 2
                          ELSE 3
                      END"
        );
        $mascotasPorCliente = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'citas' => [
                'total' => (int)($resumenCitas['total'] ?? 0),
                'atendidas' => (int)($resumenCitas['atendidas'] ?? 0),
            ],
            'servicios_mas_solicitados' => $serviciosMasSolicitados,
            'servicios_menos_solicitados' => $serviciosMenosSolicitados,
            'ingresos_disponibles' => $ingresosDisponibles,
            'ingresos_aviso' => $ingresosAviso,
            'ingresos_por_servicio' => $ingresosPorServicio,
            'total_mascotas' => $totalMascotas,
            'especies_mascotas' => $especiesMascotas,
            'razas_mascotas' => $razasMascotas,
            'mascotas_por_cliente' => $mascotasPorCliente,
        ];
    }

    private static function tablaExiste(PDO $db, string $tabla): bool
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $stmt->execute([$tabla]);

        return (int)$stmt->fetchColumn() > 0;
    }

    private static function columnaExiste(PDO $db, string $tabla, string $columna): bool
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
        );
        $stmt->execute([$tabla, $columna]);

        return (int)$stmt->fetchColumn() > 0;
    }
}
