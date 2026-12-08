<?php
declare(strict_types=1);

if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}

class Cliente
{
    // Cliente que usa el punto de venta para "Publico en general" (ver controllers/ventas.php):
    // no sale en las listas ni se edita, elimina o se le dan mascotas o citas
    public const ID_PUBLICO = 11;

    public static function estaRegistrado(string $correo, string $telefono, ?int $id_cliente = null): bool {
        try {
            $conexion = ConexionDB::obtenerConexion();

            if ($id_cliente === null) {
                $consulta = $conexion -> prepare(
                    "
                        SELECT COUNT(*)
                        FROM clientes
                        WHERE (correo = ? OR telefono = ?) 
                    "
                    /* WHERE (correo = ? OR telefono = ?) AND esta_activo = 1 */
                );
                $consulta -> execute([$correo, $telefono]);
            }

            else {
                $consulta = $conexion -> prepare(
                    "
                        SELECT COUNT(*)
                        FROM clientes
                        WHERE (correo = ? OR telefono = ?) AND id_cliente != ?
                    "
                    /* WHERE (correo = ? OR telefono = ?) AND id_cliente != ? AND esta_activo = 1 */
                );
                $consulta -> execute([$correo, $telefono, $id_cliente]);
            }

            $total = $consulta -> fetchColumn();

            if ($total > 0) {
                return true;
            } else {
                return false; 
            }

        } catch (Exception $error) {
            error_log("Error al revisar si el cliente está registrado: " . $error -> getMessage());
            return false;
        }
    }

