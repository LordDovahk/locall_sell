<?php
declare(strict_types=1);

/**
 * Punto de venta (solo empleados; el admin no tiene sucursal y no vende).
 * Los endpoints api/* devuelven JSON y heredan sesion, rol y CSRF del front controller.
 * La sucursal SIEMPRE sale de Auth (BD), jamas de un parametro del navegador.
 */
final class PosController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conexion();
    }

    public function index(): void
    {
        vista('pos/index', [
            'titulo'   => 'Punto de venta',
            'scripts'  => ['pos.js'],
            'sucursal' => (string) Auth::usuario()['sucursal_nombre'],
        ]);
    }

    public function buscar(): void
    {
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        if ($q === '') {
            json_respuesta(['ok' => true, 'productos' => []]);
        }
        $productos = (new ProductoRepository($this->pdo))->buscarParaVenta((int) Auth::usuario()['sucursal_id'], $q, 10);
        json_respuesta(['ok' => true, 'productos' => $productos]);
    }

    public function confirmar(): void
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '' || strlen($raw) > 200000) {
            json_respuesta(['ok' => false, 'errores' => ['Solicitud no válida.']], 400);
        }
        $in = json_decode($raw, true);
        if (!is_array($in)) {
            json_respuesta(['ok' => false, 'errores' => ['Solicitud no válida.']], 400);
        }
        // Cualquier "total", "subtotal", "folio" o "fecha" que venga en $in se ignora.
        $res = (new VentaService($this->pdo))->registrar($in, Auth::usuario());
        json_respuesta($res, $res['ok'] ? 200 : 422);
    }

    /** Consulta si un intento de venta (por token) quedo registrado: para el boton "Verificar estado". */
    public function estado(): void
    {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            json_respuesta(['ok' => false, 'errores' => ['Identificador no válido.']], 422);
        }
        $u = Auth::usuario();
        $v = (new VentaRepository($this->pdo))->buscarPorToken($token);
        if ($v !== null && (int) $v['sucursal_id'] === (int) $u['sucursal_id'] && (int) $v['usuario_id'] === (int) $u['id']) {
            json_respuesta(['ok' => true, 'existe' => true, 'folio' => (string) $v['folio'], 'total' => (string) $v['total']]);
        }
        json_respuesta(['ok' => true, 'existe' => false]);
    }
}
