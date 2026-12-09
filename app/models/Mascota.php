<?php

if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}

function IDmascota(PDO $conexion): int {
    try {
        // Consultamos el ID máximo actual y le sumamos 1
        $stmt = $conexion->query("SELECT COALESCE(MAX(id_mascota), 0) + 1 FROM mascotas");
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 1;
    }
}

function insertar(array $datos) {
    try {
        $conexion = ConexionDB::obtenerConexion();
    } catch (Exception $e) {
        error_log("Error de conexión al insertar mascota: " . $e->getMessage());
        return ["Error conexion"];
    }

    $temperamento   = !empty($datos['temperamento']) ? $datos['temperamento'] : 'Equilibrado';
    $restricciones  = !empty($datos['restricciones_para_manejo']) ? $datos['restricciones_para_manejo'] : null;
    $observaciones  = !empty($datos['observaciones']) ? $datos['observaciones'] : 'Sin observaciones iniciales';
    $fotografia     = !empty($datos['fotografia']) ? $datos['fotografia'] : null;
    $id_veterinario = !empty($datos['id_veterinario']) ? (int)$datos['id_veterinario'] : null;

    $insert = "INSERT INTO mascotas (
        id_mascota, nombre, especie, raza, sexo, edad, color, peso, tamanio, fotografia,
        id_cliente, id_veterinario, alergias, enfermedades, medicamentos,
        condiciones_especiales, temperamento, restricciones_para_manejo,
        vacunas, ultima_desparasitacion, observaciones, esta_activo, seguro
    ) VALUES (
        :id, :nombre, :especie, :raza, :sexo, :edad, :color, :peso, :tamanio, :fotografia,
        :id_cliente, :id_veterinario, :alergias, :enfermedades, :medicamentos,
        :condiciones_especiales, :temperamento, :restricciones,
        :vacunas, :ultima_desparasitacion, :observaciones, 1, :seguro
    )";

    // id_mascota no es autoincremental: si dos registros toman el mismo id, se reintenta con el siguiente
    for ($intento = 1; $intento <= 3; $intento++) {
        $id = IDmascota($conexion);
        try {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare($insert);
            $stmt->execute([
                ':id'                     => $id,
                ':nombre'                 => $datos['nombre'],
                ':especie'                => $datos['especie'],
                ':raza'                   => $datos['raza'],
                ':sexo'                   => $datos['sexo'],
                ':edad'                   => $datos['edad'],
                ':color'                  => $datos['color'] ?? null,
                ':peso'                   => $datos['peso'],
                ':tamanio'                => $datos['tamanio'] ?? null,
                ':fotografia'             => $fotografia,
                ':id_cliente'             => $datos['id_cliente'],
                ':id_veterinario'         => $id_veterinario,
                ':alergias'               => $datos['alergias'] ?? null,
                ':enfermedades'           => $datos['enfermedades'] ?? null,
                ':medicamentos'           => $datos['medicamentos'] ?? null,
                ':condiciones_especiales' => $datos['condiciones_especiales'] ?? null,
                ':temperamento'           => $datos['temperamento'] ?? null,
                ':restricciones'          => $restricciones,
                // ':vacunas'                => $datos['vacunas'] ?? null,
                ':vacunas'                => null,
                ':ultima_desparasitacion' => $datos['ultima_desparasitacion'] ?? null,
                ':observaciones'          => $datos['observaciones'] ?? null,
                ':seguro'                 => $datos['seguro'] ?? null
            ]);

            $insertarVacuna = $conexion->prepare("
                INSERT INTO vacunas (id_mascota, vacuna_puesta, fecha_aplicacion, veterinario)
                VALUES (?, ?, ?, NULL)
            ");

            foreach ((is_array($datos['vacunas'] ?? null) ? $datos['vacunas'] : []) as $idVacuna) {
                $insertarVacuna->execute([$id, (int)$idVacuna, $datos['fechas_vacunas'][$idVacuna] ?? null]);
            }

            $conexion->commit();
            return null;

        } catch (PDOException $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            $codigo = (int)($e->errorInfo[1] ?? 0);
            if ($codigo === 1062 && $intento < 3) {
                continue;
            }
            if ($codigo === 1452) {
                return ["Error ID"];
            }
            if ($codigo === 1054) {
                error_log("La tabla mascotas no coincide con el esquema requerido: " . $e->getMessage());
                return ["Error esquema"];
            }
            error_log("Error al insertar mascota: " . $e->getMessage());
            return ["Error al aguardar"];
        }
    }
    return ["Error al aguardar"];
}

