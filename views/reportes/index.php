<h1>Reportes</h1>
<p class="sub"><?= $esAdmin ? 'Información consolidada de todas las sucursales.' : 'Información de tu sucursal.' ?></p>
<div class="rejilla">
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('reportes/ventas')) ?>">
        <h2>Ventas por periodo</h2>
        <p>Número de ventas, piezas, importe y ticket promedio, con desglose por día o mes.</p>
    </a>
    <?php if ($esAdmin): ?>
        <a class="tarjeta tarjeta-enlace" href="<?= e(url('reportes/comparacion')) ?>">
            <h2>Comparación entre sucursales</h2>
            <p>Ventas e importe por sucursal en un periodo, con su participación en el total.</p>
        </a>
    <?php endif; ?>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('reportes/stock')) ?>">
        <h2>Productos con stock bajo</h2>
        <p>Existencia menor o igual al mínimo, con los más críticos primero.</p>
    </a>
</div>
