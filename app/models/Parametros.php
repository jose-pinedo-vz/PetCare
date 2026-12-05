<?php
// Parametros de configuracion del negocio que se pueden cambiar desde el sistema.
// Se guardan en app/config/parametros.json (no en la base de datos) para no cambiar tablas.
// Si el archivo no existe se usan los valores por defecto.
final class Parametros
{
    // Costo del seguro por mascota (Hotel > Detalles hotel)
    public const SEGURO_MASCOTA_DEFECTO = 3000.00;
    public const SEGURO_MASCOTA_MAXIMO = 999999.99;

    private static function archivo(): string
    {
        return __DIR__ . '/../config/parametros.json';
    }

    private static function leer(): array
    {
        $ruta = self::archivo();
        if (!is_file($ruta)) {
            return [];
        }
        $datos = json_decode((string) @file_get_contents($ruta), true);
        return is_array($datos) ? $datos : [];
    }

    public static function seguroMascota(): float
    {
        $valor = self::leer()['seguro_mascota'] ?? null;
        if (!is_numeric($valor) || (float) $valor < 0 || (float) $valor > self::SEGURO_MASCOTA_MAXIMO) {
            return self::SEGURO_MASCOTA_DEFECTO;
        }
        return round((float) $valor, 2);
    }

    // Devuelve '' si se guardo o el mensaje de error
    public static function guardarSeguroMascota(float $monto): string
    {
        if (!is_finite($monto) || $monto < 0 || $monto > self::SEGURO_MASCOTA_MAXIMO) {
            return 'El seguro debe ser un monto entre $0.00 y $999,999.99.';
        }
        $datos = self::leer();
        $datos['seguro_mascota'] = round($monto, 2);
        $ruta = self::archivo();
        if (!is_dir(dirname($ruta))) {
            @mkdir(dirname($ruta), 0775, true);
        }
        $json = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false || @file_put_contents($ruta, $json, LOCK_EX) === false) {
            return 'No se pudo guardar el monto del seguro. Revisa los permisos de la carpeta app/config.';
        }
        return '';
    }
}
