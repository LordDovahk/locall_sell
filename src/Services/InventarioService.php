<?php
declare(strict_types=1);

/**
 * Reglas de negocio del inventario (RF-10 a RF-12).
 * Cada ajuste es ATOMICO: transaccion PDO + SELECT ... FOR UPDATE sobre la fila de
 * inventario, de modo que dos ajustes simultaneos no se pisan y la existencia
 * nunca queda negativa (ademas del CHECK de la base de datos).
 */
final class InventarioService
{
    private const MAX_CANTIDAD = 1000000;
    private const MAX_EXISTENCIA = 100000000;
    private const MAX_MINIMO = 1000000;

    private InventarioRepository $inventario;
    private AjusteRepository $ajustes;
    private SucursalRepository $sucursales;
    private ProductoRepository $productos;

    public function __construct(private PDO $pdo)
    {
        $this->inventario = new InventarioRepository($pdo);
        $this->ajustes = new AjusteRepository($pdo);
        $this->sucursales = new SucursalRepository($pdo);
        $this->productos = new ProductoRepository($pdo);
    }

    /** @return array{errores: string[], anterior?: int, nueva?: int} */
    public function ajustar(array $in, int $actorId): array
    {
        $errores = [];
        $tipo = $this->txt($in['tipo'] ?? '');
        $cantTxt = $this->txt($in['cantidad'] ?? '');
        $motivo = $this->txt($in['motivo'] ?? '');
        $sku = mb_strtoupper($this->txt($in['sku'] ?? ''));

        $sid = entero_o_null($in['sucursal_id'] ?? null);
        $sucursal = $sid !== null ? $this->sucursales->buscarPorId($sid) : null;
        if ($sucursal === null) {
            $errores[] = 'Selecciona una sucursal válida.';
        } elseif ($sucursal['estado'] !== 'activa') {
            $errores[] = 'La sucursal está inactiva; actívala antes de ajustar su inventario.';
        }

        $producto = $sku !== '' ? $this->productos->buscarPorSku($sku) : null;
        if ($producto === null) {
            $errores[] = 'No existe un producto con ese SKU.';
        } elseif ((int) $producto['activo'] !== 1) {
            $errores[] = 'El producto está inactivo; actívalo antes de ajustar su inventario.';
        }

        if (!in_array($tipo, ['entrada', 'salida'], true)) {
            $errores[] = 'Selecciona el tipo de ajuste (entrada o salida).';
        }
        $cantidad = 0;
        if (preg_match('/^\d{1,7}$/', $cantTxt) === 1 && (int) $cantTxt >= 1 && (int) $cantTxt <= self::MAX_CANTIDAD) {
            $cantidad = (int) $cantTxt;
        } else {
            $errores[] = 'La cantidad debe ser un entero de 1 a 1,000,000.';
        }
        $lm = mb_strlen($motivo);
        if ($lm < 5 || $lm > 255) {
            $errores[] = 'El motivo es obligatorio (de 5 a 255 caracteres).';
        }
        if ($errores) {
            return ['errores' => $errores];
        }

        $productoId = (int) $producto['id'];
        $delta = $tipo === 'entrada' ? $cantidad : -$cantidad;

        try {
            $this->pdo->beginTransaction();

            if ($tipo === 'entrada') {
                // La primera entrada crea la fila de inventario (existencia 0, minimo 0).
                $this->inventario->asegurarFila($sid, $productoId);
            }
            // Bloqueo de fila: nadie mas puede cambiar esta existencia hasta el commit.
            $fila = $this->inventario->bloquearFila($sid, $productoId);
            if ($fila === null) {
                $this->pdo->rollBack();
                return ['errores' => ['Ese producto no tiene inventario en la sucursal. Registra primero una entrada.']];
            }

            $anterior = (int) $fila['existencia'];
            $nueva = $anterior + $delta;
            if ($nueva < 0) {
                $this->pdo->rollBack();
                return ['errores' => ["Existencia insuficiente: hay $anterior y se intentó sacar $cantidad. No se modificó el inventario."]];
            }
            if ($nueva > self::MAX_EXISTENCIA) {
                $this->pdo->rollBack();
                return ['errores' => ['La existencia resultante excede el máximo permitido (100,000,000).']];
            }

            $this->inventario->actualizarExistencia((int) $fila['id'], $nueva);
            $this->ajustes->registrar($sid, $productoId, $delta, $anterior, $nueva, $motivo, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[Locall Sell] ajuste de inventario: ' . $e->getMessage());
            return ['errores' => ['No fue posible registrar el ajuste. No se modificó el inventario; inténtalo de nuevo.']];
        }

        Bitacora::registrar('ajuste_inventario', $actorId, null, "suc=$sid prod=$productoId delta=$delta $anterior->$nueva");
        return ['errores' => [], 'anterior' => $anterior, 'nueva' => $nueva];
    }

    /** @return string[] errores */
    public function actualizarMinimo(array $in, int $actorId): array
    {
        $sid = entero_o_null($in['sucursal_id'] ?? null);
        $pid = entero_o_null($in['producto_id'] ?? null);
        $minTxt = $this->txt($in['minimo'] ?? '');

        if (preg_match('/^\d{1,7}$/', $minTxt) !== 1 || (int) $minTxt > self::MAX_MINIMO) {
            return ['El stock mínimo debe ser un entero de 0 a 1,000,000.'];
        }
        $fila = ($sid !== null && $pid !== null) ? $this->inventario->buscarFila($sid, $pid) : null;
        if ($fila === null) {
            return ['No existe ese registro de inventario.'];
        }
        try {
            $this->inventario->actualizarMinimo((int) $fila['id'], (int) $minTxt);
        } catch (Throwable $e) {
            error_log('[Locall Sell] stock minimo: ' . $e->getMessage());
            return ['No fue posible guardar el stock mínimo.'];
        }
        Bitacora::registrar('inventario_minimo', $actorId, null, "suc=$sid prod=$pid minimo={$fila['stock_minimo']}->$minTxt");
        return [];
    }

    private function txt(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }
}
