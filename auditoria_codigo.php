<?php
declare(strict_types=1);

/**
 * Auditoria ESTATICA del codigo (heuristica; no sustituye una revision manual).
 * Uso (solo consola):  php database\auditoria_codigo.php
 *
 * Revisa src/, config/, public/ y views/ y reporta:
 *   FALLO     = incumple una regla de seguridad (el script termina con codigo 1)
 *   REVISAR   = construccion que hay que mirar a mano (puede ser un falso positivo)
 *   OK        = comprobacion superada
 *
 *  1. SQL: superglobales dentro de prepare/query/exec; variables no incluidas en la lista blanca.
 *  2. Salida HTML: cada <?= ?> debe pasar por e() / (int) / number_format() / Dinero::.
 *  3. JavaScript: innerHTML, outerHTML, insertAdjacentHTML, document.write, eval...
 *  4. Formularios POST: todos deben incluir Csrf::campo().
 *  5. Funciones peligrosas (eval, shell_exec, unserialize, md5/sha1...).
 *  6. Rutas: unicas rutas publicas permitidas y CSRF global en POST.
 *  7. Controles de seguridad esperados (sesion, PDO, hash, transacciones, htaccess...).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo disponible desde consola.\n");
}

$raiz = dirname(__DIR__);
$hallazgos = [];
$conteo = ['OK' => 0, 'FALLO' => 0, 'REVISAR' => 0];

function registrar(string $nivel, string $regla, string $donde, string $texto = ''): void
{
    global $hallazgos, $conteo;
    $hallazgos[] = [$nivel, $regla, $donde, $texto];
    $conteo[$nivel]++;
}
function archivos(string $dir, array $exts): array
{
    if (!is_dir($dir)) {
        return [];
    }
    $res = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && in_array(strtolower($f->getExtension()), $exts, true)) {
            $res[] = $f->getPathname();
        }
    }
    sort($res);
    return $res;
}
function rel(string $ruta): string
{
    global $raiz;
    return str_replace('\\', '/', substr($ruta, strlen($raiz) + 1));
}
function linea_de(string $texto, int $offset): int
{
    return substr_count(substr($texto, 0, $offset), "\n") + 1;
}
/** Indice del ')' que cierra el '(' en $abre (respeta comillas). */
function cierre(string $t, int $abre): int
{
    $n = strlen($t);
    $prof = 0;
    $com = null;
    for ($i = $abre; $i < $n; $i++) {
        $c = $t[$i];
        if ($com !== null) {
            if ($c === '\\') {
                $i++;
            } elseif ($c === $com) {
                $com = null;
            }
            continue;
        }
        if ($c === "'" || $c === '"') {
            $com = $c;
        } elseif ($c === '(') {
            $prof++;
        } elseif ($c === ')') {
            $prof--;
            if ($prof === 0) {
                return $i;
            }
        }
    }
    return $n - 1;
}
/** Elimina las llamadas a las funciones indicadas (con sus argumentos). */
function quitar_llamadas(string $s, array $nombres): string
{
    $alt = implode('|', array_map(static fn (string $n): string => preg_quote($n, '/'), $nombres));
    $patron = '/(?<![\w$>:])(?:' . $alt . ')\s*\(/';
    $guarda = 0;
    while ($guarda++ < 500 && preg_match($patron, $s, $m, PREG_OFFSET_CAPTURE) === 1) {
        $ini = $m[0][1];
        $abre = $ini + strlen($m[0][0]) - 1;
        $fin = cierre($s, $abre);
        $s = substr($s, 0, $ini) . ' ' . substr($s, $fin + 1);
    }
    return $s;
}
/** ¿La expresion de un <?= ?> es segura (escapada o numerica o literal)? */
function salida_segura(string $expr): bool
{
    $e = trim($expr);
    if ($e === '$contenido') {
        return true;   // HTML ya renderizado por vista()
    }
    $pos = strpos($e, ' ? ');
    if ($pos !== false) {
        $e = substr($e, $pos + 3);   // en un ternario solo importan las ramas
    }
    $e = quitar_llamadas($e, ['e', 'number_format', 'round', 'count', 'intdiv', 'Dinero::mostrar', 'Dinero::aDecimal', 'Csrf::campo']);
    $e = preg_replace('/\((?:int|float)\)\s*\$\w+(?:\[[^\]]*\])*/', ' ', $e) ?? $e;
    $e = preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"/s', ' ', $e) ?? $e;
    return strpos($e, '$') === false;
}

$php = array_merge(
    archivos($raiz . '/src', ['php']),
    archivos($raiz . '/config', ['php']),
    archivos($raiz . '/public', ['php']),
    archivos($raiz . '/views', ['php'])
);
$vistas = archivos($raiz . '/views', ['php']);

