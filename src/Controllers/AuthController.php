<?php
declare(strict_types=1);

final class AuthController
{
    public function mostrarLogin(): void
    {
        $u = Auth::usuario();
        if ($u !== null) {
            redirigir(Auth::inicioPara($u));
        }
        vista('auth/login', ['titulo' => 'Iniciar sesión', 'sinMenu' => true, 'error' => null, 'usuarioPrevio' => '']);
    }

    public function login(): void
    {
        $usuario = is_string($_POST['usuario'] ?? null) ? trim($_POST['usuario']) : '';
        $clave = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        try {
            $res = (new AuthService(Database::conexion()))->autenticar($usuario, $clave, ip_cliente());
        } catch (Throwable $e) {
            error_log('[Locall Sell] login: ' . $e->getMessage());
            $res = ['error' => 'No fue posible iniciar sesión en este momento. Inténtalo más tarde.'];
        }

        if (isset($res['error'])) {
            vista('auth/login', [
                'titulo' => 'Iniciar sesión', 'sinMenu' => true,
                'error' => $res['error'], 'usuarioPrevio' => mb_substr($usuario, 0, 50),
            ]);
            return;
        }
        // Nuevo ID de sesion + nuevo token CSRF antes de entrar (anti fijacion de sesion).
        Sesion::iniciarUsuario((int) $res['usuario']['id']);
        redirigir(Auth::inicioPara($res['usuario']));
    }

    public function logout(): void
    {
        $u = Auth::usuario();
        if ($u !== null) {
            Bitacora::registrar('logout', (int) $u['id'], $u['usuario'], null);
        }
        Sesion::destruir();
        Sesion::flash('ok', 'Sesión cerrada correctamente.');
        redirigir('auth/login');
    }
}
