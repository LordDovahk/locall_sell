<?php
declare(strict_types=1);

/** Lectura de log_eventos (solo lectura; la escritura la hace el servicio Bitacora). */
final class BitacoraRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Tipos de evento existentes (lista blanca para el filtro). */
    public function tipos(): array
    {
        return $this->pdo->query('SELECT DISTINCT tipo FROM log_eventos ORDER BY tipo')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array{filas: array, total: int, pagina: int, paginas: int} */
    public function listar(string $tipo, string $usuario, ?string $desde, ?string $hasta, int $pagina, int $porPagina): array
    {
        $where = [];
        $params = [];
        if ($tipo !== '') {
            $where[] = 'l.tipo = :tipo';
            $params[':tipo'] = $tipo;
        }
        if ($usuario !== '') {
            $like = '%' . addcslashes($usuario, '%_\\') . '%';
            $where[] = '(l.usuario_txt LIKE :u1 OR u.usuario LIKE :u2)';
            $params[':u1'] = $like;
            $params[':u2'] = $like;
        }
        if ($desde !== null) {
            $where[] = 'l.fecha >= :desde';
            $params[':desde'] = $desde . ' 00:00:00';
        }
        if ($hasta !== null) {
            $where[] = 'l.fecha < :hasta';
            $params[':hasta'] = (new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM log_eventos l LEFT JOIN usuarios u ON u.id = l.usuario_id';

        $st = $this->pdo->prepare('SELECT COUNT(*)' . $from . $cond);
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v);
        }
        $st->execute();
        $total = (int) $st->fetchColumn();

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);

        $st = $this->pdo->prepare(
            'SELECT l.id, l.fecha, l.tipo, COALESCE(l.usuario_txt, u.usuario) AS usuario, l.ip, l.detalle'
            . $from . $cond . ' ORDER BY l.id DESC LIMIT :lim OFFSET :off'
        );
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v);
        }
        $st->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $st->bindValue(':off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
        $st->execute();

        return ['filas' => $st->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }
}