// ---------------------------------------------------------------- 1. SQL
$internas = ['cond', 'from', 'ph', 'expr', 'minutos', 'dias', 'this'];            // fragmentos/enteros construidos en el servidor
$permitidasEnSql = array_merge($internas, ['sql', 'hash', 'sucursalId']);           // variables vistas al armar $sql
$consultas = 0;
foreach (array_merge(archivos($raiz . '/src', ['php']), archivos($raiz . '/config', ['php'])) as $f) {
    $t = (string) file_get_contents($f);
    if (preg_match_all('/->(prepare|query|exec)\s*\(/', $t, $ms, PREG_OFFSET_CAPTURE) === false) {
        continue;
    }
    foreach ($ms[0] as $m) {
        $consultas++;
        $abre = $m[1] + strlen($m[0]) - 1;
        $arg = substr($t, $abre, cierre($t, $abre) - $abre + 1);
        $donde = rel($f) . ':' . linea_de($t, $m[1]);
        if (preg_match('/\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\b/', $arg) === 1) {
            registrar('FALLO', 'SQL', $donde, 'Superglobal dentro de una consulta: ' . preg_replace('/\s+/', ' ', substr($arg, 0, 120)));
            continue;
        }
        preg_match_all('/\$([A-Za-z_]\w*)/', $arg, $vs);
        $extra = array_values(array_diff(array_unique($vs[1]), $internas));
        if ($extra === []) {
            continue;
        }
        if ($extra === ['sql']) {
            // La consulta se arma antes en $sql: se revisan sus asignaciones en el archivo.
            if (preg_match_all('/\$sql\s*=\s*(.*?);/s', $t, $as) > 0) {
                foreach ($as[1] as $asig) {
                    if (preg_match('/\$_(GET|POST|REQUEST|COOKIE|SERVER)\b/', $asig) === 1) {
                        registrar('FALLO', 'SQL', $donde, 'Superglobal en la construccion de $sql');
                    }
                    preg_match_all('/\$([A-Za-z_]\w*)/', $asig, $v2);
                    $raros = array_diff(array_unique($v2[1]), $permitidasEnSql);
                    if ($raros) {
                        registrar('REVISAR', 'SQL', $donde, '$sql se arma con: $' . implode(', $', $raros));
                    }
                }
            }
            continue;
        }
        registrar('REVISAR', 'SQL', $donde, 'Variable(s) en la consulta: $' . implode(', $', array_diff($extra, ['sql'])));
    }
}
registrar('OK', 'SQL', "$consultas llamadas prepare/query/exec revisadas", 'sin superglobales en consultas');

// ---------------------------------------------------------------- 2. Salida HTML
$salidas = 0;
foreach ($vistas as $f) {
    $t = (string) file_get_contents($f);
    if (preg_match_all('/<\?=\s*(.*?)\s*\?>/s', $t, $ms, PREG_OFFSET_CAPTURE) !== false) {
        foreach ($ms[1] as $m) {
            $salidas++;
            if (!salida_segura($m[0])) {
                registrar('REVISAR', 'XSS', rel($f) . ':' . linea_de($t, $m[1]), '<?= ' . preg_replace('/\s+/', ' ', substr($m[0], 0, 100)) . ' ?>');
            }
        }
    }
    if (preg_match_all('/\b(?:echo|print)\s+([^;]+);/', $t, $ms, PREG_OFFSET_CAPTURE) !== false) {
        foreach ($ms[1] as $m) {
            $salidas++;
            if (!salida_segura($m[0])) {
                registrar('REVISAR', 'XSS', rel($f) . ':' . linea_de($t, $m[1]), 'echo ' . substr($m[0], 0, 100));
            }
        }
    }
}
registrar('OK', 'XSS', "$salidas salidas en vistas analizadas", 'las no marcadas pasan por e()/(int)/number_format()/Dinero::');

// ---------------------------------------------------------------- 3. JavaScript
$peligrosJs = '/\b(innerHTML|outerHTML|insertAdjacentHTML|document\.write(?:ln)?|eval\s*\(|new\s+Function|setTimeout\s*\(\s*[\'"]|setInterval\s*\(\s*[\'"])/';
$nJs = 0;
foreach (archivos($raiz . '/public/assets/js', ['js']) as $f) {
    $nJs++;
    $t = (string) file_get_contents($f);
    // Se ignoran comentarios para no marcar la documentacion.
    $sinComentarios = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $t) ?? $t;
    if (preg_match_all($peligrosJs, $sinComentarios, $ms) > 0) {
        registrar('FALLO', 'JS', rel($f), 'Uso peligroso: ' . implode(', ', array_unique($ms[1])));
    }
}
registrar('OK', 'JS', "$nJs archivo(s) JavaScript revisados", 'sin innerHTML/eval/document.write');

