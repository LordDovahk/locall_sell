<?php
declare(strict_types=1);

/**
 * Mide tiempos de las operaciones clave y los compara con los objetivos de rendimiento.
 * Uso (solo consola):  php database\medir_rendimiento.php [iteraciones]     (por defecto 30)
 *
 *   Inventario      p95 <= 2 s     Venta  p95 <= 3 s     Reporte de 30 dias  p95 <= 5 s
 *
 * Mide el tiempo de BASE DE DATOS + logica de PHP (no incluye red ni navegador).
 * La venta se mide con el punto de falla de pruebas: ejecuta TODO (bloqueos, validacion,
 * folio, inserts, descuento de inventario) y luego hace rollback, asi no deja datos. Por eso
 * NO incluye el tiempo del commit; es una aproximacion ligeramente optimista.
 * Para resultados representativos ejecuta antes:  php database\seed_ventas_demo.php 20000
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo disponible desde consola.\n");
}
require_once __DIR__ . '/../src/autoload.php';

// El rollback simulado escribe en el log de errores: se desvia a un archivo temporal.
ini_set('error_log', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'locall_perf.log');

$iter = isset($argv[1]) ? max(5, min(500, (int) $argv[1])) : 30;
$pdo = Database::conexion();

function medir(callable $f, int $n): array
{
    $f();   // calentamiento (cache de consultas/conexion), no se cuenta
    $t = [];
    for ($i = 0; $i < $n; $i++) {
        $a = hrtime(true);
        $f();
        $t[] = (hrtime(true) - $a) / 1e6;
    }
    sort($t);
    return $t;
}
function percentil(array $ordenado, float $p): float
{
    $i = (int) ceil($p / 100 * count($ordenado)) - 1;
    return $ordenado[max(0, min($i, count($ordenado) - 1))];
}

$u = (new UsuarioRepository($pdo))->buscarPorUsuario('empleadoA1');
if ($u === null) {
    exit("No existe empleadoA1. Ejecuta seed_usuarios.php primero.\n");
}
$sid = (int) $u['sucursal_id'];

$nVentas = (int) $pdo->query('SELECT COUNT(*) FROM ventas')->fetchColumn();
$nInv = (int) $pdo->query('SELECT COUNT(*) FROM inventario')->fetchColumn();
$nProd = (int) $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
echo "Volumen actual: $nVentas ventas, $nInv registros de inventario, $nProd productos. Iteraciones: $iter\n";
if ($nVentas < 5000) {
    echo "AVISO: hay pocas ventas; los reportes seran muy rapidos y poco representativos.\n"
        . "       Ejecuta antes: php database\\seed_ventas_demo.php 20000\n";
}
echo "\n";

$st = $pdo->prepare(
    'SELECT p.id, p.precio FROM inventario i JOIN productos p ON p.id = i.producto_id
     WHERE i.sucursal_id = :s AND p.activo = 1 AND i.existencia >= 1 ORDER BY p.id LIMIT 5'
);
$st->execute([':s' => $sid]);
$prods = $st->fetchAll();
if ($prods === []) {
    exit("No hay productos con existencia en la sucursal de empleadoA1.\n");
}
$entrada = static function (array $lineas): array {
    $items = [];
    foreach ($lineas as $p) {
        $items[] = ['producto_id' => (int) $p['id'], 'cantidad' => 1, 'precio' => (string) $p['precio']];
    }
    return ['token' => bin2hex(random_bytes(16)), 'items' => $items];
};
$fallaDeMedicion = static function (): void {
    throw new RuntimeException('Rollback de medicion');
};

$inv = new InventarioRepository($pdo);
$prodRepo = new ProductoRepository($pdo);
$rep = new ReporteRepository($pdo);
$hoy = $rep->hoy();
$hace30 = (new DateTimeImmutable($hoy))->modify('-29 days')->format('Y-m-d');
$hace365 = (new DateTimeImmutable($hoy))->modify('-364 days')->format('Y-m-d');
$una = [$prods[0]];

$pruebas = [
    // [nombre, objetivo_ms (null = informativo), funcion]
    ['Inventario (admin, todas las sucursales, pag. 1)', 2000, static fn () => $inv->listar(null, '', '', 1, 50)],
    ['Inventario (empleado, su sucursal, pag. 1)', 2000, static fn () => $inv->listar($sid, '', '', 1, 50)],
    ['Busqueda del punto de venta', 2000, static fn () => $prodRepo->buscarParaVenta($sid, 'a', 10)],
    ['Venta de 1 renglon (sin commit)', 3000, static fn () => (new VentaService($pdo, $fallaDeMedicion))->registrar($entrada($una), $u)],
    ['Venta de ' . count($prods) . ' renglones (sin commit)', 3000, static fn () => (new VentaService($pdo, $fallaDeMedicion))->registrar($entrada($prods), $u)],
    ['Reporte de ventas, 30 dias (resumen + desglose)', 5000, static function () use ($rep, $hace30, $hoy): void {
        $rep->ventasResumen(null, $hace30, $hoy);
        $rep->ventasDesglose(null, $hace30, $hoy, 'dia', 1, 50);
    }],
    ['Comparacion entre sucursales, 30 dias', 5000, static fn () => $rep->comparacion($hace30, $hoy)],
    ['Reporte de ventas, 12 meses por mes (informativo)', null, static function () use ($rep, $hace365, $hoy): void {
        $rep->ventasResumen(null, $hace365, $hoy);
        $rep->ventasDesglose(null, $hace365, $hoy, 'mes', 1, 50);
    }],
    ['Stock bajo (pag. 1)', 5000, static fn () => $rep->stockBajo(null, '', 1, 50)],
];

$fallos = 0;
printf("%-52s %9s %9s %9s %10s  %s\n", 'Operacion', 'p50 (ms)', 'p95 (ms)', 'max (ms)', 'objetivo', 'resultado');
echo str_repeat('-', 108) . "\n";
foreach ($pruebas as [$nombre, $objetivo, $fn]) {
    $t = medir($fn, $iter);
    $p50 = percentil($t, 50);
    $p95 = percentil($t, 95);
    $ok = $objetivo === null || $p95 <= $objetivo;
    if (!$ok) {
        $fallos++;
    }
    printf(
        "%-52s %9.1f %9.1f %9.1f %10s  %s\n",
        $nombre, $p50, $p95, end($t), $objetivo === null ? '—' : '≤ ' . $objetivo,
        $objetivo === null ? 'info' : ($ok ? 'PASS' : 'FAIL')
    );
}
echo "\n" . ($fallos === 0 ? "TODOS LOS OBJETIVOS CUMPLIDOS\n" : "$fallos OBJETIVO(S) NO CUMPLIDO(S)\n");
echo "Nota: son tiempos de servidor (BD + PHP). El tiempo percibido incluye red y navegador.\n";
exit($fallos === 0 ? 0 : 1);
