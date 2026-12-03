<?php
declare(strict_types=1);

/** Registro e historial de ajustes de inventario. Solo consultas preparadas. */
final class AjusteRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** $delta con signo: positivo = entrada, negativo = salida. */
    public function registrar(int $sucursalId, int $productoId, int $delta, int $anterior, int $nueva, string $motivo, int $usuarioId): void
    {
        $this->pdo->prepare(
            'INSERT INTO ajustes_inventario (sucursal_id, producto_id, cantidad, existencia_anterior, existencia_nueva, motivo, usuario_id)
             VALUES (:s, :p, :c, :ant, :nue, :m, :u)'
        )->execute([':s' => $sucursalId, ':p' => $productoId, ':c' => $delta, ':ant' => $anterior, ':nue' => $nueva, ':m' => $motivo, ':u' => $usuarioId]);
    }

    /** @return array{filas: array, total: int, pagina: int, paginas: int} */
    public function historial(?int $sucursalId, string $q, int $pagina, int $porPagina): array
    {
        $where = [];
        $params = [];
        if ($sucursalId !== null) {
            $where[] = 'a.sucursal_id = :suc';
            $params[':suc'] = $sucursalId;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(p.sku LIKE :q1 OR p.nombre LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM ajustes_inventario a
                  JOIN sucursales s ON s.id = a.sucursal_id
                  JOIN productos p ON p.id = a.producto_id
                  JOIN usuarios u ON u.id = a.usuario_id';

        $st = $this->pdo->prepare('SELECT COUNT(*)' . $from . $cond);
        $this->enlazar($st, $params);
        $st->execute();
        $total = (int) $st->fetchColumn();

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            'SELECT a.id, a.fecha, s.nombre AS sucursal, p.sku, p.nombre AS producto, a.cantidad,
                    a.existencia_anterior, a.existencia_nueva, a.motivo, u.usuario AS responsable'
            . $from . $cond . ' ORDER BY a.fecha DESC, a.id DESC LIMIT :lim OFFSET :off'
        );
        $this->enlazar($st, $params);
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();

        return ['filas' => $st->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    private function enlazar(PDOStatement $st, array $params): void
    {
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
