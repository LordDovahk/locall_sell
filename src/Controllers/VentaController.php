<?php
declare(strict_types=1);

/**
 * Consulta de ventas. Empleado: SOLO su sucursal (de la BD). Admin: todas.
 * El ambito se aplica en el SQL, no se filtra despues en PHP ni en la interfaz.
 */
final class VentaController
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

        $suc = entero_o_null($_GET['sucursal'] ?? null);
        if (!$esAdmin) {
            $suc = (int) $u['sucursal_id'];   // se ignora cualquier "sucursal" de la URL
        }
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 40) : '';
        $desde = $this->fecha($_GET['desde'] ?? null);
        $hasta = $this->fecha($_GET['hasta'] ?? null);
        $pagina = entero_o_null($_GET['pagina'] ?? null) ?? 1;

        $res = (new VentaRepository($this->pdo))->listar($suc, $q, $desde, $hasta, $pagina, self::POR_PAGINA);
        vista('ventas/index', [
            'titulo'     => 'Ventas',
            'esAdmin'    => $esAdmin,
            'sucursales' => $esAdmin ? (new SucursalRepository($this->pdo))->listar() : [],
            'sucFiltro'  => $esAdmin ? $suc : null,
            'q' => $q, 'desde' => $desde ?? '', 'hasta' => $hasta ?? '',
            'filas' => $res['filas'], 'total' => $res['total'], 'suma' => $res['suma'],
            'pagina' => $res['pagina'], 'paginas' => $res['paginas'],
            'nombreSucursal' => $esAdmin ? null : (string) $u['sucursal_nombre'],
        ]);
    }

    public function ver(): void
    {
        $u = Auth::usuario();
        $esAdmin = $u['rol'] === 'admin';
        $id = entero_o_null($_GET['id'] ?? null);

        $repo = new VentaRepository($this->pdo);
        // Para el empleado la consulta se limita a SU sucursal: una venta ajena es "no encontrada".
        $venta = $id !== null ? $repo->buscarPorId($id, $esAdmin ? null : (int) $u['sucursal_id']) : null;
        if ($venta === null) {
            if (!$esAdmin && $id !== null) {
                Bitacora::registrar('venta_fuera_de_ambito', (int) $u['id'], $u['usuario'], "venta_id=$id");
            }
            abortar(404, 'La venta no existe.');
        }
        vista('ventas/ver', [
            'titulo'   => 'Venta ' . $venta['folio'],
            'venta'    => $venta,
            'detalles' => $repo->detalles((int) $venta['id']),
        ]);
    }

    /** 'YYYY-MM-DD' valido o null. */
    private function fecha(mixed $v): ?string
    {
        if (!is_string($v) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) !== 1) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
    }
}
