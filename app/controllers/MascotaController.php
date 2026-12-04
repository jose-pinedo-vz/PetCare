<?php
// Datos de la lista de mascotas (mascotas.php)
require_once __DIR__ . '/../models/Mascota.php';
require_once __DIR__ . '/fecha.php';

$mascotas = obtenerDatosMascotas();
