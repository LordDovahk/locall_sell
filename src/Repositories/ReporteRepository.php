<?php
declare(strict_types=1);

/**
 * Consultas de reportes. TODAS las agregaciones (COUNT, SUM, GROUP BY) se hacen en SQL.
 * Los importes salen como CENTAVOS ENTEROS (importe_c) para no usar float.
 * Los rangos de fecha usan  fecha >= desde AND fecha < hasta+1 dia  (sin funciones sobre
 * la columna en el WHERE), de modo que se aprovechan idx_ventas_fecha e idx_ventas_sucursal_fecha.
 * Solo cuentan ventas en estado 'completada'.
 */
final class ReporteRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Fecha de hoy segun el servidor de BD. */
    public function hoy(): string
    {
        return (string) $this->pdo->query('SELECT CURDATE()')->fetchColumn();
    }

    /**
     * RF-19: totales del periodo.
     * @return array{ventas: int, piezas: int, importe_c: int, ticket_c: int}
     */
    public function ventasResumen(?int $sucursalId, string $desde, string $hasta): array
    {
        [$cond, $params] = $this->filtro($sucursalId, $desde, $hasta);

        $st = $this->pdo->prepare(
            'SELECT COUNT(*) AS ventas, CAST(ROUND(COALESCE(SUM(v.total), 0) * 100) AS UNSIGNED) AS importe_c
             FROM ventas v' . $cond
        );
        $this->enlazar($st, $params);
        $st->execute();
        $a = $st->fetch();

        $st = $this->pdo->prepare(
            'SELECT COALESCE(SUM(d.cantidad), 0) FROM venta_detalle d JOIN ventas v ON v.id = d.venta_id' . $cond
        );
        $this->enlazar($st, $params);
        $st->execute();
        $piezas = (int) $st->fetchColumn();

        $ventas = (int) $a['ventas'];
        $importe = (int) $a['importe_c'];
        return [
            'ventas' => $ventas, 'piezas' => $piezas, 'importe_c' => $importe,
            // Ticket promedio redondeado al centavo (aritmetica entera).
            'ticket_c' => $ventas > 0 ? intdiv($importe * 2 + $ventas, 2 * $ventas) : 0,
        ];
    }

    /**
     * RF-19: desglose por dia o por mes, paginado.
     * @return array{filas: array, total: int, pagina: int, paginas: int}
     */
    public function ventasDesglose(?int $sucursalId, string $desde, string $hasta, string $grupo, int $pagina, int $porPagina): array
    {
        // Expresion tomada de una lista blanca: jamas se interpola texto del usuario.
        $expr = $grupo === 'mes' ? "DATE_FORMAT(v.fecha, '%Y-%m')" : 'DATE(v.fecha)';
        [$cond, $params] = $this->filtro($sucursalId, $desde, $hasta);

        $st = $this->pdo->prepare("SELECT COUNT(DISTINCT $expr) FROM ventas v" . $cond);
        $this->enlazar($st, $params);
        $st->execute();
        $total = (int) $st->fetchColumn();

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            "SELECT $expr AS periodo, COUNT(*) AS ventas,
                    CAST(ROUND(SUM(v.total) * 100) AS UNSIGNED) AS importe_c
             FROM ventas v" . $cond . "
             GROUP BY $expr ORDER BY periodo DESC LIMIT :lim OFFSET :off"
        );
        $this->enlazar($st, $params);
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();
        $filas = $st->fetchAll();

        // Piezas por periodo (segunda agregacion; se une por periodo para las filas de la pagina).
        $st = $this->pdo->prepare(
            "SELECT $expr AS periodo, SUM(d.cantidad) AS piezas
             FROM venta_detalle d JOIN ventas v ON v.id = d.venta_id" . $cond . "
             GROUP BY $expr"
        );
        $this->enlazar($st, $params);
        $st->execute();
        $piezas = [];
        foreach ($st->fetchAll() as $f) {
            $piezas[(string) $f['periodo']] = (int) $f['piezas'];
        }
        foreach ($filas as &$f) {
            $f['ventas'] = (int) $f['ventas'];
            $f['importe_c'] = (int) $f['importe_c'];
            $f['piezas'] = $piezas[(string) $f['periodo']] ?? 0;
        }
        unset($f);

        return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    /**
     * RF-20: comparacion entre sucursales, agrupada por sucursal.
     * Incluye las sucursales con empleados asignados o con ventas en el periodo (aunque tengan 0).
     * @return array<int, array{id: int, codigo: string, nombre: string, ventas: int, piezas: int, importe_c: int, ticket_c: int}>
     */
    public function comparacion(string $desde, string $hasta): array
    {
        [$cond, $params] = $this->filtro(null, $desde, $hasta);

        $st = $this->pdo->prepare(
            'SELECT s.id, s.codigo, s.nombre, COALESCE(x.ventas, 0) AS ventas, COALESCE(x.importe_c, 0) AS importe_c
             FROM sucursales s
             LEFT JOIN (
                 SELECT v.sucursal_id, COUNT(*) AS ventas, CAST(ROUND(SUM(v.total) * 100) AS UNSIGNED) AS importe_c
                 FROM ventas v' . $cond . '
                 GROUP BY v.sucursal_id
             ) x ON x.sucursal_id = s.id
             WHERE x.ventas IS NOT NULL
                OR EXISTS (SELECT 1 FROM usuarios u WHERE u.sucursal_id = s.id AND u.rol = \'empleado\')
             ORDER BY importe_c DESC, s.nombre'
        );
        $this->enlazar($st, $params);
        $st->execute();
        $filas = $st->fetchAll();

        $st = $this->pdo->prepare(
            'SELECT v.sucursal_id, SUM(d.cantidad) AS piezas
             FROM venta_detalle d JOIN ventas v ON v.id = d.venta_id' . $cond . '
             GROUP BY v.sucursal_id'
        );
        $this->enlazar($st, $params);
        $st->execute();
        $piezas = [];
        foreach ($st->fetchAll() as $f) {
            $piezas[(int) $f['sucursal_id']] = (int) $f['piezas'];
        }

        foreach ($filas as &$f) {
            $f['id'] = (int) $f['id'];
            $f['ventas'] = (int) $f['ventas'];
            $f['importe_c'] = (int) $f['importe_c'];
            $f['piezas'] = $piezas[$f['id']] ?? 0;
            $f['ticket_c'] = $f['ventas'] > 0 ? intdiv($f['importe_c'] * 2 + $f['ventas'], 2 * $f['ventas']) : 0;
        }
        unset($f);
        return $filas;
    }

    /**
     * RF-21: productos con existencia <= stock minimo (productos y sucursales activos).
     * Primero los mas criticos (mayor faltante).
     * @return array{filas: array, total: int, pagina: int, paginas: int}
     */
    public function stockBajo(?int $sucursalId, string $q, int $pagina, int $porPagina): array
    {
        $where = ['p.activo = 1', "s.estado = 'activa'", 'i.existencia <= i.stock_minimo'];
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
        $cond = ' WHERE ' . implode(' AND ', $where);
        $from = ' FROM inventario i JOIN productos p ON p.id = i.producto_id JOIN sucursales s ON s.id = i.sucursal_id';

        $st = $this->pdo->prepare('SELECT COUNT(*)' . $from . $cond);
        $this->enlazar($st, $params);
        $st->execute();
        $total = (int) $st->fetchColumn();

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            'SELECT s.nombre AS sucursal, p.sku, p.nombre, i.existencia, i.stock_minimo,
                    (i.stock_minimo - i.existencia) AS faltante'
            . $from . $cond . ' ORDER BY faltante DESC, s.nombre, p.sku LIMIT :lim OFFSET :off'
        );
        $this->enlazar($st, $params);
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();

        return ['filas' => $st->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    /** Condicion comun de ventas del periodo (alias v). $hasta es inclusivo. */
    private function filtro(?int $sucursalId, string $desde, string $hasta): array
    {
        $where = ["v.estado = 'completada'", 'v.fecha >= :desde', 'v.fecha < :hasta'];
        $params = [
            ':desde' => $desde . ' 00:00:00',
            ':hasta' => (new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ];
        if ($sucursalId !== null) {
            $where[] = 'v.sucursal_id = :suc';
            $params[':suc'] = $sucursalId;
        }
        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    private function enlazar(PDOStatement $st, array $params): void
    {
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
