<?php
/** @var string $contenido */
$usuarioActual = Auth::usuario();
$mensajes = Sesion::flashTodos();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($titulo ?? 'Locall Sell') . ' · Locall Sell') ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
    <script src="assets/js/app.js" defer></script>
    <?php foreach (($scripts ?? []) as $__s): ?>
        <script src="assets/js/<?= e($__s) ?>" defer></script>
    <?php endforeach; ?>
</head>
<body>
<?php if ($usuarioActual !== null && empty($sinMenu)): ?>
    <header class="barra">
        <a class="marca" href="<?= e(url('')) ?>">Locall Sell</a>
        <nav class="menu" aria-label="Principal">
            <a href="<?= e(url(Auth::inicioPara($usuarioActual))) ?>">Inicio</a>
            <a href="<?= e(url('inventario/index')) ?>">Inventario</a>
            <?php if ($usuarioActual['rol'] === 'empleado'): ?>
                <a href="<?= e(url('pos/index')) ?>">Punto de venta</a>
            <?php endif; ?>
            <a href="<?= e(url('ventas/index')) ?>">Ventas</a>
            <a href="<?= e(url('reportes/index')) ?>">Reportes</a>
            <?php if ($usuarioActual['rol'] === 'admin'): ?>
                <a href="<?= e(url('usuarios/index')) ?>">Usuarios</a>
                <a href="<?= e(url('sucursales/index')) ?>">Sucursales</a>
                <a href="<?= e(url('productos/index')) ?>">Productos</a>
                <a href="<?= e(url('inventario/ajuste')) ?>">Ajustes</a>
                <a href="<?= e(url('inventario/historial')) ?>">Historial</a>
                <a href="<?= e(url('bitacora/index')) ?>">Bitácora</a>
            <?php endif; ?>
        </nav>
        <div class="sesion">
            <span class="quien">
                <?= e($usuarioActual['nombre']) ?> ·
                <?= $usuarioActual['rol'] === 'admin' ? 'Matriz' : e($usuarioActual['sucursal_nombre']) ?>
            </span>
            <form method="post" action="<?= e(url('auth/logout')) ?>">
                <?= Csrf::campo() ?>
                <button type="submit" class="btn btn-sec">Cerrar sesión</button>
            </form>
        </div>
    </header>
<?php endif; ?>
<main class="contenedor">
    <?php foreach ($mensajes as $m): ?>
        <div class="alerta <?= $m['tipo'] === 'ok' ? 'alerta-ok' : 'alerta-error' ?>" role="<?= $m['tipo'] === 'ok' ? 'status' : 'alert' ?>">
            <?= e($m['mensaje']) ?>
        </div>
    <?php endforeach; ?>
    <?= $contenido ?>
</main>
</body>
</html>
