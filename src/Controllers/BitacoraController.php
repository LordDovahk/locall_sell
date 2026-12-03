<?php
declare(strict_types=1);

/** Visor de la bitacora de eventos: solo administrador, solo lectura. */
final class BitacoraController
{
    private const POR_PAGINA = 50;

    public function index(): void
    {
        $repo = new BitacoraRepository(Database::conexion());

        $tipos = $repo->tipos();
        $tipo = is_string($_GET['tipo'] ?? null) ? trim($_GET['tipo']) : '';
        if (!in_array($tipo, $tipos, true)) {
            $tipo = '';   // solo se aceptan tipos que existen realmente
        }
        $usuario = is_string($_GET['usuario'] ?? null) ? mb_substr(trim($_GET['usuario']), 0, 50) : '';
        $desde = fecha_o_null($_GET['desde'] ?? null);
        $hasta = fecha_o_null($_GET['hasta'] ?? null);
        $pagina = entero_o_null($_GET['pagina'] ?? null) ?? 1;

        $res = $repo->listar($tipo, $usuario, $desde, $hasta, $pagina, self::POR_PAGINA);
        vista('admin/bitacora/index', [
            'titulo' => 'Bitácora de eventos', 'tipos' => $tipos,
            'tipo' => $tipo, 'usuario' => $usuario, 'desde' => $desde ?? '', 'hasta' => $hasta ?? '',
            'filas' => $res['filas'], 'total' => $res['total'],
            'pagina' => $res['pagina'], 'paginas' => $res['paginas'],
        ]);
    }
}
