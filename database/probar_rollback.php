<?php
declare(strict_types=1);

/**
 * Prueba de integridad del punto de venta (criterio de aceptacion).
 * Uso (solo consola):  php database\probar_rollback.php
 *
 *  A) Error simulado ANTES del commit  -> rollback total (nada cambia)
 *  B) Existencia insuficiente           -> rechazada, inventario intacto
 *  C) Venta valida                      -> encabezado, detalle e inventario consistentes
 *  D) Mismo token otra vez              -> no duplica (idempotencia)
 *
 * OJO: la prueba C crea UNA venta real de 1 pieza en la Sucursal A (datos de prueba).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo disponible desde consola.\n");
}
require_once __DIR__ . '/../src/autoload.php';

$pdo = Database::conexion();
$u = (new UsuarioRepository($pdo))->buscarPorUsuario('empleadoA1');
if ($u === null) {
    exit("No existe empleadoA1. Ejecuta seed_usuarios.php primero.\n");
}
$sid = (int) $u['sucursal_id'];

$st = $pdo->prepare(
    'SELECT p.id, p.sku, p.precio, i.existencia FROM inventario i JOIN productos p ON p.id = i.producto_id
     WHERE i.sucursal_id = :s AND p.activo = 1 AND i.existencia >= 3 ORDER BY i.existencia DESC LIMIT 1'
);
$st->execute([':s' => $sid]);
$prod = $st->fetch();
if ($prod === false) {
    exit("No hay un producto activo con existencia >= 3 en la sucursal de empleadoA1.\n");
}
$pid = (int) $prod['id'];
$precio = (string) $prod['precio'];

function escalar(PDO $pdo, string $sql, array $params = []): int
{
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return (int) $s->fetchColumn();
}
function foto(PDO $pdo, int $sid, int $pid): array
{
    return [
        'existencia' => escalar($pdo, 'SELECT existencia FROM inventario WHERE sucursal_id = ? AND producto_id = ?', [$sid, $pid]),
        'ventas'     => escalar($pdo, 'SELECT COUNT(*) FROM ventas'),
        'detalles'   => escalar($pdo, 'SELECT COUNT(*) FROM venta_detalle'),
        'secuencia'  => escalar($pdo, 'SELECT COALESCE(SUM(ultimo), 0) FROM secuencia_folios'),
    ];
}
function entrada(string $token, int $pid, int $cant, string $precio): array
{
    return ['token' => $token, 'items' => [['producto_id' => $pid, 'cantidad' => $cant, 'precio' => $precio]]];
}
$fallos = 0;
function resultado(string $nombre, bool $ok, string $detalle = ''): void
{
    global $fallos;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $nombre . ($detalle !== '' ? " — $detalle" : '') . "\n";
    if (!$ok) {
        $fallos++;
    }
}

echo "Producto de prueba: {$prod['sku']} (existencia {$prod['existencia']}, precio $precio) en sucursal $sid\n\n";

// A) Rollback por error simulado antes del commit
$antes = foto($pdo, $sid, $pid);
$svc = new VentaService($pdo, static function (): void {
    throw new RuntimeException('Falla simulada antes del commit');
});
$r = $svc->registrar(entrada(bin2hex(random_bytes(16)), $pid, 2, $precio), $u);
$despues = foto($pdo, $sid, $pid);
resultado('A) Error simulado -> rollback total', $r['ok'] === false && $antes === $despues,
    'existencia ' . $antes['existencia'] . '→' . $despues['existencia'] . ', ventas ' . $antes['ventas'] . '→' . $despues['ventas']
    . ', detalles ' . $antes['detalles'] . '→' . $despues['detalles'] . ', folios ' . $antes['secuencia'] . '→' . $despues['secuencia']);

// B) Existencia insuficiente
$antes = foto($pdo, $sid, $pid);
$r = (new VentaService($pdo))->registrar(entrada(bin2hex(random_bytes(16)), $pid, $antes['existencia'] + 1, $precio), $u);
$despues = foto($pdo, $sid, $pid);
resultado('B) Existencia insuficiente -> rechazada e inventario intacto', $r['ok'] === false && $antes === $despues, $r['errores'][0] ?? '');

// C) Venta valida
$antes = foto($pdo, $sid, $pid);
$tokenC = bin2hex(random_bytes(16));
$r = (new VentaService($pdo))->registrar(entrada($tokenC, $pid, 1, $precio), $u);
$despues = foto($pdo, $sid, $pid);
$okC = $r['ok'] === true
    && $despues['existencia'] === $antes['existencia'] - 1
    && $despues['ventas'] === $antes['ventas'] + 1
    && $despues['detalles'] === $antes['detalles'] + 1
    && preg_match('/^SUA-\d{8}-\d{6}$/', (string) ($r['folio'] ?? '')) === 1;
if ($okC) {
    $s = $pdo->prepare('SELECT v.total, (SELECT SUM(d.importe) FROM venta_detalle d WHERE d.venta_id = v.id) AS suma FROM ventas v WHERE v.id = ?');
    $s->execute([$r['venta_id']]);
    $x = $s->fetch();
    $okC = Dinero::aCentavos((string) $x['total']) === Dinero::aCentavos((string) $x['suma']);
}
resultado('C) Venta válida -> encabezado, detalle e inventario consistentes', $okC, 'folio ' . ($r['folio'] ?? '-') . ', total ' . ($r['total'] ?? '-'));

// D) Mismo token otra vez
$antesD = foto($pdo, $sid, $pid);
$r2 = (new VentaService($pdo))->registrar(entrada($tokenC, $pid, 1, $precio), $u);
$despuesD = foto($pdo, $sid, $pid);
resultado('D) Mismo token -> no duplica', ($r2['ok'] ?? false) === true && ($r2['duplicada'] ?? false) === true
    && ($r2['folio'] ?? '') === ($r['folio'] ?? 'x') && $antesD === $despuesD, 'folio ' . ($r2['folio'] ?? '-'));

echo "\n" . ($fallos === 0 ? "TODAS LAS PRUEBAS PASARON\n" : "$fallos PRUEBA(S) FALLARON\n");
exit($fallos === 0 ? 0 : 1);
