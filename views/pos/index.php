<h1>Punto de venta · <?= e($sucursal) ?></h1>
<section id="pos" class="pos"
         data-csrf="<?= e(Csrf::token()) ?>"
         data-url-buscar="<?= e(url('api/pos/buscar')) ?>"
         data-url-confirmar="<?= e(url('api/pos/confirmar')) ?>"
         data-url-estado="<?= e(url('api/pos/estado')) ?>">
    <div class="pos-grid">
        <div class="tarjeta">
            <h2>Buscar producto</h2>
            <div class="campo">
                <label for="pos-q">SKU o nombre</label>
                <input type="search" id="pos-q" maxlength="100" autocomplete="off" autofocus>
                <small>Escribe y elige el producto. Con el SKU exacto, pulsa Enter para agregarlo. Solo aparecen productos con inventario en tu sucursal.</small>
            </div>
            <ul id="pos-resultados" class="pos-resultados" aria-live="polite"></ul>
        </div>

        <div class="tarjeta">
            <h2>Carrito</h2>
            <div class="tabla-contenedor">
                <table class="tabla">
                    <thead>
                        <tr><th>SKU</th><th>Producto</th><th class="num">Precio</th><th class="num">Cantidad</th><th class="num">Importe</th><th><span class="solo-lector">Quitar</span></th></tr>
                    </thead>
                    <tbody id="pos-carrito"></tbody>
                </table>
            </div>
            <p class="pos-total">Total: <strong id="pos-total">$0.00</strong></p>
            <p class="nota">El total definitivo lo calcula el servidor al confirmar.</p>

            <div id="pos-estado" class="alerta" role="status" aria-live="polite" hidden></div>

            <div class="acciones">
                <button type="button" id="pos-confirmar" class="btn btn-primario" disabled>Confirmar venta</button>
                <button type="button" id="pos-verificar" class="btn btn-sec" hidden>Verificar estado</button>
                <button type="button" id="pos-vaciar" class="btn btn-sec" disabled>Vaciar carrito</button>
            </div>
        </div>
    </div>
</section>
