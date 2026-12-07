<?php
if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}

// La desparasitacion es opcional: la columna debe aceptar vacio
function permitirDesparasitacionVacia(PDO $conexion): void {
    static $revisado = false;
    if ($revisado) {
        return;
    }
    $revisado = true;
    $col = $conexion->query("SHOW COLUMNS FROM animal_venta LIKE 'desparasitacion'")->fetch(PDO::FETCH_ASSOC);
    if ($col && strtoupper((string)$col['Null']) === 'NO') {
        $conexion->exec("ALTER TABLE animal_venta MODIFY desparasitacion DATETIME NULL");
    }
}

function IDanimal(PDO $conexion): int {
    try {
        $stmt = $conexion->query("SELECT COALESCE(MAX(id_animal), 0) + 1 FROM animal_venta");
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 1;
    }
}

function insertar_adopcion(array $datos) {
    try {
        $conexion = ConexionDB::obtenerConexion();
    } catch (Exception $e) {
        return ["Error BD", htmlspecialchars($e->getMessage())];
    }

    permitirDesparasitacionVacia($conexion);
    $id = IDanimal($conexion);

    $insert = "INSERT INTO animal_venta (
        id_animal, especie, raza, sexo, fecha_de_nacimiento, color, peso,
        caracteristicas, fotografia, procedencia, fecha_de_ingreso,
        costo_de_adquisicion, precio_de_venta, estado, vacunas,
        desparasitacion, observaciones
    ) VALUES (
        :id_animal, :especie, :raza, :sexo, :fecha_de_nacimiento, :color, :peso,
        :caracteristicas, :fotografia, :procedencia, :fecha_de_ingreso,
        :costo_de_adquisicion, :precio_de_venta, :estado, :vacunas,
        :desparasitacion, :observaciones
    )";

    try {
        $stmt = $conexion->prepare($insert);
        $stmt->bindParam(":id_animal",            $id,                                  PDO::PARAM_INT);
        $stmt->bindParam(":especie",              $datos['especie'],                    PDO::PARAM_STR);
        $stmt->bindParam(":raza",                 $datos['raza'],                       PDO::PARAM_STR);
        $stmt->bindParam(":sexo",                 $datos['sexo'],                       PDO::PARAM_STR);
        $stmt->bindParam(":fecha_de_nacimiento",  $datos['fecha_de_nacimiento'],       PDO::PARAM_STR);
        $stmt->bindParam(":color",                $datos['color'],                      PDO::PARAM_STR);
        $stmt->bindParam(":peso",                 $datos['peso']);
        $stmt->bindParam(":caracteristicas",      $datos['caracteristicas'],           PDO::PARAM_STR);
        $stmt->bindParam(":fotografia",           $datos['fotografia'],                 PDO::PARAM_STR);
        $stmt->bindParam(":procedencia",          $datos['procedencia'],                PDO::PARAM_STR);
        $stmt->bindParam(":fecha_de_ingreso",     $datos['fecha_de_ingreso'],          PDO::PARAM_STR);
        $stmt->bindParam(":costo_de_adquisicion", $datos['costo_de_adquisicion']);
        $stmt->bindParam(":precio_de_venta",      $datos['precio_de_venta']);
        $stmt->bindParam(":estado",               $datos['estado'],                     PDO::PARAM_STR);
        $stmt->bindParam(":vacunas",              $datos['vacunas'],                    PDO::PARAM_STR);
        $stmt->bindParam(":desparasitacion",      $datos['desparasitacion'],           PDO::PARAM_STR);
        $stmt->bindParam(":observaciones",        $datos['observaciones'],             PDO::PARAM_STR);

        $stmt->execute();
        return [];
    } catch (PDOException $e) {
        return ["Error al Insertar", htmlspecialchars($e->getMessage())];
    }
}

