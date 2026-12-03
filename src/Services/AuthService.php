<?php
declare(strict_types=1);

/**
 * Logica de autenticacion (RF-01 a RF-03).
 *  - Mensaje GENERICO ante cualquier fallo: no revela si el usuario existe, esta
 *    desactivado o tiene la sucursal inactiva (el detalle va a la bitacora).
 *  - password_verify() se ejecuta siempre (con un hash falso si el usuario no existe)
 *    para que el tiempo de respuesta no delate usuarios validos.
 *  - Limite de intentos: 5 fallos por usuario+IP en 15 min (y 20 por IP).
 */
final class AuthService
{
    // Hash bcrypt valido de una cadena cualquiera; solo sirve para igualar tiempos.
    private const HASH_FALSO = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    private const MAX_FALLOS_USUARIO_IP = 5;
    private const MAX_FALLOS_IP = 20;
    private const VENTANA_MIN = 15;
    public const MENSAJE_GENERICO = 'Usuario o contraseña incorrectos.';

    private UsuarioRepository $usuarios;
    private IntentoLoginRepository $intentos;

    public function __construct(PDO $pdo)
    {
        $this->usuarios = new UsuarioRepository($pdo);
        $this->intentos = new IntentoLoginRepository($pdo);
    }

    /** @return array{usuario?: array, error?: string} */
    public function autenticar(string $usuario, string $clave, string $ip): array
    {
        if ($usuario === '' || $clave === '') {
            return ['error' => self::MENSAJE_GENERICO];
        }
        $usuario = mb_substr($usuario, 0, 50);

        if ($this->intentos->contarFallidos($usuario, $ip, self::VENTANA_MIN) >= self::MAX_FALLOS_USUARIO_IP
            || $this->intentos->contarFallidosIp($ip, self::VENTANA_MIN) >= self::MAX_FALLOS_IP) {
            Bitacora::registrar('login_bloqueado', null, $usuario, 'Limite de intentos alcanzado');
            return ['error' => 'Demasiados intentos fallidos. Intenta de nuevo en ' . self::VENTANA_MIN . ' minutos.'];
        }

        $u = $this->usuarios->buscarPorUsuario($usuario);
        $coincide = password_verify($clave, $u['password_hash'] ?? self::HASH_FALSO);

        if ($u === null || !$coincide) {
            $this->intentos->registrarFallido($usuario, $ip);
            Bitacora::registrar('login_fallido', null, $usuario, 'Credenciales incorrectas');
            return ['error' => self::MENSAJE_GENERICO];
        }
        if ((int) $u['activo'] !== 1) {
            $this->intentos->registrarFallido($usuario, $ip);
            Bitacora::registrar('login_cuenta_inactiva', (int) $u['id'], $usuario, 'Cuenta desactivada');
            return ['error' => self::MENSAJE_GENERICO];
        }
        if ($u['rol'] === 'empleado' && ($u['sucursal_id'] === null || $u['sucursal_estado'] !== 'activa')) {
            $this->intentos->registrarFallido($usuario, $ip);
            Bitacora::registrar('login_sucursal_invalida', (int) $u['id'], $usuario, 'Sin sucursal activa asignada');
            return ['error' => self::MENSAJE_GENERICO];
        }

        // Exito: actualiza el hash si el algoritmo por defecto de PHP cambio.
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            $this->usuarios->actualizarHash((int) $u['id'], password_hash($clave, PASSWORD_DEFAULT));
        }
        $this->intentos->limpiar($usuario, $ip);
        $this->intentos->depurar(30);
        Bitacora::registrar('login_ok', (int) $u['id'], $usuario, null);

        unset($u['password_hash']);
        return ['usuario' => $u];
    }
}
