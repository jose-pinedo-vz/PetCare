<?php
require_once __DIR__ . '/requiere_personal.php'; // solo personal con sesion
require_once __DIR__ . '/../models/Estadisticas.php';

$datosEstadisticas = null;
$errorEstadisticas = '';

try {
    $datosEstadisticas = Estadisticas::obtenerResumen(ConexionDB::obtenerConexion());
} catch (Exception $e) {
    error_log('Error al consultar estadísticas: ' . $e->getMessage());
    $errorEstadisticas = 'No fue posible consultar las estadísticas. Verifica la conexión y la estructura de la base de datos.';
}
