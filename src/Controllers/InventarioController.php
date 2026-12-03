<?php
declare(strict_types=1);

/**
 * Inventario.
 *  - index: admin (todas las sucursales, con filtros) y empleado (SOLO la suya).
 *  - ajuste/ajustar/minimo/historial: solo admin (lo exige la tabla de rutas).
 */
final class InventarioController
{
    private const POR_PAGINA = 50;
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conexion();
    }

    public function index(): void
    {
        $u = Auth::usuario();
        $esAdmin = $u['rol'] === 'admin';
        [$sucFiltro, $q, $stock, $pagina] = $this->leerFiltros($_GET);

        if (!$esAdmin) {
            // La sucursal del empleado sale de la BD (via Auth). Cualquier "sucursal"
            // recibida en la URL se ignora por completo.
            $sucFiltro = (int) $u['sucursal_id'];
        }

        $res = (new InventarioRepository($this->pdo))->listar($sucFiltro, $q, $stock, $pagina, self::POR_PAGINA);
        vista('inventario/index', [
            'titulo'     => 'Inventario',
            'esAdmin'    => $esAdmin,
            'sucursales' => $esAdmin ? (new SucursalRepository($this->pdo))->listar() : [],
            'sucFiltro'  => $esAdmin ? $sucFiltro : null,
            'q' => $q, 'stock' => $stock,
            'filas' => $res['filas'], 'total' => $res['total'],
            'pagina' => $res['pagina'], 'paginas' => $res['paginas'],
            'nombreSucursal' => $esAdmin ? null : (string) $u['sucursal_nombre'],
        ]);
    }

    public function ajuste(): void
    {
        // Parametros opcionales solo para PRE-LLENAR el formulario; se revalidan al enviar.
        $sku = is_string($_GET['sku'] ?? null) ? mb_substr(trim($_GET['sku']), 0, 40) : '';
        $this->formulario([
            'sucursal_id' => entero_o_null($_GET['sucursal'] ?? null) ?? '',
            'sku' => $sku, 'tipo' => 'entrada', 'cantidad' => '', 'motivo' => '',
        ], []);
    }

    public function ajustar(): void
    {
        $res = (new InventarioService($this->pdo))->ajustar($_POST, (int) Auth::usuario()['id']);
        if ($res['errores'] === []) {
            Sesion::flash('ok', "Ajuste registrado. Existencia: {$res['anterior']} → {$res['nueva']}.");
            redirigir('inventario/historial', ['sucursal' => entero_o_null($_POST['sucursal_id'] ?? null) ?? '']);
        }
        $t = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        $this->formulario([
            'sucursal_id' => $t('sucursal_id'), 'sku' => $t('sku'), 'tipo' => $t('tipo'),
            'cantidad' => $t('cantidad'), 'motivo' => $t('motivo'),
        ], $res['errores']);
    }

    public function minimo(): void
    {
        $errores = (new InventarioService($this->pdo))->actualizarMinimo($_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Stock mínimo actualizado.');
        } else {
            Sesion::flash('error', implode(' ', $errores));
        }
        // Vuelve a la misma vista filtrada (los valores se revalidan al leerlos).
        [$s, $q, $stock, $pagina] = $this->leerFiltros($_POST, 'f_');
        $params = array_filter(
            ['sucursal' => $s, 'q' => $q, 'stock' => $stock, 'pagina' => $pagina],
            static fn ($v): bool => $v !== null && $v !== ''
        );
        redirigir('inventario/index', $params);
    }

    public function historial(): void
    {
        $suc = entero_o_null($_GET['sucursal'] ?? null);
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $pagina = entero_o_null($_GET['pagina'] ?? null) ?? 1;

        $res = (new AjusteRepository($this->pdo))->historial($suc, $q, $pagina, self::POR_PAGINA);
        vista('admin/inventario/historial', [
            'titulo' => 'Historial de ajustes',
            'sucursales' => (new SucursalRepository($this->pdo))->listar(),
            'sucFiltro' => $suc, 'q' => $q,
            'filas' => $res['filas'], 'total' => $res['total'],
            'pagina' => $res['pagina'], 'paginas' => $res['paginas'],
        ]);
    }

    /** @return array{0: ?int, 1: string, 2: string, 3: int} */
    private function leerFiltros(array $fuente, string $pre = ''): array
    {
        $suc = entero_o_null($fuente[$pre . 'sucursal'] ?? null);
        $q = is_string($fuente[$pre . 'q'] ?? null) ? mb_substr(trim($fuente[$pre . 'q']), 0, 100) : '';
        $stock = in_array($fuente[$pre . 'stock'] ?? '', ['bajo', 'agotado'], true) ? $fuente[$pre . 'stock'] : '';
        $pagina = entero_o_null($fuente[$pre . 'pagina'] ?? null) ?? 1;
        return [$suc, $q, $stock, $pagina];
    }

    private function formulario(array $datos, array $errores): void
    {
        vista('admin/inventario/ajuste', [
            'titulo' => 'Ajuste de inventario',
            'datos' => $datos, 'errores' => $errores,
            'sucursales' => (new SucursalRepository($this->pdo))->listarActivas(),
        ]);
    }
}
