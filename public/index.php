<?php
declare(strict_types=1);

if ((<?php
declare(strict_types=1);

/**
 * Front controller. TODA peticion pasa por aqui y por esta tabla de rutas:
 *   roles = null  -> publica
 *   roles = []    -> cualquier usuario autenticado
 *   roles = [...] -> solo esos roles
 * La autorizacion se valida en el servidor en cada peticion; ocultar enlaces en la
 * interfaz NO es control de seguridad. Las rutas "api/..." responden JSON.
 */
ini_set('display_errors', '0');   // nunca mostrar errores/rutas internas al usuario
ini_set('log_errors', '1');

require_once __DIR__ . '/../src/autoload.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
header('Cache-Control: no-store');
header_remove('X-Powered-By');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=()');
header('Cross-Origin-Opener-Policy: same-origin');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000');   // solo bajo HTTPS
}

$rutas = [
    'auth/login'        => ['GET' => ['AuthController', 'mostrarLogin', null], 'POST' => ['AuthController', 'login', null]],
    'auth/logout'       => ['POST' => ['AuthController', 'logout', []]],
    'panel/matriz'      => ['GET' => ['PanelController', 'matriz', ['admin']]],
    'panel/sucursal'    => ['GET' => ['PanelController', 'sucursal', ['empleado']]],

    'usuarios/index'    => ['GET' => ['UsuarioController', 'index', ['admin']]],
    'usuarios/crear'    => ['GET' => ['UsuarioController', 'crear', ['admin']]],
    'usuarios/guardar'  => ['POST' => ['UsuarioController', 'guardar', ['admin']]],
    'usuarios/editar'   => ['GET' => ['UsuarioController', 'editar', ['admin']]],
    'usuarios/actualizar' => ['POST' => ['UsuarioController', 'actualizar', ['admin']]],
    'usuarios/estado'   => ['POST' => ['UsuarioController', 'estado', ['admin']]],

    'sucursales/index'    => ['GET' => ['SucursalController', 'index', ['admin']]],
    'sucursales/crear'    => ['GET' => ['SucursalController', 'crear', ['admin']]],
    'sucursales/guardar'  => ['POST' => ['SucursalController', 'guardar', ['admin']]],
    'sucursales/editar'   => ['GET' => ['SucursalController', 'editar', ['admin']]],
    'sucursales/actualizar' => ['POST' => ['SucursalController', 'actualizar', ['admin']]],
    'sucursales/estado'   => ['POST' => ['SucursalController', 'estado', ['admin']]],

    'productos/index'    => ['GET' => ['ProductoController', 'index', ['admin']]],
    'productos/crear'    => ['GET' => ['ProductoController', 'crear', ['admin']]],
    'productos/guardar'  => ['POST' => ['ProductoController', 'guardar', ['admin']]],
    'productos/editar'   => ['GET' => ['ProductoController', 'editar', ['admin']]],
    'productos/actualizar' => ['POST' => ['ProductoController', 'actualizar', ['admin']]],
    'productos/estado'   => ['POST' => ['ProductoController', 'estado', ['admin']]],

    'inventario/index'     => ['GET' => ['InventarioController', 'index', ['admin', 'empleado']]],
    'inventario/ajuste'    => ['GET' => ['InventarioController', 'ajuste', ['admin']]],
    'inventario/ajustar'   => ['POST' => ['InventarioController', 'ajustar', ['admin']]],
    'inventario/minimo'    => ['POST' => ['InventarioController', 'minimo', ['admin']]],
    'inventario/historial' => ['GET' => ['InventarioController', 'historial', ['admin']]],

    'pos/index'         => ['GET' => ['PosController', 'index', ['empleado']]],
    'api/pos/buscar'    => ['GET' => ['PosController', 'buscar', ['empleado']]],
    'api/pos/confirmar' => ['POST' => ['PosController', 'confirmar', ['empleado']]],
    'api/pos/estado'    => ['GET' => ['PosController', 'estado', ['empleado']]],

    'ventas/index'      => ['GET' => ['VentaController', 'index', ['admin', 'empleado']]],
    'ventas/ver'        => ['GET' => ['VentaController', 'ver', ['admin', 'empleado']]],

    'reportes/index'       => ['GET' => ['ReporteController', 'index', ['admin', 'empleado']]],
    'reportes/ventas'      => ['GET' => ['ReporteController', 'ventas', ['admin', 'empleado']]],
    'reportes/comparacion' => ['GET' => ['ReporteController', 'comparacion', ['admin']]],
    'reportes/stock'       => ['GET' => ['ReporteController', 'stock', ['admin', 'empleado']]],

    'bitacora/index'       => ['GET' => ['BitacoraController', 'index', ['admin']]],
];

$r = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';
$esApi = str_starts_with($r, 'api/');

try {
    Sesion::iniciar();

    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($r === '') {
        $u = Auth::usuario();
        redirigir($u !== null ? Auth::inicioPara($u) : 'auth/login');
    }
    if (!isset($rutas[$r])) {
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Recurso no encontrado.']], 404);
        }
        abortar(404);
    }
    if (!isset($rutas[$r][$metodo])) {
        header('Allow: ' . implode(', ', array_keys($rutas[$r])));
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Método no permitido.']], 405);
        }
        abortar(405);
    }

    [$clase, $accion, $roles] = $rutas[$r][$metodo];

    // 1) Autenticacion y rol
    if ($roles !== null) {
        $u = Auth::usuario();
        if ($u === null) {
            if ($esApi) {
                json_respuesta(['ok' => false, 'errores' => ['Tu sesión expiró. Recarga la página e inicia sesión de nuevo.']], 401);
            }
            Sesion::flash('error', 'Inicia sesión para continuar.');
            redirigir('auth/login');
        }
        if ($roles !== [] && !in_array($u['rol'], $roles, true)) {
            Bitacora::registrar('acceso_denegado', (int) $u['id'], $u['usuario'], "ruta=$r metodo=$metodo");
            if ($esApi) {
                json_respuesta(['ok' => false, 'errores' => ['No tienes permiso para esta operación.']], 403);
            }
            abortar(403);
        }
    }

    // 2) CSRF en toda operacion que modifica datos (formulario: campo _csrf; fetch: cabecera X-CSRF-Token)
    if ($metodo === 'POST' && !Csrf::valido()) {
        $u = Auth::usuario();
        Bitacora::registrar('csrf_invalido', $u !== null ? (int) $u['id'] : null, $u['usuario'] ?? null, "ruta=$r");
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Solicitud no válida o sesión caducada. Recarga la página.']], 403);
        }
        if ($roles === null) {
            Sesion::flash('error', 'La página caducó. Inténtalo de nuevo.');
            redirigir('auth/login');
        }
        abortar(403, 'Solicitud no válida o sesión caducada. Recarga la página e inténtalo de nuevo.');
    }

    (new $clase())->$accion();
} catch (Throwable $e) {
    error_log('[Locall Sell] ' . $e::class . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if ($esApi) {
        json_respuesta(['ok' => false, 'errores' => ['Error del servidor. La operación no se confirmó; verifica antes de repetirla.']], 500);
    }
    try {
        abortar(500);
    } catch (Throwable) {
        http_response_code(500);
        echo 'Error del servidor.';
    }
}
SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    <?php
declare(strict_types=1);

/**
 * Front controller. TODA peticion pasa por aqui y por esta tabla de rutas:
 *   roles = null  -> publica
 *   roles = []    -> cualquier usuario autenticado
 *   roles = [...] -> solo esos roles
 * La autorizacion se valida en el servidor en cada peticion; ocultar enlaces en la
 * interfaz NO es control de seguridad. Las rutas "api/..." responden JSON.
 */
ini_set('display_errors', '0');   // nunca mostrar errores/rutas internas al usuario
ini_set('log_errors', '1');

require_once __DIR__ . '/../src/autoload.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
header('Cache-Control: no-store');
header_remove('X-Powered-By');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=()');
header('Cross-Origin-Opener-Policy: same-origin');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000');   // solo bajo HTTPS
}

