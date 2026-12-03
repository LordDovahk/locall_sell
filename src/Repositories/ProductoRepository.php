<?php
declare(strict_types=1);

/** Acceso a datos del catalogo de productos. Solo consultas preparadas. */
final class ProductoRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function buscarPorId(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, sku, nombre, precio, activo FROM productos WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    public function buscarPorSku(string $sku): ?array
    {
        $st = $this->pdo->prepare('SELECT id, sku, nombre, precio, activo FROM productos WHERE sku = :s LIMIT 1');
        $st->execute([':s' => $sku]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    /** Lectura SIN bloqueo de varios productos. Devuelve [id => fila]. */
    public function porIds(array $ids): array
    {
        $ids = array_values($ids);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT id, sku, nombre, precio, activo FROM productos WHERE id IN ($ph)");
        $st->execute($ids);
        $mapa = [];
        foreach ($st->fetchAll() as $f) {
            $mapa[(int) $f['id']] = $f;
        }
        return $mapa;
    }

    /**
     * Busqueda del punto de venta: solo productos ACTIVOS con inventario en la
     * sucursal indicada (la sucursal viene de la sesion/BD, nunca del navegador).
     */
    public function buscarParaVenta(int $sucursalId, string $q, int $limite): array
    {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $st = $this->pdo->prepare(
            'SELECT p.id, p.sku, p.nombre, p.precio, i.existencia
             FROM productos p
             JOIN inventario i ON i.producto_id = p.id AND i.sucursal_id = :suc
             WHERE p.activo = 1 AND (p.sku = :sku OR p.sku LIKE :q1 OR p.nombre LIKE :q2)
             ORDER BY (p.sku = :sku2) DESC, p.sku
             LIMIT :lim'
        );
        $st->bindValue(':suc', $sucursalId, PDO::PARAM_INT);
        $st->bindValue(':sku', $q);
        $st->bindValue(':q1', $like);
        $st->bindValue(':q2', $like);
        $st->bindValue(':sku2', $q);
        $st->bindValue(':lim', $limite, PDO::PARAM_INT);
        $st->execute();
        $filas = $st->fetchAll();
        foreach ($filas as &$f) {
            $f['id'] = (int) $f['id'];
            $f['existencia'] = (int) $f['existencia'];
        }
        return $filas;
    }

    public function existeSku(string $sku, ?int $excluirId = null): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM productos WHERE sku = :s AND id <> :id LIMIT 1');
        $st->execute([':s' => $sku, ':id' => $excluirId ?? 0]);
        return $st->fetchColumn() !== false;
    }

    /**
     * Listado paginado con filtros aplicados en el servidor.
     * @return array{filas: array, total: int, pagina: int, paginas: int}
     */
    public function listar(string $q, string $estado, int $pagina, int $porPagina): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            // Se escapan % y _ para que el usuario no use comodines de LIKE.
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(sku LIKE :q1 OR nombre LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($estado === 'activo') {
            $where[] = 'activo = 1';
        } elseif ($estado === 'inactivo') {
            $where[] = 'activo = 0';
        }
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        $st = $this->pdo->prepare('SELECT COUNT(*) FROM productos' . $cond);
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            'SELECT id, sku, nombre, precio, activo FROM productos' . $cond . ' ORDER BY sku LIMIT :lim OFFSET :off'
        );
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v);
        }
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();

        return ['filas' => $st->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    /** $precio llega como texto "12.50" ya validado (sin pasar por float). */
    public function crear(string $sku, string $nombre, string $precio): int
    {
        $st = $this->pdo->prepare('INSERT INTO productos (sku, nombre, precio, activo) VALUES (:s, :n, :p, 1)');
        $st->execute([':s' => $sku, ':n' => $nombre, ':p' => $precio]);
        return (int) $this->pdo->lastInsertId();
    }

    public function actualizar(int $id, string $sku, string $nombre, string $precio): void
    {
        $this->pdo->prepare('UPDATE productos SET sku = :s, nombre = :n, precio = :p WHERE id = :id')
            ->execute([':s' => $sku, ':n' => $nombre, ':p' => $precio, ':id' => $id]);
    }

    public function cambiarEstado(int $id, bool $activo): void
    {
        $this->pdo->prepare('UPDATE productos SET activo = :a WHERE id = :id')
            ->execute([':a' => $activo ? 1 : 0, ':id' => $id]);
    }
}
