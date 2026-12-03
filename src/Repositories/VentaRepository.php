<?php
declare(strict_types=1);

/** Acceso a datos de ventas. Solo consultas preparadas con parametros enlazados. */
final class VentaRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Fecha/hora del SERVIDOR de BD (zona de la sesion). El cliente nunca aporta fechas. */
    public function fechaServidor(): array
    {
        $f = $this->pdo->query('SELECT CURDATE() AS hoy, NOW() AS ahora')->fetch();
        return [(string) $f['hoy'], (string) $f['ahora']];
    }

    /**
     * Siguiente consecutivo del dia para la sucursal. Debe llamarse DENTRO de la
     * transaccion de venta: la fila queda bloqueada hasta el commit y, si hay
     * rollback, el consecutivo se revierte (no quedan huecos en los folios).
     */
    public function siguienteConsecutivo(int $sucursalId, string $hoy): int
    {
        $this->pdo->prepare('INSERT IGNORE INTO secuencia_folios (sucursal_id, fecha, ultimo) VALUES (:s, :f, 0)')
            ->execute([':s' => $sucursalId, ':f' => $hoy]);
        $st = $this->pdo->prepare('SELECT ultimo FROM secuencia_folios WHERE sucursal_id = :s AND fecha = :f FOR UPDATE');
        $st->execute([':s' => $sucursalId, ':f' => $hoy]);
        $n = (int) $st->fetchColumn() + 1;
        $this->pdo->prepare('UPDATE secuencia_folios SET ultimo = :n WHERE sucursal_id = :s AND fecha = :f')
            ->execute([':n' => $n, ':s' => $sucursalId, ':f' => $hoy]);
        return $n;
    }

    public function buscarPorToken(string $token): ?array
    {
        $st = $this->pdo->prepare('SELECT id, folio, sucursal_id, usuario_id, total, fecha FROM ventas WHERE token = :t LIMIT 1');
        $st->execute([':t' => $token]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    public function insertar(string $folio, string $token, int $sucursalId, int $usuarioId, string $fecha, string $subtotal, string $descuento, string $total): int
    {
        $this->pdo->prepare(
            "INSERT INTO ventas (folio, token, sucursal_id, usuario_id, fecha, subtotal, descuento, total, estado)
             VALUES (:folio, :token, :s, :u, :fecha, :sub, :desc, :total, 'completada')"
        )->execute([
            ':folio' => $folio, ':token' => $token, ':s' => $sucursalId, ':u' => $usuarioId,
            ':fecha' => $fecha, ':sub' => $subtotal, ':desc' => $descuento, ':total' => $total,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertarDetalle(int $ventaId, int $productoId, int $cantidad, string $precioUnitario, string $importe): void
    {
        $this->pdo->prepare(
            'INSERT INTO venta_detalle (venta_id, producto_id, cantidad, precio_unitario, importe)
             VALUES (:v, :p, :c, :pu, :i)'
        )->execute([':v' => $ventaId, ':p' => $productoId, ':c' => $cantidad, ':pu' => $precioUnitario, ':i' => $importe]);
    }

    /**
     * Listado paginado. $sucursalId = null => todas (solo admin).
     * $desde / $hasta: 'YYYY-MM-DD' ya validados; $hasta es inclusivo.
     * @return array{filas: array, total: int, suma: string, pagina: int, paginas: int}
     */
    public function listar(?int $sucursalId, string $q, ?string $desde, ?string $hasta, int $pagina, int $porPagina): array
    {
        $where = [];
        $params = [];
        if ($sucursalId !== null) {
            $where[] = 'v.sucursal_id = :suc';
            $params[':suc'] = $sucursalId;
        }
        if ($q !== '') {
            $where[] = 'v.folio LIKE :q';
            $params[':q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        if ($desde !== null) {
            $where[] = 'v.fecha >= :desde';
            $params[':desde'] = $desde . ' 00:00:00';
        }
        if ($hasta !== null) {
            $where[] = 'v.fecha < :hasta';
            $params[':hasta'] = (new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM ventas v JOIN sucursales s ON s.id = v.sucursal_id JOIN usuarios u ON u.id = v.usuario_id';

        $st = $this->pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(v.total), 0) AS suma' . $from . $cond);
        $this->enlazar($st, $params);
        $st->execute();
        $agg = $st->fetch();
        $total = (int) $agg['n'];

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            'SELECT v.id, v.folio, v.fecha, s.nombre AS sucursal, u.usuario AS vendedor, v.total, v.estado,
                    (SELECT COALESCE(SUM(d.cantidad), 0) FROM venta_detalle d WHERE d.venta_id = v.id) AS piezas'
            . $from . $cond . ' ORDER BY v.fecha DESC, v.id DESC LIMIT :lim OFFSET :off'
        );
        $this->enlazar($st, $params);
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();

        return ['filas' => $st->fetchAll(), 'total' => $total, 'suma' => (string) $agg['suma'], 'pagina' => $pagina, 'paginas' => $paginas];
    }

    /** $sucursalId != null limita la consulta a esa sucursal (ambito del empleado). */
    public function buscarPorId(int $id, ?int $sucursalId): ?array
    {
        $sql = 'SELECT v.id, v.folio, v.fecha, v.subtotal, v.descuento, v.total, v.estado, v.sucursal_id,
                       s.nombre AS sucursal, u.usuario AS vendedor, u.nombre AS vendedor_nombre
                FROM ventas v JOIN sucursales s ON s.id = v.sucursal_id JOIN usuarios u ON u.id = v.usuario_id
                WHERE v.id = :id' . ($sucursalId !== null ? ' AND v.sucursal_id = :suc' : '') . ' LIMIT 1';
        $st = $this->pdo->prepare($sql);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        if ($sucursalId !== null) {
            $st->bindValue(':suc', $sucursalId, PDO::PARAM_INT);
        }
        $st->execute();
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    public function detalles(int $ventaId): array
    {
        $st = $this->pdo->prepare(
            'SELECT d.cantidad, d.precio_unitario, d.importe, p.sku, p.nombre
             FROM venta_detalle d JOIN productos p ON p.id = d.producto_id
             WHERE d.venta_id = :v ORDER BY d.id'
        );
        $st->execute([':v' => $ventaId]);
        return $st->fetchAll();
    }

    private function enlazar(PDOStatement $st, array $params): void
    {
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
