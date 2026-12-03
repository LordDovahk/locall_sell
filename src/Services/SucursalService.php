<?php
declare(strict_types=1);

/** Reglas de negocio de sucursales (RF-06, RF-07). Devuelven lista de errores; vacia = exito. */
final class SucursalService
{
    private SucursalRepository $sucursales;

    public function __construct(PDO $pdo)
    {
        $this->sucursales = new SucursalRepository($pdo);
    }

    /** @return string[] */
    public function crear(array $in, int $actorId): array
    {
        [$errores, $d] = $this->validar($in, true);
        if (!$errores) {
            if ($this->sucursales->existeCodigo($d['codigo'])) {
                $errores[] = 'Ese código de sucursal ya existe.';
            }
            if ($this->sucursales->existeNombre($d['nombre'])) {
                $errores[] = 'Ya existe una sucursal con ese nombre.';
            }
        }
        if ($errores) {
            return $errores;
        }
        try {
            $id = $this->sucursales->crear($d['codigo'], $d['nombre'], $d['direccion']);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {   // UNIQUE: carrera entre dos altas simultaneas
                return ['Ya existe una sucursal con ese nombre o código.'];
            }
            error_log('[Locall Sell] crear sucursal: ' . $e->getMessage());
            return ['No fue posible guardar la sucursal.'];
        }
        Bitacora::registrar('sucursal_creada', $actorId, null, "id=$id codigo={$d['codigo']}");
        return [];
    }

    /** @return string[] */
    public function actualizar(int $id, array $in, int $actorId): array
    {
        if ($this->sucursales->buscarPorId($id) === null) {
            return ['La sucursal no existe.'];
        }
        [$errores, $d] = $this->validar($in, false);
        if (!$errores && $this->sucursales->existeNombre($d['nombre'], $id)) {
            $errores[] = 'Ya existe una sucursal con ese nombre.';
        }
        if ($errores) {
            return $errores;
        }
        try {
            $this->sucursales->actualizar($id, $d['nombre'], $d['direccion']);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['Ya existe una sucursal con ese nombre.'];
            }
            error_log('[Locall Sell] actualizar sucursal: ' . $e->getMessage());
            return ['No fue posible guardar los cambios.'];
        }
        Bitacora::registrar('sucursal_editada', $actorId, null, "id=$id");
        return [];
    }

    /** @return string[] */
    public function cambiarEstado(int $id, bool $activa, int $actorId): array
    {
        $s = $this->sucursales->buscarPorId($id);
        if ($s === null) {
            return ['La sucursal no existe.'];
        }
        try {
            $this->sucursales->cambiarEstado($id, $activa ? 'activa' : 'inactiva');
        } catch (Throwable $e) {
            error_log('[Locall Sell] estado sucursal: ' . $e->getMessage());
            return ['No fue posible cambiar el estado.'];
        }
        Bitacora::registrar('sucursal_estado', $actorId, null, "id=$id estado=" . ($activa ? 'activa' : 'inactiva'));
        return [];
    }

    /** @return array{0: string[], 1: array} */
    private function validar(array $in, bool $esAlta): array
    {
        $e = [];
        $codigo = mb_strtoupper($this->txt($in['codigo'] ?? ''));
        $nombre = $this->txt($in['nombre'] ?? '');
        $direccion = $this->txt($in['direccion'] ?? '');

        if ($esAlta && !preg_match('/^[A-Z0-9]{3}$/', $codigo)) {
            $e[] = 'El código debe tener exactamente 3 letras o números.';
        }
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $e[] = 'El nombre es obligatorio (máximo 100 caracteres).';
        }
        if (mb_strlen($direccion) > 255) {
            $e[] = 'La dirección no puede exceder 255 caracteres.';
        }
        return [$e, ['codigo' => $codigo, 'nombre' => $nombre, 'direccion' => $direccion === '' ? null : $direccion]];
    }

    private function txt(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }
}
