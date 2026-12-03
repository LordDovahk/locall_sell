<?php
declare(strict_types=1);

/**
 * Pruebas de seguridad por HTTP contra el servidor en marcha (Apache debe estar encendido).
 * Uso (solo consola):
 *     php database\verificar_seguridad.php [URL_BASE]
 *     URL_BASE por defecto: http://localhost:8081/locall_sell/public/
 *
 * Usa las credenciales de PRUEBA del README (admin y empleadoA1) y los streams nativos de PHP
 * (no requiere la extension curl). Efectos: genera eventos en la bitacora y 6 intentos fallidos
 * del usuario ficticio "zz_prueba", que el script borra al terminar. NO crea ventas ni toca inventario.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo disponible desde consola.\n");
}
require_once __DIR__ . '/../src/autoload.php';

const ADMIN = ['admin', 'Admin#2026'];
const EMPLEADO = ['empleadoA1', 'EmpA#2026'];

$base = rtrim($argv[1] ?? 'http://localhost:8081/locall_sell/public/', '/') . '/';
$raizUrl = preg_replace('#public/$#', '', $base);

$resultados = [];
$fallos = 0;

function prueba(string $id, string $desc, bool $ok, string $detalle = ''): void
{
    global $resultados, $fallos;
    $resultados[] = [$ok ? 'PASS' : 'FAIL', $id, $desc, $detalle];
    if (!$ok) {
        $fallos++;
    }
}
function omitir(string $id, string $desc, string $motivo): void
{
    global $resultados;
    $resultados[] = ['SKIP', $id, $desc, $motivo];
}
function aviso(string $id, string $desc, string $detalle): void
{
    global $resultados;
    $resultados[] = ['WARN', $id, $desc, $detalle];
}

final class Cliente
{
    public array $cookies = [];

    public function __construct(private string $base)
    {
    }

    public function url(string $ruta, array $q = []): string
    {
        return $this->base . 'index.php?' . http_build_query(['r' => $ruta] + $q);
    }

    /** @return array{estado: int, cab: array<string, string[]>, cuerpo: string} */
    public function pedir(string $metodo, string $url, array $post = [], array $cabeceras = [], ?string $json = null): array
    {
        $h = ['Accept: text/html,application/json'];
        if ($this->cookies) {
            $pares = [];
            foreach ($this->cookies as $k => $v) {
                $pares[] = $k . '=' . $v;
            }
            $h[] = 'Cookie: ' . implode('; ', $pares);
        }
        $contenido = '';
        if ($json !== null) {
            $h[] = 'Content-Type: application/json';
            $contenido = $json;
        } elseif ($metodo === 'POST') {
            $h[] = 'Content-Type: application/x-www-form-urlencoded';
            $contenido = http_build_query($post);
        }
        foreach ($cabeceras as $c) {
            $h[] = $c;
        }
        $ctx = stream_context_create(['http' => [
            'method' => $metodo, 'header' => implode("\r\n", $h), 'content' => $contenido,
            'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'timeout' => 30,
        ]]);
        $cuerpo = @file_get_contents($url, false, $ctx);
        $crudas = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);

        $estado = 0;
        $cab = [];
        foreach ($crudas as $linea) {
            if (str_starts_with($linea, 'HTTP/')) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linea, $m) === 1) {
                    $estado = (int) $m[1];
                    $cab = [];
                }
                continue;
            }
            $p = strpos($linea, ':');
            if ($p !== false) {
                $cab[strtolower(trim(substr($linea, 0, $p)))][] = trim(substr($linea, $p + 1));
            }
        }
        foreach ($cab['set-cookie'] ?? [] as $sc) {
            if (preg_match('/^([^=;\s]+)=([^;]*)/', $sc, $m) === 1) {
                if ($m[2] === '' || strcasecmp($m[2], 'deleted') === 0) {
                    unset($this->cookies[$m[1]]);
                } else {
                    $this->cookies[$m[1]] = $m[2];
                }
            }
        }
        return ['estado' => $estado, 'cab' => $cab, 'cuerpo' => $cuerpo === false ? '' : $cuerpo];
    }

    public function get(string $ruta, array $q = []): array
    {
        return $this->pedir('GET', $this->url($ruta, $q));
    }

    public function post(string $ruta, array $datos = [], array $q = []): array
    {
        return $this->pedir('POST', $this->url($ruta, $q), $datos);
    }
}