function actualizar(int $idMascota, string $sets, array $valoresFinales): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
        UPDATE mascotas
        SET $sets
        WHERE id_mascota = ?
        ";
        $sentenciaActualizacion = $conexion -> prepare($sql);
        $sentenciaActualizacion -> execute([...array_values($valoresFinales), $idMascota]);

        return  true;

    } catch (Exception $e) {
        error_log("Error en actualizar mascota: " . $e -> getMessage());
        return false;
    }
}

// Funcion para eliminar mascota (borrado logico)
function eliminar(int $id): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "UPDATE mascotas SET esta_activo = 0 WHERE id_mascota = ?";
        $consulta = $conexion->prepare($sql);
        return $consulta->execute([$id]);
    } catch (Exception $e) {
        error_log("Error en eliminar mascota: " . $e->getMessage());
        return false;
    }
}

// Funcion para obtener todas las mascotas activas
function obtenerDatosMascotas(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        // Incluye los datos clinicos que muestra el detalle (vacunas de la tabla vacunas)
        $sql = "SELECT m.id_mascota, m.nombre, m.especie, m.raza, m.sexo, m.edad, m.color, m.peso, m.tamanio, m.fotografia,
                       m.id_cliente, m.id_veterinario, m.observaciones, m.esta_activo,
                       m.alergias, m.enfermedades, m.ultima_desparasitacion,
                       COALESCE(
                           (SELECT GROUP_CONCAT(DISTINCT lv.nombre ORDER BY lv.nombre SEPARATOR ', ')
                            FROM vacunas v JOIN lista_vacunas lv ON lv.id = v.vacuna_puesta
                            WHERE v.id_mascota = m.id_mascota),
                           NULLIF(m.vacunas, '')
                       ) AS vacunas,
                       NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellido)), '') AS duenio
                FROM mascotas m
                LEFT JOIN clientes c ON c.id_cliente = m.id_cliente
                WHERE m.esta_activo = 1
                ORDER BY m.id_mascota DESC";

        $resultado = $conexion->query($sql);
        if (!$resultado) {
            return [];
        }

        return $resultado->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Error en obtenerDatosMascotas: " . $e->getMessage());
        return [];
    }
}

// Funcion para obtener las mascotas activas de UN cliente (lado cliente)
function obtenerMascotasPorCliente(int $idCliente): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT id_mascota, nombre, especie, raza, sexo, edad, peso, fotografia, vacunas
                FROM mascotas
                WHERE id_cliente = ? AND esta_activo = 1
                ORDER BY id_mascota DESC";

        $consulta = $conexion->prepare($sql);
        $consulta->execute([$idCliente]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Error en obtenerMascotasPorCliente: " . $e->getMessage());
        return [];
    }
}

// Convierte la fecha de nacimiento (columna `edad`) en un texto como "3 años" o "5 meses"
function textoEdadMascota(?string $fechaNacimiento): string {
    if (empty($fechaNacimiento)) {
        return 'Edad no registrada';
    }

    try {
        $diferencia = (new DateTime($fechaNacimiento))->diff(new DateTime('today'));
    } catch (Exception $e) {
        return 'Edad no registrada';
    }

    if ($diferencia->y >= 1) {
        return $diferencia->y . ($diferencia->y === 1 ? ' año' : ' años');
    }

    return $diferencia->m . ($diferencia->m === 1 ? ' mes' : ' meses');
}

// Devuelve la ruta de la foto (ej. "uploads/mascotas/pet_x.jpg") solo si el archivo existe en disco.
// Si no hay foto, o el archivo no esta, devuelve null.
function rutaFotoMascota(?string $ruta): ?string {
    $ruta = trim((string) $ruta);
    if ($ruta === '') {
        return null;
    }

    $rutaEnDisco = __DIR__ . '/../../' . $ruta;

    return file_exists($rutaEnDisco) ? $ruta : null;
}

