<?php
// Venta y adopcion de mascotas desde Ventas
if (file_exists(__DIR__ . '/conexion_db.php')) {
    require_once __DIR__ . '/conexion_db.php';
} elseif (file_exists(__DIR__ . '/../../conexion_db.php')) {
    require_once __DIR__ . '/../../conexion_db.php';
}
require_once __DIR__ . '/CorteCaja.php';
if (file_exists(__DIR__ . '/../../banca_simulada/banco_servicio.php')) {
    require_once __DIR__ . '/../../banca_simulada/banco_servicio.php';
}

class VentaMascotas
{
    // Roles que pueden vender o dar en adopcion
    const ROLES = ['admin', 'gerente', 'vendedor', 'cajero'];
    const TAMANIOS = ['Pequeño', 'Mediano', 'Grande', 'Gigante'];

    // Misma regla que usa Adopcion y venta: estado Adopcion o precio 0 es adopcion
    public static function esAdopcion(array $a): bool
    {
        $estado = mb_strtolower(trim((string)($a['estado'] ?? '')));
        return in_array($estado, ['adopcion', 'adopción'], true) || (float)($a['precio_de_venta'] ?? 0) <= 0;
    }

    // Tamaño segun el peso en kg
    public static function tamanioPorPeso(float $peso): string
    {
        if ($peso < 10) {
            return 'Pequeño';
        }
        if ($peso < 25) {
            return 'Mediano';
        }
        return $peso < 45 ? 'Grande' : 'Gigante';
    }