function token_csrf(string $html): ?string
{
    return preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $html, $m) === 1 ? $m[1] : null;
}
function ubicacion(array $r): string
{
    // url() codifica la barra como %2F (r=auth%2Flogin): se decodifica antes de comparar.
    return urldecode($r['cab']['location'][0] ?? '');
}
function mensaje_alerta(string $html): string
{
    return preg_match('/class="alerta alerta-error" role="alert">\s*(.*?)\s*<\/div>/s', $html, $m) === 1 ? trim($m[1]) : '';
}
/** Abre sesion: GET login (cookie + token) y POST. @return array{0: Cliente, 1: array} */
function iniciar_sesion(string $base, string $usuario, string $clave): array
{
    $c = new Cliente($base);
    $pag = $c->get('auth/login');
    $resp = $c->post('auth/login', ['_csrf' => (string) token_csrf($pag['cuerpo']), 'usuario' => $usuario, 'password' => $clave]);
    return [$c, $resp];
}

if ((new Cliente($base))->get('auth/login')['estado'] !== 200) {
    exit("No se pudo conectar con $base (¿Apache encendido? ¿URL correcta?). Uso: php database\\verificar_seguridad.php [URL_BASE]\n");
}

$pdo = null;
try {
    $pdo = Database::conexion();
} catch (Throwable $e) {
    // Sin BD solo se omiten las pruebas que la necesitan.
}

// ------------------------------------------------------------------ Sin sesion
$anon = new Cliente($base);
$login = $anon->get('auth/login');
prueba('S-01', 'La pantalla de login carga y trae token CSRF', $login['estado'] === 200 && token_csrf($login['cuerpo']) !== null);

$protegidas = ['usuarios/index', 'sucursales/index', 'productos/index', 'inventario/index', 'inventario/historial',
    'pos/index', 'ventas/index', 'reportes/index', 'reportes/ventas', 'reportes/stock', 'reportes/comparacion',
    'panel/matriz', 'panel/sucursal', 'bitacora/index'];
$malas = [];
foreach ($protegidas as $ruta) {
    $r = (new Cliente($base))->get($ruta);
    if ($r['estado'] !== 303 || !str_contains(ubicacion($r), 'auth/login')) {
        $malas[] = "$ruta ({$r['estado']})";
    }
}
prueba('S-02', 'Sin sesion, todas las rutas protegidas redirigen al login', $malas === [], implode(', ', $malas));

$api1 = (new Cliente($base))->get('api/pos/buscar', ['q' => 'a']);
$api2 = (new Cliente($base))->get('api/pos/estado', ['token' => str_repeat('a', 32)]);
prueba('S-03', 'Sin sesion, las rutas API responden JSON 401 (no HTML)',
    $api1['estado'] === 401 && $api2['estado'] === 401 && str_contains($api1['cab']['content-type'][0] ?? '', 'json'));

$sinToken = (new Cliente($base));
$p = $sinToken->get('auth/login');
$r = $sinToken->post('auth/login', ['usuario' => 'admin', 'password' => ADMIN[1]]);   // sin _csrf
prueba('S-04', 'Login sin token CSRF es rechazado (no inicia sesion)', $r['estado'] === 303 && str_contains(ubicacion($r), 'auth/login'));

// Mensaje generico: usuario existente vs inexistente
[, $r1] = iniciar_sesion($base, 'admin', 'incorrecta-1');
[, $r2] = iniciar_sesion($base, 'zz_prueba', 'incorrecta-1');
$m1 = mensaje_alerta($r1['cuerpo']);
$m2 = mensaje_alerta($r2['cuerpo']);
prueba('S-05', 'Credenciales incorrectas: mismo mensaje generico para usuario existente e inexistente',
    $m1 !== '' && $m1 === $m2 && str_contains($m1, 'incorrectos'), "«{$m1}» / «{$m2}»");

