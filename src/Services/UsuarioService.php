<?php
declare(strict_types=1);

/**
 * Reglas de negocio del CRUD de usuarios (RF-04, RF-05).
 * Todas las validaciones viven aqui, en el servidor. Cada metodo devuelve
 * una lista de errores; lista vacia = operacion realizada.
 */
final class UsuarioService
{
    private UsuarioRepository $usuarios;
    private SucursalRepository $sucursales;

    public function __construct(private PDO $pdo)
    {
        $this->usuarios = new UsuarioRepository($pdo);
        $this->sucursales = new SucursalRepository($pdo);
    }

    /** @return string[] errores */
    public function crear(array $in, int $actorId): array
    {
        [$errores, $d] = $this->validar($in, true);
        if ($errores) {
            return $errores;
        }
        if ($this->usuarios->buscarPorUsuario($d['usuario']) !== null) {
            return ['Ese nombre de usuario ya existe.'];
        }
        try {
            // password_hash(): nunca se guarda la contrasena en claro.
            $id = $this->usuarios->crear(
                $d['usuario'], $d['nombre'], password_hash($d['password'], PASSWORD_DEFAULT), $d['rol'], $d['sucursal_id']
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['Ese nombre de usuario ya existe.'];
            }
            error_log('[Locall Sell] crear usuario: ' . $e->getMessage());
            return ['No fue posible guardar el usuario.'];
        }
        Bitacora::registrar('usuario_creado', $actorId, null, "id=$id usuario={$d['usuario']} rol={$d['rol']}");
        return [];
    }

    /** @return string[] errores */
    public function actualizar(int $id, array $in, int $actorId): array
    {
        $existente = $this->usuarios->buscarPorId($id);
        if ($existente === null) {
            return ['El usuario no existe.'];
        }
        [$errores, $d] = $this->validar($in, false);
        if ($id === $actorId && $d['rol'] !== $existente['rol']) {
            $errores[] = 'No puedes cambiar tu propio rol.';
        }
        if ($errores) {
            return $errores;
        }
        $hash = $d['password'] !== '' ? password_hash($d['password'], PASSWORD_DEFAULT) : null;

        try {
            $this->pdo->beginTransaction();
            // Un admin activo que deja de serlo: debe quedar otro admin activo.
            if ($existente['rol'] === 'admin' && (int) $existente['activo'] === 1 && $d['rol'] !== 'admin') {
                if (!array_diff($this->usuarios->bloquearAdminsActivos(), [$id])) {
                    $this->pdo->rollBack();
                    return ['Debe quedar al menos un administrador activo.'];
                }
            }
            $this->usuarios->actualizar($id, $d['nombre'], $d['rol'], $d['sucursal_id'], $hash);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[Locall Sell] actualizar usuario: ' . $e->getMessage());
            return ['No fue posible guardar los cambios.'];
        }
        Bitacora::registrar('usuario_editado', $actorId, null, "id=$id rol={$d['rol']}" . ($hash !== null ? ' (contrasena cambiada)' : ''));
        return [];
    }

    /** @return string[] errores */
    public function cambiarEstado(int $id, bool $activo, int $actorId): array
    {
        $u = $this->usuarios->buscarPorId($id);
        if ($u === null) {
            return ['El usuario no existe.'];
        }
        if (!$activo && $id === $actorId) {
            return ['No puedes desactivar tu propia cuenta.'];
        }
        if ($activo && $u['rol'] === 'empleado' && $u['sucursal_estado'] !== 'activa') {
            return ['No se puede activar: la sucursal del empleado está inactiva.'];
        }
        try {
            $this->pdo->beginTransaction();
            if (!$activo && $u['rol'] === 'admin' && (int) $u['activo'] === 1) {
                if (!array_diff($this->usuarios->bloquearAdminsActivos(), [$id])) {
                    $this->pdo->rollBack();
                    return ['Debe quedar al menos un administrador activo.'];
                }
            }
            $this->usuarios->cambiarEstado($id, $activo);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[Locall Sell] cambiar estado usuario: ' . $e->getMessage());
            return ['No fue posible cambiar el estado.'];
        }
        Bitacora::registrar('usuario_estado', $actorId, null, "id=$id activo=" . ($activo ? '1' : '0'));
        return [];
    }

    /** @return array{0: string[], 1: array} [errores, datos limpios] */
    private function validar(array $in, bool $esAlta): array
    {
        $e = [];
        $usuario = $this->txt($in['usuario'] ?? '');
        $nombre = $this->txt($in['nombre'] ?? '');
        $rol = $this->txt($in['rol'] ?? '');
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';
        $confirmar = is_string($in['password_confirmacion'] ?? null) ? $in['password_confirmacion'] : '';

        if ($esAlta && !preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $usuario)) {
            $e[] = 'El usuario debe tener de 3 a 50 caracteres: letras, números, punto, guion o guion bajo.';
        }
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $e[] = 'El nombre es obligatorio (máximo 100 caracteres).';
        }
        if (!in_array($rol, ['admin', 'empleado'], true)) {
            $e[] = 'Selecciona un rol válido.';
        }

        $sucursalId = null;
        if ($rol === 'empleado') {
            $sid = entero_o_null($in['sucursal_id'] ?? null);
            $s = $sid !== null ? $this->sucursales->buscarPorId($sid) : null;
            if ($s === null || $s['estado'] !== 'activa') {
                $e[] = 'Selecciona una sucursal activa para el empleado.';
            } else {
                $sucursalId = $sid;
            }
        }

        if ($esAlta || $password !== '') {
            if (mb_strlen($password) < 8) {
                $e[] = 'La contraseña debe tener al menos 8 caracteres.';
            } elseif (strlen($password) > 72) {
                $e[] = 'La contraseña no puede exceder 72 caracteres.';
            } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
                $e[] = 'La contraseña debe incluir al menos una letra y un número.';
            } elseif ($password !== $confirmar) {
                $e[] = 'La confirmación de la contraseña no coincide.';
            }
        }

        return [$e, [
            'usuario'     => $usuario,
            'nombre'      => $nombre,
            'rol'         => $rol,
            'sucursal_id' => $sucursalId,
            'password'    => $password,
        ]];
    }

    private function txt(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }
}
