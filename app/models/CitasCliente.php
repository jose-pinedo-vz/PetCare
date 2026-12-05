<?php
// Citas desde la vista de clientes (usa la misma tabla citas que el panel administrativo)
require_once __DIR__ . '/conexion_db.php';

class CitasCliente
{
    // Mismo horario que el panel de citas: 9 a 13 y 16 a 18
    public const HORAS = ['09:00', '10:00', '11:00', '12:00', '13:00', '16:00', '17:00', '18:00'];
    public const HORASDOMINGO = ['10:00', '11:00', '12:00', '13:00', '14:00', '15:00'];


    private static ?bool $conHora = null;

    public static function horasDelDia(string $fecha)
    {
        $d = DateTime::createFromFormat("Y-m-d", $fecha);
        if ($d && $d->format('N') === '7') return self::HORASDOMINGO;
        return self::HORAS;
    }

    // true si la tabla citas guarda la hora en una columna aparte (fecha DATE + hora TIME)
    private static function conHora(PDO $db): bool
    {
        if (self::$conHora === null) {
            self::$conHora = (bool)$db->query("SHOW COLUMNS FROM citas LIKE 'hora'")->fetch();
        }
        return self::$conHora;
    }

    // Expresion SQL con fecha y hora juntas
    private static function momento(PDO $db, string $alias = 'c'): string
    {
        return self::conHora($db) ? "TIMESTAMP($alias.fecha, $alias.hora)" : "$alias.fecha";
    }

    public static function anticipo(float $total): float
    {
        // Anticipo obligatorio del 10%
        return round($total * 0.10, 2);
    }

