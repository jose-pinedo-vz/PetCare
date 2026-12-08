<?php 

date_default_timezone_set('America/Mexico_City');

if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}

function listaMascotas(?int $idVeterinario = null): array {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "
            SELECT m.id_mascota, m.nombre,
                   CONCAT(c.nombre, ' ', c.apellido) AS nombreCliente
            FROM mascotas m
            INNER JOIN clientes c
                ON m.id_cliente = c.id_cliente
            WHERE m.esta_activo = 1
        ";

        $parametros = [];

        if ($idVeterinario !== null) {
            $sql .= "
                AND (
                    m.id_veterinario = ?
                    OR EXISTS (
                        SELECT 1
                        FROM citas ci
                        INNER JOIN servicios s
                            ON ci.servicio = s.id_servicio
                        WHERE ci.mascota = m.id_mascota
                        AND ci.empleado = ?
                        AND s.categoria = 'Salud'
                        AND ci.estado_cita IN (
                            'pendiente',
                            'atendida',
                            'pagada'
                        )
                    )
                )
            ";

            $parametros = [
                $idVeterinario,
                $idVeterinario
            ];
        }

        $resultado = $conexion->prepare($sql);
        $resultado->execute($parametros);

        return $resultado->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log(
            "Error al obtener mascotas: " . $error->getMessage()
        );

        return [];
    }
}

function obtenerNombreMascota(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT nombre, especie, raza, edad, peso, color, ultima_desparasitacion 
            FROM mascotas
            WHERE id_mascota = ?
        ";

        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_mascota]);

        $resultado = $consulta -> fetch(PDO::FETCH_ASSOC);

        if (!$resultado) {
            return [];
        }

        return $resultado;

    } catch (Exception $error) {
        error_log("Error en obtener el nombre de la mascota " . $error -> getMessage());
        return [];
    }
}

function obtenerDatosPropietario(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT clientes.id_cliente, clientes.nombre, telefono, correo
            FROM clientes, mascotas
            WHERE clientes.id_cliente = mascotas.id_cliente AND mascotas.id_mascota = ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_mascota]);

        $resultado = $consulta -> fetch(PDO::FETCH_ASSOC);

        if (!$resultado) {
            return [];
        }

        return $resultado;


    } catch (Exception $error) {
        error_log("Error en en obtener los datos del propietario de la mascota " . $error -> getMessage());
        return [];
    }
}

/* function citasHoyVeterinaria(string $fecha, ?int $idVeterinario = null): array { */
/*     try { */
/*         $conexion = ConexionDB::obtenerConexion(); */
/*         $sql = " */
/*             SELECT cv.id_consulta, cv.fecha, c.nombre AS cliente, */
/*                    cv.motivo_de_consulta, cv.atendido */
/*             FROM consulta_veterinaria cv */
/*             INNER JOIN clientes c ON cv.id_cliente = c.id_cliente */
/*             WHERE DATE(cv.fecha) = ? */
/*         "; */
/*         $parametros = [$fecha]; */
/**/
/*         if ($idVeterinario !== null) { */
/*             $sql .= " */
/*               AND EXISTS ( */
/*                 SELECT 1 FROM citas ci */
/*                 WHERE ci.cliente = cv.id_cliente */
/*                   AND ci.fecha = cv.fecha */
/*                   AND ci.empleado = ? */
/*               ) */
/*             "; */
/*             $parametros[] = $idVeterinario; */
/*         } */
/**/
/*         $sql .= " ORDER BY cv.fecha ASC"; */
/**/
/*         $consulta = $conexion->prepare($sql); */
/*         $consulta->execute($parametros); */
/*         return $consulta->fetchAll(PDO::FETCH_ASSOC); */
/**/
/*     } catch (Exception $error) { */
/*         error_log("Error al obtener las citas de hoy en veterinaria " . $error->getMessage()); */
/*         return []; */
/*     } */
/* } */

