<h1>Panel de sucursal</h1>
<p class="sub">Sucursal: <strong><?= e($sucursal) ?></strong></p>
<div class="rejilla">
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('pos/index')) ?>">
        <h2>Punto de venta</h2>
        <p>Registra ventas con uno o varios productos.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('inventario/index')) ?>">
        <h2>Inventario</h2>
        <p>Consulta las existencias de tu sucursal.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('ventas/index')) ?>">
        <h2>Ventas</h2>
        <p>Consulta las ventas de tu sucursal y su detalle.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('reportes/index')) ?>">
        <h2>Reportes</h2>
        <p>Ventas de tu sucursal por periodo y productos con stock bajo.</p>
    </a>
</div>