    public static function servicio(int $id): ?array
    {
        $db = ConexionDB::obtenerConexion();
        $s = $db->prepare("SELECT * FROM servicios WHERE id_servicio = ? AND estado + 0 = 1");
        $s->execute([$id]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Empleado que atiende: el asignado al servicio o el primer empleado activo
    private static function empleadoDe(PDO $db, array $servicio): int
    {
        if (!empty($servicio['id_empleados'])) {
            return (int)$servicio['id_empleados'];
        }
        $r = $db->query("SELECT id_empleado FROM empleados WHERE esta_activo + 0 = 1 ORDER BY id_empleado LIMIT 1");
        return (int)$r->fetchColumn();
    }

    // Puesto que atiende cada categoria de servicio (misma regla que el panel del personal)
    private static function puestoDeCategoria(string $categoria): string
    {
        if ($categoria === 'Estética') {
            return 'Estilista';
        }
        if ($categoria === 'Salud') {
            return 'Veterinario';
        }
        return '';
    }

    // Empleados activos que pueden dar el servicio: [['id_empleado' => , 'nombre' => ], ...]
    public static function empleadosParaServicio(int $idServicio): array
    {
        $srv = $idServicio > 0 ? self::servicio($idServicio) : null;
        if (!$srv) {
            return [];
        }
        $puesto = self::puestoDeCategoria((string)$srv['categoria']);
        if ($puesto === '') {
            return [];
        }
        $db = ConexionDB::obtenerConexion();
        // LIKE para incluir tambien "Veterinario/a"
        $s = $db->prepare(
            "SELECT id_empleado, CONCAT(nombre, ' ', apellido) AS nombre FROM empleados
             WHERE puesto LIKE ? AND esta_activo + 0 = 1 ORDER BY nombre"
        );
        $s->execute([$puesto . '%']);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    // true si el empleado existe, esta activo y puede dar ese servicio
    public static function empleadoPuedeDarServicio(int $idServicio, int $idEmpleado): bool
    {
        if ($idEmpleado <= 0) {
            return false;
        }
        foreach (self::empleadosParaServicio($idServicio) as $e) {
            if ((int)$e['id_empleado'] === $idEmpleado) {
                return true;
            }
        }
        return false;
    }

    // Horas de inicio (de HORAS) que se encimarian con otra cita del empleado ese dia,
    // tomando en cuenta la duracion de la cita existente y la del servicio nuevo.
    public static function horasOcupadas(int $idServicio, string $fecha, int $excluirCita = 0, int $idEmpleado = 0): array
    {
        $db = ConexionDB::obtenerConexion();
        $srv = self::servicio($idServicio);
        if (!$srv) {
            return [];
        }
        if ($idEmpleado <= 0 && $excluirCita > 0) {
            // reprogramar: el empleado es el de la cita
            $q = $db->prepare("SELECT empleado FROM citas WHERE id_cita = ?");
            $q->execute([$excluirCita]);
            $idEmpleado = (int)$q->fetchColumn();
        }
        $emp = $idEmpleado > 0 ? $idEmpleado : self::empleadoDe($db, $srv);
        $s = $db->prepare(
            "SELECT DATE_FORMAT(" . self::momento($db, 'c') . ", '%H:%i') AS inicio, c.duracion_estimada FROM citas c
             WHERE c.empleado = ? AND DATE(c.fecha) = ? AND c.id_cita <> ?
               AND LOWER(c.estado_cita) NOT IN ('cancelada', 'cancelado')"
        );
        $s->execute([$emp, $fecha, $excluirCita]);
        $citas = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ini = self::aMinutos($r['inicio']);
            $dur = (int)$r['duracion_estimada'] > 0 ? (int)$r['duracion_estimada'] : 60;
            $citas[] = [$ini, $ini + $dur];
        }
        $durNueva = (int)$srv['duracion'] > 0 ? (int)$srv['duracion'] : 60;
        // Domingo no se atiende
        $dia = DateTime::createFromFormat('Y-m-d', $fecha);
        if ($dia && $dia->format('N') === '7') {
            return self::HORAS;
        }
        // Turno del empleado: Matutino 9 a 14 h, Vespertino 16 a 19 h (otro horario: los dos)
        $turno = $db->prepare("SELECT LOWER(TRIM(COALESCE(horario, ''))) FROM empleados WHERE id_empleado = ?");
        $turno->execute([$emp]);
        $turnoEmpleado = (string)$turno->fetchColumn();
        $bloques = [[9 * 60, 14 * 60], [16 * 60, 19 * 60]];
        if (str_starts_with($turnoEmpleado, 'matutino')) {
            $bloques = [[9 * 60, 14 * 60]];
        } elseif (str_starts_with($turnoEmpleado, 'vespertino')) {
            $bloques = [[16 * 60, 19 * 60]];
        }
        $ocupadas = [];
        foreach (self::horasDelDia($fecha) as $h) {
            $ini = self::aMinutos($h);
            $fin = $ini + $durNueva;
            // La cita debe empezar y terminar dentro del turno del empleado
            $dentroTurno = false;
            foreach ($bloques as [$bi, $bf]) {
                if ($ini >= $bi && $fin <= $bf) {
                    $dentroTurno = true;
                }
            }
            if (!$dentroTurno) {
                $ocupadas[] = $h;
                continue;
            }
            foreach ($citas as [$ci, $cf]) {
                if ($ini < $cf && $ci < $fin) { // los intervalos se encuentran
                    $ocupadas[] = $h;
                    break;
                }
            }
        }
        return $ocupadas;
    }

    // true si el cliente o la mascota ya tienen otra cita que se encima con ese horario
    public static function clienteOcupado(int $idCliente, int $idMascota, int $idServicio, string $fecha, string $hora, int $excluirCita = 0): bool
    {
        $db = ConexionDB::obtenerConexion();
        $srv = self::servicio($idServicio);
        $dur = $srv && (int)$srv['duracion'] > 0 ? (int)$srv['duracion'] : 60;
        $s = $db->prepare(
            "SELECT DATE_FORMAT(" . self::momento($db, 'c') . ", '%H:%i') AS inicio, c.duracion_estimada FROM citas c
             WHERE (c.mascota = ? OR c.cliente = ?) AND DATE(c.fecha) = ? AND c.id_cita <> ?
               AND LOWER(c.estado_cita) NOT IN ('cancelada', 'cancelado')"
        );
        $s->execute([$idMascota, $idCliente, $fecha, $excluirCita]);
        $ini = self::aMinutos($hora);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ci = self::aMinutos($r['inicio']);
            $cf = $ci + ((int)$r['duracion_estimada'] > 0 ? (int)$r['duracion_estimada'] : 60);
            if ($ini < $cf && $ci < $ini + $dur) {
                return true;
            }
        }
        return false;
    }

    private static function aMinutos(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));
        return $h * 60 + $m;
    }

    public static function fechaMinima(): string
    {
        return (new DateTime('tomorrow', new DateTimeZone('America/Mexico_City')))->format('Y-m-d');
    }

    public static function fechaMaxima(): string
    {
        return (new DateTime('+1 year', new DateTimeZone('America/Mexico_City')))->format('Y-m-d');
    }

    // Valida fecha/hora: desde mañana, dentro de horario y libre. Devuelve mensaje de error o ''
    public static function validarHorario(int $idServicio, string $fecha, string $hora, int $excluirCita = 0, int $idEmpleado = 0): string
    {
        $d = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            return 'La fecha no es válida.';
        }
        if (!in_array($hora, self::horasDelDia($fecha), true)) {
            return 'Elige una hora disponible.';
        }
        // Igual que el panel de citas: desde mañana y hasta un año
        if ($fecha < self::fechaMinima()) {
            return 'La cita se tiene que agendar con mínimo un día de anticipación.';
        }
        if ($fecha > self::fechaMaxima()) {
            return 'La fecha no puede ser mayor a un año en adelante.';
        }
        if ($d->format('N') === '7') {
            return 'Los domingos no hay citas, elige otro día.';
        }
        if (in_array($hora, self::horasOcupadas($idServicio, $fecha, $excluirCita, $idEmpleado), true)) {
            return 'Esa hora no está disponible para ese empleado (ya tiene cita o queda fuera de su turno), elige otra hora.';
        }
        return '';
    }

    // true si la mascota ya tiene ese mismo servicio ese dia
    public static function mismoServicioMismoDia(int $idMascota, int $idServicio, string $fecha, int $excluirCita = 0): bool
    {
        $db = ConexionDB::obtenerConexion();
        $s = $db->prepare(
            "SELECT COUNT(*) FROM citas c
             WHERE c.mascota = ? AND c.servicio = ? AND DATE(c.fecha) = ? AND c.id_cita <> ?
               AND LOWER(c.estado_cita) NOT IN ('cancelada', 'cancelado')"
        );
        $s->execute([$idMascota, $idServicio, $fecha, $excluirCita]);
        return (int)$s->fetchColumn() > 0;
    }

    // true si ya existe la misma cita (mascota, servicio, empleado, fecha y hora)
    public static function citaIgual(int $idMascota, int $idServicio, int $idEmpleado, string $fecha, string $hora): bool
    {
        $db = ConexionDB::obtenerConexion();
        $s = $db->prepare(
            "SELECT COUNT(*) FROM citas c
             WHERE c.mascota = ? AND c.servicio = ? AND c.empleado = ? AND DATE(c.fecha) = ?
               AND DATE_FORMAT(" . self::momento($db, 'c') . ", '%H:%i') = ?
               AND LOWER(c.estado_cita) NOT IN ('cancelada', 'cancelado')"
        );
        $s->execute([$idMascota, $idServicio, $idEmpleado, $fecha, $hora]);
        return (int)$s->fetchColumn() > 0;
    }

    // Revisa una cita nueva. Devuelve el error o ''
    public static function validarNueva(int $idCliente, int $idMascota, int $idServicio, string $fecha, string $hora, string $motivo, int $idEmpleado): string
    {
        $srv = self::servicio($idServicio);
        if (!$srv) {
            return 'El servicio no existe.';
        }
        $m = ConexionDB::obtenerConexion()->prepare("SELECT nombre FROM mascotas WHERE id_mascota = ? AND id_cliente = ?");
        $m->execute([$idMascota, $idCliente]);
        $nombreMascota = $m->fetchColumn();
        if ($nombreMascota === false) {
            return 'La mascota no es tuya.';
        }
        if (!self::empleadoPuedeDarServicio($idServicio, $idEmpleado)) {
            return 'Elige un empleado válido para este servicio.';
        }
        // Primero se avisa si ya tiene esa cita o ese servicio ese dia
        $fechaOk = DateTime::createFromFormat('Y-m-d', $fecha);
        if ($fechaOk && $fechaOk->format('Y-m-d') === $fecha && in_array($hora, self::horasDelDia($fecha), true)) {
            if (self::citaIgual($idMascota, $idServicio, $idEmpleado, $fecha, $hora)) {
                return 'Ya tienes esta cita agendada (' . $nombreMascota . ', ' . $srv['nombre'] . ', '
                    . date('d/m/Y', strtotime($fecha)) . ' ' . $hora . '). Revísala en Mis citas.';
            }
            if (self::mismoServicioMismoDia($idMascota, $idServicio, $fecha)) {
                return $nombreMascota . ' ya tiene ' . $srv['nombre'] . ' ese día. Elige otro día.';
            }
        }
        $err = self::validarHorario($idServicio, $fecha, $hora, 0, $idEmpleado);
        if ($err !== '') {
            return $err;
        }
        if (self::clienteOcupado($idCliente, $idMascota, $idServicio, $fecha, $hora)) {
            return 'Tú o tu mascota ya tienen otra cita que se encima con ese horario, elige otra hora.';
        }
        // Motivo de 5 a 250 caracteres
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 250) {
            return 'El motivo debe tener entre 5 y 250 caracteres.';
        }
        return '';
    }

    public static function agendar(int $idCliente, int $idMascota, int $idServicio, string $fecha, string $hora, string $motivo, int $idEmpleado): array
    {
        try {
            $err = self::validarNueva($idCliente, $idMascota, $idServicio, $fecha, $hora, $motivo, $idEmpleado);
            if ($err !== '') {
                return ['ok' => false, 'error' => $err];
            }
            $db = ConexionDB::obtenerConexion();
            $srv = self::servicio($idServicio);
            $motivo = trim($motivo);
            $datos = [
                $idCliente, $idMascota, $idServicio, $idEmpleado,
                (int)$srv['duracion'], $motivo
            ];
            if (self::conHora($db)) {
                $s = $db->prepare(
                    "INSERT INTO citas (cliente, mascota, servicio, empleado, estado_cita, duracion_estimada,
                                        observacion, estado, fecha, hora, motivo_consulta, atendido)
                     VALUES (?, ?, ?, ?, 'pendiente', ?, ?, 'sin atender', ?, ?, ?, 0)"
                );
                array_push($datos, $fecha, "$hora:00", $motivo);
            } else {
                $s = $db->prepare(
                    "INSERT INTO citas (cliente, mascota, servicio, empleado, estado_cita, duracion_estimada,
                                        observacion, estado, fecha, motivo_consulta, atendido)
                     VALUES (?, ?, ?, ?, 'pendiente', ?, ?, 'sin atender', ?, ?, 0)"
                );
                array_push($datos, "$fecha $hora:00", $motivo);
            }
            $s->execute($datos);
            return ['ok' => true, 'id' => (int)$db->lastInsertId()];
        } catch (Exception $e) {
            error_log('CitasCliente::agendar ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar la cita.'];
        }
    }

    private static function sel(PDO $db): string
    {
        return "SELECT c.id_cita, " . self::momento($db) . " AS fecha, c.duracion_estimada, c.estado_cita, c.estado, c.observacion,
                   s.id_servicio, s.nombre AS servicio, s.precio, m.nombre AS mascota,
                   CONCAT(e.nombre, ' ', e.apellido) AS empleado
            FROM citas c
            LEFT JOIN servicios s ON s.id_servicio = c.servicio
            LEFT JOIN mascotas m ON m.id_mascota = c.mascota
            LEFT JOIN empleados e ON e.id_empleado = c.empleado";
    }

    public static function listar(int $idCliente, string $ver): array
    {
        $db = ConexionDB::obtenerConexion();
        $proximas = $ver !== 'anteriores';
        $sql = self::sel($db) . " WHERE c.cliente = ? AND " .
            ($proximas
                ? self::momento($db) . " >= NOW() AND LOWER(c.estado_cita) NOT IN ('cancelada','atendida') ORDER BY fecha ASC"
                : "(" . self::momento($db) . " < NOW() OR LOWER(c.estado_cita) IN ('cancelada','atendida')) ORDER BY fecha DESC");
        $s = $db->prepare($sql);
        $s->execute([$idCliente]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    // Citas próximas de una mascota
    public static function proximasDeMascota(int $idMascota, int $idCliente): array
    {
        $db = ConexionDB::obtenerConexion();
        $sql = self::sel($db) . " WHERE c.mascota = ? AND c.cliente = ? AND " . self::momento($db) .
            " >= NOW() AND LOWER(c.estado_cita) NOT IN ('cancelada','atendida') ORDER BY fecha ASC";
        $s = $db->prepare($sql);
        $s->execute([$idMascota, $idCliente]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtener(int $idCita, int $idCliente): ?array
    {
        $db = ConexionDB::obtenerConexion();
        $s = $db->prepare(self::sel($db) . " WHERE c.id_cita = ? AND c.cliente = ?");
        $s->execute([$idCita, $idCliente]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Solo se cancela o reprograma una cita pendiente con al menos 2 horas de margen
    public static function modificable(array $cita): bool
    {
        if (strtolower((string)$cita['estado_cita']) !== 'pendiente') {
            return false;
        }
        $zona = new DateTimeZone('America/Mexico_City');
        return new DateTime($cita['fecha'], $zona) > (new DateTime('now', $zona))->modify('+2 hours');
    }

    // Borra una cita que se acaba de crear y cuyo anticipo no se pudo cobrar
    public static function borrarSinPago(int $idCita, int $idCliente): void
    {
        $s = ConexionDB::obtenerConexion()->prepare("DELETE FROM citas WHERE id_cita = ? AND cliente = ?");
        $s->execute([$idCita, $idCliente]);
    }

    public static function cancelar(int $idCita, int $idCliente): bool
    {
        $c = self::obtener($idCita, $idCliente);
        if (!$c || !self::modificable($c)) {
            return false;
        }
        $db = ConexionDB::obtenerConexion();
        $s = $db->prepare("UPDATE citas SET estado_cita = 'cancelada' WHERE id_cita = ? AND cliente = ?");
        return $s->execute([$idCita, $idCliente]);
    }

    public static function reprogramar(int $idCita, int $idCliente, string $fecha, string $hora): string
    {
        $c = self::obtener($idCita, $idCliente);
        if (!$c || !self::modificable($c)) {
            return 'Esta cita ya no se puede reprogramar.';
        }
        $err = self::validarHorario((int)$c['id_servicio'], $fecha, $hora, $idCita);
        if ($err !== '') {
            return $err;
        }
        $m = ConexionDB::obtenerConexion()->prepare("SELECT mascota FROM citas WHERE id_cita = ?");
        $m->execute([$idCita]);
        $idMascota = (int)$m->fetchColumn();
        if (self::mismoServicioMismoDia($idMascota, (int)$c['id_servicio'], $fecha, $idCita)) {
            return $c['mascota'] . ' ya tiene ' . $c['servicio'] . ' ese día. Elige otro día.';
        }
        if (self::clienteOcupado($idCliente, $idMascota, (int)$c['id_servicio'], $fecha, $hora, $idCita)) {
            return 'Tú o tu mascota ya tienen otra cita que se encima con ese horario, elige otra hora.';
        }
        $db = ConexionDB::obtenerConexion();
        if (self::conHora($db)) {
            $s = $db->prepare("UPDATE citas SET fecha = ?, hora = ? WHERE id_cita = ? AND cliente = ?");
            $s->execute([$fecha, "$hora:00", $idCita, $idCliente]);
        } else {
            $s = $db->prepare("UPDATE citas SET fecha = ? WHERE id_cita = ? AND cliente = ?");
            $s->execute(["$fecha $hora:00", $idCita, $idCliente]);
        }
        return '';
    }
}
