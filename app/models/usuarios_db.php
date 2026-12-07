<?php
declare(strict_types=1);
if (file_exists(__DIR__ . '/conexion_db.php'))
{
    require_once __DIR__ . '/conexion_db.php';
}
elseif (file_exists(__DIR__ . '/../../conexion_db.php'))
{
    require_once __DIR__ . '/../../conexion_db.php';
}
class UsuariosDB
{
    // Un empleado solo puede tener un usuario
    public static function empleadoTieneOtroUsuario(PDO $conexion, ?int $empleado, int $idUsuario = 0): bool
    {
        if ($empleado === null) {
            return false;
        }
        $stmt = $conexion->prepare('SELECT COUNT(*) FROM usuarios WHERE empleado_asociado = ? AND id_usuario <> ?');
        $stmt->execute([$empleado, $idUsuario]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function validarCombinacionRolPuesto(PDO $conexion, ?int $empleado, string $rol): bool
    {
        $rolNormalizado = strtolower(trim($rol));

        if ($rolNormalizado === 'cliente') {
            return $empleado === null;
        }
        if ($empleado === null || $empleado < 0) {
            return false;
        }

        $stmt = $conexion->prepare('SELECT puesto FROM empleados WHERE id_empleado = ? AND esta_activo = 1 LIMIT 1');
        $stmt->execute([$empleado]);
        $puesto = $stmt->fetchColumn();
        if (!is_string($puesto))
        {
            return false;
        }

        $combinaciones = [
            'admin' => ['Administrador','Gerente'],
            'veterinario' => ['Veterinario', 'Veterinario/a'],
            'vendedor' => ['Vendedor'],
            'estilista' => ['Estilista'],
            'recepcionista' => ['Recepcionista'],
            'hotelero' => ['Hotelero'],
            'cajero' => ['Cajero']
        ];

        return isset($combinaciones[$rolNormalizado])
            && in_array($puesto, $combinaciones[$rolNormalizado], true);
    }
    
    public static function obtenerTodosUsuarios(PDO $conexion): array
    {
        // Ultimo acceso de clientes: solo si la base ya tiene la columna clientes.ultimo_acceso
        $accesoCliente = 'NULL';
        try {
            if ($conexion->query("SHOW COLUMNS FROM clientes LIKE 'ultimo_acceso'")->fetch()) {
                $accesoCliente = 'c.ultimo_acceso';
            }
        } catch (Throwable $e) {
            $accesoCliente = 'NULL';
        }

        $sql = "SELECT  u.id_usuario AS id_registro,
                        CONCAT('usr_', u.id_usuario) AS clave_fila,
                        'sistema' AS origen,
                        u.usuario,
                        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', e.nombre, e.apellido)), ''), 'Sin empleado') AS nombre_asociado,
                        LOWER(COALESCE(u.rol, '')) AS rol,
                        u.fecha_creacion,
                        u.ultimo_acceso,
                        LOWER(COALESCE(u.estado, '')) AS estado
            FROM usuarios u
            LEFT JOIN empleados e ON u.empleado_asociado = e.id_empleado
            UNION ALL
            SELECT      c.id_cliente AS id_registro,
                        CONCAT('cli_', c.id_cliente) AS clave_fila,
                        'cliente' AS origen,
                        c.usuario,
                        TRIM(CONCAT_WS(' ', c.nombre, c.apellido)) AS nombre_asociado,
                        'cliente' AS rol,
                        c.fecha_registro AS fecha_creacion,
                        " . $accesoCliente . " AS ultimo_acceso,
                        CASE WHEN c.esta_activo = 1 THEN 'activo' ELSE 'inactivo' END AS estado
            FROM clientes c
            WHERE c.usuario IS NOT NULL AND TRIM(c.usuario) <> ''
            ORDER BY fecha_creacion DESC, id_registro DESC";

        try
        {
            $stmt = $conexion->query($sql);
            return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        }
        catch (Throwable $e)
        {
            return [];
        }
    }

    // Empleado ligado al usuario (null si no tiene)
    public static function empleadoDeUsuario (int $id) : ?int
    {
        $conexion = ConexionDB::obtenerConexion();
        $consulta = $conexion -> prepare("SELECT empleado_asociado FROM usuarios WHERE id_usuario = ?");
        $consulta -> execute([$id]);
        $empleado = $consulta -> fetchColumn();
        return ($empleado === false || $empleado === null || (int)$empleado <= 0) ? null : (int)$empleado;
    }

    // Desactiva el usuario y, si tiene empleado, tambien da de baja al empleado (todo o nada).
    // Las reglas de baja del empleado (caja abierta, citas pendientes) se revisan antes en el controlador.
    public static function eliminar (int $id) : bool
    {
        $conexion = ConexionDB::obtenerConexion();
        try
        {
            $conexion -> beginTransaction();
            $empleado = self::empleadoDeUsuario($id);
            $consulta = $conexion -> prepare(
            "
            UPDATE usuarios
            SET estado = 'inactivo'
            WHERE id_usuario = ?
            AND estado = 'activo'
            "
            );
            $consulta -> execute([$id]);
            if ($empleado !== null) {
                $conexion -> prepare("UPDATE empleados SET esta_activo = 0 WHERE id_empleado = ?") -> execute([$empleado]);
            }
            $conexion -> commit();
            return true;
        }
        catch (Exception $error) {
            if ($conexion -> inTransaction()) {
                $conexion -> rollBack();
            }
            return false;
        }
    }

    public static function insertar(int $id, string $nuevo_usuario, string $nueva_password, ?int $empleado, string $rol, string $estado)
    {
        $conexion = ConexionDB::obtenerConexion();
        try
        {
            $empleado_asociado = ($empleado !== null && $empleado > 0) ? $empleado : null;
            $passwordLimpia = trim($nueva_password);
            if ($passwordLimpia !== '')
            {
                $password_hash = password_hash($passwordLimpia, PASSWORD_DEFAULT);
                $stmt = $conexion->prepare("UPDATE usuarios SET usuario = ?, contrasena = ?, empleado_asociado = ?, rol = ?, estado = ? WHERE id_usuario = ?");
                $stmt->execute([$nuevo_usuario, $password_hash, $empleado_asociado, $rol, $estado, $id]);
            }
            else
            {
                $stmt = $conexion->prepare("UPDATE usuarios SET usuario = ?, empleado_asociado = ?, rol = ?, estado = ? WHERE id_usuario = ?");
                $stmt->execute([$nuevo_usuario, $empleado_asociado, $rol, $estado, $id]);
            }

            $_SESSION['mensaje'] = "Usuario actualizado con éxito.";
        }
        catch (PDOException $e)
        {
            if ((string)$e->getCode() === '23000' && isset($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062)
            {
                $_SESSION['error'] = "El nombre de usuario '$nuevo_usuario' ya existe.";
            }
            else
            {
                $_SESSION['error'] = "Error al actualizar el usuario: " . $e->getMessage();
            }
            header("Location: ../views/editar_usuarios.php?id_usuario=" . $id);
            exit();
        }
    }

    public static function empleados_disponibles()
    {
        $conexion=ConexionDB::obtenerConexion();
        try {
            $query="SELECT e.id_empleado, e.nombre, e.puesto
                    FROM empleados e 
                    LEFT JOIN usuarios u ON e.id_empleado = u.empleado_asociado 
                    WHERE u.empleado_asociado IS NULL AND e.esta_activo = 1";
            $stmt = $conexion->query($query);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    public static function empleados_disponibles_editar(int $id_usuario)
    {
        $conexion = ConexionDB::obtenerConexion();
        try {
            // Trae los empleados activos que no tienen usuario, 
            // OR (o bien) el empleado que ya tiene asignado este usuario en específic.
            $query =   "SELECT id_empleado, nombre, puesto FROM empleados 
                        WHERE (id_empleado NOT IN (SELECT empleado_asociado FROM usuarios WHERE empleado_asociado IS NOT NULL)
                        OR id_empleado = (SELECT empleado_asociado FROM usuarios WHERE id_usuario = :id_usuario))
                        AND esta_activo = 1";
            
            $stmt = $conexion->prepare($query);
            $stmt->bindParam(':id_usuario', $id_usuario, PDO::PARAM_INT);
            $stmt->execute();
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }
    public static function insertar_clientes(string $nuevo_usuario, string $nueva_password, ?int $empleado, string $rol, string $permisos, string $estado)
    {
        $conexion=ConexionDB::obtenerConexion();
        try
        {
            $empleado=trim($_POST['empleado_asociado']??'');
            $empleado_asociado=($empleado !== '' && $empleado !== '0')?(int)$empleado : null;
            $base=$conexion->prepare("INSERT INTO usuarios (id_usuario, usuario, contrasena, empleado_asociado, rol, permisos, estado) 
                                    VALUES ((SELECT COALESCE(MAX(id_usuario), 0) + 1 FROM usuarios AS u), ?, ?, ?, ?, ?, ?)");
            // La contrasena siempre se guarda cifrada
            $base->execute([$nuevo_usuario, password_hash($nueva_password, PASSWORD_DEFAULT), $empleado_asociado, $rol, $permisos, $estado]);

            $_SESSION['mensaje']="Usuario actualizado con éxito.";
        }
        catch (PDOException $e)
        {
            $_SESSION['error']="Error al actualizar el usuario: " . $e->getMessage();
        }
    }

    public static function buscarCorreo(string $correo)
    {
        $conexion=ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT id_cliente AS id, nombre, 'cliente' AS tipo FROM clientes WHERE correo = ?
                                UNION
                                SELECT id_empleado AS id, nombre, 'empleado' AS tipo FROM empleados WHERE correo = ?");
        $stmt->execute([$correo,$correo]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function tipoUsuario(string $tipo, string $token, string $expiracion, string $correo)
    {
        $conexion=ConexionDB::obtenerConexion();
        if ($tipo === 'cliente')
        {
            $update = $conexion->prepare("UPDATE clientes SET token_recuperacion = ?, token_expiracion = ? WHERE correo = ?");
        }
        else
        {
            $update = $conexion->prepare("UPDATE empleados SET token_recuperacion = ?, token_expiracion = ? WHERE correo = ?");
        }

        $update->execute([$token, $expiracion, $correo]);
        return $update;
    }

    public static function tipoContraseña(string $tipo,string $token,string $nuevoPassword,string $nombre_usuario)
    {
        $conexion=ConexionDB::obtenerConexion();
        if ($tipo === 'cliente')
        {
            $stmt = $conexion->prepare("SELECT id_cliente FROM clientes WHERE token_recuperacion = ? AND token_expiracion > NOW()");
            $stmt->execute([$token]);
            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($usuario)
            {
                // Solo cambia la contrasena del cliente dueno del enlace (cifrada), y solo si el usuario es el suyo
                $update = $conexion->prepare("UPDATE clientes SET contrasena = ?, token_recuperacion = NULL, token_expiracion = NULL WHERE id_cliente = ? AND usuario = ?");
                $update->execute([password_hash($nuevoPassword, PASSWORD_DEFAULT), $usuario['id_cliente'], $nombre_usuario]);
                if ($update->rowCount() === 0) {
                    return false;
                }
            }
        }
        else
        {
            $stmt = $conexion->prepare("SELECT id_empleado FROM empleados WHERE token_recuperacion = ? AND token_expiracion > NOW()");
            $stmt->execute([$token]);
            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($usuario)
            {
                // Solo cambia la contrasena del usuario del empleado dueno del enlace (cifrada)
                $update = $conexion->prepare("UPDATE usuarios SET contrasena = ? WHERE usuario = ? AND empleado_asociado = ?");
                $update->execute([password_hash($nuevoPassword, PASSWORD_DEFAULT), $nombre_usuario, $usuario['id_empleado']]);
                if ($update->rowCount() === 0) {
                    return false;
                }
                $update = $conexion->prepare("UPDATE empleados SET token_recuperacion = NULL, token_expiracion = NULL WHERE id_empleado = ?");
                $update->execute([$usuario['id_empleado']]);
            }
        }
        return $usuario;
    }

    public static function buscarToken(string $token)
    {
        $conexion=ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT id_cliente AS id, 'cliente' AS tipo FROM clientes WHERE token_recuperacion = ? AND token_expiracion > NOW()
                                    UNION
                                    SELECT id_empleado AS id, 'empleado' AS tipo FROM empleados WHERE token_recuperacion = ? AND token_expiracion > NOW()");
        $stmt->execute([$token, $token]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function obtenerUsuario(string $usuario)
    {
        $conexion=ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT usuario FROM usuarios WHERE usuario = ?");
        $stmt->execute([$usuario]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function usuario_ID(int $id)
    {
        $conexion=ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT * FROM usuarios WHERE id_usuario = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

?>