function citasHoyVeterinaria(string $fecha, ?int $idVeterinario = null): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT ci.id_cita,
                   ci.fecha,
                   ci.observacion AS motivo_de_consulta,
                   (ci.estado_cita = 'atendida') AS atendido,
                   cl.nombre AS cliente
            FROM citas ci
            INNER JOIN clientes cl ON ci.cliente = cl.id_cliente
            WHERE DATE(ci.fecha) = ?
              AND ci.estado_cita != 'cancelada'
        ";
        $parametros = [$fecha];

        if ($idVeterinario !== null) {
            $sql .= " AND ci.empleado = ?";
            $parametros[] = $idVeterinario;
        }

        $sql .= " ORDER BY ci.id_cita ASC";

        $consulta = $conexion->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log("Error al obtener las citas de hoy en veterinaria " . $error->getMessage());
        return [];
    }
}

/* function citasHoyVeterinaria(string $fecha): array { */
/*     try { */
/*         $conexion = ConexionDB::obtenerConexion(); */
/*         $sql = " */
/*             SELECT cv.id_consulta, cv.fecha, c.nombre AS cliente, cv.motivo_de_consulta, cv.atendido */
/*             FROM consulta_veterinaria cv, clientes c */
/*             WHERE DATE(cv.fecha) = ? AND cv.id_cliente = c.id_cliente */
/*         "; */
/*         $consulta = $conexion -> prepare($sql); */
/*         $consulta -> execute([$fecha]); */
/**/
/*         $resultado = $consulta -> fetchAll(PDO::FETCH_ASSOC); */
/**/
/*         return $resultado; */
/**/
/*     } catch (Exception $error) { */
/*         error_log("Error al obtener las citas de hoy en veterinaria " . $error -> getMessage()); */
/*         return []; */
/*     } */
/* } */

function obtenerVacunas(): array{
    try{
        $conexion=ConexionDB::obtenerConexion();
        /* $sql="select id, nombre, especie from lista_vacunas where estado=1"; */
        $sql="
            SELECT lv.id, lv.nombre, lv.especie, e.especie AS nombre_especie
            FROM lista_vacunas lv, especies e
            WHERE lv.especie = e.id AND lv.estado=1
        ";

        $resultado = $conexion -> query($sql);

        if (!$resultado) {
            return [];
        }

        return $resultado -> fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error){
        error_log("Error al obtener las vacunas ".$error->getMessage());
        return [];
    }
}

function ultimaDesparasitacionMascota(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT DATE(sd.fecha_actual) AS fecha, p.nombre AS producto_utilizado, sd.proxima_aplicacion
            FROM servicio_desparasitacion sd, citas c, productos p
            WHERE sd.id_cita = c.id_cita AND sd.producto_utilizado = p.id_producto AND c.mascota = ?
            ORDER BY sd.fecha_actual DESC, sd.id_desparasitacion DESC
            LIMIT 1          
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_mascota]);

        $resultado = $consulta -> fetch(PDO::FETCH_ASSOC);

        if (!$resultado) {
            return [];
        }

        return $resultado;

    } catch (Exception $error) {
        error_log("Error al obtener la desparasitación de la mascota " . $error -> getMessage());
        return [];
    }
}

function historialVacunasMascota(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT lv.nombre AS vacuna, v.fecha_aplicacion,
                   (SELECT CONCAT(e.nombre, ' ', e.apellido) 
                   FROM empleados e 
                   WHERE e.id_empleado = v.veterinario) AS veterinario
            FROM vacunas v, lista_vacunas lv
            WHERE v.vacuna_puesta = lv.id AND v.id_mascota = ?
            ORDER BY v.fecha_aplicacion IS NULL, v.fecha_aplicacion DESC
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$id_mascota]);

        return $consulta -> fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log("Error al obtener el historial de las vacunas de la mascota " . $error -> getMessage());
        return [];
    }
}

