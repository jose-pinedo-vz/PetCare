<?php
declare(strict_types = 1);
require_once __DIR__ . '/conexion_db.php';

class Empleados {

    // si sale 1 es que ya esta registrado
    public static function estaRegistrado(string $correo, string $telefono, ?int $id_empleado = null): bool {
      try {
        $conexion = ConexionDB::obtenerConexion();

        // si se agregara un nuevo empleado
        if ($id_empleado === null) {
          $consulta = $conexion -> prepare(
            "
            SELECT COUNT(*)
            FROM empleados
            WHERE correo = ? OR telefono = ?
            "
          );
          $consulta -> execute([$correo, $telefono]);
        }

        // si es edicion
        else {
          $consulta = $conexion -> prepare (
            "
            SELECT COUNT(*)
            FROM empleados
            WHERE (correo = ? OR telefono = ?) AND id_empleado != ?
            "
          );
          $consulta -> execute ([$correo, $telefono, $id_empleado]);
        }

        $total = $consulta -> fetchColumn();

        if ($total > 0) {
            return true;
        } else {
          return false;
        }

      } catch (Exception $error) {
        return false;
      }

    }

    public static function cedulaRegistrada(int $cedula, ?int $id_empleado = null): bool {
      try {
        $conexion = ConexionDB::obtenerConexion();
        if ($id_empleado === null) {
          $consulta = $conexion->prepare(
            "SELECT COUNT(*) FROM empleados WHERE num_cedula_profesional = ?"
          );
          $consulta->execute([$cedula]);
        } else {
          $consulta = $conexion->prepare(
            "SELECT COUNT(*) FROM empleados WHERE num_cedula_profesional = ? AND id_empleado != ?"
          );
          $consulta->execute([$cedula, $id_empleado]);
        }
        return (int)$consulta->fetchColumn() > 0;
      } catch (Exception $error) {
        return false;
      }
    }

    public static function generarIdEmpleados(PDO $db): int {
        try {
        // Consultamos el ID máximo actual y le sumamos 1
        $stmt = $db->query("SELECT COALESCE(MAX(id_empleado), 0) + 1 FROM empleados");
        return (int) $stmt->fetchColumn();
             }
    catch (PDOException $e) {
        return 1;
    }
    }

    public static function obtenerTodos(): array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta_obtener = $conexion -> query(
            "
            SELECT *
            FROM empleados
            WHERE esta_activo=1
            ORDER BY id_empleado DESC
            "
            );

