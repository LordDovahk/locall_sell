<?php
declare(strict_types=1);

/**
 * Reportes (RF-19 a RF-21).
 *  - Ventas por periodo y Stock bajo: admin (todas las sucursales o una) y empleado (SOLO la suya).
 *  - Comparacion entre sucursales: solo admin (la tabla de rutas lo exige).
 * El ambito de sucursal del empleado sale de la BD via Auth; un parametro "sucursal" en la URL se ignora.
 */
final class ReporteController
{
    private const POR_PAGINA = 50;
    private const MAX_DIAS = 366;

    private PDO $pdo;
    private ReporteRepository $reportes;

    public function __construct()
    {
        $this->pdo = Database::conexion();
        $this->reportes = new ReporteRepository($this->pdo);
    }

    public function index(): void
    {
        vista('reportes/index', ['titulo' => 'Reportes', 'esAdmin' => Auth::usuario()['rol'] === 'admin']);
    }

    public function ventas(): void
    {
        [$esAdmin, $suc, $sucursales] = $this->ambito();
        $grupo = ($_GET['grupo'] ?? '') === 'mes' ? 'mes' : 'dia';
        $pagina = entero_o_null($_GET['pagina'] ?? null) ?? 1;
        [$desde, $hasta, $errores] = $this->periodo();

        $resumen = null;
        $desglose = ['filas' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1];
        $ms = null;
        if ($errores === []) {
            $t = microtime(true);
            $resumen = $this->reportes->ventasResumen($suc, $desde, $hasta);
            $desglose = $this->reportes->ventasDesglose($suc, $desde, $hasta, $grupo, $pagina, self::POR_PAGINA);
            $ms = (int) round((microtime(true) - $t) * 1000);
        }
        vista('reportes/ventas', [
            'titulo' => 'Ventas por periodo', 'esAdmin' => $esAdmin, 'sucursales' => $sucursales,
            'sucFiltro' => $esAdmin ? $suc : null, 'nombreSucursal' => $esAdmin ? null : (string) Auth::usuario()['sucursal_nombre'],
            'desde' => $desde, 'hasta' => $hasta, 'grupo' => $grupo, 'errores' => $errores,
            'resumen' => $resumen, 'filas' => $desglose['filas'], 'totalPeriodos' => $desglose['total'],
            'pagina' => $desglose['pagina'], 'paginas' => $desglose['paginas'], 'ms' => $ms,
        ]);
    }

    public function comparacion(): void
    {
        [$desde, $hasta, $errores] = $this->periodo();
        $filas = [];
        $totales = ['ventas' => 0, 'piezas' => 0, 'importe_c' => 0, 'ticket_c' => 0];
        $ms = null;
        if ($errores === []) {
            $t = microtime(true);
            $filas = $this->reportes->comparacion($desde, $hasta);
            $ms = (int) round((microtime(true) - $t) * 1000);
            foreach ($filas as $f) {
                $totales['ventas'] += $f['ventas'];
                $totales['piezas'] += $f['piezas'];
                $totales['importe_c'] += $f['importe_c'];
            }
            $totales['ticket_c'] = $totales['ventas'] > 0
                ? intdiv($totales['importe_c'] * 2 + $totales['ventas'], 2 * $totales['ventas']) : 0;
        }
        vista('reportes/comparacion', [
            'titulo' => 'Comparación entre sucursales', 'desde' => $desde, 'hasta' => $hasta,
            'errores' => $errores, 'filas' => $filas, 'totales' => $totales, 'ms' => $ms,
        ]);
    }

    public function stock(): void
    {
        [$esAdmin, $suc, $sucursales] = $this->ambito();
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $pagina = entero_o_null($_GET['pagina'] ?? null) ?? 1;

        $t = microtime(true);
        $res = $this->reportes->stockBajo($suc, $q, $pagina, self::POR_PAGINA);
        $ms = (int) round((microtime(true) - $t) * 1000);

        vista('reportes/stock', [
            'titulo' => 'Productos con stock bajo', 'esAdmin' => $esAdmin, 'sucursales' => $sucursales,
            'sucFiltro' => $esAdmin ? $suc : null, 'nombreSucursal' => $esAdmin ? null : (string) Auth::usuario()['sucursal_nombre'],
            'q' => $q, 'filas' => $res['filas'], 'total' => $res['total'],
            'pagina' => $res['pagina'], 'paginas' => $res['paginas'], 'ms' => $ms,
        ]);
    }

    /** @return array{0: bool, 1: ?int, 2: array} [esAdmin, sucursal efectiva, lista de sucursales para el filtro] */
    private function ambito(): array
    {
        $u = Auth::usuario();
        if ($u['rol'] === 'admin') {
            return [true, entero_o_null($_GET['sucursal'] ?? null), (new SucursalRepository($this->pdo))->listar()];
        }
        // Empleado: sucursal de la BD; cualquier "sucursal" de la URL se ignora.
        return [false, (int) $u['sucursal_id'], []];
    }

    /**
     * Periodo del reporte: por defecto los ultimos 30 dias (hoy incluido), maximo 366 dias.
     * @return array{0: string, 1: string, 2: string[]} [desde, hasta, errores]
     */
    private function periodo(): array
    {
        $errores = [];
        $d = fecha_o_null($_GET['desde'] ?? null);
        $h = fecha_o_null($_GET['hasta'] ?? null);
        if (($_GET['desde'] ?? '') !== '' && $d === null) {
            $errores[] = 'La fecha inicial no es válida.';
        }
        if (($_GET['hasta'] ?? '') !== '' && $h === null) {
            $errores[] = 'La fecha final no es válida.';
        }
        $hasta = $h ?? $this->reportes->hoy();
        $desde = $d ?? (new DateTimeImmutable($hasta))->modify('-29 days')->format('Y-m-d');

        if ($errores === []) {
            if ($desde > $hasta) {
                $errores[] = 'La fecha inicial no puede ser posterior a la final.';
            } elseif ((new DateTimeImmutable($desde))->diff(new DateTimeImmutable($hasta))->days + 1 > self::MAX_DIAS) {
                $errores[] = 'El periodo máximo es de ' . self::MAX_DIAS . ' días. Acota el rango de fechas.';
            }
        }
        return [$desde, $hasta, $errores];
    }
}
