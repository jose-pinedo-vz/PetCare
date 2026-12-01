<?php
require_once __DIR__ . '/../app/models/conexion_db.php';

try {
    $pdoBanco = ConexionDB::obtenerConexion();

    $pdoBanco->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (Exception $e) {

    error_log("Error banco: " . $e->getMessage());

    die(json_encode([
        'status' => 'error',
        'codigo' => '96',
        'mensaje' => 'Error de conexión con el Banco Emisor'
    ]));
}