    // Busca la especie y raza en el catalogo de Mascotas (sin acentos ni mayusculas); si no estan las agrega
    private static function catalogo(PDO $db, string $especie, string $raza): array
    {
        $norma = function (string $t): string {
            $t = mb_strtolower(trim($t));
            return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        };
        $especie = trim($especie);
        $raza = trim($raza);
        if ($especie === '') {
            return ['Sin dato', $raza !== '' ? $raza : 'Sin dato'];
        }
        $idEsp = 0;
        foreach ($db->query("SELECT id, especie FROM especies")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            if ($norma((string)$e['especie']) === $norma($especie)) {
                $idEsp = (int)$e['id'];
                $especie = (string)$e['especie'];
                break;
            }
        }
        if ($idEsp === 0) {
            $db->prepare("INSERT INTO especies (especie) VALUES (?)")->execute([mb_substr($especie, 0, 20)]);
            $idEsp = (int)$db->lastInsertId();
        }
        if ($raza === '') {
            $raza = 'No especificada';
        }
        $s = $db->prepare("SELECT raza FROM razas WHERE especie = ?");
        $s->execute([$idEsp]);
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $r) {
            if ($norma((string)$r) === $norma($raza)) {
                return [$especie, (string)$r];
            }
        }
        $db->prepare("INSERT INTO razas (especie, raza) VALUES (?, ?)")->execute([$idEsp, mb_substr($raza, 0, 30)]);
        return [$especie, $raza];
    }

    // Animales que siguen disponibles (mismo filtro que Adopcion y venta)
    public static function disponibles(): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            $filas = $db->query(
                "SELECT id_animal, especie, raza, sexo, fecha_de_nacimiento, color, peso,
                        fotografia, precio_de_venta, estado
                 FROM animal_venta
                 WHERE (estado NOT IN ('Vendido', 'Adoptado', 'Inactivo') OR estado IS NULL)
                 ORDER BY id_animal DESC"
            )->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($filas as &$f) {
                $f['adopcion'] = self::esAdopcion($f);
                $f['precio'] = $f['adopcion'] ? 0.0 : round((float)$f['precio_de_venta'], 2);
            }
            unset($f);
            return $filas;
        } catch (Throwable $e) {
            error_log('VentaMascotas::disponibles ' . $e->getMessage());
            return [];
        }
    }

    // Cliente registrado por telefono (no cuenta el publico en general)
    // Clientes activos para el desplegable (sin publico general)
    public static function clientesActivos(): array
    {
        try {
            $db = ConexionDB::obtenerConexion();
            return $db->query(
                "SELECT id_cliente, nombre, apellido, telefono FROM clientes
                 WHERE esta_activo = 1 AND id_cliente <> 11
                 ORDER BY nombre, apellido"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('VentaMascotas::clientesActivos ' . $e->getMessage());
            return [];
        }
    }

    public static function clientePorTelefono(string $telefono): ?array
    {
        if (!preg_match('/^\d{10}$/', $telefono)) {
            return null;
        }
        try {
            $db = ConexionDB::obtenerConexion();
            $s = $db->prepare(
                "SELECT id_cliente, nombre, apellido FROM clientes
                 WHERE telefono = ? AND esta_activo = 1 AND id_cliente <> 11
                 ORDER BY id_cliente LIMIT 1"
            );
            $s->execute([$telefono]);
            $c = $s->fetch(PDO::FETCH_ASSOC);
            return $c ?: null;
        } catch (Throwable $e) {
            error_log('VentaMascotas::clientePorTelefono ' . $e->getMessage());
            return null;
        }
    }

    // Revisa los datos de la tarjeta antes de cobrar
    private static function validarTarjeta(array $t): array
    {
        $leer = function (string $k) use ($t): string {
            $v = $t[$k] ?? '';
            return is_scalar($v) ? trim((string)$v) : '';
        };
        $numero = preg_replace('/\D/', '', $leer('numero'));
        $titular = preg_replace('/\s+/u', ' ', $leer('titular'));
        $venc = $leer('vencimiento');
        $cvv = $leer('cvv');
        if (!preg_match('/^\d{13,19}$/', $numero)) {
            return ['ok' => false, 'error' => 'El número de tarjeta debe tener de 13 a 19 dígitos.'];
        }
        if (!preg_match('/^\p{L}[\p{L} .\'\-]{2,59}$/u', $titular)) {
            return ['ok' => false, 'error' => 'Escribe el nombre del titular como aparece en la tarjeta.'];
        }
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $venc) || $venc < date('Y-m')) {
            return ['ok' => false, 'error' => 'La tarjeta está vencida o la fecha no es válida.'];
        }
        if (!preg_match('/^\d{3,4}$/', $cvv)) {
            return ['ok' => false, 'error' => 'El CVV debe tener 3 o 4 dígitos.'];
        }
        return ['ok' => true, 'numero' => $numero, 'vencimiento' => $venc, 'cvv' => $cvv];
    }

    // Vende o da en adopcion: cobra si es venta, crea la mascota del cliente y marca el animal
    public static function entregar(int $idAnimal, int $idCliente, string $nombre, string $tamanio,
                                    string $metodo, float $recibido, array $datosPago, int $empleado): array
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre));
        if (!preg_match('/^[\p{L} ]{2,20}$/u', $nombre)) {
            return ['ok' => false, 'error' => 'El nombre de la mascota debe tener de 2 a 20 letras.'];
        }
        if (!in_array($tamanio, self::TAMANIOS, true)) {
            return ['ok' => false, 'error' => 'Selecciona el tamaño de la mascota.'];
        }

        $db = ConexionDB::obtenerConexion();

        // Transferencia: se valida antes de abrir la transaccion
        if ($metodo === 'transferencia') {
            require_once __DIR__ . '/PagosAdmin.php';
            $errRef = PagosAdmin::validarReferencia($db, trim((string)($datosPago['referencia'] ?? '')));
            if ($errRef !== null) {
                return ['ok' => false, 'error' => $errRef];
            }
        }
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleado);
        if (!$corte) {
            return ['ok' => false, 'error' => 'No tienes un corte de caja abierto. Debes abrir caja antes de vender o dar en adopción.'];
        }
        if (CorteCaja::arqueoPendiente((int)$corte['id'])) {
            return ['ok' => false, 'error' => CorteCaja::AVISO_ARQUEO];
        }

        $s = $db->prepare("SELECT id_cliente FROM clientes WHERE id_cliente = ? AND esta_activo = 1 AND id_cliente <> 11");
        $s->execute([$idCliente]);
        if (!$s->fetchColumn()) {
            return ['ok' => false, 'error' => 'El cliente debe estar registrado.'];
        }

        $folioBanco = null;
        $tarjeta = null;
        $referencia = null;
        $obsPago = null;
        try {
            $db->beginTransaction();
            $s = $db->prepare("SELECT * FROM animal_venta WHERE id_animal = ? FOR UPDATE");
            $s->execute([$idAnimal]);
            $a = $s->fetch(PDO::FETCH_ASSOC);
            if (!$a || in_array((string)$a['estado'], ['Vendido', 'Adoptado', 'Inactivo'], true)) {
                throw new DomainException('Esa mascota ya no está disponible.');
            }
            // El tamaño sale del peso, no lo elige el cajero
            $tamanio = self::tamanioPorPeso((float)$a['peso']);
            $adopcion = self::esAdopcion($a);
            $total = $adopcion ? 0.0 : round((float)$a['precio_de_venta'], 2);
            $folio = null;

            if (!$adopcion) {
                if (!in_array($metodo, ['efectivo', 'tarjeta'], true)) {
                    throw new DomainException('Selecciona una forma de pago válida.');
                }
                $cambio = 0.0;
                if ($metodo === 'efectivo') {
                    if (round($recibido, 2) < $total) {
                        throw new DomainException('El monto recibido no alcanza el precio de la mascota.');
                    }
                    $cambio = round($recibido - $total, 2);
                    if ($cambio > 1000) {
                        throw new DomainException('El monto recibido es demasiado alto: el cambio no puede pasar de $1,000.00.');
                    }
                } elseif ($metodo === 'transferencia') {
                    $referencia = trim((string)($datosPago['referencia'] ?? ''));
                    $obsPago = 'Transferencia';
                } else {
                    $tarjeta = self::validarTarjeta($datosPago);
                    if (!$tarjeta['ok']) {
                        throw new DomainException($tarjeta['error']);
                    }
                    $cobro = bancoAutorizarCobro($tarjeta['numero'], $tarjeta['vencimiento'], $tarjeta['cvv'], $total, 'PetCare Veterinaria');
                    $obsPago = 'Tarjeta ****' . substr($tarjeta['numero'], -4);
                    $tarjeta = null;
                    if (!$cobro['ok']) {
                        throw new DomainException($cobro['error']);
                    }
                    $folioBanco = $cobro['folio'];
                    $referencia = $folioBanco;
                }

                // Venta y pago, para que cuente en el corte de caja
                $detalle = 'Venta de mascota: ' . trim($a['especie'] . ' ' . $a['raza']) . ' (animal ' . $idAnimal . ')';
                $s = $db->prepare("INSERT INTO ventas (folio, fecha, cliente, empleado, total, estado, observaciones) VALUES (?, NOW(), ?, ?, ?, 'Pagada', ?)");
                $s->execute([strtoupper(substr(md5(uniqid('', true)), 0, 8)), $idCliente, $empleado, $total, $detalle]);
                $idVenta = (int)$db->lastInsertId();
                $folio = 'V' . str_pad((string)$idVenta, 7, '0', STR_PAD_LEFT);
                $db->prepare("UPDATE ventas SET folio = ? WHERE id_venta = ?")->execute([$folio, $idVenta]);
                $db->prepare(
                    "INSERT INTO pago (venta, cliente, fecha, importe, forma_pago, referencia_pago, empleado_receptor, estado, tipo, monto_recibido, cambio, observaciones, corte)
                     VALUES (?, ?, NOW(), ?, ?, ?, ?, 'aplicado', 'pago', ?, ?, ?, ?)"
                )->execute([$idVenta, $idCliente, $total, $metodo, $referencia, $empleado,
                            $metodo === 'efectivo' ? round($recibido, 2) : $total, $cambio, $obsPago, (int)$corte['id']]);
            }

            // Especie y raza como estan en el catalogo de Mascotas
            [$especieCat, $razaCat] = self::catalogo($db, (string)$a['especie'], (string)$a['raza']);

            // La mascota pasa a Mascotas a nombre del cliente
            $idMascota = (int)$db->query("SELECT COALESCE(MAX(id_mascota), 0) + 1 FROM mascotas FOR UPDATE")->fetchColumn();
            $corta = fn($v, int $n, string $def = '') => mb_substr(trim((string)($v ?? '')) !== '' ? trim((string)$v) : $def, 0, $n);
            $desp = (string)($a['desparasitacion'] ?? '');
            $db->prepare(
                "INSERT INTO mascotas (id_mascota, nombre, especie, raza, sexo, edad, color, peso, tamanio, fotografia,
                    id_cliente, id_veterinario, alergias, enfermedades, medicamentos, condiciones_especiales,
                    vacunas, ultima_desparasitacion, observaciones, esta_activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 'Ninguna', 'Ninguna', 'Ninguno', 'Ninguno', ?, ?, ?, 1)"
            )->execute([
                $idMascota, $nombre,
                $corta($especieCat, 20, 'Sin dato'),
                $corta($razaCat, 30, 'Sin dato'),
                $corta($a['sexo'], 10, 'Sin dato'),
                substr((string)$a['fecha_de_nacimiento'], 0, 10),
                $corta($a['color'], 50),
                (float)$a['peso'],
                $tamanio,
                $a['fotografia'] !== null ? mb_substr((string)$a['fotografia'], 0, 250) : null,
                $idCliente,
                (string)($a['vacunas'] ?? ''),
                $desp !== '' ? substr($desp, 0, 10) : null,
                ($adopcion ? 'Adoptada' : 'Comprada') . ' en PetCare (animal ' . $idAnimal . ($folio ? ', venta ' . $folio : '') . ', ' . date('Y-m-d H:i') . ')',
            ]);

            require_once __DIR__ . '/Mascota.php';
            require_once __DIR__ . '/adopcion_venta.php';
            $stEsp = $db->prepare("SELECT id FROM especies WHERE especie = ? LIMIT 1");
            $stEsp->execute([$especieCat]);
            $idEspecie = $stEsp->fetchColumn();
            $vacunasSync = parsearVacunasAdopcion((string)($a['vacunas'] ?? ''), Mascota::catalogoVacunasMascota(), $idEspecie !== false ? (int)$idEspecie : null);
            if (!empty($vacunasSync['ids'])) {
                $stmtVac = $db->prepare("INSERT INTO vacunas (id_mascota, vacuna_puesta, fecha_aplicacion, veterinario) VALUES (?, ?, ?, NULL)");
                foreach ($vacunasSync['ids'] as $idVacuna) {
                    $fechaVac = $vacunasSync['fechas'][(int)$idVacuna] ?? null;
                    $stmtVac->execute([$idMascota, (int)$idVacuna, ($fechaVac !== null && $fechaVac !== '') ? $fechaVac : null]);
                }
            }

            $db->prepare("UPDATE animal_venta SET estado = ? WHERE id_animal = ?")
               ->execute([$adopcion ? 'Adoptado' : 'Vendido', $idAnimal]);

            $db->commit();
            return ['ok' => true, 'adopcion' => $adopcion, 'total' => $total, 'folio' => $folio,
                    'cambio' => $cambio ?? 0.0, 'autorizacion' => $folioBanco, 'id_mascota' => $idMascota];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($folioBanco !== null && function_exists('bancoReversarCobro')) {
                bancoReversarCobro($folioBanco);
            }
            error_log('VentaMascotas::entregar ' . $e->getMessage());
            return ['ok' => false, 'error' => $e instanceof DomainException ? $e->getMessage() : 'No se pudo completar la operación.'];
        }
    }
}
