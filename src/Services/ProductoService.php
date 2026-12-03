<?php
declare(strict_types=1);

/** Reglas de negocio del catalogo (RF-08, RF-09). Devuelven lista de errores; vacia = exito. */
final class ProductoService
{
    private ProductoRepository $productos;

    public function __construct(PDO $pdo)
    {
        $this->productos = new ProductoRepository($pdo);
    }

    /** @return string[] */
    public function crear(array $in, int $actorId): array
    {
        [$errores, $d] = $this->validar($in);
        if (!$errores && $this->productos->existeSku($d['sku'])) {
            $errores[] = 'Ya existe un producto con ese SKU.';
        }
        if ($errores) {
            return $errores;
        }
        try {
            $id = $this->productos->crear($d['sku'], $d['nombre'], $d['precio']);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {   // UNIQUE(sku) como ultima defensa
                return ['Ya existe un producto con ese SKU.'];
            }
            error_log('[Locall Sell] crear producto: ' . $e->getMessage());
            return ['No fue posible guardar el producto.'];
        }
        Bitacora::registrar('producto_creado', $actorId, null, "id=$id sku={$d['sku']}");
        return [];
    }

    /** @return string[] */
    public function actualizar(int $id, array $in, int $actorId): array
    {
        if ($this->productos->buscarPorId($id) === null) {
            return ['El producto no existe.'];
        }
        [$errores, $d] = $this->validar($in);
        if (!$errores && $this->productos->existeSku($d['sku'], $id)) {
            $errores[] = 'Ya existe otro producto con ese SKU.';
        }
        if ($errores) {
            return $errores;
        }
        try {
            $this->productos->actualizar($id, $d['sku'], $d['nombre'], $d['precio']);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['Ya existe otro producto con ese SKU.'];
            }
            error_log('[Locall Sell] actualizar producto: ' . $e->getMessage());
            return ['No fue posible guardar los cambios.'];
        }
        Bitacora::registrar('producto_editado', $actorId, null, "id=$id sku={$d['sku']}");
        return [];
    }

    /** @return string[] */
    public function cambiarEstado(int $id, bool $activo, int $actorId): array
    {
        if ($this->productos->buscarPorId($id) === null) {
            return ['El producto no existe.'];
        }
        try {
            // Nunca se borra fisicamente: las ventas historicas conservan su referencia.
            $this->productos->cambiarEstado($id, $activo);
        } catch (Throwable $e) {
            error_log('[Locall Sell] estado producto: ' . $e->getMessage());
            return ['No fue posible cambiar el estado.'];
        }
        Bitacora::registrar('producto_estado', $actorId, null, "id=$id activo=" . ($activo ? '1' : '0'));
        return [];
    }

    /** @return array{0: string[], 1: array} */
    private function validar(array $in): array
    {
        $e = [];
        $sku = mb_strtoupper($this->txt($in['sku'] ?? ''));
        $nombre = $this->txt($in['nombre'] ?? '');
        $precioTxt = $this->txt($in['precio'] ?? '');

        if (!preg_match('/^[A-Z0-9._-]{2,40}$/', $sku)) {
            $e[] = 'El SKU debe tener de 2 a 40 caracteres: letras, números, punto, guion o guion bajo.';
        }
        if ($nombre === '' || mb_strlen($nombre) > 150) {
            $e[] = 'El nombre es obligatorio (máximo 150 caracteres).';
        }
        $precio = $this->normalizarPrecio($precioTxt);
        if ($precio === null || $precio === '0.00') {
            $e[] = 'El precio debe ser un número de 0.01 a 99999999.99, con máximo 2 decimales.';
        }
        return [$e, ['sku' => $sku, 'nombre' => $nombre, 'precio' => $precio ?? '0.00']];
    }

    /** Valida el precio como TEXTO (sin float) y lo deja con 2 decimales. */
    private function normalizarPrecio(string $raw): ?string
    {
        $p = str_replace(' ', '', $raw);
        if (substr_count($p, ',') === 1 && !str_contains($p, '.')) {
            $p = str_replace(',', '.', $p);   // admite coma decimal
        }
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $p)) {
            return null;
        }
        if (!str_contains($p, '.')) {
            return $p . '.00';
        }
        [$entero, $dec] = explode('.', $p);
        return $entero . '.' . str_pad($dec, 2, '0');
    }

    private function txt(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }
}
