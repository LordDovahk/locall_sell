<?php
declare(strict_types=1);

/**
 * Punto de venta (RF-13 a RF-18). TODA la logica critica vive aqui, en el servidor:
 *  - El navegador solo aporta producto_id, cantidad y el precio que mostro (para
 *    detectar cambios). Precios, importes, subtotal, total, folio y fecha los
 *    calcula/lee el servidor; cualquier total enviado por JavaScript se ignora.
 *  - Dinero en centavos enteros (clase Dinero), sin float.
 *  - UNA transaccion PDO guarda encabezado + detalle + folio y descuenta existencias:
 *    todo o nada. Las filas de inventario se bloquean con SELECT ... FOR UPDATE.
 *  - Idempotencia: ventas.token (UNIQUE). Si el cajero reintenta tras perder la
 *    respuesta, se devuelve la venta ya registrada en lugar de crear otra.
 */
final class VentaService
{
    private const MAX_RENGLONES = 50;
    private const MAX_CANTIDAD = 10000;
    private const MAX_CENTAVOS = 999999999999;   // limite de DECIMAL(12,2)

    private VentaRepository $ventas;
    private InventarioRepository $inventario;
    private ProductoRepository $productos;
    private SucursalRepository $sucursales;

    /**
     * @param ?Closure $puntoDeFalla SOLO para pruebas: se invoca justo antes del commit
     *        (database/probar_rollback.php lo usa para forzar un error y demostrar el
     *        rollback total). En produccion siempre es null.
     */
    public function __construct(private PDO $pdo, private ?Closure $puntoDeFalla = null)
    {
        $this->ventas = new VentaRepository($pdo);
        $this->inventario = new InventarioRepository($pdo);
        $this->productos = new ProductoRepository($pdo);
        $this->sucursales = new SucursalRepository($pdo);
    }

    /**
     * @param array $in      ['token' => string, 'items' => [['producto_id','cantidad','precio'], ...]]
     * @param array $usuario fila del usuario autenticado (id, sucursal_id): viene de Auth, no del navegador
     * @return array{ok: bool, errores?: string[], refrescar?: array, duplicada?: bool, venta_id?: int, folio?: string, total?: string}
     */
    public function registrar(array $in, array $usuario): array
    {
        $uid = (int) $usuario['id'];
        $sid = (int) ($usuario['sucursal_id'] ?? 0);
        if ($sid <= 0) {
            return $this->rechazo(['Tu usuario no tiene una sucursal asignada.']);
        }

        [$errores, $token, $lineas] = $this->validarEntrada($in);
        if ($errores) {
            return $this->rechazo($errores);
        }

        // Idempotencia: ¿ya se registro esta venta?
        $previa = $this->ventas->buscarPorToken($token);
        if ($previa !== null) {
            return $this->resultadoPrevio($previa, $uid, $sid);
        }

        $sucursal = $this->sucursales->buscarPorId($sid);
        if ($sucursal === null || $sucursal['estado'] !== 'activa') {
            return $this->rechazo(['La sucursal está inactiva.']);
        }

        try {
            $this->pdo->beginTransaction();

            // 1) Bloquear inventario de TODOS los productos de la venta (orden por id).
            $ids = array_keys($lineas);
            sort($ids, SORT_NUMERIC);
            $existencias = $this->inventario->bloquearVarias($sid, $ids);
            // 2) Leer catalogo (sin bloqueo): precio y estado vigentes.
            $catalogo = $this->productos->porIds($ids);

            // 3) Validar TODO antes de tocar nada.
            $errores = [];
            $refrescar = [];
            foreach ($ids as $pid) {
                $l = $lineas[$pid];
                $p = $catalogo[$pid] ?? null;
                if ($p === null || !isset($existencias[$pid]) || (int) $p['activo'] !== 1) {
                    $errores[] = 'Un producto del carrito ya no está disponible en esta sucursal. Quítalo e inténtalo de nuevo.';
                    continue;
                }
                $existencia = $existencias[$pid];
                $actual = Dinero::aCentavos((string) $p['precio']);
                if ($actual <= 0) {
                    $errores[] = 'El producto ' . $p['sku'] . ' tiene precio en $0.00 y no puede venderse.';
                }
                $refrescar[] = ['id' => $pid, 'precio' => Dinero::aDecimal($actual), 'existencia' => $existencia];
                if ($actual !== $l['precio']) {
                    $errores[] = "El precio de {$p['sku']} cambió a " . Dinero::mostrar($actual) . '. Revisa el carrito y confirma de nuevo.';
                }
                if ($existencia < $l['cantidad']) {
                    $errores[] = "Existencia insuficiente de {$p['sku']}: disponible $existencia, solicitado {$l['cantidad']}.";
                }
            }
            if ($errores) {
                $this->pdo->rollBack();   // nada se modifico
                return ['ok' => false, 'errores' => array_values(array_unique($errores)), 'refrescar' => $refrescar];
            }

            // 4) Importes y totales en el servidor (centavos enteros).
            $subtotal = 0;
            $renglones = [];
            foreach ($ids as $pid) {
                $importe = $lineas[$pid]['precio'] * $lineas[$pid]['cantidad'];
                $subtotal += $importe;
                if ($importe > self::MAX_CENTAVOS || $subtotal > self::MAX_CENTAVOS) {
                    $this->pdo->rollBack();
                    return $this->rechazo(['El total de la venta excede el máximo permitido.']);
                }
                $renglones[] = ['id' => $pid, 'cantidad' => $lineas[$pid]['cantidad'], 'precio' => $lineas[$pid]['precio'], 'importe' => $importe];
            }
            $descuento = 0;                       // descuentos deshabilitados
            $total = $subtotal - $descuento;

            // 5) Folio y fecha del servidor, dentro de la misma transaccion.
            [$hoy, $ahora] = $this->ventas->fechaServidor();
            $consecutivo = $this->ventas->siguienteConsecutivo($sid, $hoy);
            $folio = $sucursal['codigo'] . '-' . str_replace('-', '', $hoy) . '-' . str_pad((string) $consecutivo, 6, '0', STR_PAD_LEFT);

            // 6) Encabezado + detalle + descuento de existencias.
            $ventaId = $this->ventas->insertar(
                $folio, $token, $sid, $uid, $ahora,
                Dinero::aDecimal($subtotal), Dinero::aDecimal($descuento), Dinero::aDecimal($total)
            );
            foreach ($renglones as $r) {
                $this->ventas->insertarDetalle($ventaId, $r['id'], $r['cantidad'], Dinero::aDecimal($r['precio']), Dinero::aDecimal($r['importe']));
                if (!$this->inventario->descontar($sid, $r['id'], $r['cantidad'])) {
                    throw new RuntimeException('No se pudo descontar la existencia del producto ' . $r['id']);
                }
            }

            if ($this->puntoDeFalla !== null) {
                ($this->puntoDeFalla)();          // solo pruebas
            }

            $this->pdo->commit();                 // TODO o NADA
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Dos peticiones con el mismo token a la vez: la segunda choca con UNIQUE(token).
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                $previa = $this->ventas->buscarPorToken($token);
                if ($previa !== null) {
                    return $this->resultadoPrevio($previa, $uid, $sid);
                }
            }
            error_log('[Locall Sell] registrar venta: ' . $e->getMessage());
            return $this->rechazo(['No fue posible registrar la venta. No se modificó el inventario. Inténtalo de nuevo.']);
        }

