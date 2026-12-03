<?php
declare(strict_types=1);

/** Acceso a datos de inventario (existencia por sucursal + producto). Solo consultas preparadas. */
final class InventarioRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Listado paginado. $sucursalId = null => todas las sucursales (solo admin).
     * Los filtros se aplican en SQL.
     * @return array{filas: array, total: int, pagina: int, paginas: int}
     */
    public function listar(?int $sucursalId, string $q, string $stock, int $pagina, int $porPagina): array
    {
        $where = [];
        $params = [];
        if ($sucursalId !== null) {
            $where[] = 'i.sucursal_id = :suc';
            $params[':suc'] = $sucursalId;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(p.sku LIKE :q1 OR p.nombre LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($stock === 'bajo') {
            $where[] = 'i.existencia <= i.stock_minimo';
        } elseif ($stock === 'agotado') {
            $where[] = 'i.existencia = 0';
        }
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM inventario i
                  JOIN productos p ON p.id = i.producto_id
                  JOIN sucursales s ON s.id = i.sucursal_id';

        $st = $this->pdo->prepare('SELECT COUNT(*)' . $from . $cond);
        $this->enlazar($st, $params);
        $st->execute();
        $total = (int) $st->fetchColumn();

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            'SELECT i.sucursal_id, s.nombre AS sucursal, p.id AS producto_id, p.sku, p.nombre, p.activo,
                    i.existencia, i.stock_minimo'
            . $from . $cond . ' ORDER BY s.nombre, p.sku LIMIT :lim OFFSET :off'
        );
        $this->enlazar($st, $params);
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();

        return ['filas' => $st->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    /** Fila sin bloqueo (para validar existencia antes de cambiar el minimo). */
    public function buscarFila(int $sucursalId, int $productoId): ?array
    {
        $st = $this->pdo->prepare('SELECT id, existencia, stock_minimo FROM inventario WHERE sucursal_id = :s AND producto_id = :p LIMIT 1');
        $st->execute([':s' => $sucursalId, ':p' => $productoId]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    /**
     * Crea la fila (existencia 0, minimo 0) si no existe; si existe no cambia nada.
     * Es atomico gracias a UNIQUE(sucursal_id, producto_id): dos primeras entradas
     * simultaneas no generan duplicados ni error.
     */
    public function asegurarFila(int $sucursalId, int $productoId): void
    {
        $this->pdo->prepare(
            'INSERT INTO inventario (sucursal_id, producto_id, existencia, stock_minimo)
             VALUES (:s, :p, 0, 0) ON DUPLICATE KEY UPDATE id = id'
        )->execute([':s' => $sucursalId, ':p' => $productoId]);
    }

    /** Lee y BLOQUEA la fila (FOR UPDATE). Debe llamarse dentro de una transaccion. */
    public function bloquearFila(int $sucursalId, int $productoId): ?array
    {
        $st = $this->pdo->prepare('SELECT id, existencia, stock_minimo FROM inventario WHERE sucursal_id = :s AND producto_id = :p FOR UPDATE');
        $st->execute([':s' => $sucursalId, ':p' => $productoId]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    public function actualizarExistencia(int $id, int $existencia): void
    {
        $this->pdo->prepare('UPDATE inventario SET existencia = :e WHERE id = :id')->execute([':e' => $existencia, ':id' => $id]);
    }

    public function actualizarMinimo(int $id, int $minimo): void
    {
        $this->pdo->prepare('UPDATE inventario SET stock_minimo = :m WHERE id = :id')->execute([':m' => $minimo, ':id' => $id]);
    }

    /**
     * Bloquea (FOR UPDATE) las filas de inventario de varios productos de una sucursal.
     * Se ordena por producto_id: todas las ventas bloquean en el mismo orden, asi dos
     * ventas simultaneas no se interbloquean. Devuelve [producto_id => existencia].
     * Solo existen en el resultado los productos que tienen inventario en la sucursal.
     */
    public function bloquearVarias(int $sucursalId, array $productoIds): array
    {
        $ids = array_values($productoIds);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare(
            "SELECT producto_id, existencia FROM inventario
             WHERE sucursal_id = ? AND producto_id IN ($ph) ORDER BY producto_id FOR UPDATE"
        );
        $st->execute(array_merge([$sucursalId], $ids));
        $mapa = [];
        foreach ($st->fetchAll() as $f) {
            $mapa[(int) $f['producto_id']] = (int) $f['existencia'];
        }
        return $mapa;
    }

    /** Resta existencia solo si alcanza (defensa extra ademas del bloqueo y del CHECK). */
    public function descontar(int $sucursalId, int $productoId, int $cantidad): bool
    {
        $st = $this->pdo->prepare(
            'UPDATE inventario SET existencia = existencia - :c
             WHERE sucursal_id = :s AND producto_id = :p AND existencia >= :c2'
        );
        $st->execute([':c' => $cantidad, ':s' => $sucursalId, ':p' => $productoId, ':c2' => $cantidad]);
        return $st->rowCount() === 1;
    }

    private function enlazar(PDOStatement $st, array $params): void
    {
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