// Funcion para obtener una sola mascota por su ID (para precargar el formulario de editar)
function obtenerMascotaPorId(int $id): ?array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT * FROM mascotas WHERE id_mascota = ?";
        $consulta = $conexion->prepare($sql);
        $consulta->execute([$id]);
        $mascota = $consulta->fetch(PDO::FETCH_ASSOC);

        return $mascota ?: null;
    } catch (Exception $e) {
        error_log("Error en obtenerMascotaPorId: " . $e->getMessage());
        return null;
    }
}

function catalogoVacunasMascota(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "SELECT id, nombre, especie FROM lista_vacunas WHERE estado = 1 ORDER BY nombre ASC";
        $resultado = $conexion -> query($sql);

        if (!$resultado) {
            return [];
        }

        return $resultado -> fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log("Error al obtener el catálogo de vacunas: " . $error -> getMessage());
        return [];
    }
}

function obtenerVacunasMascota(int $idMascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT vacuna_puesta, fecha_aplicacion, veterinario
            FROM vacunas
            WHERE id_mascota = ? 
            ORDER BY fecha_aplicacion DESC
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$idMascota]);

        if (!$consulta) {
            return [];
        }

        return $consulta -> fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log("Error en obtener vacunas de la mascota " . $error -> getMessage());
        return [];
    }
}

function tieneVacunasPetCare (int $idMascota): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT 1
            FROM vacunas
            WHERE id_mascota = ? AND veterinario IS NOT NULL
            LIMIT 1
        ";
        $consulta =  $conexion -> prepare($sql);
        $consulta -> execute([$idMascota]);

        $resultado = $consulta -> fetchColumn();

        return $resultado !== false;

    } catch (Exception $error) {
        error_log("Error en verificar si las mascota tiene vacunas en la clinica " . $error -> getMessage());
        return true;
    }
}

function sincronizarVacunasMascota(int $idMascota, array $ids, array $fechas): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $conexion -> beginTransaction();

        $administradas = array_map('intval', $conexion -> query("SELECT id FROM lista_vacunas WHERE estado = 1") -> fetchAll(PDO::FETCH_COLUMN));

        // aplicadas en petcare
        $consulta = $conexion -> prepare("SELECT DISTINCT vacuna_puesta FROM vacunas WHERE id_mascota = ? AND veterinario IS NOT NULL");
        $consulta -> execute([$idMascota]);
        $deClinica = array_map('intval', $consulta -> fetchAll(PDO::FETCH_COLUMN));
        
        //quitar la que esten desmarcadas
        $quitar = array_values(array_diff($administradas, array_map('intval', $ids), $deClinica));

        if ($quitar) {
            $marcadas = implode(',', array_fill(0, count($quitar), '?'));
            $consulta = $conexion -> prepare("DELETE FROM vacunas WHERE id_mascota = ? AND veterinario IS NULL AND vacuna_puesta IN ($marcadas)");
            $consulta -> execute([$idMascota, ...$quitar]);
        }

        $buscar = $conexion -> prepare("SELECT COUnt(*) FROM vacunas WHERE id_mascota = ? AND vacuna_puesta = ? AND veterinario IS NULL");
        $actualizar = $conexion -> prepare("UPDATE vacunas SET fecha_aplicacion = ? WHERE id_mascota = ? AND vacuna_puesta = ? AND veterinario IS NULL");
        $insertar = $conexion -> prepare("INSERT INTO vacunas (id_mascota, vacuna_puesta, fecha_aplicacion, veterinario) VALUES (?, ?, ?, NULL)");

        foreach ($ids as $idVacuna) {
            $idVacuna = (int) $idVacuna;

            if (in_array($idVacuna, $deClinica, true)) {
                continue;
            }

            $fecha = $fechas[$idVacuna] ?? null;

            $buscar -> execute([$idMascota, $idVacuna]);
            if ((int) $buscar -> fetchColumn() > 0) {
                $actualizar -> execute([$fecha, $idMascota, $idVacuna]);
            } else {
                $insertar -> execute([$idMascota, $idVacuna, $fecha]);
            }
        }

        $conexion -> commit();
        return true;

    } catch (Exception $error) {
        if (isset($conexion) && $conexion -> inTransaction()) {
            $conexion -> rollBack();
        }
        error_log("Error en sincronizar vacunas de la mascota " . $error -> getMessage());
        return false;
    }
}

