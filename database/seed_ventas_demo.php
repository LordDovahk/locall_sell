<?php
declare(strict_types=1);

/**
 * Genera ventas SINTETICAS para probar reportes con volumen y medir tiempos (RNF).
 * Uso (solo consola):  php database\seed_ventas_demo.php [cantidad]      (por defecto 20000, max 200000)
 *
 *  - Reparte las ventas en los ultimos 365 dias entre las sucursales activas que tengan un empleado activo.
 *  - Inserta SOLO encabezados y detalles: NO modifica el inventario.
 *  - Los folios llevan una "T" (p. ej. SUA-20260115-T000042) para distinguirlas de las reales.
 *  - Aparecen en reportes y en la lista de ventas hasta que se limpien con database\limpiar_demo.sql (como root).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo disponible desde consola.\n");
}
require_once __DIR__ . '/../src/autoload.php';

$n = isset($argv[1]) ? max(1, min(200000, (int) $argv[1])) : 20000;
$pdo = Database::conexion();

$sucs = $pdo->query(
    "SELECT s.id, s.codigo,
            (SELECT u.id FROM usuarios u WHERE u.sucursal_id = s.id AND u.rol = 'empleado' AND u.activo = 1 ORDER BY u.id LIMIT 1) AS uid
     FROM sucursales s WHERE s.estado = 'activa'"
)->fetchAll();
$sucs = array_values(array_filter($sucs, static fn (array $f): bool => $f['uid'] !== null));
if ($sucs === []) {
    exit("No hay sucursales activas con un empleado activo. Ejecuta seed_usuarios.php primero.\n");
}
$prods = $pdo->query('SELECT id, precio FROM productos WHERE activo = 1')->fetchAll();
if ($prods === []) {
    exit("No hay productos activos.\n");
}

$hoy = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
$dias = [];
for ($i = 0; $i < 365; $i++) {
    $dias[] = (new DateTimeImmutable($hoy))->modify("-$i days")->format('Y-m-d');
}
// Para que los folios sinteticos no choquen entre ejecuciones.
$offset = (int) $pdo->query(
    "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-T', -1) AS UNSIGNED)), 0) FROM ventas WHERE folio LIKE '%-T%'"
)->fetchColumn();

$insV = $pdo->prepare(
    "INSERT INTO ventas (folio, token, sucursal_id, usuario_id, fecha, subtotal, descuento, total, estado)
     VALUES (:folio, NULL, :s, :u, :f, :sub, 0.00, :tot, 'completada')"
);
$insD = $pdo->prepare(
    'INSERT INTO venta_detalle (venta_id, producto_id, cantidad, precio_unitario, importe) VALUES (:v, :p, :c, :pu, :i)'
);

mt_srand(2026);
$inicio = microtime(true);
$lote = 500;
echo "Generando $n ventas sintéticas...\n";
try {
    for ($i = 0; $i < $n; $i++) {
        if ($i % $lote === 0) {
            $pdo->beginTransaction();
        }
        $s = $sucs[mt_rand(0, count($sucs) - 1)];
        $dia = $dias[mt_rand(0, 364)];
        $fecha = sprintf('%s %02d:%02d:%02d', $dia, mt_rand(9, 21), mt_rand(0, 59), mt_rand(0, 59));
        $folio = sprintf('%s-%s-T%06d', $s['codigo'], str_replace('-', '', $dia), $offset + $i + 1);

        $k = min(mt_rand(1, 4), count($prods));
        $claves = (array) array_rand($prods, $k);
        $renglones = [];
        $subtotal = 0;
        foreach ($claves as $c) {
            $pc = Dinero::aCentavos((string) $prods[$c]['precio']);
            $cant = mt_rand(1, 5);
            $renglones[] = [(int) $prods[$c]['id'], $cant, $pc, $pc * $cant];
            $subtotal += $pc * $cant;
        }
        $insV->execute([
            ':folio' => $folio, ':s' => (int) $s['id'], ':u' => (int) $s['uid'], ':f' => $fecha,
            ':sub' => Dinero::aDecimal($subtotal), ':tot' => Dinero::aDecimal($subtotal),
        ]);
        $ventaId = (int) $pdo->lastInsertId();
        foreach ($renglones as [$pid, $cant, $pc, $imp]) {
            $insD->execute([
                ':v' => $ventaId, ':p' => $pid, ':c' => $cant,
                ':pu' => Dinero::aDecimal($pc), ':i' => Dinero::aDecimal($imp),
            ]);
        }
        if (($i + 1) % $lote === 0 || $i === $n - 1) {
            $pdo->commit();
            if (($i + 1) % 2000 === 0 || $i === $n - 1) {
                echo '  ' . ($i + 1) . " / $n\n";
            }
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
printf("Listo: %d ventas en %.1f s. El inventario NO se modificó.\n", $n, microtime(true) - $inicio);
echo "Para limpiarlas: ejecuta database\\limpiar_demo.sql en phpMyAdmin como root.\n";
