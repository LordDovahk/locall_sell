<div class="encabezado">
    <h1>Venta <?= e($venta['folio']) ?></h1>
    <a class="btn btn-sec" href="<?= e(url('ventas/index')) ?>">« Volver a ventas</a>
</div>

<div class="tarjeta">
    <dl class="datos">
        <dt>Folio</dt><dd><?= e($venta['folio']) ?></dd>
        <dt>Fecha</dt><dd><?= e($venta['fecha']) ?></dd>
        <dt>Sucursal</dt><dd><?= e($venta['sucursal']) ?></dd>
        <dt>Vendedor</dt><dd><?= e($venta['vendedor_nombre']) ?> (<?= e($venta['vendedor']) ?>)</dd>
        <dt>Estado</dt><dd><?= $venta['estado'] === 'completada' ? 'Completada' : 'Cancelada' ?></dd>
    </dl>
</div>

<div class="tabla-contenedor sep-arriba">
    <table class="tabla">
        <thead>
            <tr><th>SKU</th><th>Producto</th><th class="num">Cantidad</th><th class="num">Precio unitario</th><th class="num">Importe</th></tr>
        </thead>
        <tbody>
        <?php foreach ($detalles as $d): ?>
            <tr>
                <td><?= e($d['sku']) ?></td>
                <td><?= e($d['nombre']) ?></td>
                <td class="num"><?= (int) $d['cantidad'] ?></td>
                <td class="num">$<?= e(number_format((float) $d['precio_unitario'], 2)) ?></td>
                <td class="num">$<?= e(number_format((float) $d['importe'], 2)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="4" class="num">Subtotal</td><td class="num">$<?= e(number_format((float) $venta['subtotal'], 2)) ?></td></tr>
            <tr><td colspan="4" class="num">Descuento</td><td class="num">$<?= e(number_format((float) $venta['descuento'], 2)) ?></td></tr>
            <tr><td colspan="4" class="num"><strong>Total</strong></td><td class="num"><strong>$<?= e(number_format((float) $venta['total'], 2)) ?></strong></td></tr>
        </tfoot>
    </table>
</div>
