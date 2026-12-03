<?php
declare(strict_types=1);

/** Acceso a datos de usuarios. Solo consultas preparadas con parametros enlazados. */
final class UsuarioRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Incluye password_hash: usar solo para autenticar. */
    public function buscarPorUsuario(string $usuario): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT u.id, u.usuario, u.nombre, u.password_hash, u.rol, u.sucursal_id, u.activo,
                    s.nombre AS sucursal_nombre, s.estado AS sucursal_estado
             FROM usuarios u LEFT JOIN sucursales s ON s.id = u.sucursal_id
             WHERE u.usuario = :usuario LIMIT 1'
        );
        $st->execute([':usuario' => $usuario]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    /** Sin password_hash. */
    public function buscarPorId(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT u.id, u.usuario, u.nombre, u.rol, u.sucursal_id, u.activo,
                    s.nombre AS sucursal_nombre, s.estado AS sucursal_estado
             FROM usuarios u LEFT JOIN sucursales s ON s.id = u.sucursal_id
             WHERE u.id = :id LIMIT 1'
        );
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    public function listar(): array
    {
        return $this->pdo->query(
            'SELECT u.id, u.usuario, u.nombre, u.rol, u.activo, s.nombre AS sucursal_nombre
             FROM usuarios u LEFT JOIN sucursales s ON s.id = u.sucursal_id
             ORDER BY u.usuario'
        )->fetchAll();
    }

    public function crear(string $usuario, string $nombre, string $hash, string $rol, ?int $sucursalId): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO usuarios (usuario, nombre, password_hash, rol, sucursal_id, activo)
             VALUES (:usuario, :nombre, :hash, :rol, :suc, 1)'
        );
        $st->execute([':usuario' => $usuario, ':nombre' => $nombre, ':hash' => $hash, ':rol' => $rol, ':suc' => $sucursalId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** $hash = null conserva la contrasena actual. */
    public function actualizar(int $id, string $nombre, string $rol, ?int $sucursalId, ?string $hash): void
    {
        $sql = 'UPDATE usuarios SET nombre = :nombre, rol = :rol, sucursal_id = :suc'
             . ($hash !== null ? ', password_hash = :hash' : '')
             . ' WHERE id = :id';
        $params = [':nombre' => $nombre, ':rol' => $rol, ':suc' => $sucursalId, ':id' => $id];
        if ($hash !== null) {
            $params[':hash'] = $hash;
        }
        $this->pdo->prepare($sql)->execute($params);
    }

    public function actualizarHash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE usuarios SET password_hash = :hash WHERE id = :id')
            ->execute([':hash' => $hash, ':id' => $id]);
    }

    public function cambiarEstado(int $id, bool $activo): void
    {
        $this->pdo->prepare('UPDATE usuarios SET activo = :a WHERE id = :id')
            ->execute([':a' => $activo ? 1 : 0, ':id' => $id]);
    }

    /**
     * Ids de administradores activos, bloqueando las filas (FOR UPDATE).
     * Llamar dentro de una transaccion para que dos cambios simultaneos
     * no dejen el sistema sin administrador.
     */
    public function bloquearAdminsActivos(): array
    {
        $ids = $this->pdo->query("SELECT id FROM usuarios WHERE rol = 'admin' AND activo = 1 FOR UPDATE")
            ->fetchAll(PDO::FETCH_COLUMN);
        return array_map('intval', $ids);
    }
}