class Mascota {
    public static function obtenerVeterinariosActivos(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->query("
                SELECT id_empleado, nombre, apellido
                FROM empleados
                WHERE esta_activo = 1
                    AND LOWER(TRIM(puesto)) LIKE 'veterinario%'
                ORDER BY nombre, apellido
            ");
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Error al consultar veterinarios activos: " . $e->getMessage());
            return [];
        }
    }

    public static function esVeterinarioActivo(int $id_empleado): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("
                SELECT 1
                FROM empleados
                WHERE id_empleado = ?
                    AND esta_activo = 1
                    AND LOWER(TRIM(puesto)) LIKE 'veterinario%'
                LIMIT 1
            ");
            $stmt->execute([$id_empleado]);
            return $stmt->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Error al validar veterinario activo: " . $e->getMessage());
            return false;
        }
    }

    public static function obtenerEspecies(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->query("SELECT id, especie FROM especies ORDER BY especie");
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Error al consultar especies: " . $e->getMessage());
            return [];
        }
    }

    public static function obtenerRazas(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->query("SELECT id, especie, raza FROM razas ORDER BY raza");
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Error al consultar razas: " . $e->getMessage());
            return [];
        }
    }

    // Colores para el desplegable (la BD no tiene tabla de colores; es la misma lista del formulario del empleado)
    public static function coloresDisponibles(): array {
        return [
            'Blanco', 'Negro', 'Gris', 'Café', 'Amarillo', 'Verde', 'Rojo',
            'Blanco y negro', 'Café y blanco', 'Café y amarillo', 'Blanco y gris',
            'Verde y amarillo', 'Blanco, amarillo y negro',
        ];
    }

    // Edad máxima (en años) que se acepta por especie; una especie que no esté aquí usa 40
    public static function edadMaxima(string $especie): int {
        $maximos = [
            'perro' => 30, 'gato' => 30, 'conejo' => 20, 'hamster' => 5,
            'cobaya' => 15, 'pez' => 50, 'ave' => 80,
        ];
        // sin acentos ni mayúsculas: "Hámster" y "hamster" son la misma especie
        $clave = strtr(mb_strtolower($especie, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        return $maximos[$clave] ?? 40;
    }

    // Fecha de nacimiento más antigua que se acepta para esa especie (Y-m-d)
    public static function fechaNacimientoMinima(string $especie): string {
        return date('Y-m-d', strtotime('-' . self::edadMaxima($especie) . ' years'));
    }

    public static function especieExiste(string $especie): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("SELECT 1 FROM especies WHERE especie = ? LIMIT 1");
            $stmt->execute([$especie]);
            return $stmt->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Error al validar especie de mascota: " . $e->getMessage());
            return false;
        }
    }

    public static function especieRazaExiste(string $especie, string $raza): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("
                SELECT 1
                FROM especies e
                INNER JOIN razas r ON r.especie = e.id
                WHERE e.especie = ? AND r.raza = ?
                LIMIT 1
            ");
            $stmt->execute([$especie, $raza]);
            return $stmt->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Error al validar especie y raza de mascota: " . $e->getMessage());
            return false;
        }
    }


    public static function clienteActivo(int $idCliente): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("SELECT 1 FROM clientes WHERE id_cliente = ? AND esta_activo = 1 LIMIT 1");
            $stmt->execute([$idCliente]);
            return $stmt->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Error al validar cliente de mascota: " . $e->getMessage());
            return false;
        }
    }

    // Evita registrar dos veces la misma mascota (por ejemplo, con doble clic en Guardar)
    public static function existeMascotaActiva(string $nombre, int $idCliente, string $especie): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("
                SELECT 1 FROM mascotas
                WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(?)) AND id_cliente = ? AND especie = ? AND esta_activo = 1
                LIMIT 1
            ");
            $stmt->execute([$nombre, $idCliente, $especie]);
            return $stmt->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Error al buscar mascota duplicada: " . $e->getMessage());
            return false;
        }
    }

    // Citas y reservaciones de hotel que siguen vigentes; impiden dar de baja a la mascota
    public static function pendientesDeMascota(int $idMascota): array {
        $conexion = ConexionDB::obtenerConexion();

        $citas = $conexion->prepare("
            SELECT COUNT(*) FROM citas
            WHERE mascota = ?
              AND LOWER(TRIM(estado_cita)) = 'pendiente'
              AND fecha >= CURDATE()
        ");
        $citas->execute([$idMascota]);

        $hotel = $conexion->prepare("
            SELECT COUNT(*) FROM hotel
            WHERE mascota = ?
              AND LOWER(TRIM(estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')
              AND fecha_salida >= CURDATE()
        ");
        $hotel->execute([$idMascota]);

        return ['citas' => (int)$citas->fetchColumn(), 'hotel' => (int)$hotel->fetchColumn()];
    }

    // Mascotas dadas de baja, con el motivo
    public static function obtenerDesactivadas(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->query("
                SELECT m.id_mascota, m.nombre, m.especie, m.raza,
                       CONCAT(c.nombre, ' ', c.apellido) AS duenio,
                       c.esta_activo + 0 AS duenio_activo,
                       (SELECT h.estado FROM hotel h
                        WHERE h.mascota = m.id_mascota AND h.estado IN ('Fallecida', 'Abandonada')
                        ORDER BY h.id_reservacion DESC LIMIT 1) AS baja_hotel
                FROM mascotas m
                LEFT JOIN clientes c ON c.id_cliente = m.id_cliente
                WHERE m.esta_activo + 0 = 0
                ORDER BY m.id_mascota DESC
            ");
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Error al listar mascotas desactivadas: " . $e->getMessage());
            return [];
        }
    }

    // Reactiva si no fallecio, no paso a adopcion y el dueño esta activo
    public static function reactivar(int $id): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $stmt = $conexion->prepare("
                UPDATE mascotas m
                SET m.esta_activo = 1
                WHERE m.id_mascota = ? AND m.esta_activo + 0 = 0
                  AND EXISTS (SELECT 1 FROM clientes c WHERE c.id_cliente = m.id_cliente AND c.esta_activo + 0 = 1)
                  AND NOT EXISTS (SELECT 1 FROM hotel h WHERE h.mascota = m.id_mascota AND h.estado IN ('Fallecida', 'Abandonada'))
            ");
            $stmt->execute([$id]);
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            error_log("Error al reactivar mascota: " . $e->getMessage());
            return false;
        }
    }

    public static function obtenerTodos(): array {
        return obtenerDatosMascotas();
    }
    public static function obtenerPorCliente(int $idCliente): array {
        return obtenerMascotasPorCliente($idCliente);
    }
    public static function obtenerPorId(int $id): ?array {
        return obtenerMascotaPorId($id);
    }
    public static function insertar(array $datos){
        return insertar($datos);
    }
    public static function actualizar(int $idMascota, string $sets, array $valoresFinales): bool {
        return actualizar($idMascota, $sets, $valoresFinales);
    }
    public static function eliminar(int $id): bool {
        return eliminar($id);
    }
    public static function catalogoVacunasMascota(): array {
        return catalogoVacunasMascota();
    }
    public static function obtenerVacunasMascota(int $idMascota): array {
        return obtenerVacunasMascota($idMascota);
    }
    public static function tieneVacunasPetCare (int $idMascota): bool {
        return tieneVacunasPetCare($idMascota);
    }
    public static function sincronizarVacunasMascota(int $idMascota, array $ids, array $fechas): bool {
        return sincronizarVacunasMascota($idMascota, $ids, $fechas);
    }
}

if (!class_exists('Mascotas', false)) {
    class_alias('Mascota', 'Mascotas');
}
