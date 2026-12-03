<?php
declare(strict_types=1);

/** Token CSRF por sesion. Se exige en TODA peticion POST (ver public/index.php). */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function regenerar(): void
    {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    /** Campo oculto para los formularios. */
    public static function campo(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function valido(): bool
    {
        $enviado = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($enviado) && $enviado !== '' && hash_equals(self::token(), $enviado);
    }
}