$rutas = [
    'auth/login'        => ['GET' => ['AuthController', 'mostrarLogin', null], 'POST' => ['AuthController', 'login', null]],
    'auth/logout'       => ['POST' => ['AuthController', 'logout', []]],
    'panel/matriz'      => ['GET' => ['PanelController', 'matriz', ['admin']]],
    'panel/sucursal'    => ['GET' => ['PanelController', 'sucursal', ['empleado']]],

    'usuarios/index'    => ['GET' => ['UsuarioController', 'index', ['admin']]],
    'usuarios/crear'    => ['GET' => ['UsuarioController', 'crear', ['admin']]],
    'usuarios/guardar'  => ['POST' => ['UsuarioController', 'guardar', ['admin']]],
    'usuarios/editar'   => ['GET' => ['UsuarioController', 'editar', ['admin']]],
    'usuarios/actualizar' => ['POST' => ['UsuarioController', 'actualizar', ['admin']]],
    'usuarios/estado'   => ['POST' => ['UsuarioController', 'estado', ['admin']]],

    'sucursales/index'    => ['GET' => ['SucursalController', 'index', ['admin']]],
    'sucursales/crear'    => ['GET' => ['SucursalController', 'crear', ['admin']]],
    'sucursales/guardar'  => ['POST' => ['SucursalController', 'guardar', ['admin']]],
    'sucursales/editar'   => ['GET' => ['SucursalController', 'editar', ['admin']]],
    'sucursales/actualizar' => ['POST' => ['SucursalController', 'actualizar', ['admin']]],
    'sucursales/estado'   => ['POST' => ['SucursalController', 'estado', ['admin']]],

    'productos/index'    => ['GET' => ['ProductoController', 'index', ['admin']]],
    'productos/crear'    => ['GET' => ['ProductoController', 'crear', ['admin']]],
    'productos/guardar'  => ['POST' => ['ProductoController', 'guardar', ['admin']]],
    'productos/editar'   => ['GET' => ['ProductoController', 'editar', ['admin']]],
    'productos/actualizar' => ['POST' => ['ProductoController', 'actualizar', ['admin']]],
    'productos/estado'   => ['POST' => ['ProductoController', 'estado', ['admin']]],

    'inventario/index'     => ['GET' => ['InventarioController', 'index', ['admin', 'empleado']]],
    'inventario/ajuste'    => ['GET' => ['InventarioController', 'ajuste', ['admin']]],
    'inventario/ajustar'   => ['POST' => ['InventarioController', 'ajustar', ['admin']]],
    'inventario/minimo'    => ['POST' => ['InventarioController', 'minimo', ['admin']]],
    'inventario/historial' => ['GET' => ['InventarioController', 'historial', ['admin']]],

    'pos/index'         => ['GET' => ['PosController', 'index', ['empleado']]],
    'api/pos/buscar'    => ['GET' => ['PosController', 'buscar', ['empleado']]],
    'api/pos/confirmar' => ['POST' => ['PosController', 'confirmar', ['empleado']]],
    'api/pos/estado'    => ['GET' => ['PosController', 'estado', ['empleado']]],

    'ventas/index'      => ['GET' => ['VentaController', 'index', ['admin', 'empleado']]],
    'ventas/ver'        => ['GET' => ['VentaController', 'ver', ['admin', 'empleado']]],

    'reportes/index'       => ['GET' => ['ReporteController', 'index', ['admin', 'empleado']]],
    'reportes/ventas'      => ['GET' => ['ReporteController', 'ventas', ['admin', 'empleado']]],
    'reportes/comparacion' => ['GET' => ['ReporteController', 'comparacion', ['admin']]],
    'reportes/stock'       => ['GET' => ['ReporteController', 'stock', ['admin', 'empleado']]],

    'bitacora/index'       => ['GET' => ['BitacoraController', 'index', ['admin']]],
];

