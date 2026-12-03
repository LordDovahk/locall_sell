<div class="encabezado">
    <h1>Inventario<?= $nombreSucursal !== null ? ' · ' . e($nombreSucursal) : '' ?></h1>
    <?php if ($esAdmin): ?>
        <a class="btn btn-primario" href="<?= e(url('inventario/ajuste')) ?>">Nuevo ajuste</a>
    <?php endif; ?>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="inventario/index">
    <?php if ($esAdmin): ?>
        <div class="campo">
            <label for="sucursal">Sucursal</label>
            <select id="sucursal" name="sucursal">
                <option value="">Todas</option>
                <?php foreach ($sucursales as $s): ?>
                    <option value="<?= e($s['id']) ?>" <?= (int) $sucFiltro === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="campo">
        <label for="q">Producto (SKU o nombre)</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="100">
    </div>
    <div class="campo">
        <label for="stock">Existencia</label>
        <select id="stock" name="stock">
            <option value="" <?= $stock === '' ? 'selected' : '' ?>>Todas</option>
            <option value="bajo" <?= $stock === 'bajo' ? 'selected' : '' ?>>Stock bajo (≤ mínimo)</option>
            <option value="agotado" <?= $stock === 'agotado' ? 'selected' : '' ?>>Agotados</option>
        </select>
    </div>
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Filtrar</button>
        <a class="btn btn-sec" href="<?= e(url('inventario/index')) ?>">Limpiar</a>
    </div>
</form>

<p class="nota"><?= (int) $total ?> registro(s) de inventario.</p>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr>
                <?php if ($esAdmin): ?><th>Sucursal</th><?php endif; ?>
                <th>SKU</th><th>Producto</th><th class="num">Existencia</th><th class="num">Mínimo</th><th>Estado</th>
                <?php if ($esAdmin): ?><th>Acciones</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (!$filas): ?>
            <tr><td colspan="<?= $esAdmin ? 7 : 5 ?>" class="nota">No hay registros de inventario con esos criterios.</td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $f): ?>
            <?php
            $ex = (int) $f['existencia'];
            $mn = (int) $f['stock_minimo'];
            if ($ex === 0) { $clase = 'insignia-agotado'; $texto = 'Agotado'; }
            elseif ($ex <= $mn) { $clase = 'insignia-alerta'; $texto = 'Stock bajo'; }
            else { $clase = 'insignia-ok'; $texto = 'Normal'; }
            ?>
            <tr>
                <?php if ($esAdmin): ?><td><?= e($f['sucursal']) ?></td><?php endif; ?>
                <td><?= e($f['sku']) ?></td>
                <td>
                    <?= e($f['nombre']) ?>
                    <?php if ((int) $f['activo'] !== 1): ?><span class="nota">(producto inactivo)</span><?php endif; ?>
                </td>
                <td class="num"><strong><?= (int) $ex ?></strong></td>
                <td class="num">
                    <?php if ($esAdmin): ?>
                        <form class="en-linea" method="post" action="<?= e(url('inventario/minimo')) ?>">
                            <?= Csrf::campo() ?>
                            <input type="hidden" name="sucursal_id" value="<?= e($f['sucursal_id']) ?>">
                            <input type="hidden" name="producto_id" value="<?= e($f['producto_id']) ?>">
                            <input type="hidden" name="f_sucursal" value="<?= e($sucFiltro ?? '') ?>">
                            <input type="hidden" name="f_q" value="<?= e($q) ?>">
                            <input type="hidden" name="f_stock" value="<?= e($stock) ?>">
                            <input type="hidden" name="f_pagina" value="<?= e($pagina) ?>">
                            <input class="entrada-min" type="number" name="minimo" min="0" max="1000000" step="1" value="<?= (int) $mn ?>"
                                   aria-label="Stock mínimo de <?= e($f['sku']) ?> en <?= e($f['sucursal']) ?>">
                            <button type="submit" class="btn btn-sec">Guardar</button>
                        </form>
                    <?php else: ?>
                        <?= (int) $mn ?>
                    <?php endif; ?>
                </td>
                <td><span class="insignia <?= e($clase) ?>"><?= e($texto) ?></span></td>
                <?php if ($esAdmin): ?>
                    <td class="acciones">
                        <a class="btn btn-sec" href="<?= e(url('inventario/ajuste', ['sucursal' => $f['sucursal_id'], 'sku' => $f['sku']])) ?>">Ajustar</a>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($paginas > 1): ?>
    <?php $base = ['sucursal' => $sucFiltro ?? '', 'q' => $q, 'stock' => $stock]; ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-sec" href="<?= e(url('inventario/index', $base + ['pagina' => $pagina - 1])) ?>">« Anterior</a>
        <?php endif; ?>
        <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
        <?php if ($pagina < $paginas): ?>
            <a class="btn btn-sec" href="<?= e(url('inventario/index', $base + ['pagina' => $pagina + 1])) ?>">Siguiente »</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
