<?php
// Mostrar nombre del usuario
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario']))
{
  header("Location: ../views/login.php");
  exit();
}
$usuario=$_SESSION['usuario'];
$empleado_asociado = $_SESSION['empleado_asociado'] ?? null;
$horario_empleado = $_SESSION['horario_empleado'] ?? null;
// Mostrar nombre del usuario

$sbActiva = $paginaActiva ?? '';

$rolSidebar = strtolower(trim((string)($_SESSION['rol'] ?? '')));
$puestoSidebar = strtolower(trim((string)($_SESSION['puesto_empleado'] ?? '')));
$puedeVerEstadisticasSidebar = $rolSidebar === 'admin' && $puestoSidebar === 'gerente';
$puestosPorRol = [
    'admin' => ['gerente'],
    'gerente' => ['gerente'],
    'vendedor' => ['vendedor'],
    'recepcionista' => ['recepcionista'],
    'cajero' => ['cajero'],
];
$puedeOperarCajaSidebar = isset($puestosPorRol[$rolSidebar])
    && in_array($puestoSidebar, $puestosPorRol[$rolSidebar], true);

$sbModulos = [
    'inicio'        => ['Inicio',            'inicio.php'],
    'clientes'      => ['Clientes',          'clientes.php'],
    'mascotas'      => ['Mascotas',          'mascotas.php'],
    'citas'         => ['Citas',             'citas.php'],
    'empleados'     => ['Empleados',         'empleados.php'],
    'proveedores'   => ['Proveedores',       'proveedores.php'],
    'inventario'    => ['Inventario',        'inventario.php'],
    'ventas'        => ['Ventas',            'Ventas.php'],
    'corte_caja'    => ['Corte de caja',      'corte_caja.php'],
    // 'estadisticas'  => ['Estadísticas',       'estadisticas.php'], // Oculto para la presentación
    'servicios'     => ['Servicios',         'servicios.php'],
    'adopcion'      => ['Adopción y venta',  'adopcion_venta.php'],
    'hotel'         => ['Hotel',             'hotel.php'],
    'veterinaria'   => ['Veterinaria',       'veterinaria_Inicio.php'],
    'pagos'         => ['Pagos de servicios','Ventas.php#pagos'],
    'pagos_tarjeta' => ['Pagos con tarjeta', null],
    'usuarios'      => ['Usuarios',          'usuarios.php'],
    'configuracion' => ['Configuración',     null],
];

$modulosPorRol = [
    'admin' => [
        'inicio', 'clientes', 'mascotas', 'citas', 'empleados', 'proveedores',
        'inventario', 'ventas', 'corte_caja', 'estadisticas', 'servicios', 'adopcion', 'hotel',
        'veterinaria', 'usuarios'
    ],
    'gerente' => [
        'inicio', 'clientes', 'mascotas', 'citas', 'proveedores', 'inventario',
        'ventas', 'corte_caja', 'servicios', 'adopcion', 'hotel', 'veterinaria'
    ],
    'veterinario' => [
        'inicio', 'clientes', 'mascotas', 'citas', 'servicios', 'veterinaria'
    ],
    'estilista' => [
        'inicio', 'clientes', 'mascotas', 'citas', 'servicios'
    ],
    'vendedor' => [
        'inicio', 'clientes', 'mascotas', 'inventario', 'ventas', 'corte_caja',
        'adopcion', 'servicios'
    ],
    'recepcionista' => [
        'inicio', 'clientes', 'mascotas', 'citas', 'ventas', 'corte_caja',
        'servicios', 'hotel', 'adopcion'
    ],
    'hotelero' => [
        'inicio', 'clientes', 'mascotas', 'citas', 'hotel'
    ],
    // Cajero: solo Clientes, Corte de caja, Ventas y Adopcion y venta (Inicio es su pantalla de entrada)
    'cajero' => [
        'inicio', 'clientes', 'ventas', 'corte_caja', 'adopcion'
    ],
];

if (isset($modulosPorRol[$rolSidebar])) {
    $permitidos = $modulosPorRol[$rolSidebar];
    foreach (array_keys($sbModulos) as $clave) {
        if (!in_array($clave, $permitidos, true)) {
            unset($sbModulos[$clave]);
        }
    }
}

if ($rolSidebar !== 'admin') {
    unset($sbModulos['empleados'], $sbModulos['usuarios']);
}
if (!$puedeOperarCajaSidebar) {
    unset($sbModulos['corte_caja']);
}
if (!$puedeVerEstadisticasSidebar) {
    unset($sbModulos['estadisticas']);
}
?>
    <aside class="sidebar" id="menu-principal">
      <div class="marca">
        <div class="logo-circulo">
          <img src="img/logo3.svg" alt="Veterinaria PetCare">
        </div>
        <button class="menu-toggle" id="menu-principal-toggle" type="button" aria-expanded="false" aria-controls="menu-principal-links">
          <span class="menu-toggle-icon" aria-hidden="true">☰</span>
          <span class="visualmente-oculto" id="menu-principal-etiqueta">Abrir menú principal</span>
        </button>
      </div>

      <nav id="menu-principal-links" aria-label="Módulos">
        <ul>
<?php foreach ($sbModulos as $sbClave => [$sbTexto, $sbEnlace]): ?>
<?php if ($sbEnlace === null): ?>
          <li><a href="#" class="deshabilitado"><?= $sbTexto ?></a></li>
<?php else: ?>
          <li><a href="<?= $sbEnlace ?>"<?= $sbClave === $sbActiva ? ' class="activo"' : '' ?>><?= $sbTexto ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
        </ul>
      </nav>

      <div class="sesion">
        <span>Empleado: <strong><?php echo htmlspecialchars((string) $empleado_asociado); ?></strong></span>
        <a href="../controllers/Login.php?action=logout">Cerrar sesión</a> 
      </div>
    </aside>

    <script>
      (() => {
        const menu = document.getElementById('menu-principal');
        const boton = document.getElementById('menu-principal-toggle');
        const etiquetaBoton = document.getElementById('menu-principal-etiqueta');
        const iconoBoton = boton.querySelector('.menu-toggle-icon');
        const enlaces = menu.querySelectorAll('nav a:not(.deshabilitado)');
        const vistaMovil = window.matchMedia('(max-width: 768px)');

        function cerrarMenu() {
          menu.classList.remove('menu-abierto');
          boton.setAttribute('aria-expanded', 'false');
          etiquetaBoton.textContent = 'Abrir menú principal';
          iconoBoton.textContent = '☰';
        }

        boton.addEventListener('click', () => {
          const abierto = menu.classList.toggle('menu-abierto');
          boton.setAttribute('aria-expanded', String(abierto));
          etiquetaBoton.textContent = abierto ? 'Cerrar menú principal' : 'Abrir menú principal';
          iconoBoton.textContent = abierto ? '×' : '☰';
        });

        enlaces.forEach((enlace) => enlace.addEventListener('click', cerrarMenu));

        document.addEventListener('click', (evento) => {
          if (!menu.contains(evento.target)) cerrarMenu();
        });

        document.addEventListener('keydown', (evento) => {
          if (evento.key === 'Escape') cerrarMenu();
        });

        vistaMovil.addEventListener('change', cerrarMenu);
      })();
    </script>