$r = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';
$esApi = str_starts_with($r, 'api/');

try {
    Sesion::iniciar();

    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($r === '') {
        $u = Auth::usuario();
        redirigir($u !== null ? Auth::inicioPara($u) : 'auth/login');
    }
    if (!isset($rutas[$r])) {
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Recurso no encontrado.']], 404);
        }
        abortar(404);
    }
    if (!isset($rutas[$r][$metodo])) {
        header('Allow: ' . implode(', ', array_keys($rutas[$r])));
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Método no permitido.']], 405);
        }
        abortar(405);
    }

    [$clase, $accion, $roles] = $rutas[$r][$metodo];

    // 1) Autenticacion y rol
    if ($roles !== null) {
        $u = Auth::usuario();
        if ($u === null) {
            if ($esApi) {
                json_respuesta(['ok' => false, 'errores' => ['Tu sesión expiró. Recarga la página e inicia sesión de nuevo.']], 401);
            }
            Sesion::flash('error', 'Inicia sesión para continuar.');
            redirigir('auth/login');
        }
        if ($roles !== [] && !in_array($u['rol'], $roles, true)) {
            Bitacora::registrar('acceso_denegado', (int) $u['id'], $u['usuario'], "ruta=$r metodo=$metodo");
            if ($esApi) {
                json_respuesta(['ok' => false, 'errores' => ['No tienes permiso para esta operación.']], 403);
            }
            abortar(403);
        }
    }

    // 2) CSRF en toda operacion que modifica datos (formulario: campo _csrf; fetch: cabecera X-CSRF-Token)
    if ($metodo === 'POST' && !Csrf::valido()) {
        $u = Auth::usuario();
        Bitacora::registrar('csrf_invalido', $u !== null ? (int) $u['id'] : null, $u['usuario'] ?? null, "ruta=$r");
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Solicitud no válida o sesión caducada. Recarga la página.']], 403);
        }
        if ($roles === null) {
            Sesion::flash('error', 'La página caducó. Inténtalo de nuevo.');
            redirigir('auth/login');
        }
        abortar(403, 'Solicitud no válida o sesión caducada. Recarga la página e inténtalo de nuevo.');
    }

    (new $clase())->$accion();
} catch (Throwable $e) {
    error_log('[Locall Sell] ' . $e::class . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if ($esApi) {
        json_respuesta(['ok' => false, 'errores' => ['Error del servidor. La operación no se confirmó; verifica antes de repetirla.']], 500);
    }
    try {
        abortar(500);
    } catch (Throwable) {
        http_response_code(500);
        echo 'Error del servidor.';
    }
}
SERVER['HTTPS'] = 'on';
}

