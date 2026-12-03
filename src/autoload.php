<?php
declare(strict_types=1);

/** Arranque comun: constantes, funciones globales, conexion y autoload de clases. */
define('RAIZ', dirname(__DIR__));

require_once __DIR__ . '/Helpers/funciones.php';
require_once RAIZ . '/config/database.php';

spl_autoload_register(static function (string $clase): void {
    foreach (['Controllers', 'Services', 'Repositories', 'Middleware', 'Helpers'] as $dir) {
        $archivo = __DIR__ . '/' . $dir . '/' . $clase . '.php';
        if (is_file($archivo)) {
            require_once $archivo;
            return;
        }
    }
});
