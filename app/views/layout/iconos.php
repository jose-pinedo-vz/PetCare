<?php
// Iconos de Lucide (licencia ISC, ver img/iconos/LICENSE-lucide.txt)

// Devuelve el SVG del icono para ponerlo dentro del HTML (asi toma el color del texto)
function icono(string $nombre): string
{
    $permitidos = ['calendar-plus', 'paw-print', 'clipboard-list', 'users', 'stethoscope', 'scissors', 'bed-double'];
    if (!in_array($nombre, $permitidos, true)) {
        return '';
    }
    $svg = file_get_contents(__DIR__ . '/../img/iconos/' . $nombre . '.svg');
    if ($svg === false) {
        return '';
    }
    // Decorativo: los lectores de pantalla lo saltan
    return str_replace('<svg', '<svg aria-hidden="true" focusable="false"', $svg);
}

// Icono segun el puesto del empleado (solo los que se ven en el portal)
function iconoPuesto(string $puesto): string
{
    $puesto = mb_strtolower($puesto);
    if (str_contains($puesto, 'veterinari')) {
        return icono('stethoscope');
    }
    if (str_contains($puesto, 'estilista')) {
        return icono('scissors');
    }
    if (str_contains($puesto, 'hotel')) {
        return icono('bed-double');
    }
    return icono('users');
}