function historialImagenesMascota(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT r.id_radiografia, r.id_consulta, r.ruta, r.fecha_subida, cv.motivo_de_consulta
            FROM radiografias r
            LEFT JOIN ficha_medica fm ON fm.id_ficha = r.id_ficha
            LEFT JOIN consulta_veterinaria cv ON cv.id_consulta = r.id_consulta
            WHERE r.id_mascota = ? OR fm.id_mascota = ?
            ORDER BY r.fecha_subida DESC, r.id_radiografia DESC
        ";
        $consulta = $conexion->prepare($sql);
        $consulta->execute([$id_mascota, $id_mascota]);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $error) {
        error_log("Error al obtener el historial de imágenes: " . $error->getMessage());
        return [];
    }
}

function historialVacunas(int $idVeterinario = 0): array {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "
            SELECT m.id_mascota,
                   m.nombre AS mascota,
                   lv.nombre AS tipo_vacunas,
                   v.fecha_aplicacion,
                   v.lote,
                   v.fecha_proxima
            FROM vacunas v
            INNER JOIN mascotas m
                ON v.id_mascota = m.id_mascota
            INNER JOIN lista_vacunas lv
                ON v.vacuna_puesta = lv.id
            " . ($idVeterinario > 0 ? "WHERE v.veterinario = ?" : "") . "
            ORDER BY v.fecha_aplicacion DESC, v.id_vacuna DESC
        ";

        $consulta = $conexion->prepare($sql);
        $consulta->execute($idVeterinario > 0 ? [$idVeterinario] : []);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log($error->getMessage());
        return [];
    }
}

function historialDesparasitaciones(int $idVeterinario = 0): array {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "
            SELECT m.id_mascota,
                   m.nombre AS mascota,
                   DATE(d.fecha_actual) AS fecha,
                   d.tipo,
                   COALESCE(p.nombre, d.producto_utilizado) AS producto_utilizado,
                   d.dosis,
                   d.proxima_aplicacion
            FROM servicio_desparasitacion d
            INNER JOIN citas c
                ON d.id_cita = c.id_cita
            INNER JOIN mascotas m
                ON c.mascota = m.id_mascota
            LEFT JOIN productos p
                ON d.producto_utilizado = p.id_producto
            " . ($idVeterinario > 0 ? "WHERE d.veterinario = ?" : "") . "
            ORDER BY d.fecha_actual DESC, d.id_desparasitacion DESC
        ";

        $consulta = $conexion->prepare($sql);
        $consulta->execute($idVeterinario > 0 ? [$idVeterinario] : []);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log($error->getMessage());
        return [];
    }
}

// Todas las desparasitaciones de una mascota, la mas reciente primero
function historialDesparasitacionesMascota(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $consulta = $conexion->prepare("
            SELECT DATE(d.fecha_actual) AS fecha,
                   d.tipo,
                   COALESCE(p.nombre, d.producto_utilizado) AS producto_utilizado,
                   d.dosis,
                   d.proxima_aplicacion
            FROM servicio_desparasitacion d
            INNER JOIN citas c ON d.id_cita = c.id_cita
            LEFT JOIN productos p ON d.producto_utilizado = p.id_producto
            WHERE c.mascota = ?
            ORDER BY d.fecha_actual DESC, d.id_desparasitacion DESC
        ");
        $consulta->execute([$id_mascota]);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $error) {
        error_log($error->getMessage());
        return [];
    }
}

function historialFichasMascota(int $id_mascota): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT f.*, CONCAT(e.nombre, ' ', e.apellido) AS veterinario
            FROM ficha_medica f
            LEFT JOIN empleados e ON f.id_veterinario = e.id_empleado
            WHERE f.id_mascota = ?
            ORDER BY f.fecha DESC, f.id_ficha DESC
        ";
        $consulta = $conexion->prepare($sql);
        $consulta->execute([$id_mascota]);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $error) {
        error_log($error->getMessage());
        return [];
    }
}

