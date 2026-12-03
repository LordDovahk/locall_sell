<?php
declare(strict_types=1);

require_once __DIR__ . "/../src/Helpers/Env.php";

/**
 * Conexion PDO unica (singleton).
 * Decisiones de seguridad:
 *  - Usuario dedicado con privilegios minimos (nunca root).
 *  - ERRMODE_EXCEPTION: los fallos de BD no pasan en silencio y permiten rollBack().
 *  - EMULATE_PREPARES = false: consultas preparadas reales en el servidor MySQL.
 *  - Los errores se registran en el log; al usuario solo se le muestra un mensaje generico.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function conexion(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        Env::cargar(dirname(__DIR__) . "/.env");

        $dsn = sprintf(
            "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
            Env::obtener("DB_HOST", "127.0.0.1"),
            Env::obtener("DB_PORT", "3306"),
            Env::obtener("DB_NAME", "locall_sell")
        );

        try {
            self::$pdo = new PDO($dsn, Env::obtener("DB_USER", ""), Env::obtener("DB_PASS", ""), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // Zona horaria de la sesion de BD: America/Mexico_City (UTC-6 fijo, sin horario de verano).
            self::$pdo->exec("SET time_zone = \x27-06:00\x27");
        } catch (PDOException $e) {
            error_log("[Locall Sell] Error de conexion a BD: " . $e->getMessage());
            throw new RuntimeException("No fue posible conectar con la base de datos.");
        }

        return self::$pdo;
    }
}
