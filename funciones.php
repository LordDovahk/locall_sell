<?php
declare(strict_types=1);

/** Escapa salida HTML (proteccion XSS). Usar SIEMPRE al imprimir datos. */
function e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL interna por ruta (r=modulo/accion). No depende de mod_rewrite. */
function url(string $ruta, array $params = []): string
{
    return 'index.php?' . http_build_query(['r' => $ruta] + $params);
}

function redirigir(string $ruta, array $params = []): never
{
    header('Location: ' . url($ruta, $params), true, 303);
    exit;
}

/**
 * IP del cliente. Se usa REMOTE_ADDR a proposito: las cabeceras X-Forwarded-For
 * las controla el cliente y permitirian evadir el limite de intentos.
 * Si algun dia hay un proxy inverso de confianza, se ajusta aqui.
 */
function ip_cliente(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** Entero positivo o null (valida ids recibidos del navegador). */
function entero_o_null(mixed $valor): ?int
{
    $r = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $r === false ? null : $r;
}

/** Renderiza una vista dentro de un layout. Los datos se exponen como variables. */
function vista(string $__vista, array $__datos = [], string $__layout = 'base'): void
{
    extract($__datos, EXTR_SKIP);
    ob_start();
    require RAIZ . '/views/' . $__vista . '.php';
    $contenido = (string) ob_get_clean();
    require RAIZ . '/views/layouts/' . $__layout . '.php';
}

function abortar(int $codigo, ?string $mensaje = null): never
{
    $titulos = [403 => 'Acceso denegado', 404 => 'Página no encontrada', 405 => 'Método no permitido', 500 => 'Error del servidor'];
    $porDefecto = [
        403 => 'No tienes permiso para acceder a este recurso.',
        404 => 'La página que buscas no existe.',
        405 => 'El método de la solicitud no está permitido.',
        500 => 'Ocurrió un error inesperado. Inténtalo de nuevo más tarde.',
    ];
    http_response_code($codigo);
    vista('errors/error', [
        'titulo'  => $titulos[$codigo] ?? 'Error',
        'codigo'  => $codigo,
        'mensaje' => $mensaje ?? ($porDefecto[$codigo] ?? 'Ocurrió un error.'),
    ]);
    exit;
}

/** Respuesta JSON y fin de la peticion (endpoints /api). */
function json_respuesta(array $datos, int $codigo = 200): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** 'YYYY-MM-DD' valido (fecha real del calendario) o null. */
function fecha_o_null(mixed $valor): ?string
{
    if (!is_string($valor) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) !== 1) {
        return null;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $valor : null;
}

/** ¿La peticion actual llego por HTTPS? (Apache/mod_ssl fija $_SERVER['HTTPS']; no se confia en cabeceras del cliente.) */
function conexion_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}
