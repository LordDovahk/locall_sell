<?php
declare(strict_types=1);

/**
 * Lector minimo de archivos .env (sin dependencias externas).
 * Las credenciales viven fuera del codigo y fuera del repositorio.
 */
final class Env
{
    private static array $valores = [];
    private static bool $cargado = false;

    public static function cargar(string $ruta): void
    {
        if (self::$cargado) {
            return;
        }
        if (is_readable($ruta)) {
            foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
                $linea = trim($linea);
                if ($linea === "" || $linea[0] === "#" || !str_contains($linea, "=")) {
                    continue;
                }
                [$clave, $valor] = explode("=", $linea, 2);
                self::$valores[trim($clave)] = trim($valor, " \t\"\x27");
            }
        }
        self::$cargado = true;
    }

    public static function obtener(string $clave, ?string $porDefecto = null): ?string
    {
        return self::$valores[$clave] ?? ($_ENV[$clave] ?? (getenv($clave) ?: $porDefecto));
    }
}