// Bloqueo por intentos (usuario ficticio, nueva sesion)
$c6 = new Cliente($base);
$pag = $c6->get('auth/login');
$tok = (string) token_csrf($pag['cuerpo']);
$bloqueoEn = 0;
for ($i = 1; $i <= 9; $i++) {
    $r = $c6->post('auth/login', ['_csrf' => $tok, 'usuario' => 'zz_prueba', 'password' => 'mala-' . $i]);
    if (str_contains($r['cuerpo'], 'Demasiados intentos')) {
        $bloqueoEn = $i;
        break;
    }
}
prueba('S-06', 'Limite de intentos: tras 5 fallos acumulados del mismo usuario e IP se bloquea (el intento de S-05 ya cuenta)',
    $bloqueoEn >= 5 && $bloqueoEn <= 6, "bloqueo en el intento $bloqueoEn");

// ------------------------------------------------------------------ Cabeceras y archivos
$h = $login['cab'];
$faltan = [];
foreach (['x-frame-options', 'x-content-type-options', 'content-security-policy', 'referrer-policy', 'cache-control', 'permissions-policy', 'cross-origin-opener-policy'] as $n) {
    if (!isset($h[$n])) {
        $faltan[] = $n;
    }
}
prueba('S-07', 'Cabeceras de seguridad presentes en la pantalla de login', $faltan === [], 'faltan: ' . implode(', ', $faltan));
prueba('S-08', 'CSP restrictiva (default-src self, sin unsafe-inline)',
    isset($h['content-security-policy']) && str_contains($h['content-security-policy'][0], "default-src 'self'")
    && !str_contains($h['content-security-policy'][0], 'unsafe-inline'));
$sc = implode(' | ', $login['cab']['set-cookie'] ?? []);
prueba('S-09', 'Cookie de sesion con HttpOnly y SameSite', stripos($sc, 'httponly') !== false && stripos($sc, 'samesite=lax') !== false, $sc);
if (isset($h['x-powered-by'])) {
    aviso('S-10', 'El servidor expone X-Powered-By', $h['x-powered-by'][0] . ' (en php.ini: expose_php = Off)');
}
if (isset($h['server']) && preg_match('#/\d#', $h['server'][0]) === 1) {
    aviso('S-11', 'La cabecera Server revela version', $h['server'][0] . ' (Apache: ServerTokens Prod)');
}

$sensibles = ['.env', '.env.example', 'config/database.php', 'src/Services/AuthService.php', 'database/schema.sql',
    'database/seed_usuarios.php', 'README.md', 'docs/pruebas.md', 'views/layouts/base.php', '.gitignore'];
$expuestos = [];
foreach ($sensibles as $s) {
    $r = (new Cliente($base))->pedir('GET', $raizUrl . $s);
    if ($r['estado'] === 200) {
        $expuestos[] = $s;
    }
}
prueba('S-12', 'Archivos internos y de configuracion NO accesibles por HTTP (.env, config, src, database...)',
    $expuestos === [], 'accesibles: ' . implode(', ', $expuestos));
$r = (new Cliente($base))->pedir('GET', $base . 'assets/');
prueba('S-13', 'Sin listado de directorios en public/assets/', !($r['estado'] === 200 && stripos($r['cuerpo'], 'Index of') !== false));
$r = (new Cliente($base))->get('no/existe');
$r2 = (new Cliente($base))->get('../../etc/passwd');
prueba('S-14', 'Rutas inexistentes o con traversal responden 404', $r['estado'] === 404 && $r2['estado'] === 404);