            return $consulta_obtener -> fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $error) {
            return [];
        }
    }

    public static function obtenerporId(int $id) : ?array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta = $conexion -> prepare(
            "
            SELECT *
            FROM empleados
            WHERE id_empleado = ?
            "
            );
            $consulta -> execute([$id]);

            $empleado = $consulta -> fetch(PDO::FETCH_ASSOC);
            return $empleado ? : null;
        }
        catch (Exception $error) {
            return null;
        }
    }

    public static function insertar(array $datos) : array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $id = self::generarIdEmpleados($conexion);

            $consulta_sql = "
                INSERT INTO empleados (
                    id_empleado, nombre, apellido, telefono, correo, calle,
                    numero_exterior, numero_interior, colonia, ciudad, estado,
                    codigo_postal, puesto, especialidad, num_cedula_profesional,
                    Fecha_de_contratacion, horario
                )
                VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?
                )
            ";

            $consulta = $conexion -> prepare($consulta_sql);
            $consulta -> execute([
                $id,
                $datos['nombre'],
                $datos['apellido'],
                $datos['telefono'],
                $datos['correo'],
                $datos['calle'],
                $datos['numero_exterior'],
                !empty($datos['numero_interior']) ? $datos['numero_interior'] : null,
                $datos['colonia'],
                $datos['ciudad'],
                $datos['estado'],
                $datos['codigo_postal'],
                $datos['puesto'],
                !empty($datos['especialidad']) ? $datos['especialidad'] : null,
                !empty($datos['num_cedula_profesional']) ? $datos['num_cedula_profesional'] : null,
                !empty($datos['Fecha_de_contratacion']) ? $datos['Fecha_de_contratacion'] : null,
                $datos['horario'],
            ]);

            return ['exito' => true, 'mensaje' => 'Empleado guardado con exito'];
        }
        catch (Exception $error) {
            return ['exito' => false, 'mensaje' => $error -> getMessage()];
        }
    }

    public static function actualizar(int $id, array $datos) : array {
        try {
            $conexion = ConexionDB::obtenerConexion();

            $consulta_sql = "
                UPDATE empleados SET
                    nombre = ?, apellido = ?, telefono = ?, correo = ?, calle = ?,
                    numero_exterior = ?, numero_interior = ?, colonia = ?, ciudad = ?, estado = ?,
                    codigo_postal = ?, puesto = ?, especialidad = ?, num_cedula_profesional = ?,
                    Fecha_de_contratacion = ?, horario = ?
                WHERE id_empleado = ?
            ";

            $consulta = $conexion -> prepare($consulta_sql);
            $consulta -> execute([
                $datos['nombre'],
                $datos['apellido'],
                $datos['telefono'],
                $datos['correo'],
                $datos['calle'],
                $datos['numero_exterior'],
                !empty($datos['numero_interior']) ? $datos['numero_interior'] : null,
                $datos['colonia'],
                $datos['ciudad'],
                $datos['estado'],
                $datos['codigo_postal'],
                $datos['puesto'],
                !empty($datos['especialidad']) ? $datos['especialidad'] : null,
                !empty($datos['num_cedula_profesional']) ? $datos['num_cedula_profesional'] : null,
                !empty($datos['Fecha_de_contratacion']) ? $datos['Fecha_de_contratacion'] : null,
                $datos['horario'],
                $id
            ]);

            return ['exito' => true, 'mensaje' => 'Empleado actualizado con exito'];
        } catch (Exception $error) {
            return ['exito' => false, 'mensaje' => $error -> getMessage()];
        }
    }

    public static function eliminar (int $id) : bool {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta = $conexion -> prepare(
            "
            UPDATE empleados
            SET esta_activo = 0
            WHERE id_empleado = ?
            AND esta_activo = 1
            "
            );
            return $consulta -> execute([$id]);
        }
        catch (Exception $error) {
            return false;
        }
    }

    // Nombres de usuario del sistema vinculados al empleado
    public static function Usuarios_de_empleado (int $id_empleado) : array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta = $conexion -> prepare("SELECT usuario FROM usuarios WHERE empleado_asociado = ? ORDER BY usuario");
            $consulta -> execute([$id_empleado]);
            return $consulta -> fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Exception $error) {
            error_log("Error al consultar usuarios del empleado: " . $error -> getMessage());
            return [];
        }
    }

    // Motivo por el que el empleado NO se puede dar de baja (misma idea que con clientes), o null si si se puede
    public static function motivoNoEliminable (int $id_empleado) : ?string {
        try {
            $conexion = ConexionDB::obtenerConexion();

            $consulta = $conexion -> prepare("SELECT COUNT(*) FROM corte_de_caja WHERE empleado_apertura = ? AND estado = 'abierto'");
            $consulta -> execute([$id_empleado]);
            if ((int) $consulta -> fetchColumn() > 0) {
                return 'tiene una caja abierta. Primero debe cerrar su caja en Corte de caja.';
            }

            $consulta = $conexion -> prepare("SELECT COUNT(*) FROM citas WHERE empleado = ? AND estado_cita = 'pendiente'");
            $consulta -> execute([$id_empleado]);
            $citas = (int) $consulta -> fetchColumn();
            if ($citas > 0) {
                return 'tiene ' . $citas . ($citas === 1 ? ' cita pendiente' : ' citas pendientes') . '. Primero se deben atender, cancelar o reprogramar con otro responsable.';
            }
            return null;
        } catch (Exception $error) {
            error_log("Error al revisar si el empleado se puede dar de baja: " . $error -> getMessage());
            return 'no se pudo revisar si tiene caja abierta o citas pendientes. Intenta de nuevo.';
        }
    }

    // Da de baja al empleado y desactiva su usuario (todo o nada).
    // Devuelve ['exito' => bool, 'usuarios' => nombres de usuario desactivados]
    public static function Cambiar_estado_empleado (int $id_empleado) : array {
        $conexion = ConexionDB::obtenerConexion();
        try {
            $conexion -> beginTransaction();

            $consulta = $conexion -> prepare("SELECT usuario FROM usuarios WHERE empleado_asociado = ? ORDER BY usuario");
            $consulta -> execute([$id_empleado]);
            $usuarios = $consulta -> fetchAll(PDO::FETCH_COLUMN) ?: [];

            $conexion -> prepare("
                UPDATE empleados
                SET esta_activo = 0
                WHERE id_empleado = ?
            ") -> execute([$id_empleado]);

            // El usuario del empleado tambien se da de baja (se desactiva y queda ligado al empleado)
            $conexion -> prepare("
                UPDATE usuarios
                SET estado = 'inactivo'
                WHERE empleado_asociado = ?
            ") -> execute([$id_empleado]);

            $conexion -> commit();
            return ['exito' => true, 'usuarios' => $usuarios];
        } catch (Exception $error) {
            if ($conexion -> inTransaction()) {
                $conexion -> rollBack();
            }
            error_log("Error al dar de baja al empleado: " . $error -> getMessage());
            return ['exito' => false, 'usuarios' => []];
        }
    }

    // Empleados eliminados (para poder reactivarlos)
    public static function listarEliminados() : array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta = $conexion -> query("SELECT id_empleado, nombre, apellido, telefono, correo, puesto FROM empleados WHERE esta_activo = 0 ORDER BY nombre, apellido");
            return $consulta -> fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $error) {
            return [];
        }
    }

    // Vuelve a activar al empleado; su usuario se activa aparte en Usuarios
    public static function reactivar(int $id_empleado) : bool {
        $conexion = ConexionDB::obtenerConexion();
        $consulta = $conexion -> prepare("UPDATE empleados SET esta_activo = 1 WHERE id_empleado = ? AND esta_activo = 0");
        $consulta -> execute([$id_empleado]);
        return $consulta -> rowCount() > 0;
    }

    public static function Listar_empleados_activos() : array {
        try {
            $conexion = ConexionDB::obtenerConexion();
            $consulta_sql = "
                SELECT id_empleado, nombre, apellido, telefono, correo, puesto, especialidad,
                       num_cedula_profesional, Fecha_de_contratacion, horario
                FROM empleados
                WHERE esta_activo = 1
                ORDER BY id_empleado
            ";

            $consulta = $conexion -> query($consulta_sql);
            if ($consulta instanceof PDOStatement) {
                return $consulta -> fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            return [];
        } catch (Throwable $error) {
            try {
                $conexion = ConexionDB::obtenerConexion();
                $consulta = $conexion -> query("SELECT * FROM empleados ORDER BY id_empleado");
                if ($consulta instanceof PDOStatement) {
                    return $consulta -> fetchAll(PDO::FETCH_ASSOC) ?: [];
                }
                return [];
            } catch (Throwable $e) {
                return [];
            }
        }
    }
}

?>