function estaRepetida(string $nombre, int $especie, ?int $id = null): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "
            SELECT COUNT(*)
            FROM lista_vacunas
            WHERE LOWER(nombre) = LOWER(?) AND especie = ? AND estado = 1 AND id != ?
        ";
        $consulta = $conexion -> prepare($sql);
        $consulta -> execute([$nombre, $especie, $id ?? 0]);

        $resultado = (int) $consulta -> fetchColumn() > 0;

        if (!$resultado) {
            return false;
        }

        return $resultado;

    } catch (Exception $error) {
        error_log("Error al revisar si la vacuna está repetida: " . $error -> getMessage());
        return false;
    }
}

function agregarVacuna(string $nombre, int $especie): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "INSERT INTO lista_vacunas (nombre, especie, estado)
                VALUES (?, ?, 1)";

        $consulta = $conexion->prepare($sql);

        return $consulta->execute([$nombre, $especie]);

    } catch (Exception $error) {
        error_log("Error al agregar vacuna: " . $error->getMessage());
        return false;
    }
}

function obtenerEspecies(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "SELECT id, especie as nombre FROM especies ORDER BY nombre ASC";

        $resultado = $conexion->query($sql);

        if (!$resultado) {
            return [];
        }

        return $resultado->fetchAll(PDO::FETCH_ASSOC);

    } catch (Exception $error) {
        error_log("Error al obtener las especies " . $error->getMessage());
        return [];
    }
}

function editarVacuna(int $id, string $nombre, int $especie): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "update lista_vacunas set nombre = ?, especie = ? WHERE id = ? AND estado = 1";
        $consulta = $conexion->prepare($sql);

        return $consulta->execute([$nombre, $especie, $id]);

    } catch (Exception $error) {
        error_log("Error al editar vacuna: " . $error->getMessage());
        return false;
    }
}


function eliminarVacuna(int $id): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "update lista_vacunas set estado = 0 where id = ? and estado = 1";

        $consulta = $conexion->prepare($sql);

        return $consulta->execute([$id]);

    } catch (Exception $error) {
        error_log("Error al eliminar vacuna: " . $error->getMessage());
        return false;
    }
}

function obtenerIdVeterinario(int $idUsuario): int {
        $conexion = ConexionDB::obtenerConexion();

        $sql = "
            SELECT u.empleado_asociado
            FROM usuarios u
            INNER JOIN empleados e
                ON u.empleado_asociado = e.id_empleado
            WHERE u.id_usuario = ?
            AND u.rol = 'Veterinario'
            AND u.estado = 'Activo'
            AND e.esta_activo = 1
        ";

        $consulta = $conexion->prepare($sql);
        $consulta->execute([$idUsuario]);

        return (int) $consulta->fetchColumn();
    }

//Genera el codigo
function generarCodigoVeterinario(int $idVeterinario): string {
    $conexion = ConexionDB::obtenerConexion();

    $codigo = (string) random_int(10000000, 99999999);

    $sql = "
        INSERT INTO acceso_veterinario
        (veterinario, codigo, fecha_expiracion)
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))
    ";

    $consulta = $conexion->prepare($sql);
    $consulta->execute([$idVeterinario, $codigo]);

    return $codigo;
}

//Validacion para que no se use un codigo ya usado por otro y lo asigna a un veterinario

function validarCodigoVeterinario(string $codigo, int $idVeterinario): ?int {

    $conexion = ConexionDB::obtenerConexion();

    try {
        $conexion->beginTransaction();

        $sql = "
            SELECT id, veterinario, utilizado_por
            FROM acceso_veterinario
            WHERE codigo = ?
            AND fecha_expiracion > NOW()
            AND veterinario != ?
            AND (
                utilizado_por IS NULL
                OR utilizado_por = ?
            )
            FOR UPDATE
        ";

        $consulta = $conexion->prepare($sql);

        $consulta->execute([$codigo,$idVeterinario,$idVeterinario]);

        $resultado = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$resultado) {$conexion->rollBack();return null;}

        $sql = "
            UPDATE acceso_veterinario
            SET utilizado_por = ?
            WHERE id = ?
        ";

        $consulta = $conexion->prepare($sql);

        $consulta->execute([$idVeterinario,$resultado['id']]);

        $conexion->commit();

        return (int) $resultado['id'];

    } catch (Throwable $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();}
        throw $error;
    }
}