    public static function rfcRegistrado(string $rfc, ?int $id_cliente = null): bool
    {
        if (trim($rfc) === '') {
            return false;
        }
        try {
            $db = ConexionDB::obtenerConexion();
            $sql = "SELECT COUNT(*) FROM clientes WHERE UPPER(rfc) = UPPER(?)";
            $params = [trim($rfc)];
            if ($id_cliente !== null) {
                $sql .= " AND id_cliente != ?";
                $params[] = $id_cliente;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    public static function generarIdCliente(PDO $db): int
    {
         try {
        // Consultamos el ID máximo actual y le sumamos 1
        $stmt = $db->query("SELECT COALESCE(MAX(id_cliente), 0) + 1 FROM clientes");
        return (int) $stmt->fetchColumn();
            } 
    catch (PDOException $e) {
        return 1;
    }
    }

    public static function obtenerTodos(): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $query = "SELECT * FROM clientes where esta_activo=1 AND id_cliente <> " . self::ID_PUBLICO . " ORDER BY id_cliente DESC";
            $stmt = $db->query($query);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    // Guarda la fecha del ultimo inicio de sesion del cliente (columna clientes.ultimo_acceso)
    public static function registrarUltimoAcceso(int $idCliente): void
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $db->prepare("UPDATE clientes SET ultimo_acceso = NOW() WHERE id_cliente = ?")->execute([$idCliente]);
        } catch (Exception $e) {
            // Si la columna aun no existe en la base, el inicio de sesion sigue normal
            error_log("Cliente::registrarUltimoAcceso: " . $e->getMessage());
        }
    }

    // Vuelve a activar un cliente eliminado
    public static function reactivar(int $id): bool
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare("UPDATE clientes SET esta_activo = 1 WHERE id_cliente = ? AND esta_activo = 0");
            $stmt->execute([$id]);
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            return false;
        }
    }

    // Nombres de las mascotas activas de cada cliente (detalle del cliente)
    public static function mascotasPorCliente(): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->query("SELECT id_cliente, GROUP_CONCAT(nombre ORDER BY nombre SEPARATOR ', ') AS mascotas
                                FROM mascotas WHERE esta_activo = 1 AND id_cliente IS NOT NULL
                                GROUP BY id_cliente");
            return $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    public static function obtenerEliminados(): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->query("SELECT * FROM clientes WHERE esta_activo = 0 AND id_cliente <> " . self::ID_PUBLICO . " ORDER BY id_cliente DESC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    public static function obtenerPorId(int $id): ?array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare("SELECT * FROM clientes WHERE id_cliente = ?");
            $stmt->execute([$id]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            return $cliente ?: null;
        } catch (Exception $e) {
            return null;
        }
    }

    public static function insertar(array $datos): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $id = self::generarIdCliente($db);

            $sql = "INSERT INTO clientes (
                id_cliente, nombre, apellido, fecha_nacimiento, sexo,
                telefono, telefono_alternativo, correo, calle, numero_exterior,
                numero_interior, colonia, ciudad, estado, codigo_postal,
                rfc, contacto_emergencia, telefono_emergencia, observaciones
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?
            )";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                $id,
                $datos['nombre'],
                $datos['apellido'],
                !empty($datos['fecha_nacimiento']) ? $datos['fecha_nacimiento'] : null,
                !empty($datos['sexo']) ? $datos['sexo'] : null,
                $datos['telefono'],
                !empty($datos['telefono_alternativo']) ? $datos['telefono_alternativo'] : null,
                $datos['correo'],
                $datos['calle'],
                $datos['numero_exterior'],
                !empty($datos['numero_interior']) ? $datos['numero_interior'] : null,
                $datos['colonia'],
                $datos['ciudad'],
                $datos['estado'],
                $datos['codigo_postal'],
                !empty($datos['rfc']) ? $datos['rfc'] : null,
                $datos['contacto_emergencia'],
                $datos['telefono_emergencia'],
                !empty($datos['observaciones']) ? $datos['observaciones'] : null
            ]);

            return ['exito' => true, 'id' => $id, 'mensaje' => 'Cliente registrado con éxito'];
        } catch (Exception $e) {
            return ['exito' => false, 'id' => null, 'mensaje' => $e->getMessage()];
        }
    }

    // cliente nuevo desde la pagina publica "Crear mi cuenta".
    // La contrasena debe llegar encriptada (password_hash)
    public static function registrarCuenta(array $datos): array
    {
        try {
            $db = ConexionDB::obtenerConexion();

            $existe = $db->prepare("SELECT COUNT(*) FROM clientes WHERE usuario = ?");
            $existe->execute([$datos['usuario']]);
            if ((int) $existe->fetchColumn() > 0) {
                return ['exito' => false, 'id' => null, 'mensaje' => 'Ese nombre de usuario ya está en uso.'];
            }

            // el login es compartido: tampoco puede coincidir con el usuario de un empleado
            $existeEmpleado = $db->prepare("SELECT COUNT(*) FROM usuarios WHERE usuario = ?");
            $existeEmpleado->execute([$datos['usuario']]);
            if ((int) $existeEmpleado->fetchColumn() > 0) {
                return ['exito' => false, 'id' => null, 'mensaje' => 'Ese nombre de usuario ya está en uso.'];
            }

            $id = self::generarIdCliente($db);

            $sql = "INSERT INTO clientes (
                id_cliente, nombre, apellido, telefono, correo, calle, estado,
                contacto_emergencia, telefono_emergencia, usuario, contrasena
            ) VALUES (?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?)";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                $id,
                $datos['nombre'],
                $datos['apellido'],
                $datos['telefono'],
                $datos['correo'],
                !empty($datos['direccion']) ? $datos['direccion'] : '',
                $datos['contacto_emergencia'],
                $datos['telefono_emergencia'],
                $datos['usuario'],
                $datos['contrasena']
            ]);

            return ['exito' => true, 'id' => $id, 'mensaje' => 'Cuenta creada con éxito'];
        } catch (Exception $e) {
            error_log('Error en Cliente::registrarCuenta: ' . $e->getMessage());
            return ['exito' => false, 'id' => null, 'mensaje' => 'No se pudo crear la cuenta. Intenta de nuevo.'];
        }
    }

    // buscar un cliente activo por su nombre de usuario
    public static function obtenerPorUsuario(string $usuario): ?array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare("SELECT id_cliente, nombre, contrasena FROM clientes WHERE usuario = ? AND esta_activo = 1");
            $stmt->execute([$usuario]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            return $cliente ?: null;
        } catch (Exception $e) {
            error_log('Error en Cliente::obtenerPorUsuario: ' . $e->getMessage());
            return null;
        }
    }

    public static function actualizar(int $id, array $datos): array
    {
        try {
            $db = ConexionDB::obtenerConexion();

            $sql = "UPDATE clientes SET 
                nombre = ?, apellido = ?, fecha_nacimiento = ?, sexo = ?,
                telefono = ?, telefono_alternativo = ?, correo = ?, calle = ?,
                numero_exterior = ?, numero_interior = ?, colonia = ?, ciudad = ?,
                estado = ?, codigo_postal = ?, rfc = ?, contacto_emergencia = ?,
                telefono_emergencia = ?, observaciones = ?
                WHERE id_cliente = ?";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                $datos['nombre'],
                $datos['apellido'],
                !empty($datos['fecha_nacimiento']) ? $datos['fecha_nacimiento'] : null,
                !empty($datos['sexo']) ? $datos['sexo'] : null,
                $datos['telefono'],
                !empty($datos['telefono_alternativo']) ? $datos['telefono_alternativo'] : null,
                $datos['correo'],
                $datos['calle'],
                $datos['numero_exterior'],
                !empty($datos['numero_interior']) ? $datos['numero_interior'] : null,
                $datos['colonia'],
                $datos['ciudad'],
                $datos['estado'],
                $datos['codigo_postal'],
                !empty($datos['rfc']) ? $datos['rfc'] : null,
                $datos['contacto_emergencia'],
                $datos['telefono_emergencia'],
                !empty($datos['observaciones']) ? $datos['observaciones'] : null,
                $id
            ]);

            return ['exito' => true, 'mensaje' => 'Cliente actualizado con éxito'];
        } catch (Exception $e) {
            return ['exito' => false, 'mensaje' => $e->getMessage()];
        }
    }

    // Mi perfil (cliente): actualiza los datos que el cliente puede cambiar
    // (no toca id, contraseña, fecha de registro, esta_activo, observaciones ni tokens)
    public static function actualizarPerfil(int $id, array $datos): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "UPDATE clientes SET
                    usuario = ?, nombre = ?, apellido = ?, fecha_nacimiento = ?, sexo = ?, rfc = ?,
                    telefono = ?, telefono_alternativo = ?, correo = ?,
                    calle = ?, numero_exterior = ?, numero_interior = ?, colonia = ?,
                    ciudad = ?, estado = ?, codigo_postal = ?,
                    contacto_emergencia = ?, telefono_emergencia = ?
                 WHERE id_cliente = ?"
            );
            // Los opcionales vacíos se guardan como NULL (estado no acepta NULL, va vacío)
            $nulo = fn(string $campo) => ($datos[$campo] ?? '') !== '' ? $datos[$campo] : null;
            $stmt->execute([
                $datos['usuario'],
                $datos['nombre'],
                $datos['apellido'],
                $nulo('fecha_nacimiento'),
                $nulo('sexo'),
                $nulo('rfc'),
                $datos['telefono'],
                $nulo('telefono_alternativo'),
                $datos['correo'],
                $nulo('calle'),
                $nulo('numero_exterior'),
                $nulo('numero_interior'),
                $nulo('colonia'),
                $nulo('ciudad'),
                $datos['estado'] ?? '',
                $nulo('codigo_postal'),
                $datos['contacto_emergencia'],
                $datos['telefono_emergencia'],
                $id
            ]);
            return ['exito' => true, 'mensaje' => 'Tus datos se guardaron correctamente.'];
        } catch (Exception $e) {
            error_log('Error en Cliente::actualizarPerfil: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'No se pudieron guardar tus datos. Intenta de nuevo.'];
        }
    }

    // Mi perfil (cliente): cambia la contraseña (recibe la contraseña ya encriptada)
    public static function actualizarContrasena(int $id, string $contrasenaHash): bool
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare("UPDATE clientes SET contrasena = ? WHERE id_cliente = ?");
            return $stmt->execute([$contrasenaHash, $id]);
        } catch (Exception $e) {
            error_log('Error en Cliente::actualizarContrasena: ' . $e->getMessage());
            return false;
        }
    }

    public static function motivoNoEliminable(int $id): ?string
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare("SELECT COUNT(*) FROM citas WHERE cliente = ? AND estado_cita = 'pendiente'");
            $stmt->execute([$id]);
            if ((int) $stmt->fetchColumn() > 0) {
                return 'No se puede eliminar el cliente porque tiene citas pendientes.';
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM hotel WHERE cliente = ? AND LOWER(TRIM(estado)) IN ('por pagar', 'pagado', 'activo', 'pendiente de pago', 'pendiente cartilla', 'confirmada', 'en jaula')");
            $stmt->execute([$id]);
            if ((int) $stmt->fetchColumn() > 0) {
                return 'No se puede eliminar el cliente porque tiene mascotas en hotel.';
            }
            $stmt = $db->prepare("SELECT COUNT(*) FROM ventas WHERE cliente = ? AND (LOWER(TRIM(estado)) = 'pendiente' OR COALESCE(saldo, 0) > 0)");
            $stmt->execute([$id]);
            $pagosVentas = (int) $stmt->fetchColumn();
            $stmt = $db->prepare("SELECT COUNT(*) FROM hotel WHERE cliente = ? AND saldo > 0 AND LOWER(TRIM(estado)) NOT IN ('cancelada', 'cancelado', 'finalizada', 'finalizado')");
            $stmt->execute([$id]);
            if ($pagosVentas > 0 || (int) $stmt->fetchColumn() > 0) {
                return 'No se puede eliminar el cliente porque tiene pagos pendientes.';
            }
            return null;
        } catch (Exception $e) {
            return 'No se pudo verificar si el cliente tiene registros pendientes.';
        }
    }

    // UwU

    public static function eliminar(int $id): bool
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $db->beginTransaction();
            $stmt = $db->prepare("UPDATE clientes 
                                  SET esta_activo = 0
                                  WHERE id_cliente = ?");
            $stmt->execute([$id]);

            $stmtMascotas = $db->prepare("UPDATE mascotas 
                                          SET esta_activo = 0 
                                          WHERE id_cliente = ?");
            $stmtMascotas->execute([$id]);

            $db->commit();
            return true;
        } catch (Exception $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return false;
        }
    }

    public static function obtenerCodigoPostal($codigo):array
    {
        try
        {
            $db = ConexionDB::obtenerConexion();
            $query = ("SELECT colonia, estado, ciudad, municipio FROM codigos_postales WHERE codigo_postal = ?");
            $stml = $db->prepare($query);
            $stml->execute([$codigo]);
            return $stml->fetchAll(PDO::FETCH_ASSOC);
        }
        catch (Exception $e)
        {
            return [];
        }
    }

    // ===== Recuperar contrasena del cliente =====
    // En BD solo se guarda el sha256 del token (token_recuperacion es varchar(255)).
    // Las fechas se calculan en PHP con America/Mexico_City y se pasan como parametro.

    private static function ahoraMexico(string $modificar = ''): string
    {
        $fecha = new DateTime('now', new DateTimeZone('America/Mexico_City'));
        if ($modificar !== '') {
            $fecha->modify($modificar);
        }
        return $fecha->format('Y-m-d H:i:s');
    }

    // Un token valido son 64 caracteres hexadecimales (bin2hex de 32 bytes)
    private static function hashTokenRecuperacion(string $token): ?string
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        return hash('sha256', $token);
    }

    // Cliente activo por correo
    public static function buscarPorCorreoActivo(string $correo): ?array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "SELECT id_cliente, nombre, correo, usuario FROM clientes
                 WHERE correo = ? AND esta_activo = 1
                 ORDER BY id_cliente
                 LIMIT 1"
            );
            $stmt->execute([$correo]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            return $cliente ?: null;
        } catch (Exception $e) {
            error_log('Error en Cliente::buscarPorCorreoActivo: ' . $e->getMessage());
            return null;
        }
    }

    // Guarda el token (hasheado) con vigencia de 1 hora.
    // Anti-abuso: si ya hay uno generado en el ultimo minuto (expira despues de ahora + 59 min)
    // no lo reemplaza y devuelve false. La condicion va en el mismo UPDATE para que sea atomica.
    public static function guardarTokenRecuperacion(int $idCliente, string $token): bool
    {
        $hash = self::hashTokenRecuperacion($token);
        if ($hash === null) {
            return false;
        }
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "UPDATE clientes
                 SET token_recuperacion = ?, token_expiracion = ?
                 WHERE id_cliente = ? AND esta_activo = 1
                   AND (token_expiracion IS NULL OR token_expiracion <= ?)"
            );
            $stmt->execute([$hash, self::ahoraMexico('+1 hour'), $idCliente, self::ahoraMexico('+59 minutes')]);
            return $stmt->rowCount() === 1;
        } catch (Exception $e) {
            error_log('Error en Cliente::guardarTokenRecuperacion: ' . $e->getMessage());
            return false;
        }
    }

    // Cliente activo con ese token vigente, o null
    public static function obtenerPorTokenRecuperacion(string $token): ?array
    {
        $hash = self::hashTokenRecuperacion($token);
        if ($hash === null) {
            return null;
        }
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "SELECT id_cliente, nombre, usuario FROM clientes
                 WHERE token_recuperacion = ? AND token_expiracion > ? AND esta_activo = 1
                 LIMIT 1"
            );
            $stmt->execute([$hash, self::ahoraMexico()]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            return $cliente ?: null;
        } catch (Exception $e) {
            error_log('Error en Cliente::obtenerPorTokenRecuperacion: ' . $e->getMessage());
            return null;
        }
    }

    // Cambia la contrasena (ya con password_hash) y borra el token en el mismo UPDATE.
    // Solo afecta si el token sigue vigente, asi un token sirve una sola vez.
    public static function actualizarContrasenaPorToken(string $token, string $contrasenaHash): bool
    {
        $hash = self::hashTokenRecuperacion($token);
        if ($hash === null) {
            return false;
        }
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "UPDATE clientes
                 SET contrasena = ?, token_recuperacion = NULL, token_expiracion = NULL
                 WHERE token_recuperacion = ? AND token_expiracion > ? AND esta_activo = 1"
            );
            $stmt->execute([$contrasenaHash, $hash, self::ahoraMexico()]);
            return $stmt->rowCount() === 1;
        } catch (Exception $e) {
            error_log('Error en Cliente::actualizarContrasenaPorToken: ' . $e->getMessage());
            return false;
        }
    }

    // ===== Activar cuenta de un cliente registrado en sucursal =====

    // El login es compartido: el usuario no puede estar ni en clientes ni en usuarios (empleados)
    public static function usuarioEnUso(string $usuario): bool
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "SELECT (SELECT COUNT(*) FROM clientes WHERE usuario = ?) + (SELECT COUNT(*) FROM usuarios WHERE usuario = ?)"
            );
            $stmt->execute([$usuario, $usuario]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Exception $e) {
            error_log('Error en Cliente::usuarioEnUso: ' . $e->getMessage());
            return true;
        }
    }

    // Pone usuario y contrasena a una ficha que no tenia usuario, y borra el token.
    // Solo funciona una vez: si la ficha ya tiene usuario no cambia nada.
    public static function activarCuentaPorToken(string $token, string $usuario, string $contrasenaHash): bool
    {
        $hash = self::hashTokenRecuperacion($token);
        if ($hash === null) {
            return false;
        }
        try {
            $db = ConexionDB::obtenerConexion();
            $stmt = $db->prepare(
                "UPDATE clientes
                 SET usuario = ?, contrasena = ?, token_recuperacion = NULL, token_expiracion = NULL
                 WHERE token_recuperacion = ? AND token_expiracion > ? AND esta_activo = 1
                   AND (usuario IS NULL OR usuario = '')"
            );
            $stmt->execute([$usuario, $contrasenaHash, $hash, self::ahoraMexico()]);
            return $stmt->rowCount() === 1;
        } catch (Exception $e) {
            // Por ejemplo, otro tomo ese usuario justo ahora (indice unico)
            error_log('Error en Cliente::activarCuentaPorToken: ' . $e->getMessage());
            return false;
        }
    }
}
?>