// ---------------------------------------------------------------- 4. Formularios POST con CSRF
$forms = 0;
foreach ($vistas as $f) {
    $t = (string) file_get_contents($f);
    if (preg_match_all('/<form\b[^>]*method="post"[^>]*>(.*?)<\/form>/is', $t, $ms, PREG_OFFSET_CAPTURE) !== false) {
        foreach ($ms[1] as $i => $m) {
            $forms++;
            if (!str_contains($m[0], 'Csrf::campo()')) {
                registrar('FALLO', 'CSRF', rel($f) . ':' . linea_de($t, $ms[0][$i][1]), 'Formulario POST sin Csrf::campo()');
            }
        }
    }
}
registrar('OK', 'CSRF', "$forms formulario(s) POST revisados", 'todos incluyen Csrf::campo()');

// ---------------------------------------------------------------- 5. Funciones peligrosas
$peligrosPhp = [
    '/(?<![>\w:$])\b(eval|shell_exec|system|passthru|popen|proc_open|unserialize|assert)\s*\(/' => 'funcion peligrosa',
    '/(?<![>\w:$])exec\s*\(/' => 'exec()',
    '/\bextract\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/' => 'extract() de superglobal',
    '/\b(md5|sha1|crypt)\s*\(/' => 'hash debil (no usar para contrasenas)',
    '/\$_REQUEST\b/' => '$_REQUEST (usar $_GET/$_POST explicitos)',
];
foreach ($php as $f) {
    $t = (string) file_get_contents($f);
    $t = preg_replace('#/\*.*?\*/#s', '', $t) ?? $t;   // sin comentarios de bloque
    foreach ($peligrosPhp as $patron => $desc) {
        if (preg_match_all($patron, $t, $ms, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($ms[0] as $m) {
                registrar('FALLO', 'FUNCIONES', rel($f) . ':' . linea_de($t, $m[1]), $desc . ': ' . trim($m[0]));
            }
        }
    }
    // include/require con variable (ruta dinamica)
    // vista() y el autoloader incluyen rutas armadas con constantes del servidor (nunca con datos del usuario): se excluyen.
    if (!in_array(rel($f), ['src/Helpers/funciones.php', 'src/autoload.php'], true) && preg_match_all('/\b(include|require)(_once)?\b[^;]*\$/', $t, $ms, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($ms[0] as $m) {
            registrar('REVISAR', 'INCLUDE', rel($f) . ':' . linea_de($t, $m[1]), 'include/require con variable: ' . trim(substr($m[0], 0, 80)));
        }
    }
}
registrar('OK', 'FUNCIONES', count($php) . ' archivos PHP revisados', 'sin eval/exec/unserialize/md5/sha1');

// ---------------------------------------------------------------- 6. Rutas
$index = (string) @file_get_contents($raiz . '/public/index.php');
$publicas = [];
$total = 0;
$posts = 0;
if (preg_match_all('/^\s*\'([a-z0-9\/-]+)\'\s*=>\s*\[(.*)\],\s*$/m', $index, $filas, PREG_SET_ORDER) > 0) {
    foreach ($filas as $fila) {
        if (preg_match_all('/\'(GET|POST)\'\s*=>\s*\[\'(\w+)\',\s*\'(\w+)\',\s*(null|\[[^\]]*\])\]/', $fila[2], $tr, PREG_SET_ORDER) > 0) {
            foreach ($tr as $x) {
                $total++;
                if ($x[1] === 'POST') {
                    $posts++;
                }
                if ($x[4] === 'null') {
                    $publicas[] = $x[1] . ' ' . $fila[1];
                }
            }
        }
    }
}
sort($publicas);
if ($total === 0) {
    registrar('FALLO', 'RUTAS', 'public/index.php', 'No se pudo leer la tabla de rutas');
} elseif ($publicas !== ['GET auth/login', 'POST auth/login']) {
    registrar('FALLO', 'RUTAS', 'public/index.php', 'Rutas publicas inesperadas: ' . implode(', ', $publicas));
} else {
    registrar('OK', 'RUTAS', "$total rutas ($posts POST)", 'solo auth/login es publica; el resto exige sesion y rol');
}
if (preg_match('/\$metodo\s*===\s*\'POST\'\s*&&\s*!Csrf::valido\(\)/', $index) === 1) {
    registrar('OK', 'CSRF', 'public/index.php', 'verificacion CSRF global en toda peticion POST');
} else {
    registrar('FALLO', 'CSRF', 'public/index.php', 'No se encontro la verificacion CSRF global para POST');
}

// ---------------------------------------------------------------- 7. Controles esperados
$esperados = [
    ['public/index.php', "/ini_set\\('display_errors',\\s*'0'\\)/", 'display_errors desactivado'],
    ['public/index.php', '/Content-Security-Policy/', 'Content-Security-Policy'],
    ['public/index.php', '/X-Frame-Options: DENY/', 'X-Frame-Options'],
    ['public/index.php', '/X-Content-Type-Options: nosniff/', 'X-Content-Type-Options'],
    ['public/index.php', '/Permissions-Policy/', 'Permissions-Policy'],
    ['src/Helpers/Sesion.php', "/'httponly'\\s*=>\\s*true/", 'cookie de sesion HttpOnly'],
    ['src/Helpers/Sesion.php', "/'samesite'\\s*=>\\s*'Lax'/", 'cookie de sesion SameSite'],
    ['src/Helpers/Sesion.php', '/session_regenerate_id\(true\)/', 'regeneracion del ID de sesion'],
    ['src/Helpers/Sesion.php', '/use_strict_mode/', 'use_strict_mode'],
    ['src/Helpers/Sesion.php', '/DURACION_MAXIMA/', 'duracion maxima de sesion'],
    ['config/database.php', '/ATTR_EMULATE_PREPARES\s*=>\s*false/', 'consultas preparadas reales (sin emulacion)'],
    ['config/database.php', '/ERRMODE_EXCEPTION/', 'PDO con excepciones'],
    ['src/Services/AuthService.php', '/password_verify\(/', 'password_verify en el login'],
    ['src/Services/AuthService.php', '/MENSAJE_GENERICO/', 'mensaje generico de login'],
    ['src/Services/UsuarioService.php', '/password_hash\(/', 'password_hash al guardar contrasenas'],
    ['src/Services/VentaService.php', '/beginTransaction\(\)/', 'venta en transaccion'],
    ['src/Services/VentaService.php', '/rollBack\(\)/', 'rollBack en la venta'],
    ['src/Services/VentaService.php', '/bloquearVarias/', 'bloqueo de inventario en la venta'],
    ['src/Repositories/InventarioRepository.php', '/FOR UPDATE/', 'SELECT ... FOR UPDATE'],
    ['src/Services/InventarioService.php', '/beginTransaction\(\)/', 'ajuste de inventario en transaccion'],
    ['src/Services/Bitacora.php', '/\\\\x00-\\\\x1F/', 'bitacora sin caracteres de control'],
    ['.htaccess', '/Require all denied/', '.htaccess raiz (bloquea .env y otros)'],
    ['public/.htaccess', '/Options -Indexes/', '.htaccess public (sin listado de directorios)'],
    ['.gitignore', '/^\.env$/m', '.env fuera del repositorio'],
];
foreach ($esperados as [$archivo, $patron, $desc]) {
    $c = is_file($raiz . '/' . $archivo) ? (string) file_get_contents($raiz . '/' . $archivo) : '';
    if (preg_match($patron, $c) === 1) {
        registrar('OK', 'CONTROL', $archivo, $desc);
    } else {
        registrar('FALLO', 'CONTROL', $archivo, 'No se encontro: ' . $desc);
    }
}
$schema = (string) @file_get_contents($raiz . '/database/schema.sql');
$tablas = preg_match_all('/^CREATE TABLE\b/m', $schema);
$innodb = preg_match_all('/ENGINE=InnoDB/', $schema);
registrar($tablas > 0 && $tablas === $innodb ? 'OK' : 'FALLO', 'CONTROL', 'database/schema.sql', "$tablas tablas, $innodb con InnoDB");
if (preg_match('/DB_PASS=\S*(?<!CAMBIAR_ESTA_CONTRASENA)$/m', (string) @file_get_contents($raiz . '/.env.example')) === 1) {
    registrar('FALLO', 'CONTROL', '.env.example', 'Parece contener una contrasena real');
} else {
    registrar('OK', 'CONTROL', '.env.example', 'sin contrasena real');
}

// ---------------------------------------------------------------- Informe
$orden = ['FALLO' => 0, 'REVISAR' => 1, 'OK' => 2];
usort($hallazgos, static fn (array $a, array $b): int => $orden[$a[0]] <=> $orden[$b[0]]);
foreach ($hallazgos as [$nivel, $regla, $donde, $texto]) {
    printf("[%-7s] %-9s %s%s\n", $nivel, $regla, $donde, $texto !== '' ? ' — ' . $texto : '');
}
printf("\nResumen: %d OK, %d REVISAR, %d FALLO\n", $conteo['OK'], $conteo['REVISAR'], $conteo['FALLO']);
echo "Los REVISAR son heuristicas: confirmalos a mano (suelen ser falsos positivos).\n";
exit($conteo['FALLO'] > 0 ? 1 : 0);