function editar(array $datos)
{
    try
    {
        $conexion=ConexionDB::obtenerConexion();
    }
    catch (Exception $e)
    {
        return ["Error BD", htmlspecialchars($e->getMessage())];
    }
    $id=$datos['id_animal'] ?? null;
    
    if (!$id)
    {
        return ["Error", "ID de animal no especificado para la actualización."];
    }

    if (!isset($datos['fotografia']) || $datos['fotografia'] === null || $datos['fotografia'] === '') {
        $existente = obtenerPorId((int)$id);
        if ($existente && !empty($existente['fotografia']) && $existente['fotografia'] !== 'Sin foto') {
            $datos['fotografia'] = $existente['fotografia'];
        } else {
            $datos['fotografia'] = null;
        }
    }

    permitirDesparasitacionVacia($conexion);
    $update="UPDATE animal_venta SET
        especie=:especie,
        raza=:raza,
        sexo=:sexo,
        fecha_de_nacimiento=:fecha_de_nacimiento,
        color=:color,
        peso=:peso,
        caracteristicas=:caracteristicas,
        fotografia=:fotografia,
        procedencia=:procedencia,
        fecha_de_ingreso=:fecha_de_ingreso,
        costo_de_adquisicion=:costo_de_adquisicion,
        precio_de_venta=:precio_de_venta,
        estado=:estado,
        vacunas=:vacunas,
        desparasitacion=:desparasitacion,
        observaciones=:observaciones
    WHERE id_animal=:id_animal";

    try
    {
        $stmt=$conexion->prepare($update);
        $stmt->bindParam(":id_animal",            $id,                          PDO::PARAM_INT);
        $stmt->bindParam(":especie",              $datos['especie'],            PDO::PARAM_STR);
        $stmt->bindParam(":raza",                 $datos['raza'],               PDO::PARAM_STR);
        $stmt->bindParam(":sexo",                 $datos['sexo'],               PDO::PARAM_STR);
        $stmt->bindParam(":fecha_de_nacimiento",  $datos['fecha_de_nacimiento'],PDO::PARAM_STR);
        $stmt->bindParam(":color",                $datos['color'],              PDO::PARAM_STR);
        $stmt->bindParam(":peso",                 $datos['peso']);
        $stmt->bindParam(":caracteristicas",      $datos['caracteristicas'],    PDO::PARAM_STR);
        if ($datos['fotografia'] === null) {
            $stmt->bindValue(":fotografia",       null,                         PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(":fotografia",       $datos['fotografia'],         PDO::PARAM_STR);
        }
        $stmt->bindParam(":procedencia",          $datos['procedencia'],        PDO::PARAM_STR);
        $stmt->bindParam(":fecha_de_ingreso",     $datos['fecha_de_ingreso'],   PDO::PARAM_STR);
        $stmt->bindParam(":costo_de_adquisicion", $datos['costo_de_adquisicion']);
        $stmt->bindParam(":precio_de_venta",      $datos['precio_de_venta']);
        $stmt->bindParam(":estado",               $datos['estado'],             PDO::PARAM_STR);
        $stmt->bindParam(":vacunas",              $datos['vacunas'],            PDO::PARAM_STR);
        $stmt->bindParam(":desparasitacion",      $datos['desparasitacion'],    PDO::PARAM_STR);
        $stmt->bindParam(":observaciones",        $datos['observaciones'],      PDO::PARAM_STR);

        $stmt->execute();
        return [];
    }
    catch (PDOException $e)
    {
        return ["Error al Actualizar", htmlspecialchars($e->getMessage())];
    }
}

function obtenerTodos(): array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $sql = "SELECT av.*, c.nombre AS cliente_nombre, c.apellido AS cliente_apellido,
                       v.fecha AS fecha_entrega, v.total AS precio_entrega, m.observaciones AS obs_entrega
                FROM animal_venta av
                LEFT JOIN ventas v ON v.observaciones LIKE CONCAT('%(animal ', av.id_animal, ')%')
                LEFT JOIN mascotas m ON (m.observaciones LIKE CONCAT('%(animal ', av.id_animal, ')%') OR m.observaciones LIKE CONCAT('%(animal ', av.id_animal, ',%'))
                LEFT JOIN clientes c ON c.id_cliente = COALESCE(v.cliente, m.id_cliente)
                WHERE (av.estado <> 'Inactivo' OR av.estado IS NULL)
                ORDER BY av.id_animal DESC";
        $stmt = $conexion->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    catch (Exception $e)
    {
        return [];
    }
}

