<?php
require_once __DIR__ . '/conexion_db.php';
require_once __DIR__ . '/Productos.php';

class Hotel
{
    public static function existeMascota(int $id)
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT id_mascota  FROM mascotas WHERE id_mascota = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    // Fecha (Y-m-d) de la ultima desparasitacion de la mascota, o null si no tiene
    public static function ultimaDesparasitacion(int $idMascota): ?string
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT DATE(ultima_desparasitacion) FROM mascotas WHERE id_mascota = ?");
        $stmt->execute([$idMascota]);
        $fecha = $stmt->fetchColumn();
        return ($fecha === false || $fecha === null || $fecha === '' || $fecha === '0000-00-00') ? null : (string)$fecha;
    }

    public static function existeCliente(int $id)
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT id_cliente FROM clientes WHERE id_cliente = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public static function existeJaula(int $id)
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT id FROM jaula WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    // Reservacion abierta de la mascota que se empalma con esas fechas
    public static function existeReservaActiva(int $idCliente, int $idMascota, string $entrada, string $salida): bool
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare(
            "SELECT 1
             FROM hotel
             WHERE cliente = ?
               AND mascota = ?
               AND LOWER(TRIM(estado)) IN (
                   'por pagar',
                   'pagado',
                   'activo',
                   'pendiente de pago',
                   'pendiente cartilla',
                   'confirmada',
                   'en jaula'
               )
               AND ? < fecha_salida
               AND ? > fecha_entrada
             LIMIT 1"
        );
        $stmt->execute([$idCliente, $idMascota, $entrada, $salida]);
        return (bool) $stmt->fetchColumn();
    }

    public static function insertarHotel(array $datos)
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
        } catch (Exception $e) {
            error_log('Error al conectar para registrar una reservación de hotel: ' . $e->getMessage());
            return ["Error BD", htmlspecialchars($e->getMessage())];
        }

        $insertar = "INSERT INTO hotel (
            cliente, mascota, fecha_entrada, fecha_salida, num_noches,
            servicios_adicionales, precio_noche, anticipo, saldo, estado,
            id_jaula, alimentacion_habitual, cantidad_alimento,
            horario_alimentacion, medicamentos, horario_medicamentos,
            persona_recoge, telefono_emergencia, necesidades_especiales,
            observaciones
        ) VALUES (
            :cliente, :mascota, :fecha_entrada, :fecha_salida, :num_noches,
            :servicios_adicionales, :precio_noche, :anticipo, :saldo, :estado,
            :jaula, :alimentacion_habitual, :cantidad_alimento,
            :horario_alimentacion, :medicamentos, :horario_medicamentos,
            :persona_recoge, :telefono_emergencia, :necesidades_especiales,
            :observaciones
        )";

        try {
            $conexion->beginTransaction();

            $reservacionActiva = $conexion->prepare(
                "SELECT 1
                 FROM hotel
                 WHERE cliente = :cliente
                   AND mascota = :mascota
                   AND LOWER(TRIM(estado)) IN (
                       'por pagar',
                       'pagado',
                       'activo',
                       'pendiente de pago',
                       'pendiente cartilla',
                       'confirmada',
                       'en jaula'
                   )
                   AND :fecha_entrada < fecha_salida
                   AND :fecha_salida > fecha_entrada
                 LIMIT 1"
            );
            $reservacionActiva->execute([
                ':cliente' => (int) $datos['id_cliente'],
                ':mascota' => (int) $datos['id_mascota'],
                ':fecha_entrada' => $datos['fecha_entrada'],
                ':fecha_salida' => $datos['fecha_salida'],
            ]);
            if ($reservacionActiva->fetchColumn() !== false) {
                $conexion->rollBack();
                return ['error' => 'Esta mascota ya tiene una reservación en esas fechas.'];
            }

            // La jaula puede tener otras reservaciones: solo se rechaza si esta en
            // mantenimiento o si alguna estancia abierta se empalma con estas fechas
            $bloquearJaula = $conexion->prepare("SELECT LOWER(TRIM(estado)) FROM jaula WHERE id = ? FOR UPDATE");
            $bloquearJaula->execute([(int) $datos['id_jaula']]);
            $estadoJaula = $bloquearJaula->fetchColumn();

            // La jaula debe ser del tamaño de la mascota o mas grande
            $errorTamano = self::errorTamanoJaula($conexion, (int) $datos['id_mascota'], (int) $datos['id_jaula']);
            if ($errorTamano !== null) {
                $conexion->rollBack();
                return ['error' => $errorTamano];
            }

            // Una estancia vencida sin finalizar sigue ocupando la jaula
            $vencida = self::estanciaVencidaEnJaula($conexion, (int) $datos['id_jaula']);
            if ($vencida !== null) {
                $conexion->rollBack();
                return ['error' => 'La jaula tiene una estancia vencida sin finalizar (reservación ' . $vencida . '). Finalízala antes de volver a reservar esta jaula.'];
            }

            $empalme = $conexion->prepare("
                SELECT 1
                FROM hotel h
                WHERE h.id_jaula = :id_jaula
                    AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                    AND :fecha_entrada < h.fecha_salida
                    AND :fecha_salida > h.fecha_entrada
                LIMIT 1
            ");
            $empalme->execute([
                ':id_jaula' => (int) $datos['id_jaula'],
                ':fecha_entrada' => $datos['fecha_entrada'],
                ':fecha_salida' => $datos['fecha_salida'],
            ]);
            if (!in_array($estadoJaula, ['disponible', 'ocupado'], true) || $empalme->fetchColumn() !== false) {
                $conexion->rollBack();
                return ['error' => 'La jaula seleccionada ya no está disponible para esas fechas. Elige otra jaula.'];
            }

            $conexion->prepare("UPDATE jaula SET estado = 'ocupado' WHERE id = ?")
                ->execute([(int) $datos['id_jaula']]);

            $stmt = $conexion->prepare($insertar);
            // El formulario no cobra anticipo; una reservación nueva queda pendiente del total.
            $anticipo = '0.00';
            $estado = 'Por pagar';
            $stmt->bindParam(':cliente',                $datos['id_cliente'],            PDO::PARAM_INT);
            $stmt->bindParam(':mascota',                $datos['id_mascota'],            PDO::PARAM_INT);
            $stmt->bindParam(':fecha_entrada',          $datos['fecha_entrada'],         PDO::PARAM_STR);
            $stmt->bindParam(':fecha_salida',           $datos['fecha_salida'],          PDO::PARAM_STR);
            $stmt->bindParam(':num_noches',             $datos['num_noches'],            PDO::PARAM_INT);
            $stmt->bindParam(':servicios_adicionales',  $datos['servicios_adicionales'], PDO::PARAM_STR);
            $stmt->bindParam(':precio_noche',           $datos['precio_noche'],          PDO::PARAM_STR);
            $stmt->bindParam(':anticipo',               $anticipo,                       PDO::PARAM_STR);
            $stmt->bindParam(':saldo',                  $datos['saldo'],                 PDO::PARAM_STR);
            $stmt->bindParam(':estado',                 $estado,                         PDO::PARAM_STR);
            $stmt->bindParam(':jaula',                  $datos['id_jaula'],              PDO::PARAM_INT);
            $stmt->bindParam(':alimentacion_habitual',  $datos['alimentacion_habitual'], PDO::PARAM_STR);
            $stmt->bindParam(':cantidad_alimento',      $datos['cantidad_alimento'],     PDO::PARAM_STR);
            $stmt->bindParam(':horario_alimentacion',   $datos['horario_alimentacion'],  PDO::PARAM_STR);
            $stmt->bindParam(':medicamentos',           $datos['medicamentos'],          PDO::PARAM_STR);
            $stmt->bindParam(':horario_medicamentos',   $datos['horario_medicamentos'],  PDO::PARAM_STR);
            $stmt->bindParam(':persona_recoge',         $datos['persona_recoge'],        PDO::PARAM_STR);
            $stmt->bindParam(':telefono_emergencia',    $datos['telefono_emergencia'],   PDO::PARAM_STR);
            $stmt->bindParam(':necesidades_especiales', $datos['necesidades_especiales'],PDO::PARAM_STR);
            $stmt->bindParam(':observaciones',          $datos['observaciones'],         PDO::PARAM_STR);

            $stmt->execute();

            $conexion->commit();
        } catch (PDOException $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al guardar la reservación y ocupar su jaula: ' . $e->getMessage());
            return ["Error BD", htmlspecialchars($e->getMessage())];
        }
    }

    // Tamaño como numero: chico/pequeño 1, mediano 2, grande 3 (0 si no se sabe)
    private static function nivelTamano(?string $tamano): int
    {
        $t = strtr(mb_strtolower(trim((string) $tamano), 'UTF-8'), ['ñ' => 'n']);
        $niveles = ['chico' => 1, 'pequeno' => 1, 'mediano' => 2, 'grande' => 3];
        return $niveles[$t] ?? 0;
    }

    // Mensaje si la jaula es mas chica que la mascota (null si cabe)
    private static function errorTamanoJaula(PDO $conexion, int $idMascota, int $idJaula): ?string
    {
        $m = $conexion->prepare("SELECT tamanio FROM mascotas WHERE id_mascota = ?");
        $m->execute([$idMascota]);
        $j = $conexion->prepare("SELECT tamano FROM jaula WHERE id = ?");
        $j->execute([$idJaula]);
        $tamMascota = (string) $m->fetchColumn();
        $tamJaula = (string) $j->fetchColumn();
        $nivelMascota = self::nivelTamano($tamMascota);
        $nivelJaula = self::nivelTamano($tamJaula);
        if ($nivelMascota === 0 || $nivelJaula === 0 || $nivelJaula >= $nivelMascota) {
            return null;
        }
        return 'La jaula es de tamaño ' . mb_strtolower($tamJaula, 'UTF-8') . ' y la mascota es de tamaño ' . mb_strtolower($tamMascota, 'UTF-8')
            . '. Elige una jaula de su tamaño o más grande.';
    }

    // Id de una estancia abierta de la jaula cuya salida ya paso (null si no hay)
    private static function estanciaVencidaEnJaula(PDO $conexion, int $idJaula): ?int
    {
        $abiertos = "'" . implode("', '", self::ESTADOS_ABIERTOS) . "'";
        $stmt = $conexion->prepare("
            SELECT id_reservacion FROM hotel
            WHERE id_jaula = ? AND LOWER(TRIM(estado)) IN ($abiertos) AND fecha_salida < ?
            ORDER BY fecha_salida LIMIT 1
        ");
        $stmt->execute([$idJaula, date('Y-m-d H:i:s')]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    private static function tieneColumna(PDO $conexion, string $tabla, string $columna): bool
    {
        try {
            $stmt = $conexion->prepare("SHOW COLUMNS FROM `{$tabla}` LIKE ?");
            $stmt->execute([$columna]);
            return (bool)$stmt->fetch();
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function obtenerJaulas()
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $tieneIdJaula = self::tieneColumna($conexion, 'hotel', 'id_jaula');
            $tieneHotelEnJaula = self::tieneColumna($conexion, 'jaula', 'hotel');
            $sql = "SELECT j.id, j.tamano, j.estado FROM jaula j WHERE LOWER(TRIM(j.estado)) = 'disponible'";
            if ($tieneIdJaula) {
                // Una jaula con reservaciones se puede volver a reservar en otras fechas:
                // se manda cada estancia abierta (entrada|salida) para que el formulario
                // oculte las jaulas que se empalman; el empalme se revisa otra vez al guardar
                $sql = "
                    SELECT j.id, j.tamano, j.estado,
                        (
                            SELECT GROUP_CONCAT(CONCAT(h.fecha_entrada, '|', IF(h.fecha_salida < :ahora, '9999-12-31 23:59:59', h.fecha_salida)) ORDER BY h.fecha_entrada SEPARATOR ',')
                            FROM hotel h
                            WHERE h.id_jaula = j.id
                                AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                        ) AS reservas
                    FROM jaula j
                    WHERE LOWER(TRIM(j.estado)) <> 'mantenimiento'";
            } elseif ($tieneHotelEnJaula) {
                $sql .= "
                    AND NOT EXISTS (
                        SELECT 1
                        FROM hotel h
                        WHERE h.id_reservacion = j.hotel
                            AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                    )";
            }
            $sql .= ' ORDER BY j.tamano, j.id';
            // Una estancia vencida sin finalizar ocupa la jaula hasta que se finalice
            $stmt = $conexion->prepare($sql);
            $stmt->execute($tieneIdJaula ? [':ahora' => date('Y-m-d H:i:s')] : []);
            if ($stmt instanceof PDOStatement) {
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            return [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function obtenerJaulasParaListado(): array
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $tieneIdJaula = self::tieneColumna($conexion, 'hotel', 'id_jaula');
            $tieneHotelEnJaula = self::tieneColumna($conexion, 'jaula', 'hotel');

            // Una jaula marcada ocupada sin ninguna reservacion abierta vuelve a quedar disponible
            self::liberarJaulasSinReservacion($conexion);

            if ($tieneIdJaula) {
                $sql = "
                    SELECT j.id, j.tamano, j.estado,
                        (
                            SELECT m.nombre
                            FROM hotel h
                            INNER JOIN mascotas m ON m.id_mascota = h.mascota
                            WHERE h.id_jaula = j.id
                                AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                                AND CURRENT_DATE() >= DATE(h.fecha_entrada)
                            ORDER BY DATE(h.fecha_salida) DESC, h.id_reservacion DESC
                            LIMIT 1
                        ) AS mascota_actual,
                        (
                            SELECT MAX(DATE(h.fecha_salida))
                            FROM hotel h
                            WHERE h.id_jaula = j.id
                                AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                        ) AS libre_a_partir,
                        EXISTS (
                            SELECT 1 FROM hotel h
                            WHERE h.id_jaula = j.id AND LOWER(TRIM(h.estado)) = 'en jaula'
                        ) AS en_jaula,
                        CASE
                            WHEN LOWER(TRIM(j.estado)) = 'mantenimiento' THEN 'mantenimiento'
                            WHEN LOWER(TRIM(j.estado)) = 'ocupado'
                                OR EXISTS (
                                    SELECT 1
                                    FROM hotel h
                                    WHERE h.id_jaula = j.id
                                        AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                                ) THEN 'ocupado'
                            ELSE LOWER(TRIM(j.estado))
                        END AS estado_actual
                    FROM jaula j
                    ORDER BY j.id
                ";
            } elseif ($tieneHotelEnJaula) {
                $sql = "
                    SELECT j.id, j.tamano, j.estado,
                        (
                            SELECT m.nombre
                            FROM hotel h
                            INNER JOIN mascotas m ON m.id_mascota = h.mascota
                            WHERE h.id_reservacion = j.hotel
                                AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                                AND CURRENT_DATE() >= DATE(h.fecha_entrada)
                                AND CURRENT_DATE() < DATE(h.fecha_salida)
                            ORDER BY DATE(h.fecha_salida) DESC, h.id_reservacion DESC
                            LIMIT 1
                        ) AS mascota_actual,
                        (
                            SELECT MAX(DATE(h.fecha_salida))
                            FROM hotel h
                            WHERE h.id_reservacion = j.hotel
                                AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                        ) AS libre_a_partir,
                        CASE
                            WHEN LOWER(TRIM(j.estado)) = 'mantenimiento' THEN 'mantenimiento'
                            WHEN LOWER(TRIM(j.estado)) = 'ocupado'
                                OR EXISTS (
                                    SELECT 1
                                    FROM hotel h
                                    WHERE h.id_reservacion = j.hotel
                                        AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                                ) THEN 'ocupado'
                            ELSE LOWER(TRIM(j.estado))
                        END AS estado_actual
                    FROM jaula j
                    ORDER BY j.id
                ";
            } else {
                $sql = "SELECT j.id, j.tamano, j.estado, j.estado AS estado_actual, NULL AS mascota_actual, NULL AS libre_a_partir FROM jaula j ORDER BY j.id";
            }

            $stmt = $conexion->query($sql);
            if ($stmt instanceof PDOStatement) {
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            return [];
        } catch (Throwable $e) {
            error_log('Error al cargar jaulas del hotel: ' . $e->getMessage());
            return ['error' => 'No fue posible cargar la disponibilidad de jaulas.'];
        }
    }

    public static function obtenerReservacionesParaListado(): array
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $tieneIdJaula = self::tieneColumna($conexion, 'hotel', 'id_jaula');
            $tieneHotelEnJaula = self::tieneColumna($conexion, 'jaula', 'hotel');

            if ($tieneIdJaula) {
                $sql = "
                    SELECT h.id_reservacion,
                        COALESCE(CONCAT_WS(' ', c.nombre, c.apellido), 'Cliente no disponible') AS cliente,
                        COALESCE(m.nombre, 'Mascota no disponible') AS mascota,
                        h.id_jaula,
                        j.tamano AS tamano_jaula,
                        h.fecha_entrada,
                        h.fecha_salida,
                        h.num_noches,
                        h.saldo,
                        h.estado,
                        h.mensaje
                    FROM hotel h
                    LEFT JOIN clientes c ON c.id_cliente = h.cliente
                    LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                    LEFT JOIN jaula j ON j.id = h.id_jaula
                    ORDER BY h.fecha_entrada DESC, h.id_reservacion DESC
                ";
            } elseif ($tieneHotelEnJaula) {
                $sql = "
                    SELECT h.id_reservacion,
                        COALESCE(CONCAT_WS(' ', c.nombre, c.apellido), 'Cliente no disponible') AS cliente,
                        COALESCE(m.nombre, 'Mascota no disponible') AS mascota,
                        j.id AS id_jaula,
                        j.tamano AS tamano_jaula,
                        h.fecha_entrada,
                        h.fecha_salida,
                        h.num_noches,
                        h.saldo,
                        h.estado,
                        h.mensaje
                    FROM hotel h
                    LEFT JOIN clientes c ON c.id_cliente = h.cliente
                    LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                    LEFT JOIN jaula j ON j.hotel = h.id_reservacion
                    ORDER BY h.fecha_entrada DESC, h.id_reservacion DESC
                ";
            } else {
                $sql = "
                    SELECT h.id_reservacion,
                        COALESCE(CONCAT_WS(' ', c.nombre, c.apellido), 'Cliente no disponible') AS cliente,
                        COALESCE(m.nombre, 'Mascota no disponible') AS mascota,
                        NULL AS id_jaula,
                        NULL AS tamano_jaula,
                        h.fecha_entrada,
                        h.fecha_salida,
                        h.num_noches,
                        h.saldo,
                        h.estado,
                        h.mensaje
                    FROM hotel h
                    LEFT JOIN clientes c ON c.id_cliente = h.cliente
                    LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                    ORDER BY h.fecha_entrada DESC, h.id_reservacion DESC
                ";
            }

            $stmt = $conexion->query($sql);
            if ($stmt instanceof PDOStatement) {
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            return [];
        } catch (Throwable $e) {
            error_log('Error al cargar reservaciones del hotel: ' . $e->getMessage());
            return ['error' => 'No fue posible cargar las reservaciones.'];
        }
    }

    public static function obtenerAvisosSalidaPendientes(): array
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->query("
            SELECT h.id_reservacion, h.fecha_salida,
                c.nombre AS cliente, c.correo,
                m.nombre AS mascota
            FROM hotel h
            INNER JOIN clientes c ON c.id_cliente = h.cliente
            LEFT JOIN mascotas m ON m.id_mascota = h.mascota
            WHERE h.mensaje = '0'
                AND DATE(h.fecha_salida) = DATE_ADD(CURRENT_DATE(), INTERVAL 1 DAY)
                AND LOWER(TRIM(h.estado)) NOT IN ('cancelado', 'cancelada', 'no asistio')
            ORDER BY h.id_reservacion
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function procesarAvisoSalidaPendiente(int $id, callable $enviar): bool
    {
        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("
                SELECT h.id_reservacion, h.fecha_salida,
                    c.nombre AS cliente, c.correo,
                    m.nombre AS mascota
                FROM hotel h
                INNER JOIN clientes c ON c.id_cliente = h.cliente
                LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                WHERE h.id_reservacion = ?
                    AND h.mensaje = '0'
                    AND DATE(h.fecha_salida) = DATE_ADD(CURRENT_DATE(), INTERVAL 1 DAY)
                    AND LOWER(TRIM(h.estado)) NOT IN ('cancelado', 'cancelada', 'no asistio')
                FOR UPDATE
            ");
            $stmt->execute([$id]);
            $aviso = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$aviso) {
                $conexion->rollBack();
                return false;
            }

            $enviar($aviso);
            $actualizar = $conexion->prepare("UPDATE hotel SET mensaje = '1' WHERE id_reservacion = ? AND mensaje = '0'");
            $actualizar->execute([$id]);
            if ($actualizar->rowCount() !== 1) {
                throw new RuntimeException('No se pudo actualizar la marca del aviso de salida.');
            }

            $conexion->commit();
            return true;
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            throw $e;
        }
    }

    public static function extenderReservacion(int $id, int $dias): array
    {
        if ($dias < 1 || $dias > 365) {
            return ['error' => 'Los días de extensión deben ser un número entre 1 y 365.'];
        }

        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion->beginTransaction();
            $tieneIdJaula = self::tieneColumna($conexion, 'hotel', 'id_jaula');
            $tieneHotelEnJaula = self::tieneColumna($conexion, 'jaula', 'hotel');
            $columnaJaula = $tieneIdJaula ? 'h.id_jaula' : 'NULL';
            $stmt = $conexion->prepare("
                SELECT h.estado, h.fecha_entrada, h.fecha_salida, h.num_noches, h.mensaje,
                    h.precio_noche, h.anticipo,
                    {$columnaJaula} AS id_jaula
                FROM hotel h
                WHERE h.id_reservacion = ?
                FOR UPDATE
            ");
            $stmt->execute([$id]);
            $reservacion = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservacion) {
                $conexion->rollBack();
                return ['error' => 'No se encontró la reservación.'];
            }

            $estadosAbiertos = ['por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula'];
            if (!in_array(strtolower(trim((string) $reservacion['estado'])), $estadosAbiertos, true)) {
                $conexion->rollBack();
                return ['error' => 'Solo se pueden extender reservaciones activas.'];
            }
            // Ya no hace falta el aviso de salida: cualquier estadia abierta se puede extender

            $pagadoActual = 0.0;
            if ((bool) $conexion->query("SHOW TABLES LIKE 'pagos_hotel'")->fetchColumn()) {
                $consultaPagado = $conexion->prepare('SELECT COALESCE(SUM(monto), 0) FROM pagos_hotel WHERE id_reservacion = ? AND devuelto = 0');
                $consultaPagado->execute([$id]);
                $pagadoActual = (float) $consultaPagado->fetchColumn();
            }
            $pendienteActual = round((int) $reservacion['num_noches'] * (float) $reservacion['precio_noche']
                - (float) ($reservacion['anticipo'] ?? 0) - $pagadoActual, 2);
            if ($pendienteActual > 0) {
                $conexion->rollBack();
                return ['error' => 'Primero se deben pagar los días que ya tiene la reservación (falta $'
                    . number_format($pendienteActual, 2) . ') para poder extenderla.'];
            }

            $salidaActual = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $reservacion['fecha_salida'])
                ?: DateTimeImmutable::createFromFormat('Y-m-d', substr((string) $reservacion['fecha_salida'], 0, 10));
            if ($salidaActual === false || empty($reservacion['fecha_entrada'])) {
                $conexion->rollBack();
                return ['error' => 'La fecha de salida de la reservación no es válida.'];
            }
            $salidaNueva = $salidaActual->modify('+' . $dias . ' days');
            $salidaGuardada = strpos((string) $reservacion['fecha_salida'], ':') !== false
                ? $salidaNueva->format('Y-m-d H:i:s')
                : $salidaNueva->format('Y-m-d');

            $idJaula = $reservacion['id_jaula'] ?? null;
            if (!$tieneIdJaula && $tieneHotelEnJaula) {
                $jaulaReservacion = $conexion->prepare('SELECT id FROM jaula WHERE hotel = ? FOR UPDATE');
                $jaulaReservacion->execute([$id]);
                $idJaula = $jaulaReservacion->fetchColumn();
            } elseif ($tieneIdJaula && $idJaula !== null) {
                $bloquearJaula = $conexion->prepare('SELECT id FROM jaula WHERE id = ? FOR UPDATE');
                $bloquearJaula->execute([(int) $idJaula]);
                $bloquearJaula->fetchColumn();
            }

            if ($idJaula !== null && $idJaula !== false) {
                $tablaReservacionesJaula = $tieneIdJaula
                    ? 'hotel h'
                    : 'hotel h INNER JOIN jaula j ON j.hotel = h.id_reservacion';
                $relacionJaula = $tieneIdJaula ? 'h.id_jaula' : 'j.id';
                $idRelacion = $tieneIdJaula ? (int) $idJaula : $id;
                $empalme = $conexion->prepare("
                    SELECT 1
                    FROM {$tablaReservacionesJaula}
                    WHERE {$relacionJaula} = ?
                        AND h.id_reservacion <> ?
                        AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                        AND h.fecha_entrada < ?
                        AND h.fecha_salida > ?
                    LIMIT 1
                ");
                $empalme->execute([
                    $idRelacion,
                    $id,
                    $salidaGuardada,
                    $reservacion['fecha_entrada'],
                ]);
                if ($empalme->fetchColumn() !== false) {
                    $conexion->rollBack();
                    return ['error' => 'La extensión se empalma con otra reservación de la misma jaula.'];
                }
            }

            $actualizar = $conexion->prepare("
                UPDATE hotel
                SET fecha_salida = ?, num_noches = DATEDIFF(?, fecha_entrada), mensaje = '0'
                WHERE id_reservacion = ?
            ");
            $actualizar->execute([$salidaGuardada, $salidaGuardada, $id]);

            // El saldo se recalcula con las noches nuevas (misma cuenta que en Pagos)
            $tienePagos = (bool) $conexion->query("SHOW TABLES LIKE 'pagos_hotel'")->fetchColumn();
            $pagado = $tienePagos
                ? "(SELECT COALESCE(SUM(p.monto), 0) FROM pagos_hotel p WHERE p.id_reservacion = hotel.id_reservacion AND p.devuelto = 0)"
                : "0";
            $conexion->prepare("
                UPDATE hotel
                SET saldo = GREATEST(ROUND(num_noches * precio_noche - COALESCE(anticipo, 0) - {$pagado}, 2), 0)
                WHERE id_reservacion = ?
            ")->execute([$id]);
            // Si ya estaba pagada, vuelve a quedar por pagar
            $conexion->prepare("UPDATE hotel SET estado = 'Por pagar' WHERE id_reservacion = ? AND LOWER(TRIM(estado)) = 'pagado' AND saldo > 0")
                ->execute([$id]);
            $conexion->commit();

            return ['fecha_salida' => $salidaGuardada];
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al extender una reservación del hotel: ' . $e->getMessage());
            return ['error' => 'No fue posible extender la reservación.'];
        }
    }

    public static function validarVacunasMascota(int $idMascota, string $fechaSalida): array
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaSalida);
        $erroresFecha = DateTimeImmutable::getLastErrors();

        if (
            $fecha === false ||
            ($erroresFecha !== false && ($erroresFecha['warning_count'] > 0 || $erroresFecha['error_count'] > 0)) ||
            $fecha->format('Y-m-d') !== $fechaSalida
        ) {
            return [
                'consulta_ok' => true,
                'valida' => false,
                'vacunas' => [],
                'errores' => ['Selecciona una fecha de salida válida para revisar las vacunas.'],
            ];
        }

        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("
                SELECT lista_vacunas.nombre AS tipo_vacunas, vacunas.id_vacuna, vacunas.fecha_aplicacion,
                       vacunas.fecha_proxima, vacunas.veterinario,
                       CONCAT_WS(' ', empleados.nombre, empleados.apellido) AS veterinario_nombre,
                       vacunas.lote,
                       vacunas.fabricante, vacunas.observaciones
                FROM mascotas
                INNER JOIN especies
                    ON LOWER(TRIM(especies.especie)) COLLATE utf8mb4_general_ci
                        = LOWER(TRIM(mascotas.especie)) COLLATE utf8mb4_general_ci
                INNER JOIN lista_vacunas
                    ON lista_vacunas.especie = especies.id
                    AND lista_vacunas.estado = 1
                LEFT JOIN vacunas
                    ON vacunas.id_mascota = mascotas.id_mascota
                    AND vacunas.vacuna_puesta = lista_vacunas.id
                LEFT JOIN empleados
                    ON empleados.id_empleado = vacunas.veterinario
                WHERE mascotas.id_mascota = ?
                ORDER BY lista_vacunas.nombre, vacunas.fecha_aplicacion DESC, vacunas.id_vacuna DESC
            ");
            $stmt->execute([$idMascota]);
            $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error al consultar vacunas para reservación de hotel: ' . $e->getMessage());
            return [
                'consulta_ok' => false,
                'valida' => false,
                'vacunas' => [],
                'errores' => ['No fue posible consultar el historial de vacunas. Intenta nuevamente.'],
            ];
        }

        // Sin catalogo de vacunas para su especie no se recibe en el hotel
        if (count($registros) === 0) {
            return [
                'consulta_ok' => true,
                'valida' => false,
                'vacunas' => [],
                'errores' => ['El hotel solo recibe especies con cartilla de vacunas (perro y gato).'],
            ];
        }

        $vacunas = [];
        $errores = [];
        $registrosPorVacuna = [];
        foreach ($registros as $registro) {
            $nombre = (string) $registro['tipo_vacunas'];
            $registrosPorVacuna[$nombre][] = $registro;
        }

        foreach ($registrosPorVacuna as $nombre => $registrosVacuna) {
            $registroSeleccionado = null;
            $hayRegistroVigente = false;

            foreach ($registrosVacuna as $registro) {
                if ($registro['id_vacuna'] === null) {
                    continue;
                }

                if ($registroSeleccionado === null) {
                    $registroSeleccionado = $registro;
                }
                if (
                    ($registro['fecha_aplicacion'] === null || $registro['fecha_aplicacion'] <= $fechaSalida) &&
                    (empty($registro['fecha_proxima']) || $registro['fecha_proxima'] >= $fechaSalida)
                ) {
                    $registroSeleccionado = $registro;
                    $hayRegistroVigente = true;
                    break;
                }
            }

            $registroSeleccionado = $registroSeleccionado ?? [
                'id_vacuna' => null,
                'tipo_vacunas' => $nombre,
                'fecha_aplicacion' => null,
                'fecha_proxima' => null,
                'veterinario' => null,
                'veterinario_nombre' => null,
                'lote' => null,
                'fabricante' => null,
                'observaciones' => null,
            ];
            $registro = $registroSeleccionado;

            if ($registro['id_vacuna'] === null) {
                $estado = 'Sin registro';
            } elseif ($registro['fecha_aplicacion'] !== null && $registro['fecha_aplicacion'] > $fechaSalida) {
                $estado = 'Aplicada después de la salida';
            } elseif (!empty($registro['fecha_proxima']) && $registro['fecha_proxima'] < $fechaSalida) {
                $estado = 'Vence antes de la salida';
            } elseif (!empty($registro['fecha_proxima'])) {
                $estado = 'Vigente hasta la salida';
            } elseif ($registro['fecha_aplicacion'] === null) {
                $estado = 'Registrada (sin fecha)';
            } else {
                $estado = 'Registrada';
            }

            $vacunas[] = array_merge($registro, [
                'requerida' => true,
                'valida' => $hayRegistroVigente,
                'estado_validacion' => $estado,
            ]);

            if (!$hayRegistroVigente) {
                $errores[] = $registro['id_vacuna'] === null
                    ? "Falta registrar la vacuna {$nombre}."
                    : "La vacuna {$nombre} no está vigente hasta la fecha de salida.";
            }
        }

        return [
            'consulta_ok' => true,
            'valida' => count($errores) === 0,
            'vacunas' => $vacunas,
            'errores' => $errores,
        ];
    }

    public static function insertarJaula(string $tamano): array
    {
        $conexion = ConexionDB::obtenerConexion();
        $conexion->beginTransaction();
        try {
            $consultaId = $conexion->query("SELECT COALESCE(MAX(id), 0) + 1 FROM jaula");
            $id = (int) $consultaId->fetchColumn();
            $stmt = $conexion->prepare("
                INSERT INTO jaula (id, tamano, estado)
                VALUES (?, ?, 'disponible')
            ");
            $stmt->execute([$id, $tamano]);
            $conexion->commit();
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            throw $e;
        }

        return [
            'id' => $id,
            'tamano' => $tamano,
            'estado' => 'disponible',
        ];
    }

    public static function eliminarJaulaDisponible(int $id): bool
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("
            DELETE FROM jaula
            WHERE id = ?
                AND LOWER(TRIM(estado)) = 'disponible'
        ");
        $stmt->execute([$id]);

        return $stmt->rowCount() === 1;
    }

    public static function actualizarEstadoJaulaDisponible(int $id, string $estado): bool
    {
        if (!in_array($estado, ['disponible', 'mantenimiento'], true)) {
            return false;
        }

        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("
            UPDATE jaula
            SET estado = ?
            WHERE id = ?
                AND LOWER(TRIM(estado)) IN ('disponible', 'mantenimiento')
        ");
        $stmt->execute([$estado, $id]);

        return $stmt->rowCount() === 1;
    }

    public static function actualizarEstadoReservacion(int $id, string $accion): array
    {
        $estadosAccion = [
            'cancelar' => 'Cancelado',
            'no_asistio' => 'No asistio',
            'finalizar' => 'Finalizado',
        ];
        if (!isset($estadosAccion[$accion])) {
            return ['error' => 'La acción solicitada no es válida.'];
        }

        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion->beginTransaction();
            $tieneIdJaula = self::tieneColumna($conexion, 'hotel', 'id_jaula');
            $tieneHotelEnJaula = self::tieneColumna($conexion, 'jaula', 'hotel');
            $sqlJaula = $tieneIdJaula ? 'id_jaula' : 'NULL AS id_jaula';
            $stmt = $conexion->prepare("
                SELECT estado, fecha_entrada, fecha_salida, saldo, {$sqlJaula}
                FROM hotel
                WHERE id_reservacion = ?
                FOR UPDATE
            ");
            $stmt->execute([$id]);
            $reservacion = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reservacion) {
                $conexion->rollBack();
                return ['error' => 'No se encontró la reservación.'];
            }
            if (!$tieneIdJaula && $tieneHotelEnJaula) {
                $jaulaReservacion = $conexion->prepare(
                    "SELECT id FROM jaula WHERE hotel = ? FOR UPDATE"
                );
                $jaulaReservacion->execute([$id]);
                $reservacion['id_jaula'] = $jaulaReservacion->fetchColumn() ?: null;
            }

            $estadoActual = strtolower(trim((string) $reservacion['estado']));
            $estadosAbiertos = ['por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula'];
            if (!in_array($estadoActual, $estadosAbiertos, true)) {
                $conexion->rollBack();
                return ['error' => 'La reservación ya no permite esta acción.'];
            }
            if ($accion === 'no_asistio' && $estadoActual === 'en jaula') {
                $conexion->rollBack();
                return ['error' => 'La mascota ya llegó y está en su jaula.'];
            }
            // No asistio solo desde el dia de entrada
            if ($accion === 'no_asistio' && substr((string) $reservacion['fecha_entrada'], 0, 10) > date('Y-m-d')) {
                $conexion->rollBack();
                return ['error' => 'Solo se puede marcar No asistió a partir de la fecha de entrada.'];
            }
            // Finalizar solo si la mascota llego y no debe nada
            if ($accion === 'finalizar' && $estadoActual !== 'en jaula') {
                $conexion->rollBack();
                return ['error' => 'Solo se puede finalizar una reservación con la mascota en su jaula.'];
            }
            if ($accion === 'finalizar' && round((float) $reservacion['saldo'], 2) > 0) {
                $conexion->rollBack();
                return ['error' => 'Cobra el saldo pendiente antes de finalizar la reservación.'];
            }
            if (
                $accion === 'finalizar' &&
                (empty($reservacion['fecha_salida']) || substr((string) $reservacion['fecha_salida'], 0, 10) > date('Y-m-d'))
            ) {
                $conexion->rollBack();
                return ['error' => 'La reservación solo se puede finalizar a partir de la fecha de salida.'];
            }

            $actualizar = $conexion->prepare("
                UPDATE hotel SET estado = ? WHERE id_reservacion = ?
            ");
            $actualizar->execute([$estadosAccion[$accion], $id]);

            if (!empty($reservacion['id_jaula'])) {
                $relacionReservacion = $tieneIdJaula ? 'h.id_jaula = j.id' : 'h.id_reservacion = j.hotel';
                $jaula = $conexion->prepare("
                    UPDATE jaula j
                    SET estado = 'disponible'
                    WHERE j.id = ?
                        AND LOWER(TRIM(j.estado)) <> 'mantenimiento'
                        AND NOT EXISTS (
                            SELECT 1 FROM hotel h
                            WHERE {$relacionReservacion}
                                AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                        )
                ");
                $jaula->execute([(int) $reservacion['id_jaula']]);
            }

            $conexion->commit();
            return ['estado' => $estadosAccion[$accion]];
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al actualizar una reservación del hotel: ' . $e->getMessage());
            return ['error' => 'No fue posible actualizar la reservación.'];
        }
    }

    public static function obtenerJaulaPorId(int $id)
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("SELECT id, tamano, estado FROM jaula WHERE id = ?");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return ["Error BD", htmlspecialchars($e->getMessage())];
        }
    }

    public static function actualizarEstadoJaula(int $id, string $nuevoEstado)
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("UPDATE jaula SET estado = ? WHERE id = ?");
            return $stmt->execute([$nuevoEstado, $id]);
        } catch (PDOException $e) {
            return ["Error BD", htmlspecialchars($e->getMessage())];
        }
    }

    // Dias despues de la fecha de salida para considerar abandonada a la mascota
    const DIAS_ABANDONO = 3;

    // Pasa a adopcion las mascotas que nadie recogio DIAS_ABANDONO dias despues de su salida
    public static function pasarAbandonadasAAdopcion(): int
    {
        $movidas = 0;
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("
                SELECT h.id_reservacion, h.mascota
                FROM hotel h
                WHERE LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                    AND h.fecha_salida < DATE_SUB(NOW(), INTERVAL " . self::DIAS_ABANDONO . " DAY)
            ");
            $stmt->execute();
            $pendientes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('Error al buscar mascotas abandonadas: ' . $e->getMessage());
            return 0;
        }

        foreach ($pendientes as $r) {
            try {
                $conexion->beginTransaction();
                self::moverMascotaAAdopcion($conexion, $r);
                $conexion->commit();
                $movidas++;
            } catch (Throwable $e) {
                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }
                error_log('Error al pasar una mascota abandonada a adopción: ' . $e->getMessage());
            }
        }

        if ($movidas > 0) {
            self::liberarJaulasSinReservacion($conexion);
        }
        return $movidas;
    }

    // Copia la mascota de la reservacion a Adopcion y venta, la desactiva y marca la reservacion como Abandonada.
    // Se llama dentro de una transaccion abierta.
    private static function moverMascotaAAdopcion(PDO $conexion, array $r, float $precioVenta = 0.0): void
    {
                // Con precio pasa a venta (Disponible); sin precio, a adopcion
                $estadoAnimal = $precioVenta > 0 ? 'Disponible' : 'Adopcion';
                $m = $conexion->prepare("SELECT * FROM mascotas WHERE id_mascota = ?");
                $m->execute([(int) $r['mascota']]);
                $mascota = $m->fetch(PDO::FETCH_ASSOC);
                if ($mascota) {
                    $id = (int) $conexion->query("SELECT COALESCE(MAX(id_animal), 0) + 1 FROM animal_venta")->fetchColumn();
                    $ins = $conexion->prepare("
                        INSERT INTO animal_venta (
                            id_animal, especie, raza, sexo, fecha_de_nacimiento, color, peso,
                            caracteristicas, fotografia, procedencia, fecha_de_ingreso,
                            costo_de_adquisicion, precio_de_venta, estado, vacunas,
                            desparasitacion, observaciones
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), 0, ?, ?, ?, ?, ?)
                    ");
                    $ins->execute([
                        $id,
                        $mascota['especie'] ?? '',
                        $mascota['raza'] ?? '',
                        $mascota['sexo'] ?? '',
                        $mascota['edad'] ?? null,
                        mb_substr(trim((string) ($mascota['color'] ?? '')) ?: 'Sin dato', 0, 20),
                        $mascota['peso'] ?? null,
                        trim((string) ($mascota['temperamento'] ?? '')) ?: 'Sin datos',
                        $mascota['fotografia'] ?? '',
                        'Abandonada en el hotel (reservación ' . (int) $r['id_reservacion'] . ', mascota ' . $mascota['nombre'] . ')',
                        round($precioVenta, 2),
                        $estadoAnimal,
                        (string) ($mascota['vacunas'] ?? ''),
                        // desparasitacion es fecha obligatoria en animal_venta
                        (strtotime((string) ($mascota['ultima_desparasitacion'] ?? '')) ? date('Y-m-d', strtotime((string) $mascota['ultima_desparasitacion'])) : date('Y-m-d')),
                        'Pasada a ' . ($precioVenta > 0 ? 'venta' : 'adopción') . ' por abandono de ' . self::DIAS_ABANDONO . ' días en el hotel',
                    ]);
                    $conexion->prepare("UPDATE mascotas SET esta_activo = 0 WHERE id_mascota = ?")
                        ->execute([(int) $mascota['id_mascota']]);
                }
                $conexion->prepare("UPDATE hotel SET estado = 'Abandonada' WHERE id_reservacion = ?")
                    ->execute([(int) $r['id_reservacion']]);
    }

    // Libera las jaulas que ya no tienen reservaciones abiertas
    private static function liberarJaulasSinReservacion(PDO $conexion): void
    {
            try {
                $col = self::tieneColumna($conexion, 'hotel', 'id_jaula');
                if ($col) {
                    $conexion->exec("
                        UPDATE jaula j SET j.estado = 'disponible'
                        WHERE LOWER(TRIM(j.estado)) <> 'mantenimiento'
                            AND NOT EXISTS (
                                SELECT 1 FROM hotel h WHERE h.id_jaula = j.id
                                    AND LOWER(TRIM(h.estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
                            )
                    ");
                }
            } catch (Throwable $e) {
                error_log('Error al liberar jaulas: ' . $e->getMessage());
            }
    }

    // ---------- Hotel > Detalles hotel ----------
    // Precio minimo por noche que acepta una reservacion
    public const PRECIO_NOCHE_MINIMO = 0.01; // solo mayor a 0 (decision del equipo)

    public const ESTADOS_ABIERTOS = ['por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula'];

    // Mascotas que ya estan hospedadas (entrada hoy o antes) con reservacion abierta
    public static function obtenerHospedadas(): array
    {
        try {
            $conexion = ConexionDB::obtenerConexion();
            // Solo las mascotas que de verdad llegaron al hotel (estado En jaula)
            $stmt = $conexion->query("
                SELECT h.id_reservacion, h.fecha_entrada, h.fecha_salida, h.estado, h.mensaje, h.saldo, h.id_jaula,
                       m.id_mascota, COALESCE(m.nombre, 'Mascota no disponible') AS mascota, m.especie, m.raza, m.fotografia, m.seguro,
                       c.id_cliente, COALESCE(CONCAT_WS(' ', c.nombre, c.apellido), 'Cliente no disponible') AS cliente,
                       c.correo, c.telefono
                FROM hotel h
                LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                LEFT JOIN clientes c ON c.id_cliente = h.cliente
                WHERE LOWER(TRIM(h.estado)) = 'en jaula'
                ORDER BY h.fecha_salida ASC, h.id_reservacion ASC
            ");
            return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (Throwable $e) {
            error_log('Error al cargar mascotas hospedadas: ' . $e->getMessage());
            return ['error' => 'No fue posible cargar las mascotas hospedadas.'];
        }
    }

    public static function fichasReservaciones(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (!$ids) {
            return [];
        }
        try {
            $conexion = ConexionDB::obtenerConexion();
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $conexion->prepare("
                SELECT h.id_reservacion, h.fecha_entrada, h.fecha_salida, h.num_noches, h.estado, h.id_jaula,
                       h.servicios_adicionales, h.alimentacion_habitual, h.cantidad_alimento, h.horario_alimentacion,
                       h.medicamentos AS medicamentos_estancia, h.horario_medicamentos, h.persona_recoge,
                       h.telefono_emergencia, h.necesidades_especiales, h.observaciones AS observaciones_estancia,
                       m.id_mascota, m.nombre AS mascota, m.especie, m.raza, m.sexo, m.edad, m.color, m.peso, m.tamanio,
                       m.fotografia, m.alergias, m.enfermedades, m.medicamentos AS medicamentos_mascota,
                       m.condiciones_especiales, m.temperamento, m.restricciones_para_manejo, m.ultima_desparasitacion,
                       m.observaciones AS observaciones_mascota,
                       CONCAT_WS(' ', c.nombre, c.apellido) AS cliente, c.telefono AS telefono_cliente, c.correo
                FROM hotel h
                LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                LEFT JOIN clientes c ON c.id_cliente = h.cliente
                WHERE h.id_reservacion IN ($marcas)
            ");
            $stmt->execute($ids);
            $fichas = [];
            $mascotas = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $fila) {
                $fila['vacunas'] = [];
                $fichas[(int) $fila['id_reservacion']] = $fila;
                if (!empty($fila['id_mascota'])) {
                    $mascotas[(int) $fila['id_mascota']] = true;
                }
            }
            if ($mascotas) {
                $idsMascotas = array_keys($mascotas);
                $marcasMascotas = implode(',', array_fill(0, count($idsMascotas), '?'));
                $vacunas = $conexion->prepare("
                    SELECT v.id_mascota, COALESCE(l.nombre, 'Vacuna') AS nombre, v.fecha_aplicacion, v.fecha_proxima
                    FROM vacunas v
                    LEFT JOIN lista_vacunas l ON l.id = v.vacuna_puesta
                    WHERE v.id_mascota IN ($marcasMascotas)
                    ORDER BY v.fecha_aplicacion DESC
                ");
                $vacunas->execute($idsMascotas);
                $porMascota = [];
                foreach ($vacunas->fetchAll(PDO::FETCH_ASSOC) ?: [] as $vacuna) {
                    $porMascota[(int) $vacuna['id_mascota']][] = $vacuna;
                }
                foreach ($fichas as &$ficha) {
                    $ficha['vacunas'] = $porMascota[(int) ($ficha['id_mascota'] ?? 0)] ?? [];
                }
                unset($ficha);
            }
            return $fichas;
        } catch (Throwable $e) {
            error_log('Error al cargar las fichas del hotel: ' . $e->getMessage());
            return [];
        }
    }

    // Datos de una reservacion abierta para avisos y acciones de Detalles hotel (null si no esta abierta)
    public static function reservacionAbierta(int $id): ?array
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("
            SELECT h.id_reservacion, h.fecha_entrada, h.fecha_salida, h.estado, h.mensaje, h.id_jaula, h.mascota,
                   COALESCE(m.nombre, 'su mascota') AS mascota_nombre, m.seguro AS mascota_seguro,
                   COALESCE(c.nombre, 'cliente') AS cliente, c.correo
            FROM hotel h
            LEFT JOIN mascotas m ON m.id_mascota = h.mascota
            LEFT JOIN clientes c ON c.id_cliente = h.cliente
            WHERE h.id_reservacion = ?
        ");
        $stmt->execute([$id]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila || !in_array(strtolower(trim((string) $fila['estado'])), self::ESTADOS_ABIERTOS, true)) {
            return null;
        }
        return $fila;
    }

    // La mascota llego al hotel: la reservacion pasa a 'En jaula' y su jaula queda ocupada
    public static function marcarEnJaula(int $id): array
    {
        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("SELECT estado, fecha_entrada, id_jaula FROM hotel WHERE id_reservacion = ? FOR UPDATE");
            $stmt->execute([$id]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            $estado = $r ? strtolower(trim((string) $r['estado'])) : '';
            if (!$r || !in_array($estado, self::ESTADOS_ABIERTOS, true)) {
                $conexion->rollBack();
                return ['error' => 'La reservación ya no está abierta.'];
            }
            if ($estado === 'en jaula') {
                $conexion->rollBack();
                return ['error' => 'La mascota ya está en su jaula.'];
            }
            if (substr((string) $r['fecha_entrada'], 0, 10) > date('Y-m-d')) {
                $conexion->rollBack();
                return ['error' => 'La mascota solo se puede recibir a partir de su fecha de entrada.'];
            }
            $conexion->prepare("UPDATE hotel SET estado = 'En jaula' WHERE id_reservacion = ?")->execute([$id]);
            if (!empty($r['id_jaula'])) {
                $conexion->prepare("UPDATE jaula SET estado = 'ocupado' WHERE id = ? AND LOWER(TRIM(estado)) <> 'mantenimiento'")
                    ->execute([(int) $r['id_jaula']]);
            }
            $conexion->commit();
            return ['estado' => 'En jaula'];
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al marcar la mascota en jaula: ' . $e->getMessage());
            return ['error' => 'No fue posible registrar la llegada de la mascota.'];
        }
    }

    // Marca que al cliente ya se le mando el aviso de estadia
    public static function marcarAvisoEnviado(int $id): void
    {
        $conexion = ConexionDB::obtenerConexion();
        $conexion->prepare("UPDATE hotel SET mensaje = '1' WHERE id_reservacion = ?")->execute([$id]);
    }

    // Dias completos que han pasado desde la fecha de salida (0 si aun no vence)
    public static function diasDespuesDeSalida(string $fechaSalida): int
    {
        $salida = new DateTimeImmutable(substr($fechaSalida, 0, 10));
        $hoy = new DateTimeImmutable('today');
        $dias = (int) $salida->diff($hoy)->format('%r%a');
        return max($dias, 0);
    }

    // Pasa a Adopcion y venta una mascota abandonada (con un clic desde Detalles hotel).
    // Reglas: lleva mas de 10 dias despues de su salida y ya se le aviso al cliente.
    public static function pasarReservacionAAdopcion(int $id, float $precioVenta = 0.0): array
    {
        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("SELECT id_reservacion, mascota, estado, fecha_salida, mensaje FROM hotel WHERE id_reservacion = ? FOR UPDATE");
            $stmt->execute([$id]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r || !in_array(strtolower(trim((string) $r['estado'])), self::ESTADOS_ABIERTOS, true)) {
                $conexion->rollBack();
                return ['error' => 'La reservación ya no está abierta.'];
            }
            if (self::diasDespuesDeSalida((string) $r['fecha_salida']) <= self::DIAS_ABANDONO) {
                $conexion->rollBack();
                return ['error' => 'Solo se puede pasar a adopción si lleva más de ' . self::DIAS_ABANDONO . ' días después de su fecha de salida.'];
            }
            if ((string) $r['mensaje'] !== '1') {
                $conexion->rollBack();
                return ['error' => 'Primero envía el aviso de estadía al dueño.'];
            }
            self::moverMascotaAAdopcion($conexion, $r, $precioVenta);
            $conexion->commit();
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al pasar la mascota a adopción: ' . $e->getMessage());
            return ['error' => 'No fue posible pasar la mascota a adopción y venta.'];
        }
        self::liberarJaulasSinReservacion($conexion);
        return ['exito' => true];
    }

    // Marca la mascota como fallecida: cierra la reservacion, guarda la causa, desactiva a la mascota
    // y (si se pasa $pagarSeguro) registra la salida de caja del seguro, todo en la misma transaccion.
    public static function marcarFallecida(int $id, string $causa, ?callable $pagarSeguro = null): array
    {
        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("SELECT id_reservacion, mascota, estado FROM hotel WHERE id_reservacion = ? FOR UPDATE");
            $stmt->execute([$id]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r || !in_array(strtolower(trim((string) $r['estado'])), self::ESTADOS_ABIERTOS, true)) {
                $conexion->rollBack();
                return ['error' => 'La reservación ya no está abierta.'];
            }
            // Solo una mascota que ya llego al hotel (En jaula) puede marcarse como fallecida
            if (strtolower(trim((string) $r['estado'])) !== 'en jaula') {
                $conexion->rollBack();
                return ['error' => 'Solo se puede marcar fallecida una mascota que ya está en su jaula.'];
            }
            $conexion->prepare("
                UPDATE hotel
                SET estado = 'Fallecida',
                    saldo = 0,
                    observaciones = CONCAT_WS(' | ', NULLIF(TRIM(observaciones), ''), ?)
                WHERE id_reservacion = ?
            ")->execute(['Falleció: ' . $causa, $id]);
            $conexion->prepare("UPDATE mascotas SET esta_activo = 0 WHERE id_mascota = ?")->execute([(int) $r['mascota']]);
            // Sus citas pendientes se cancelan
            $conexion->prepare("UPDATE citas SET estado_cita = 'cancelada' WHERE mascota = ? AND LOWER(TRIM(estado_cita)) = 'pendiente'")
                ->execute([(int) $r['mascota']]);
            if ($pagarSeguro !== null) {
                $pagarSeguro($conexion);
            }
            $conexion->commit();
        } catch (DomainException $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            return ['error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            error_log('Error al marcar mascota fallecida: ' . $e->getMessage());
            return ['error' => 'No fue posible marcar la mascota como fallecida.'];
        }
        self::liberarJaulasSinReservacion($conexion);
        return ['exito' => true];
    }

}