/**
 * Front controller. TODA peticion pasa por aqui y por esta tabla de rutas:
 *   roles = null  -> publica
 *   roles = []    -> cualquier usuario autenticado
 *   roles = [...] -> solo esos roles
 * La autorizacion se valida en el servidor en cada peticion; ocultar enlaces en la
 * interfaz NO es control de seguridad. Las rutas "api/..." responden JSON.
 */
ini_set('display_errors', '0');   // nunca mostrar errores/rutas internas al usuario
ini_set('log_errors', '1');

require_once __DIR__ . '/../src/autoload.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
header('Cache-Control: no-store');
header_remove('X-Powered-By');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=()');
header('Cross-Origin-Opener-Policy: same-origin');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000');   // solo bajo HTTPS
}

$rutas = [
    'auth/login'        => ['GET' => ['AuthController', 'mostrarLogin', null], 'POST' => ['AuthController', 'login', null]],
    'auth/logout'       => ['POST' => ['AuthController', 'logout', []]],
    'panel/matriz'      => ['GET' => ['PanelController', 'matriz', ['admin']]],
    'panel/sucursal'    => ['GET' => ['PanelController', 'sucursal', ['empleado']]],

    'usuarios/index'    => ['GET' => ['UsuarioController', 'index', ['admin']]],
    'usuarios/crear'    => ['GET' => ['UsuarioController', 'crear', ['admin']]],
    'usuarios/guardar'  => ['POST' => ['UsuarioController', 'guardar', ['admin']]],
    'usuarios/editar'   => ['GET' => ['UsuarioController', 'editar', ['admin']]],
    'usuarios/actualizar' => ['POST' => ['UsuarioController', 'actualizar', ['admin']]],
    'usuarios/estado'   => ['POST' => ['UsuarioController', 'estado', ['admin']]],

    'sucursales/index'    => ['GET' => ['SucursalController', 'index', ['admin']]],
    'sucursales/crear'    => ['GET' => ['SucursalController', 'crear', ['admin']]],
    'sucursales/guardar'  => ['POST' => ['SucursalController', 'guardar', ['admin']]],
    'sucursales/editar'   => ['GET' => ['SucursalController', 'editar', ['admin']]],
    'sucursales/actualizar' => ['POST' => ['SucursalController', 'actualizar', ['admin']]],
    'sucursales/estado'   => ['POST' => ['SucursalController', 'estado', ['admin']]],

    'productos/index'    => ['GET' => ['ProductoController', 'index', ['admin']]],
    'productos/crear'    => ['GET' => ['ProductoController', 'crear', ['admin']]],
    'productos/guardar'  => ['POST' => ['ProductoController', 'guardar', ['admin']]],
    'productos/editar'   => ['GET' => ['ProductoController', 'editar', ['admin']]],
    'productos/actualizar' => ['POST' => ['ProductoController', 'actualizar', ['admin']]],
    'productos/estado'   => ['POST' => ['ProductoController', 'estado', ['admin']]],

    'inventario/index'     => ['GET' => ['InventarioController', 'index', ['admin', 'empleado']]],
    'inventario/ajuste'    => ['GET' => ['InventarioController', 'ajuste', ['admin']]],
    'inventario/ajustar'   => ['POST' => ['InventarioController', 'ajustar', ['admin']]],
    'inventario/minimo'    => ['POST' => ['InventarioController', 'minimo', ['admin']]],
    'inventario/historial' => ['GET' => ['InventarioController', 'historial', ['admin']]],

    'pos/index'         => ['GET' => ['PosController', 'index', ['empleado']]],
    'api/pos/buscar'    => ['GET' => ['PosController', 'buscar', ['empleado']]],
    'api/pos/confirmar' => ['POST' => ['PosController', 'confirmar', ['empleado']]],
    'api/pos/estado'    => ['GET' => ['PosController', 'estado', ['empleado']]],

    'ventas/index'      => ['GET' => ['VentaController', 'index', ['admin', 'empleado']]],
    'ventas/ver'        => ['GET' => ['VentaController', 'ver', ['admin', 'empleado']]],

    'reportes/index'       => ['GET' => ['ReporteController', 'index', ['admin', 'empleado']]],
    'reportes/ventas'      => ['GET' => ['ReporteController', 'ventas', ['admin', 'empleado']]],
    'reportes/comparacion' => ['GET' => ['ReporteController', 'comparacion', ['admin']]],
    'reportes/stock'       => ['GET' => ['ReporteController', 'stock', ['admin', 'empleado']]],

    'bitacora/index'       => ['GET' => ['BitacoraController', 'index', ['admin']]],
];