// ------------------------------------------------------------------ Administrador
[$adm, $rl] = iniciar_sesion($base, ADMIN[0], ADMIN[1]);
$cookieAntes = (new Cliente($base));
$pg = $cookieAntes->get('auth/login');
$idAntes = $cookieAntes->cookies['LOCALLSELLSID'] ?? '';
$tokAntes = (string) token_csrf($pg['cuerpo']);
$rl = $cookieAntes->post('auth/login', ['_csrf' => $tokAntes, 'usuario' => ADMIN[0], 'password' => ADMIN[1]]);
$idDespues = $cookieAntes->cookies['LOCALLSELLSID'] ?? '';
$adm = $cookieAntes;
prueba('S-15', 'Login correcto del admin redirige al panel Matriz', $rl['estado'] === 303 && str_contains(ubicacion($rl), 'panel/matriz'));
prueba('S-16', 'El ID de sesion cambia al autenticar (anti fijacion de sesion)', $idAntes !== '' && $idDespues !== '' && $idAntes !== $idDespues);

$paginasAdmin = ['usuarios/index', 'sucursales/index', 'productos/index', 'inventario/index', 'inventario/historial', 'ventas/index',
    'reportes/index', 'reportes/ventas', 'reportes/comparacion', 'reportes/stock', 'bitacora/index', 'panel/matriz'];
$malas = [];
foreach ($paginasAdmin as $ruta) {
    $r = $adm->get($ruta);
    if ($r['estado'] !== 200) {
        $malas[] = "$ruta ({$r['estado']})";
    }
}
prueba('S-17', 'El admin accede a todas sus pantallas', $malas === [], implode(', ', $malas));
prueba('S-18', 'El admin NO puede usar el punto de venta (ruta de empleado)', $adm->get('pos/index')['estado'] === 403);

