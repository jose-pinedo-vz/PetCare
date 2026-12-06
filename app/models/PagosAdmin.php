<?php
// Pagos de servicios (citas) y pagos a empleados, conectados al corte de caja
require_once __DIR__ . '/conexion_db.php';
require_once __DIR__ . '/CorteCaja.php';
if (file_exists(__DIR__ . '/../../banca_simulada/banco_servicio.php')) {
    require_once __DIR__ . '/../../banca_simulada/banco_servicio.php';
}

class PagosAdmin
{
    private static function agregarColumna(PDO $db, string $tabla, string $col, string $ddl): void
    {
        if (!$db->query("SHOW COLUMNS FROM `$tabla` LIKE '$col'")->fetch()) {
            $db->exec("ALTER TABLE `$tabla` ADD COLUMN $ddl");
        }
    }

    // Crea lo que haga falta (solo la primera vez) para no depender de scripts SQL.
    // Ojo: el ALTER/CREATE hace commit implicito, no llamarlo dentro de una transaccion.
    private static bool $listo = false;

    public static function preparar(PDO $db): void
    {
        if (self::$listo) {
            return;
        }
        self::$listo = true;
        $db->exec(
            "CREATE TABLE IF NOT EXISTS pagos_cita (
                id_pago INT AUTO_INCREMENT PRIMARY KEY,
                id_cita INT NOT NULL,
                monto DECIMAL(10,2) NOT NULL,
                metodo VARCHAR(20) NOT NULL,
                referencia VARCHAR(40) NULL,
                origen VARCHAR(10) NOT NULL DEFAULT 'caja',
                empleado INT NULL,
                fecha DATETIME NOT NULL,
                INDEX idx_pagos_cita (id_cita)
            )"
        );
        $db->exec(
            "CREATE TABLE IF NOT EXISTS pagos_hotel (
                id_pago INT AUTO_INCREMENT PRIMARY KEY,
                id_reservacion INT NOT NULL,
                monto DECIMAL(10,2) NOT NULL,
                metodo VARCHAR(20) NOT NULL,
                referencia VARCHAR(40) NULL,
                origen VARCHAR(10) NOT NULL DEFAULT 'caja',
                empleado INT NULL,
                fecha DATETIME NOT NULL,
                INDEX idx_pagos_hotel (id_reservacion)
            )"
        );
        foreach (['pagos_cita', 'pagos_hotel'] as $t) {
            self::agregarColumna($db, $t, 'corte', 'corte INT NULL');
            self::agregarColumna($db, $t, 'id_venta', 'id_venta INT NULL');
            self::agregarColumna($db, $t, 'devuelto', 'devuelto TINYINT NOT NULL DEFAULT 0');
            self::agregarColumna($db, $t, 'folio_devolucion', 'folio_devolucion VARCHAR(40) NULL');
        }
        self::agregarColumna($db, 'empleados', 'sueldo', 'sueldo DECIMAL(10,2) NOT NULL DEFAULT 0');
        // Piezas y costo del desparasitante usado en la cita
        self::agregarColumna($db, 'servicio_desparasitacion', 'piezas', 'piezas INT NOT NULL DEFAULT 1');
        self::agregarColumna($db, 'servicio_desparasitacion', 'costo_producto', 'costo_producto DECIMAL(10,2) NOT NULL DEFAULT 0');
    }

    private static function momento(PDO $db): string
    {
        return $db->query("SHOW COLUMNS FROM citas LIKE 'hora'")->fetch() ? "TIMESTAMP(c.fecha, c.hora)" : "c.fecha";
    }

    private static function tablaPagos(string $tipo): array
    {
        return $tipo === 'hotel' ? ['pagos_hotel', 'id_reservacion'] : ['pagos_cita', 'id_cita'];
    }

    // ---------- Pagos de servicios (citas y hotel) ----------
    // $tipo/$id: para buscar un solo servicio (la lista completa muestra todo lo pendiente y los 200 pagados mas recientes)
    public static function servicios(PDO $db, string $tipo = '', int $id = 0): array
    {
        self::preparar($db);
        $filas = [];

        $sql = "SELECT c.id_cita AS id, c.servicio AS id_servicio, " . self::momento($db) . " AS fecha, c.estado_cita,
                       CONCAT(cl.nombre, ' ', cl.apellido) AS cliente, m.nombre AS mascota, m.especie,
                       s.nombre AS servicio, s.categoria,
                       COALESCE((SELECT fm.costo FROM ficha_medica fm WHERE fm.id_consulta = c.id_cita ORDER BY fm.id_ficha DESC LIMIT 1), s.precio, 0)
                       + COALESCE((SELECT SUM(sd.costo_producto) FROM servicio_desparasitacion sd WHERE sd.id_cita = c.id_cita), 0) AS total,
                       COALESCE((SELECT SUM(p.monto) FROM pagos_cita p WHERE p.id_cita = c.id_cita AND p.devuelto = 0), 0) AS abonado
                FROM citas c
                LEFT JOIN clientes cl ON cl.id_cliente = c.cliente
                LEFT JOIN mascotas m ON m.id_mascota = c.mascota
                LEFT JOIN servicios s ON s.id_servicio = c.servicio
                " . ($id > 0 ? "WHERE c.id_cita = " . (int)$id : "ORDER BY fecha DESC");
        $citas = ($tipo === '' || $tipo === 'cita') ? $db->query($sql)->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($citas as $f) {
            $f['tipo'] = 'cita';
            $f['folio'] = 'CT-' . $f['id'];
            $f['cancelada'] = in_array(strtolower((string)$f['estado_cita']), ['cancelada', 'cancelado'], true);
            $filas[] = $f;
        }

        $sql = "SELECT h.id_reservacion AS id, h.fecha_entrada AS fecha, h.estado AS estado_cita,
                       CONCAT(cl.nombre, ' ', cl.apellido) AS cliente, m.nombre AS mascota, m.especie,
                       CONCAT('Hotel · ', h.num_noches, ' noche(s)') AS servicio, 'Hotel' AS categoria,
                       h.num_noches * h.precio_noche AS total, COALESCE(h.anticipo, 0) AS anticipo_hotel,
                       COALESCE((SELECT SUM(p.monto) FROM pagos_hotel p WHERE p.id_reservacion = h.id_reservacion AND p.devuelto = 0), 0) AS abonado
                FROM hotel h
                LEFT JOIN clientes cl ON cl.id_cliente = h.cliente
                LEFT JOIN mascotas m ON m.id_mascota = h.mascota
                " . ($id > 0 ? "WHERE h.id_reservacion = " . (int)$id : "ORDER BY h.fecha_entrada DESC");
        $reservas = ($tipo === '' || $tipo === 'hotel') ? $db->query($sql)->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($reservas as $f) {
            $f['tipo'] = 'hotel';
            $f['folio'] = 'HT-' . $f['id'];
            $f['cancelada'] = in_array(strtolower((string)$f['estado_cita']), ['cancelada', 'cancelado', 'no asistio', 'vencida', 'abandonada'], true);
            // Anticipo cobrado fuera de caja (reservacion pagada en linea): cuenta como abonado
            if (!$f['cancelada']) {
                $f['abonado'] = (float)$f['abonado'] + (float)$f['anticipo_hotel'];
            }
            $filas[] = $f;
        }

        $salida = [];
        foreach ($filas as $f) {
            $f['total'] = (float)$f['total'];
            $f['abonado'] = (float)$f['abonado'];
            if ($f['tipo'] === 'hotel' && strtolower(trim((string)$f['estado_cita'])) === 'fallecida') {
                // Mascota fallecida: ya no se cobra el saldo
                $f['saldo'] = 0.0;
                $f['a_favor'] = 0.0;
                $f['estado'] = 'pagado';
            } elseif ($f['cancelada']) {
                // El anticipo (10 %) de una cita o reservacion cancelada no se devuelve.
                // En hotel, si ya pago anticipo en linea, ese es el que se queda.
                if ($f['tipo'] === 'cita' || (float)($f['anticipo_hotel'] ?? 0) <= 0) {
                    [$f['retenido'], $f['pagos_retenidos']] = self::anticipoRetenido($db, (int)$f['id'], $f['total'], $f['tipo']);
                    $f['abonado'] = round($f['abonado'] - $f['retenido'], 2);
                }
                // Solo interesa si hay dinero por devolver
                if ($f['abonado'] <= 0) {
                    continue;
                }
                $f['saldo'] = 0.0;
                $f['estado'] = 'devolver';
            } else {
                $f['saldo'] = max(0, round($f['total'] - $f['abonado'], 2));
                // Se abono de mas (el precio del servicio cambio despues de cobrar)
                $f['a_favor'] = max(0, round($f['abonado'] - $f['total'], 2));
                $f['estado'] = $f['saldo'] <= 0 ? 'pagado' : ($f['abonado'] > 0 ? 'parcial' : 'pendiente');
            }
            $salida[] = $f;
        }
        usort($salida, fn($a, $b) => strcmp((string)$b['fecha'], (string)$a['fecha']));
        if ($id === 0) {
            // Los que deben dinero (o tienen dinero por devolver) siempre se ven;
            // de los ya pagados solo los 200 mas recientes
            $lista = [];
            $pagados = 0;
            foreach ($salida as $f) {
                if ($f['estado'] !== 'pagado' || $pagados++ < 200) {
                    $lista[] = $f;
                }
            }
            $salida = $lista;
        }
        return $salida;
    }

    private static function buscarServicio(PDO $db, string $tipo, int $id): ?array
    {
        foreach (self::servicios($db, $tipo, $id) as $f) {
            if ($f['tipo'] === $tipo && (int)$f['id'] === $id) {
                return $f;
            }
        }
        return null;
    }

    // Mismas reglas que el punto de venta para los datos de tarjeta
    private static function validarTarjetaPago(array $t): array
    {
        $leer = function (string $clave) use ($t): string {
            $v = $t[$clave] ?? '';
            return is_scalar($v) ? trim((string)$v) : '';
        };
        $numero = preg_replace('/\D/', '', $leer('numero'));
        $titular = preg_replace('/\s+/u', ' ', $leer('titular'));
        $vencimiento = $leer('vencimiento');
        $cvv = $leer('cvv');
        if (!preg_match('/^\d{13,19}$/', $numero)) {
            return ['ok' => false, 'error' => 'El número de tarjeta debe tener de 13 a 19 dígitos.'];
        }
        if (!preg_match('/^\p{L}[\p{L} .\'\-]{2,59}$/u', $titular)) {
            return ['ok' => false, 'error' => 'El titular debe tener de 3 a 60 caracteres y solo letras, espacios, punto, apóstrofo o guion.'];
        }
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $vencimiento)) {
            return ['ok' => false, 'error' => 'El vencimiento debe tener el formato AAAA-MM.'];
        }
        $ahora = new DateTime('now', new DateTimeZone('America/Mexico_City'));
        if (strcmp($vencimiento, $ahora->format('Y-m')) < 0) {
            return ['ok' => false, 'error' => 'La tarjeta está vencida.'];
        }
        if (strcmp($vencimiento, $ahora->modify('+15 years')->format('Y-m')) > 0) {
            return ['ok' => false, 'error' => 'La fecha de vencimiento no es válida.'];
        }
        if (!preg_match('/^\d{3,4}$/', $cvv)) {
            return ['ok' => false, 'error' => 'El CVV debe tener 3 o 4 dígitos.'];
        }
        return ['ok' => true, 'numero' => $numero, 'vencimiento' => $vencimiento, 'cvv' => $cvv];
    }

    // Referencia de transferencia: formato valido y que no se haya usado antes
    public static function validarReferencia(PDO $db, string $ref): ?string
    {
        if ($ref === '') {
            return 'Captura la referencia de la transferencia.';
        }
        if (!preg_match('/^(?=.*[A-Za-z0-9])[A-Za-z0-9-]{6,30}$/', $ref)) {
            return 'La referencia debe tener de 6 a 30 caracteres, con letras o números (puede llevar guiones).';
        }
        self::preparar($db);
        $usos = [
            "SELECT COUNT(*) FROM pago WHERE forma_pago = 'transferencia' AND referencia_pago = ?",
            "SELECT COUNT(*) FROM pagos_cita WHERE metodo = 'transferencia' AND referencia = ?",
            "SELECT COUNT(*) FROM pagos_hotel WHERE metodo = 'transferencia' AND referencia = ?",
        ];
        foreach ($usos as $sql) {
            $s = $db->prepare($sql);
            $s->execute([$ref]);
            if ((int)$s->fetchColumn() > 0) {
                return 'Esa referencia de transferencia ya se usó en otro pago.';
            }
        }
        return null;
    }

    public static function registrarPagoServicio(PDO $db, string $tipo, int $id, float $monto, string $metodo, array $tarjeta, string $referencia, int $empleado): array
    {
        self::preparar($db);
        if (!in_array($tipo, ['cita', 'hotel'], true)) {
            return ['ok' => false, 'error' => 'Tipo de servicio no válido.'];
        }
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'Servicio no válido.'];
        }
        [$tabla, $colId] = self::tablaPagos($tipo);
        if (!is_finite($monto) || $monto <= 0 || $monto > 999999.99) {
            return ['ok' => false, 'error' => 'Captura un abono mayor a cero.'];
        }
        if (abs($monto - round($monto, 2)) > 0.00001) {
            return ['ok' => false, 'error' => 'El abono solo puede tener hasta dos decimales.'];
        }
        $monto = round($monto, 2);
        $metodo = strtolower(trim($metodo));
        if (!in_array($metodo, ['efectivo', 'tarjeta', 'transferencia'], true)) {
            return ['ok' => false, 'error' => 'Método de pago no válido.'];
        }
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleado);
        if (!$corte) {
            return ['ok' => false, 'error' => 'Debes abrir caja para registrar pagos.'];
        }
        if (CorteCaja::arqueoPendiente((int)$corte['id'])) {
            return ['ok' => false, 'error' => CorteCaja::AVISO_ARQUEO];
        }
        $fila = self::buscarServicio($db, $tipo, $id);
        if (!$fila || $fila['cancelada']) {
            return ['ok' => false, 'error' => 'El servicio no existe o está cancelado.'];
        }
        if ($fila['saldo'] <= 0) {
            return ['ok' => false, 'error' => 'Este servicio ya está pagado.'];
        }
        if ($monto > $fila['saldo'] + 0.001) {
            return ['ok' => false, 'error' => 'El abono no puede superar el saldo ($' . number_format($fila['saldo'], 2) . ').'];
        }
        $referencia = trim($referencia);
        $folioBanco = null;
        if ($metodo === 'efectivo') {
            $referencia = '';
        } elseif ($metodo === 'transferencia') {
            $errRef = self::validarReferencia($db, $referencia);
            if ($errRef !== null) {
                return ['ok' => false, 'error' => $errRef];
            }
        } else {
            $datosTarjeta = self::validarTarjetaPago($tarjeta);
            if (!$datosTarjeta['ok']) {
                return ['ok' => false, 'error' => $datosTarjeta['error']];
            }
            $res = bancoAutorizarCobro($datosTarjeta['numero'], $datosTarjeta['vencimiento'], $datosTarjeta['cvv'], $monto, 'PetCare - ' . $fila['folio']);
            if (!$res['ok']) {
                return ['ok' => false, 'error' => $res['error']];
            }
            $folioBanco = $res['folio'];
            $referencia = $folioBanco;
        }
        $idPago = 0;
        try {
            $s = $db->prepare("INSERT INTO $tabla ($colId, monto, metodo, referencia, origen, empleado, corte, fecha) VALUES (?, ?, ?, ?, 'caja', ?, ?, NOW())");
            $s->execute([$id, $monto, $metodo, $referencia !== '' ? $referencia : null, $empleado, (int)$corte['id']]);
            $idPago = (int)$db->lastInsertId();
            // Dos cobros al mismo tiempo no deben dejar el servicio sobrepagado
            $despues = self::buscarServicio($db, $tipo, $id);
            if ($despues && $despues['abonado'] > $despues['total'] + 0.001) {
                throw new DomainException('Otro cobro se registró al mismo tiempo. Revisa el saldo e intenta de nuevo.');
            }
            if ($metodo === 'efectivo') {
                CorteCaja::registrarMovimiento($db, (int)$corte['id'], $empleado, 'ingreso manual', 'Pago de servicio ' . $fila['folio'], $monto, null, 'Cobro en efectivo de ' . $fila['folio']);
            }
            if ($tipo === 'hotel') {
                // Mantener el saldo de la reservacion igual al que se muestra en Hotel
                $db->prepare(
                    "UPDATE hotel SET saldo = GREATEST(ROUND(num_noches * precio_noche - COALESCE(anticipo, 0)
                        - (SELECT COALESCE(SUM(p.monto), 0) FROM pagos_hotel p WHERE p.id_reservacion = hotel.id_reservacion AND p.devuelto = 0), 2), 0)
                     WHERE id_reservacion = ?"
                )->execute([$id]);
            }
            if ($tipo === 'hotel' && round($fila['saldo'] - $monto, 2) <= 0) {
                // Reservacion de recepcion: Por pagar -> Pagado. Reservacion del cliente: Pendiente de pago -> Confirmada.
                $db->prepare("UPDATE hotel SET estado = 'Pagado' WHERE id_reservacion = ? AND LOWER(TRIM(estado)) = 'por pagar'")->execute([$id]);
                $db->prepare("UPDATE hotel SET estado = 'Confirmada' WHERE id_reservacion = ? AND estado = 'Pendiente de pago'")->execute([$id]);
            }
        } catch (Throwable $e) {
            if ($idPago > 0) {
                $db->prepare("DELETE FROM $tabla WHERE id_pago = ?")->execute([$idPago]);
            }
            if ($folioBanco) {
                bancoReversarCobro($folioBanco);
            }
            error_log('PagosAdmin::registrarPagoServicio ' . $e->getMessage());
            return ['ok' => false, 'error' => $e instanceof DomainException ? $e->getMessage() : 'No se pudo registrar el pago.'];
        }
        return ['ok' => true, 'autorizacion' => $folioBanco];
    }

    // Saldo de una cita para cobrarla desde el punto de venta (null si no se puede cobrar)
    public static function citaPorCobrar(PDO $db, int $idCita): ?array
    {
        $f = self::buscarServicio($db, 'cita', $idCita);
        return ($f && !$f['cancelada'] && $f['saldo'] > 0) ? $f : null;
    }

    public static function citasPorCobrar(PDO $db): array
    {
        return array_values(array_filter(self::servicios($db), fn($f) => $f['tipo'] === 'cita' && !$f['cancelada'] && $f['saldo'] > 0));
    }

    // El punto de venta ya cobro la cita: se registra el abono ligado a la venta (no cuenta doble en el corte)
    public static function registrarCobroPos(PDO $db, int $idCita, float $monto, string $metodo, string $folioVenta, int $idVenta, int $empleado, int $corte): void
    {
        $s = $db->prepare("INSERT INTO pagos_cita (id_cita, monto, metodo, referencia, origen, empleado, corte, id_venta, fecha) VALUES (?, ?, ?, ?, 'pos', ?, ?, ?, NOW())");
        $s->execute([$idCita, round($monto, 2), $metodo, $folioVenta, $empleado, $corte, $idVenta]);
    }

    // ---------- Devoluciones ----------
    // $empleado = null cuando la cancelacion la hace el cliente: solo se regresa lo pagado con tarjeta.
    // Anticipo obligatorio de una cita (10 % del total); no se devuelve si la cita se cancela
    public static function anticipoCita(float $total): float
    {
        return round(max($total, 0) * 0.10, 2);
    }

    // Pagos de una cita cancelada que se quedan como anticipo: los primeros pagos mientras no pasen del 10 %.
    // Si el primer pago ya es mayor al anticipo (se pago todo junto), no se retiene nada y se devuelve completo.
    // Regresa [monto retenido, ids de esos pagos].
    private static function anticipoRetenido(PDO $db, int $idCita, float $total, string $tipo = 'cita'): array
    {
        $limite = self::anticipoCita($total);
        [$tabla, $colId] = self::tablaPagos($tipo);
        $s = $db->prepare("SELECT id_pago, monto FROM $tabla WHERE $colId = ? AND devuelto = 0 ORDER BY id_pago");
        $s->execute([$idCita]);
        $suma = 0.0;
        $ids = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $p) {
            if ($suma + (float)$p['monto'] > $limite + 0.001) {
                break;
            }
            $suma += (float)$p['monto'];
            $ids[] = (int)$p['id_pago'];
        }
        return [round($suma, 2), $ids];
    }

    public static function devolver(PDO $db, string $tipo, int $id, ?int $empleado): array
    {
        self::preparar($db);
        if (!in_array($tipo, ['cita', 'hotel'], true) || $id <= 0) {
            return ['ok' => false, 'error' => 'Servicio no válido.'];
        }
        [$tabla, $colId] = self::tablaPagos($tipo);
        // Solo se devuelve dinero de un servicio cancelado que tenga pagos
        $fila = self::buscarServicio($db, $tipo, $id);
        if (!$fila || $fila['estado'] !== 'devolver') {
            return $empleado === null
                ? ['ok' => true, 'devuelto' => 0.0, 'pendiente' => 0.0]
                : ['ok' => false, 'error' => 'Este servicio no tiene dinero por devolver.'];
        }
        $s = $db->prepare("SELECT * FROM $tabla WHERE $colId = ? AND devuelto = 0 AND id_venta IS NULL ORDER BY id_pago");
        $s->execute([$id]);
        $pagos = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($fila['pagos_retenidos'])) {
            // Los pagos que cubren el anticipo se quedan (el anticipo no se devuelve)
            $retenidos = $fila['pagos_retenidos'] ?? [];
            $pagos = array_values(array_filter($pagos, fn($p) => !in_array((int)$p['id_pago'], $retenidos, true)));
        }
        $devuelto = 0.0;
        $pendiente = 0.0;
        $folio = ($tipo === 'hotel' ? 'HT-' : 'CT-') . $id;
        $corte = $empleado ? CorteCaja::obtenerCorteAbierto($db, $empleado) : null;
        foreach ($pagos as $p) {
            $monto = (float)$p['monto'];
            $ref = '';
            if ($p['metodo'] === 'tarjeta' && str_starts_with((string)$p['referencia'], 'AUT-')) {
                if (!bancoReversarCobro((string)$p['referencia'])) {
                    return ['ok' => false, 'error' => 'El banco no pudo reversar ' . $p['referencia'] . '.', 'devuelto' => $devuelto];
                }
                $ref = 'REV-' . $p['referencia'];
            } elseif ($empleado === null) {
                $pendiente += $monto; // efectivo/transferencia: lo devuelve el personal en sucursal
                continue;
            } elseif ($p['metodo'] === 'efectivo') {
                if (!$corte) {
                    return ['ok' => false, 'error' => 'Abre caja para devolver efectivo.', 'devuelto' => $devuelto];
                }
                try {
                    CorteCaja::registrarMovimiento($db, (int)$corte['id'], $empleado, 'retiro', 'Devolución de ' . $folio, $monto, null, 'Devolución en efectivo');
                } catch (Throwable $e) {
                    return ['ok' => false, 'error' => $e->getMessage(), 'devuelto' => $devuelto];
                }
                $ref = 'EFE-' . $folio;
            } else {
                $ref = 'TRF-' . $folio; // transferencia: se marca; la regresa tesoreria
            }
            $db->prepare("UPDATE $tabla SET devuelto = 1, folio_devolucion = ? WHERE id_pago = ?")->execute([$ref, $p['id_pago']]);
            $devuelto += $monto;
        }
        return ['ok' => true, 'devuelto' => round($devuelto, 2), 'pendiente' => round($pendiente, 2)];
    }

    // ---------- Pagos externos (portal del cliente) ----------
    // Pagos con tarjeta que hizo el cliente en el portal y que todavia no se meten a ninguna caja
    public static function pagosExternos(PDO $db): array
    {
        self::preparar($db);
        $filas = $db->query(
            "SELECT 'cita' AS tipo, p.id_pago, p.fecha, p.monto, p.metodo, p.referencia,
                    CONCAT('CT-', p.id_cita) AS folio, COALESCE(s.nombre, 'Cita') AS concepto,
                    COALESCE(CONCAT_WS(' ', cl.nombre, cl.apellido), 'Cliente') AS cliente
             FROM pagos_cita p
             LEFT JOIN citas c ON c.id_cita = p.id_cita
             LEFT JOIN servicios s ON s.id_servicio = c.servicio
             LEFT JOIN clientes cl ON cl.id_cliente = c.cliente
             WHERE p.origen = 'cliente' AND p.corte IS NULL AND p.devuelto = 0
             UNION ALL
             SELECT 'hotel' AS tipo, p.id_pago, p.fecha, p.monto, p.metodo, p.referencia,
                    CONCAT('HT-', p.id_reservacion) AS folio, 'Hotel' AS concepto,
                    COALESCE(CONCAT_WS(' ', cl.nombre, cl.apellido), 'Cliente') AS cliente
             FROM pagos_hotel p
             LEFT JOIN hotel h ON h.id_reservacion = p.id_reservacion
             LEFT JOIN clientes cl ON cl.id_cliente = h.cliente
             WHERE p.origen = 'cliente' AND p.corte IS NULL AND p.devuelto = 0
             ORDER BY fecha DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$f) {
            $f['id_pago'] = (int)$f['id_pago'];
            $f['monto'] = (float)$f['monto'];
        }
        return $filas;
    }

    // Mete un pago externo a la caja abierta del empleado (desde ahi cuenta en su corte)
    public static function meterPagoExternoACaja(PDO $db, string $tipo, int $idPago, int $empleado): array
    {
        self::preparar($db);
        if (!in_array($tipo, ['cita', 'hotel'], true) || $idPago <= 0) {
            return ['ok' => false, 'error' => 'Pago no válido.'];
        }
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleado);
        if (!$corte) {
            return ['ok' => false, 'error' => 'Abre tu caja en Corte de caja para meter este pago.'];
        }
        if (CorteCaja::arqueoPendiente((int)$corte['id'])) {
            return ['ok' => false, 'error' => CorteCaja::AVISO_ARQUEO];
        }
        $tabla = $tipo === 'cita' ? 'pagos_cita' : 'pagos_hotel';
        $s = $db->prepare("UPDATE $tabla SET corte = ? WHERE id_pago = ? AND origen = 'cliente' AND corte IS NULL AND devuelto = 0");
        $s->execute([(int)$corte['id'], $idPago]);
        if ($s->rowCount() !== 1) {
            return ['ok' => false, 'error' => 'Ese pago ya se metió a una caja o ya no existe.'];
        }
        return ['ok' => true];
    }

    // ---------- Pagos a empleados ----------
    // Periodo de nomina de una fecha: AAAA-MM-Q1 (dias 1 al 15) o AAAA-MM-Q2 (16 a fin de mes)
    public static function periodoQuincena(?string $fecha = null): string
    {
        $t = $fecha !== null ? strtotime($fecha) : time();
        return date('Y-m', $t) . ((int)date('j', $t) <= 15 ? '-Q1' : '-Q2');
    }

    public static function nomina(PDO $db, string $periodo): array
    {
        self::preparar($db);
        $s = $db->prepare(
            "SELECT e.id_empleado, CONCAT(e.nombre, ' ', e.apellido) AS nombre, e.puesto, e.sueldo,
                    (SELECT COUNT(*) FROM movimientos_de_caja m
                     WHERE m.tipo = 'nomina' AND m.empleado_beneficiario = e.id_empleado
                       AND m.observaciones = ?) AS pagado
             FROM empleados e
             WHERE e.esta_activo + 0 = 1
               AND LOWER(TRIM(e.puesto)) NOT IN ('gerente', 'administrador')
             ORDER BY e.nombre"
        );
        $s->execute(['Periodo ' . $periodo]);
        $filas = $s->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$f) {
            $f['sueldo'] = (float)$f['sueldo'];
            $f['pagado'] = (int)$f['pagado'] > 0;
        }
        return $filas;
    }

    public static function guardarSueldo(PDO $db, int $idEmpleado, float $sueldo): bool
    {
        self::preparar($db);
        if ($sueldo < 0 || $sueldo > 999999) {
            return false;
        }
        $s = $db->prepare("UPDATE empleados SET sueldo = ? WHERE id_empleado = ?");
        return $s->execute([round($sueldo, 2), $idEmpleado]);
    }

    public static function pagarEmpleado(PDO $db, int $empleadoSesion, int $idEmpleado, string $periodo): array
    {
        self::preparar($db);
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleadoSesion);
        if (!$corte) {
            return ['ok' => false, 'error' => 'Debes abrir caja para pagar nómina.'];
        }
        if (CorteCaja::arqueoPendiente((int)$corte['id'])) {
            return ['ok' => false, 'error' => CorteCaja::AVISO_ARQUEO];
        }
        if ($idEmpleado === $empleadoSesion) {
            return ['ok' => false, 'error' => 'No puedes pagarte a ti mismo; otro administrador debe hacerlo.'];
        }
        $fila = null;
        foreach (self::nomina($db, $periodo) as $f) {
            if ((int)$f['id_empleado'] === $idEmpleado) {
                $fila = $f;
            }
        }
        if (!$fila) {
            return ['ok' => false, 'error' => 'El empleado no existe o no está activo.'];
        }
        if ($fila['pagado']) {
            return ['ok' => false, 'error' => 'Ese empleado ya fue pagado en este periodo.'];
        }
        if ($fila['sueldo'] <= 0) {
            return ['ok' => false, 'error' => 'Captura primero el sueldo del empleado.'];
        }
        $disponible = CorteCaja::efectivoDisponible($db, (int)$corte['id']);
        if ($fila['sueldo'] > $disponible) {
            return ['ok' => false, 'faltante' => round($fila['sueldo'] - $disponible, 2),
                    'error' => 'No hay efectivo suficiente en caja para este pago; abona a caja.'];
        }
        try {
            CorteCaja::registrarMovimiento($db, (int)$corte['id'], $empleadoSesion, 'nomina', 'Pago de nómina: ' . $fila['nombre'], $fila['sueldo'], $idEmpleado, 'Periodo ' . $periodo);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true];
    }

    // Pedidos a proveedor sin pagar: entregados (se pueden pagar) y pendientes (falta recibirlos)
    public static function pedidosPorPagar(PDO $db): array
    {
        $filas = $db->query(
            "SELECT o.clave_compra AS id, o.fecha_solicitud AS fecha, LOWER(TRIM(o.estado)) AS estado,
                    COALESCE(NULLIF(TRIM(p.nombre_comercial), ''), p.razon_social, 'Proveedor no disponible') AS proveedor,
                    COALESCE(SUM(d.cantidad * COALESCE(d.precio_unitario, 0)), 0) AS total,
                    COALESCE(SUM(d.cantidad), 0) AS piezas,
                    GROUP_CONCAT(CONCAT(pr.nombre, ' x', d.cantidad) ORDER BY d.id_detalle SEPARATOR ', ') AS productos
             FROM orden_compra o
             LEFT JOIN proveedores p ON p.id_proveedor = o.id_proveedor
             LEFT JOIN detalle_orden_compra d ON d.clave_compra = o.clave_compra
             LEFT JOIN productos pr ON pr.id_producto = d.id_producto
             WHERE LOWER(TRIM(o.estado)) IN ('entregado', 'pendiente')
             GROUP BY o.clave_compra, o.fecha_solicitud, estado, proveedor
             ORDER BY (LOWER(TRIM(o.estado)) = 'entregado') DESC, o.fecha_solicitud DESC, o.clave_compra DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$f) {
            $f['id'] = (int)$f['id'];
            // Si ya se cobro al recibir (version anterior), solo falta la diferencia
            $cobrado = self::cobradoAlRecibir($db, $f['id']);
            $f['total'] = round(max(0, (float)$f['total'] - $cobrado), 2);
            $f['ya_cobrado'] = $cobrado > 0 && $f['total'] <= 0;
            $f['piezas'] = (int)$f['piezas'];
        }
        unset($f);
        return $filas;
    }

    // Gasto que se registro en caja al recibir el pedido (antes se cobraba al recibir)
    private static function cobradoAlRecibir(PDO $db, int $idPedido): float
    {
        $s = $db->prepare(
            "SELECT COALESCE(SUM(importe), 0) FROM movimientos_de_caja
             WHERE tipo = 'gasto' AND concepto = ?"
        );
        $s->execute(['Compra a proveedor, pedido #' . $idPedido]);
        return round((float)$s->fetchColumn(), 2);
    }

    // Paga un pedido entregado con efectivo de la caja: valida fondos, registra el gasto,
    // anota la entrada en el kardex y pasa el pedido a 'pagado'. Todo en una sola transaccion.
    // El stock ya subio al recibir el pedido (lotes), por eso aqui no se crean lotes nuevos.
    public static function pagarPedido(PDO $db, int $idPedido, int $empleado): array
    {
        if ($idPedido <= 0) {
            return ['ok' => false, 'error' => 'Pedido no válido.'];
        }
        self::preparar($db);
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleado);
        if (!$corte) {
            return ['ok' => false, 'error' => 'Debes abrir caja para pagar pedidos.'];
        }
        if (CorteCaja::arqueoPendiente((int)$corte['id'])) {
            return ['ok' => false, 'error' => CorteCaja::AVISO_ARQUEO];
        }
        $idCorte = (int)$corte['id'];

        $db->beginTransaction();
        try {
            $st = $db->prepare(
                "SELECT id FROM corte_de_caja
                 WHERE id = :id AND empleado_apertura = :e AND tipo = 'diario' AND estado = 'abierto'
                 FOR UPDATE"
            );
            $st->execute([':id' => $idCorte, ':e' => $empleado]);
            if (!$st->fetchColumn()) {
                throw new DomainException('El corte no está abierto o no te pertenece.');
            }

            $st = $db->prepare(
                "SELECT o.estado, COALESCE(NULLIF(TRIM(p.nombre_comercial), ''), p.razon_social, 'Proveedor no disponible') AS proveedor
                 FROM orden_compra o
                 LEFT JOIN proveedores p ON p.id_proveedor = o.id_proveedor
                 WHERE o.clave_compra = :id FOR UPDATE"
            );
            $st->execute([':id' => $idPedido]);
            $pedido = $st->fetch(PDO::FETCH_ASSOC);
            if (!$pedido) {
                throw new DomainException('El pedido no existe.');
            }
            $estado = strtolower((string)$pedido['estado']);
            if ($estado === 'pagado') {
                throw new DomainException('Este pedido ya fue pagado.');
            }
            if ($estado !== 'entregado') {
                throw new DomainException('Primero recibe el pedido en Inventario → Pedidos pendientes; luego se paga aquí.');
            }

            $st = $db->prepare(
                "SELECT d.id_producto, d.cantidad, d.precio_unitario, pr.nombre
                 FROM detalle_orden_compra d
                 INNER JOIN productos pr ON pr.id_producto = d.id_producto
                 WHERE d.clave_compra = :id ORDER BY d.id_detalle"
            );
            $st->execute([':id' => $idPedido]);
            $detalles = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!$detalles) {
                throw new DomainException('El pedido no tiene productos.');
            }
            $total = 0.0;
            foreach ($detalles as $d) {
                if ((int)$d['cantidad'] <= 0 || (float)$d['precio_unitario'] <= 0) {
                    throw new DomainException('El producto ' . $d['nombre'] . ' no tiene cantidad o precio de compra válido.');
                }
                $total += (int)$d['cantidad'] * (float)$d['precio_unitario'];
            }
            $total = round($total, 2);
            if ($total <= 0 || $total > 99999999.99) {
                throw new DomainException('El total del pedido no es válido.');
            }
            $totalPedido = $total;
            // Si ya se cobro al recibir, solo se paga lo que falta
            $total = round(max(0, $total - self::cobradoAlRecibir($db, $idPedido)), 2);
            if ($total <= 0) {
                $up = $db->prepare("UPDATE orden_compra SET estado = 'pagado', total_estimado = :t WHERE clave_compra = :id AND estado = 'entregado'");
                $up->execute([':t' => $totalPedido, ':id' => $idPedido]);
                $db->commit();
                return ['ok' => true, 'total' => 0.0, 'proveedor' => (string)$pedido['proveedor'], 'ya_cobrado' => true];
            }

            $disponible = CorteCaja::efectivoDisponible($db, $idCorte);
            if ($total > $disponible) {
                $faltante = round($total - max($disponible, 0), 2);
                throw new DomainException('No hay efectivo suficiente en caja para pagar este pedido ($' . number_format($total, 2) . ').');
            }

            $db->prepare(
                "INSERT INTO movimientos_de_caja (corte, fecha, tipo, concepto, importe, empleado, empleado_beneficiario, observaciones)
                 VALUES (:corte, NOW(), 'gasto', :concepto, :importe, :empleado, NULL, :obs)"
            )->execute([
                ':corte' => $idCorte,
                ':concepto' => 'Pago de pedido ORD-' . $idPedido . ': ' . $pedido['proveedor'],
                ':importe' => $total,
                ':empleado' => $empleado,
                ':obs' => 'Orden de compra ' . $idPedido,
            ]);

            $stStock = $db->prepare("SELECT COALESCE(SUM(cantidad), 0) FROM lote_productos WHERE id_producto = ?");
            $stMov = $db->prepare(
                "INSERT INTO movimientos_inventario
                    (producto, fecha, tipo_movimiento, cantidad, existencia_anterior, existencia_posterior, motivo, empleado_responsable, numero_factura, observaciones)
                 VALUES (?, CURDATE(), 'entrada', ?, ?, ?, 'Pedido pagado', ?, ?, ?)"
            );
            foreach ($detalles as $d) {
                $stStock->execute([(int)$d['id_producto']]);
                $stock = (int)$stStock->fetchColumn();
                $cantidad = (int)$d['cantidad'];
                $stMov->execute([
                    (int)$d['id_producto'], $cantidad, $stock - $cantidad, $stock, $empleado,
                    'ORD-' . $idPedido, 'Entrada ya sumada al inventario al recibir el pedido',
                ]);
            }

            $up = $db->prepare("UPDATE orden_compra SET estado = 'pagado', total_estimado = :t WHERE clave_compra = :id AND estado = 'entregado'");
            $up->execute([':t' => $total, ':id' => $idPedido]);
            if ($up->rowCount() !== 1) {
                throw new DomainException('El pedido cambió mientras se pagaba. Recarga e inténtalo de nuevo.');
            }

            $db->commit();
            return ['ok' => true, 'total' => $total, 'proveedor' => (string)$pedido['proveedor']];
        } catch (DomainException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Pagar pedido: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo registrar el pago del pedido.'];
        }
    }

    public static function abonarCaja(PDO $db, int $empleadoSesion, float $monto, string $concepto): array
    {
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleadoSesion);
        if (!$corte) {
            return ['ok' => false, 'error' => 'Debes abrir caja para abonar efectivo.'];
        }
        if (CorteCaja::arqueoPendiente((int)$corte['id'])) {
            return ['ok' => false, 'error' => CorteCaja::AVISO_ARQUEO];
        }
        $concepto = mb_substr(trim($concepto), 0, 100);
        if ($monto <= 0 || $concepto === '') {
            return ['ok' => false, 'error' => 'Captura un monto mayor a cero y un concepto.'];
        }
        if (preg_match_all('/[\p{L}0-9]/u', $concepto) < 3) {
            return ['ok' => false, 'error' => 'El concepto debe tener al menos 3 letras o números.'];
        }
        try {
            CorteCaja::registrarMovimiento($db, (int)$corte['id'], $empleadoSesion, 'ingreso manual', $concepto, $monto, null, 'Abono a caja');
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true];
    }

    public static function resumenCaja(PDO $db, int $empleadoSesion): array
    {
        $corte = CorteCaja::obtenerCorteAbierto($db, $empleadoSesion);
        if (!$corte) {
            return ['abierta' => false, 'efectivo' => 0.0, 'movimientos' => []];
        }
        $mov = array_filter(
            CorteCaja::listarMovimientos($db, (int)$corte['id']),
            fn($m) => in_array($m['tipo'], ['nomina', 'ingreso manual'], true)
        );
        return ['abierta' => true, 'efectivo' => CorteCaja::efectivoDisponible($db, (int)$corte['id']), 'movimientos' => array_values($mov)];
    }

    // ---------- Anticipo de cliente (cita) ----------
    public static function pagadoCita(PDO $db, int $idCita): float
    {
        self::preparar($db);
        $s = $db->prepare("SELECT COALESCE(SUM(monto), 0) FROM pagos_cita WHERE id_cita = ? AND devuelto = 0");
        $s->execute([$idCita]);
        return (float)$s->fetchColumn();
    }

    public static function pagarAnticipoCliente(PDO $db, int $idCita, float $monto, array $tarjeta): array
    {
        self::preparar($db);
        $num = preg_replace('/\D/', '', (string)($tarjeta['numero'] ?? ''));
        $res = bancoAutorizarCobro($num, (string)($tarjeta['vencimiento'] ?? ''), (string)($tarjeta['cvv'] ?? ''), $monto, 'PetCare - Anticipo cita CT-' . $idCita);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error']];
        }
        try {
            $s = $db->prepare("INSERT INTO pagos_cita (id_cita, monto, metodo, referencia, origen, fecha) VALUES (?, ?, 'tarjeta', ?, 'cliente', NOW())");
            $s->execute([$idCita, round($monto, 2), $res['folio']]);
        } catch (Throwable $e) {
            bancoReversarCobro($res['folio']);
            error_log('PagosAdmin::pagarAnticipoCliente ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo registrar el pago.'];
        }
        return ['ok' => true, 'folio' => $res['folio']];
    }
}