$r = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';
$esApi = str_starts_with($r, 'api/');

try {
    Sesion::iniciar();

    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($r === '') {
        $u = Auth::usuario();
        redirigir($u !== null ? Auth::inicioPara($u) : 'auth/login');
    }
    if (!isset($rutas[$r])) {
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Recurso no encontrado.']], 404);
        }
        abortar(404);
    }
    if (!isset($rutas[$r][$metodo])) {
        header('Allow: ' . implode(', ', array_keys($rutas[$r])));
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Método no permitido.']], 405);
        }
        abortar(405);
    }

    [$clase, $accion, $roles] = $rutas[$r][$metodo];

    // 1) Autenticacion y rol
    if ($roles !== null) {
        $u = Auth::usuario();
        if ($u === null) {
            if ($esApi) {
                json_respuesta(['ok' => false, 'errores' => ['Tu sesión expiró. Recarga la página e inicia sesión de nuevo.']], 401);
            }
            Sesion::flash('error', 'Inicia sesión para continuar.');
            redirigir('auth/login');
        }
        if ($roles !== [] && !in_array($u['rol'], $roles, true)) {
            Bitacora::registrar('acceso_denegado', (int) $u['id'], $u['usuario'], "ruta=$r metodo=$metodo");
            if ($esApi) {
                json_respuesta(['ok' => false, 'errores' => ['No tienes permiso para esta operación.']], 403);
            }
            abortar(403);
        }
    }

    // 2) CSRF en toda operacion que modifica datos (formulario: campo _csrf; fetch: cabecera X-CSRF-Token)
    if ($metodo === 'POST' && !Csrf::valido()) {
        $u = Auth::usuario();
        Bitacora::registrar('csrf_invalido', $u !== null ? (int) $u['id'] : null, $u['usuario'] ?? null, "ruta=$r");
        if ($esApi) {
            json_respuesta(['ok' => false, 'errores' => ['Solicitud no válida o sesión caducada. Recarga la página.']], 403);
        }
        if ($roles === null) {
            Sesion::flash('error', 'La página caducó. Inténtalo de nuevo.');
            redirigir('auth/login');
        }
        abortar(403, 'Solicitud no válida o sesión caducada. Recarga la página e inténtalo de nuevo.');
    }

    (new $clase())->$accion();
} catch (Throwable $e) {
    error_log('[Locall Sell] ' . $e::class . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if ($esApi) {
        json_respuesta(['ok' => false, 'errores' => ['Error del servidor. La operación no se confirmó; verifica antes de repetirla.']], 500);
    }
    try {
        abortar(500);
    } catch (Throwable) {
        http_response_code(500);
        echo 'Error del servidor.';
    }
}
