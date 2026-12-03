<?php
declare(strict_types=1);

/**
 * Manejo seguro de sesion.
 *  - Cookie HttpOnly + SameSite=Lax (+ Secure si la peticion llega por HTTPS).
 *  - use_strict_mode: PHP rechaza IDs de sesion que el servidor no emitio.
 *  - Se regenera el ID al autenticar (evita fijacion de sesion).
 *  - Expira por inactividad (30 min).
 */
final class Sesion
{
    private const INACTIVIDAD = 1800;        // 30 min sin actividad
    private const DURACION_MAXIMA = 28800;   // 8 h desde el login, aunque haya actividad

    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $ruta = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
        if ($ruta === '' || $ruta === '.') {
            $ruta = '/';
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('LOCALLSELLSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => $ruta,
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $ahora = time();
        if (isset($_SESSION['_ultima']) && ($ahora - (int) $_SESSION['_ultima']) > self::INACTIVIDAD) {
            self::destruir();
            self::flash('error', 'Tu sesión expiró por inactividad. Inicia sesión de nuevo.');
        }
        if (isset($_SESSION['_inicio']) && ($ahora - (int) $_SESSION['_inicio']) > self::DURACION_MAXIMA) {
            self::destruir();
            self::flash('error', 'Tu sesión alcanzó la duración máxima permitida. Inicia sesión de nuevo.');
        }
        $_SESSION['_ultima'] = $ahora;
    }

    /** Marca la sesion como autenticada: regenera ID y token CSRF. */
    public static function iniciarUsuario(int $usuarioId): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = $usuarioId;
        $_SESSION['_inicio'] = time();
        Csrf::regenerar();
    }

    /** Invalida la sesion actual y abre una vacia (para poder mostrar mensajes flash). */
    public static function destruir(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_start();
        session_regenerate_id(true);
        $_SESSION['_ultima'] = time();
    }

    public static function flash(string $tipo, string $mensaje): void
    {
        $_SESSION['_flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
    }

    /** Devuelve y borra los mensajes pendientes. */
    public static function flashTodos(): array
    {
        $m = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $m;
    }
}