        Bitacora::registrar('venta_registrada', $uid, null, "folio=$folio total=" . Dinero::aDecimal($total) . " renglones=" . count($renglones));
        return [
            'ok' => true, 'duplicada' => false, 'venta_id' => $ventaId,
            'folio' => $folio, 'total' => Dinero::aDecimal($total),
        ];
    }

    /** @return array{0: string[], 1: string, 2: array<int, array{cantidad: int, precio: int}>} */
    private function validarEntrada(array $in): array
    {
        $errores = [];
        $token = is_string($in['token'] ?? null) ? $in['token'] : '';
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            $errores[] = 'Identificador de venta no válido. Recarga la página.';
        }

        $items = $in['items'] ?? null;
        $lineas = [];
        if (!is_array($items) || $items === []) {
            $errores[] = 'El carrito está vacío.';
        } elseif (count($items) > self::MAX_RENGLONES) {
            $errores[] = 'Una venta admite máximo ' . self::MAX_RENGLONES . ' renglones.';
        } else {
            $malo = false;
            foreach ($items as $it) {
                $pid = is_array($it) ? $this->entero($it['producto_id'] ?? null) : null;
                $cant = is_array($it) ? $this->entero($it['cantidad'] ?? null) : null;
                $precioTxt = (is_array($it) && is_string($it['precio'] ?? null)) ? trim($it['precio']) : '';
                if ($pid === null || $cant === null || $cant > self::MAX_CANTIDAD
                    || preg_match('/^\d{1,8}(\.\d{1,2})?$/', $precioTxt) !== 1) {
                    $malo = true;
                    continue;
                }
                $precio = Dinero::aCentavos($precioTxt);
                if (isset($lineas[$pid])) {
                    // Mismo producto en varios renglones: se fusionan (si el precio coincide).
                    if ($lineas[$pid]['precio'] !== $precio) {
                        $malo = true;
                        continue;
                    }
                    $lineas[$pid]['cantidad'] += $cant;
                    if ($lineas[$pid]['cantidad'] > self::MAX_CANTIDAD) {
                        $malo = true;
                    }
                } else {
                    $lineas[$pid] = ['cantidad' => $cant, 'precio' => $precio];
                }
            }
            if ($malo) {
                $errores[] = 'El carrito contiene renglones no válidos (cantidad de 1 a ' . self::MAX_CANTIDAD . ' por producto).';
            }
        }
        return [$errores, $token, $lineas];
    }

    /** Entero positivo estricto: int o cadena de digitos (rechaza true, 1.5, "1e3"). */
    private function entero(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v >= 1 ? $v : null;
        }
        if (is_string($v) && ctype_digit($v) && strlen($v) <= 9) {
            return (int) $v >= 1 ? (int) $v : null;
        }
        return null;
    }

    private function resultadoPrevio(array $previa, int $uid, int $sid): array
    {
        // Solo el mismo usuario y sucursal pueden "recuperar" una venta por su token.
        if ((int) $previa['sucursal_id'] !== $sid || (int) $previa['usuario_id'] !== $uid) {
            return $this->rechazo(['El identificador de la venta no es válido. Recarga la página.']);
        }
        return [
            'ok' => true, 'duplicada' => true, 'venta_id' => (int) $previa['id'],
            'folio' => (string) $previa['folio'], 'total' => (string) $previa['total'],
        ];
    }

    private function rechazo(array $errores): array
    {
        return ['ok' => false, 'errores' => $errores];
    }
}
