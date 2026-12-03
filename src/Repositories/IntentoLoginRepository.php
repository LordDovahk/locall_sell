<?php
declare(strict_types=1);

/** Intentos fallidos de login (limite de intentos). La ventana se calcula con NOW() de la BD. */
final class IntentoLoginRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function contarFallidos(string $usuario, string $ip, int $minutos): int
    {
        // $minutos es un entero interno (nunca viene del usuario).
        $sql = sprintf(
            'SELECT COUNT(*) FROM intentos_login
             WHERE usuario = :u AND ip = :ip AND exito = 0 AND fecha >= DATE_SUB(NOW(), INTERVAL %d MINUTE)',
            $minutos
        );
        $st = $this->pdo->prepare($sql);
        $st->execute([':u' => $usuario, ':ip' => $ip]);
        return (int) $st->fetchColumn();
    }

    public function contarFallidosIp(string $ip, int $minutos): int
    {
        $sql = sprintf(
            'SELECT COUNT(*) FROM intentos_login
             WHERE ip = :ip AND exito = 0 AND fecha >= DATE_SUB(NOW(), INTERVAL %d MINUTE)',
            $minutos
        );
        $st = $this->pdo->prepare($sql);
        $st->execute([':ip' => $ip]);
        return (int) $st->fetchColumn();
    }

    public function registrarFallido(string $usuario, string $ip): void
    {
        $this->pdo->prepare('INSERT INTO intentos_login (usuario, ip, exito) VALUES (:u, :ip, 0)')
            ->execute([':u' => mb_substr($usuario, 0, 50), ':ip' => mb_substr($ip, 0, 45)]);
    }

    /** Elimina intentos fallidos de mas de N dias (mantiene la tabla pequena). $dias es un entero interno. */
    public function depurar(int $dias): void
    {
        $this->pdo->exec(sprintf('DELETE FROM intentos_login WHERE fecha < DATE_SUB(NOW(), INTERVAL %d DAY)', $dias));
    }

    /** Tras un login correcto se borran los fallos de ese usuario+IP (requiere DELETE en esta tabla). */
    public function limpiar(string $usuario, string $ip): void
    {
        $this->pdo->prepare('DELETE FROM intentos_login WHERE usuario = :u AND ip = :ip')
            ->execute([':u' => $usuario, ':ip' => $ip]);
    }
}