function obtenerPorId(int $id): ?array {
    try {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("SELECT * FROM animal_venta WHERE id_animal = ?");
        $stmt->execute([$id]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    } catch (Exception $e) {
        return null;
    }
}

function eliminar_adopcion(int $id): bool {
    try {
        $conexion = ConexionDB::obtenerConexion();
        // Una mascota ya vendida o adoptada no se elimina: se conserva el registro de la entrega
        $stmt = $conexion->prepare("UPDATE animal_venta SET estado = 'Inactivo' WHERE id_animal = ? AND COALESCE(estado, '') NOT IN ('Vendido', 'Adoptado')");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    } catch (Exception $e) {
        return false;
    }
}
function vendido(int $id, bool $esAdopcion)
{
    try
    {
        $conexion = ConexionDB::obtenerConexion();
        $stmt = $conexion->prepare("UPDATE animal_venta SET estado = ? WHERE id_animal = ?");
        $nuevoEstado = $esAdopcion ? 'Adoptado' : 'Vendido';
        $stmt->execute([$nuevoEstado, $id]);
        return true;    
    }
    catch (Exception $e)
    {
        return false;
    }
}

function formatearVacunasAdopcion($vacunasRaw, $fechasRaw, array &$errores, string $fechaNacimiento = ''): string {
    if (!is_array($vacunasRaw)) {
        $texto = trim((string)$vacunasRaw);
        return $texto !== '' ? $texto : 'Ninguna';
    }
    require_once __DIR__ . '/Mascota.php';
    $catalogo = [];
    foreach (Mascota::catalogoVacunasMascota() as $v) {
        $catalogo[(int)$v['id']] = $v['nombre'];
    }
    $fechas = is_array($fechasRaw) ? $fechasRaw : [];
    $hoy = date('Y-m-d');
    $partes = [];
    foreach ($vacunasRaw as $idRaw) {
        $id = (int)$idRaw;
        if (!isset($catalogo[$id])) {
            continue;
        }
        $fecha = trim((string)($fechas[$id] ?? ''));
        if ($fecha !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) {
                $errores[] = "La fecha de la vacuna {$catalogo[$id]} no es válida.";
                continue;
            }
            if ($fecha > $hoy) {
                $errores[] = "La fecha de la vacuna {$catalogo[$id]} no puede ser posterior a hoy.";
                continue;
            }
            if ($fechaNacimiento !== '' && $fecha < $fechaNacimiento) {
                $errores[] = "La fecha de la vacuna {$catalogo[$id]} no puede ser anterior a la fecha de nacimiento.";
                continue;
            }
            $partes[] = $catalogo[$id] . ' (' . $fecha . ')';
        } else {
            $partes[] = $catalogo[$id];
        }
    }
    return empty($partes) ? 'Ninguna' : implode(', ', $partes);
}

function parsearVacunasAdopcion(string $texto, array $catalogoVacunas, ?int $especieId = null): array {
    $mapa = [];
    foreach ($catalogoVacunas as $v) {
        $clave = mb_strtolower(trim($v['nombre']));
        // Si dos vacunas se llaman igual, gana la de la especie del animal
        if (!isset($mapa[$clave]) || ($especieId !== null && (int)$v['especie'] === $especieId)) {
            $mapa[$clave] = (int)$v['id'];
        }
    }
    $ids = [];
    $fechas = [];
    foreach (explode(',', $texto) as $item) {
        $item = trim($item);
        if ($item === '' || mb_strtolower($item) === 'ninguna') {
            continue;
        }
        $fecha = '';
        if (preg_match('/^(.+?)\s*\((\d{4}-\d{2}-\d{2})\)$/', $item, $m)) {
            $item = trim($m[1]);
            $fecha = $m[2];
        }
        $clave = mb_strtolower($item);
        if (isset($mapa[$clave])) {
            $id = $mapa[$clave];
            $ids[] = (string)$id;
            if ($fecha !== '') {
                $fechas[$id] = $fecha;
            }
        }
    }
    return ['ids' => $ids, 'fechas' => $fechas];
}