$panel = $adm->get('panel/matriz');
$tokAdm = (string) token_csrf($panel['cuerpo']);
$adminId = $pdo !== null ? (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'admin'")->fetchColumn() : 0;
prueba('S-19', 'POST de admin sin token CSRF -> 403', $adm->post('usuarios/estado', ['id' => max(1, $adminId), 'activo' => 0])['estado'] === 403);
prueba('S-20', 'POST de admin con token CSRF falso -> 403',
    $adm->post('usuarios/estado', ['_csrf' => str_repeat('a', 64), 'id' => max(1, $adminId), 'activo' => 0])['estado'] === 403);
if ($adminId > 0) {
    prueba('S-21', 'El admin no puede desactivarse a si mismo (regla de negocio, con CSRF valido)', (function () use ($adm, $tokAdm, $adminId): bool {
        $r = $adm->post('usuarios/estado', ['_csrf' => $tokAdm, 'id' => $adminId, 'activo' => 0]);
        // Debe redirigir con mensaje de error y la cuenta debe seguir pudiendo entrar a pantallas de admin.
        return $r['estado'] === 303 && $adm->get('usuarios/index')['estado'] === 200;
    })());
} else {
    omitir('S-21', 'El admin no puede desactivarse a si mismo', 'Sin conexion a la BD para localizar el id del admin');
}

// Parametros hostiles (sin errores SQL, sin rutas internas, sin XSS reflejado)
$hostiles = [
    ['productos/index', ['q' => "<script>alert(1)</script>", 'estado' => "x'", 'pagina' => '-5']],
    ['inventario/index', ['sucursal' => "1' OR '1'='1", 'stock' => "x'", 'q' => "%'\"\\", 'pagina' => '99999999999999999999']],
    ['ventas/index', ['desde' => "' OR 1=1 --", 'hasta' => '2026-13-45', 'q' => '%_', 'sucursal' => '1 OR 1=1']],
    ['reportes/ventas', ['desde' => "' OR 1=1 --", 'hasta' => '9999-99-99', 'grupo' => "x';DROP TABLE ventas;--", 'sucursal' => '999999999999999999999']],
    ['reportes/comparacion', ['desde' => '2026-02-30', 'hasta' => '2026-01-01']],
    ['reportes/stock', ['q' => "<img src=x onerror=alert(1)>", 'sucursal' => '-1']],
    ['bitacora/index', ['tipo' => "' OR 1=1 --", 'usuario' => '%', 'desde' => 'abc', 'hasta' => '2026-99-99']],
    ['usuarios/editar', ['id' => "1 OR 1=1"]],
    ['usuarios/editar', ['id' => '99999999999999999999']],
    ['sucursales/editar', ['id' => '-1']],
    ['productos/editar', ['id' => 'abc']],
    ['ventas/ver', ['id' => '0']],
];
$problemas = [];
foreach ($hostiles as [$ruta, $q]) {
    $r = $adm->get($ruta, $q);
    $fuga = preg_match('/SQLSTATE|PDOException|Fatal error|Stack trace|Warning:|Notice:|Deprecated:|on line \d+|[A-Za-z]:\\\\|\/home\/|\/var\/www/i', $r['cuerpo']) === 1;
    $xss = str_contains($r['cuerpo'], '<script>alert(1)</script>') || str_contains($r['cuerpo'], '<img src=x onerror');
    if ($r['estado'] >= 500 || $fuga || $xss) {
        $problemas[] = $ruta . ' [' . $r['estado'] . ($fuga ? ' fuga' : '') . ($xss ? ' xss' : '') . ']';
    }
}
prueba('S-22', 'Parametros hostiles (SQLi/XSS/valores raros): sin errores 5xx, sin fugas de SQL/rutas y sin XSS reflejado',
    $problemas === [], implode('; ', $problemas));

// Logout e invalidacion de sesion en el servidor
$idLogout = $adm->cookies['LOCALLSELLSID'] ?? '';
$rl = $adm->post('auth/logout', ['_csrf' => $tokAdm]);
prueba('S-23', 'Logout redirige al login', $rl['estado'] === 303 && str_contains(ubicacion($rl), 'auth/login'));
$viejo = new Cliente($base);
$viejo->cookies['LOCALLSELLSID'] = $idLogout;
$r = $viejo->get('usuarios/index');
prueba('S-24', 'La cookie de una sesion cerrada ya NO sirve (sesion invalidada en el servidor)', $r['estado'] === 303 && str_contains(ubicacion($r), 'auth/login'));
prueba('S-25', 'Logout por GET no esta permitido (405)', (new Cliente($base))->get('auth/logout')['estado'] === 405);

// ------------------------------------------------------------------ Empleado
[$emp, $rl] = iniciar_sesion($base, EMPLEADO[0], EMPLEADO[1]);
prueba('S-26', 'Login del empleado redirige al panel de su sucursal', $rl['estado'] === 303 && str_contains(ubicacion($rl), 'panel/sucursal'));

$prohibidas = ['usuarios/index', 'usuarios/crear', 'sucursales/index', 'productos/index', 'inventario/ajuste', 'inventario/historial',
    'reportes/comparacion', 'bitacora/index', 'panel/matriz'];
$malas = [];
foreach ($prohibidas as $ruta) {
    $r = $emp->get($ruta);
    if ($r['estado'] !== 403) {
        $malas[] = "$ruta ({$r['estado']})";
    }
}
prueba('S-27', 'El empleado recibe 403 en TODAS las URLs de administrador escritas a mano', $malas === [], implode(', ', $malas));

$panelE = $emp->get('panel/sucursal');
$tokEmp = (string) token_csrf($panelE['cuerpo']);
$r = $emp->post('inventario/ajustar', ['_csrf' => $tokEmp, 'sucursal_id' => 2, 'sku' => 'ARR-001', 'tipo' => 'entrada', 'cantidad' => 5, 'motivo' => 'prueba de seguridad']);
prueba('S-28', 'El empleado no puede enviar ajustes de inventario (POST de admin con CSRF valido -> 403)', $r['estado'] === 403);

// Ambito de sucursal
$sA = $sB = null;
$idB = null;
$idVentaB = null;
if ($pdo !== null) {
    $st = $pdo->query("SELECT id, codigo, nombre FROM sucursales WHERE codigo IN ('SUA','SUB')");
    foreach ($st->fetchAll() as $f) {
        if ($f['codigo'] === 'SUA') {
            $sA = $f;
        } else {
            $sB = $f;
        }
    }
    if ($sB !== null) {
        $idVentaB = $pdo->query('SELECT id FROM ventas WHERE sucursal_id = ' . (int) $sB['id'] . ' ORDER BY id LIMIT 1')->fetchColumn() ?: null;
    }
}
if ($sA !== null && $sB !== null) {
    foreach (['inventario/index', 'ventas/index', 'reportes/ventas', 'reportes/stock'] as $ruta) {
        $r = $emp->get($ruta, ['sucursal' => $sB['id']]);
        $ok = $r['estado'] === 200 && str_contains($r['cuerpo'], (string) $sA['nombre']) && !str_contains($r['cuerpo'], (string) $sB['nombre']);
        prueba('S-29', "Ambito de sucursal en $ruta: con ?sucursal=B el empleado de A sigue viendo SOLO A", $ok, "estado {$r['estado']}");
    }
    if ($idVentaB !== null) {
        $r = $emp->get('ventas/ver', ['id' => $idVentaB]);
        prueba('S-30', 'El empleado de A no puede abrir el detalle de una venta de B (404)', $r['estado'] === 404);
    } else {
        omitir('S-30', 'Detalle de venta de otra sucursal', 'No hay ventas de la Sucursal B; registra una venta o corre seed_ventas_demo.php');
    }
} else {
    omitir('S-29', 'Ambito de sucursal', 'No se pudo leer SUA/SUB de la base de datos');
}

// API del POS
$r = $emp->pedir('POST', $emp->url('api/pos/confirmar'), [], [], '{"token":"' . str_repeat('a', 32) . '","items":[]}');
prueba('S-31', 'API de venta sin cabecera X-CSRF-Token -> 403 JSON', $r['estado'] === 403 && str_contains($r['cab']['content-type'][0] ?? '', 'json'));
$r = $emp->pedir('POST', $emp->url('api/pos/confirmar'), [], ['X-CSRF-Token: ' . $tokEmp], '{"token":"' . str_repeat('a', 32) . '","items":[],"total":1,"folio":"X"}');
prueba('S-32', 'API de venta con carrito vacio -> 422 (sin crear venta)', $r['estado'] === 422);
$r = $emp->pedir('POST', $emp->url('api/pos/confirmar'), [], ['X-CSRF-Token: ' . $tokEmp], '{"token":"\' OR 1=1 --","items":[{"producto_id":"1 OR 1=1","cantidad":-1,"precio":"x"}]}');
prueba('S-33', 'API de venta con datos hostiles -> 422 sin errores SQL', $r['estado'] === 422 && !preg_match('/SQLSTATE|Stack trace/i', $r['cuerpo']));
$r = $emp->get('api/pos/buscar', ['q' => "' OR 1=1 --"]);
prueba('S-34', 'Busqueda del POS con SQLi devuelve JSON valido sin errores', $r['estado'] === 200 && is_array(json_decode($r['cuerpo'], true)));

// ------------------------------------------------------------------ Limpieza
if ($pdo !== null) {
    try {
        $pdo->exec("DELETE FROM intentos_login WHERE usuario = 'zz_prueba'");
    } catch (Throwable $e) {
        aviso('LIMPIEZA', 'No se pudieron borrar los intentos de zz_prueba', $e->getMessage());
    }
} else {
    aviso('LIMPIEZA', 'Sin conexion a BD', 'Borra a mano: DELETE FROM intentos_login WHERE usuario = \'zz_prueba\';');
}

foreach ($resultados as [$estado, $id, $desc, $detalle]) {
    printf("[%s] %-6s %s%s\n", $estado, $id, $desc, ($detalle !== '' && $estado !== 'PASS') ? "\n         → $detalle" : '');
}
$n = array_count_values(array_column($resultados, 0));
printf("\nResumen: %d PASS, %d FAIL, %d SKIP, %d WARN\n", $n['PASS'] ?? 0, $n['FAIL'] ?? 0, $n['SKIP'] ?? 0, $n['WARN'] ?? 0);
echo $fallos === 0 ? "TODAS LAS VERIFICACIONES PASARON\n" : "$fallos VERIFICACION(ES) FALLARON\n";
exit($fallos === 0 ? 0 : 1);