//Impide que se usen codigos ya expirados
function obtenerAccesoVeterinario(int $idAcceso, int $idVeterinario): ?array {
    $conexion = ConexionDB::obtenerConexion();

    $sql = "
        SELECT a.veterinario,
               a.fecha_expiracion,
               CONCAT(e.nombre, ' ', e.apellido) AS nombre
        FROM acceso_veterinario a
        INNER JOIN empleados e
            ON a.veterinario = e.id_empleado
        WHERE a.id = ?
        AND a.utilizado_por = ?
        AND a.fecha_expiracion > NOW()
        AND e.esta_activo = 1
        AND EXISTS (
            SELECT 1 FROM usuarios u
            WHERE u.empleado_asociado = e.id_empleado
            AND u.rol = 'veterinario'
            AND u.estado = 'Activo'
        )
    ";

    $consulta = $conexion->prepare($sql);

    $consulta->execute([$idAcceso,$idVeterinario]);

    $resultado = $consulta->fetch(PDO::FETCH_ASSOC);

    return $resultado ?: null;
}


class Veterinaria {

    public static function listaMascotas(?int $idVeterinario=null): array {
        return listaMascotas($idVeterinario);
    }

    public static function obtenerNombreMascota(int $id_mascota): array {
        return obtenerNombreMascota($id_mascota);
    }

    public static function obtenerDatosPropietario(int $id_mascota): array {
        return obtenerDatosPropietario($id_mascota);
    }


    public static function citasHoyVeterinaria(string $fecha, ?int $idVeterinario = null): array {
        return citasHoyVeterinaria($fecha, $idVeterinario);
    }

    public static function obtenerVacunas(): array {
        return obtenerVacunas();
    }

    public static function ultimaDesparasitacionMascota(int $id_mascota): array {
        return ultimaDesparasitacionMascota($id_mascota);
    }

    public static function historialVacunasMascota(int $id_mascota): array {
        return historialVacunasMascota($id_mascota);
    }

    public static function historialImagenesMascota(int $id_mascota): array {
        return historialImagenesMascota($id_mascota);
    }

    public static function historialVacunas(int $idVeterinario = 0): array {
        return historialVacunas($idVeterinario);
    }

    public static function estaRepetida(string $nombre, int $especie, ?int $id = null): bool {
        return estaRepetida($nombre, $especie, $id);
    }

    public static function obtenerEspecies(): array {
        return obtenerEspecies();
    }

    public static function agregarVacuna(string $nombre, int $especie): bool {
        return agregarVacuna($nombre, $especie);
    }

    public static function editarVacuna(int $id, string $nombre, int $especie): bool {
    return editarVacuna($id, $nombre, $especie);
    }
    
    public static function eliminarVacuna(int $id): bool {
        return eliminarVacuna($id);
    }

    public static function obtenerIdVeterinario(int $idUsuario): int {
        return obtenerIdVeterinario($idUsuario);
    }

    public static function historialDesparasitacionesMascota(int $id_mascota): array {
        return historialDesparasitacionesMascota($id_mascota);
    }
    public static function historialDesparasitaciones(int $idVeterinario = 0): array {
        return historialDesparasitaciones($idVeterinario);
    }

    public static function historialFichasMascota(int $id_mascota): array {
        return historialFichasMascota($id_mascota);
    }

    public static function generarCodigoVeterinario(int $id): string {
        return generarCodigoVeterinario($id);
    }

    public static function validarCodigoVeterinario(string $codigo,int $id): ?int {
        return validarCodigoVeterinario($codigo, $id);
    }

    public static function obtenerAccesoVeterinario(int $idAcceso,int $id): ?array {
        return obtenerAccesoVeterinario($idAcceso, $id);
    }
}

?>
