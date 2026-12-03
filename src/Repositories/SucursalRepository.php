<?php
declare(strict_types=1);

/** Acceso a datos de sucursales. Solo consultas preparadas. */
final class SucursalRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function buscarPorId(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, codigo, nombre, direccion, estado FROM sucursales WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    public function listarActivas(): array
    {
        return $this->pdo->query("SELECT id, codigo, nombre FROM sucursales WHERE estado = 'activa' ORDER BY nombre")->fetchAll();
    }

    /** Listado completo (admin) con el numero de empleados activos de cada sucursal. */
    public function listar(): array
    {
        return $this->pdo->query(
            'SELECT s.id, s.codigo, s.nombre, s.direccion, s.estado,
                    (SELECT COUNT(*) FROM usuarios u WHERE u.sucursal_id = s.id AND u.activo = 1) AS empleados_activos
             FROM sucursales s ORDER BY s.nombre'
        )->fetchAll();
    }

    public function existeNombre(string $nombre, ?int $excluirId = null): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM sucursales WHERE nombre = :n AND id <> :id LIMIT 1');
        $st->execute([':n' => $nombre, ':id' => $excluirId ?? 0]);
        return $st->fetchColumn() !== false;
    }

    public function existeCodigo(string $codigo): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM sucursales WHERE codigo = :c LIMIT 1');
        $st->execute([':c' => $codigo]);
        return $st->fetchColumn() !== false;
    }

    public function crear(string $codigo, string $nombre, ?string $direccion): int
    {
        $st = $this->pdo->prepare("INSERT INTO sucursales (codigo, nombre, direccion, estado) VALUES (:c, :n, :d, 'activa')");
        $st->execute([':c' => $codigo, ':n' => $nombre, ':d' => $direccion]);
        return (int) $this->pdo->lastInsertId();
    }

    public function actualizar(int $id, string $nombre, ?string $direccion): void
    {
        $this->pdo->prepare('UPDATE sucursales SET nombre = :n, direccion = :d WHERE id = :id')
            ->execute([':n' => $nombre, ':d' => $direccion, ':id' => $id]);
    }

    public function cambiarEstado(int $id, string $estado): void
    {
        // $estado solo toma 'activa' o 'inactiva' (lo fija el servicio, nunca el navegador).
        $this->pdo->prepare('UPDATE sucursales SET estado = :e WHERE id = :id')
            ->execute([':e' => $estado, ':id' => $id]);
    }
}
