<?php
declare(strict_types=1);

/**
 * Identidad del usuario actual.
 * En CADA peticion se vuelve a leer al usuario desde la BD (rol, activo, sucursal):
 * desactivar una cuenta o cambiar su rol surte efecto de inmediato y el servidor
 * nunca confia en datos de autorizacion guardados en la sesion ni en el navegador.
 */
final class Auth
{
    private static ?array $usuario = null;
    private static bool $cargado = false;

    public static function usuario(): ?array
    {
        if (self::$cargado) {
            return self::$usuario;
        }
        self::$cargado = true;

        $id = $_SESSION['uid'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        try {
            $u = (new UsuarioRepository(Database::conexion()))->buscarPorId($id);
        } catch (Throwable $e) {
            error_log('[Locall Sell] Auth::usuario: ' . $e->getMessage());
            return null;
        }
        $valido = $u !== null && (int) $u['activo'] === 1
            && ($u['rol'] === 'admin' || ($u['sucursal_id'] !== null && $u['sucursal_estado'] === 'activa'));
        if (!$valido) {
            Sesion::destruir();
            return null;
        }
        self::$usuario = $u;
        return $u;
    }

    /** Ruta de inicio segun el rol. */
    public static function inicioPara(array $usuario): string
    {
        return $usuario['rol'] === 'admin' ? 'panel/matriz' : 'panel/sucursal';
    }
}
