<div class="encabezado">
    <h1>Productos con stock bajo<?= $nombreSucursal !== null ? ' · ' . e($nombreSucursal) : '' ?></h1>
    <a class="btn btn-sec" href="<?= e(url('reportes/index')) ?>">« Reportes</a>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="reportes/stock">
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
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Filtrar</button>
        <a class="btn btn-sec" href="<?= e(url('reportes/stock')) ?>">Limpiar</a>
    </div>
</form>

<p class="nota"><?= (int) $total ?> producto(s) con existencia menor o igual al mínimo (productos y sucursales activos). Consulta en <?= (int) $ms ?> ms.</p>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr>
                <?php if ($esAdmin): ?><th>Sucursal</th><?php endif; ?>
                <th>SKU</th><th>Producto</th><th class="num">Existencia</th><th class="num">Stock mínimo</th><th class="num">Faltante</th><th>Estado</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$filas): ?>
            <tr><td colspan="<?= $esAdmin ? 7 : 6 ?>" class="nota">No hay productos con stock bajo con esos criterios.</td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $f): ?>
            <?php $ex = (int) $f['existencia']; ?>
            <tr>
                <?php if ($esAdmin): ?><td><?= e($f['sucursal']) ?></td><?php endif; ?>
                <td><?= e($f['sku']) ?></td>
                <td><?= e($f['nombre']) ?></td>
                <td class="num"><strong><?= (int) $ex ?></strong></td>
                <td class="num"><?= (int) $f['stock_minimo'] ?></td>
                <td class="num"><?= (int) $f['faltante'] ?></td>
                <td><span class="insignia <?= $ex === 0 ? 'insignia-agotado' : 'insignia-alerta' ?>"><?= $ex === 0 ? 'Agotado' : 'Stock bajo' ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($paginas > 1): ?>
    <?php $base = ['sucursal' => $sucFiltro ?? '', 'q' => $q]; ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-sec" href="<?= e(url('reportes/stock', $base + ['pagina' => $pagina - 1])) ?>">« Anterior</a>
        <?php endif; ?>
        <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
        <?php if ($pagina < $paginas): ?>
            <a class="btn btn-sec" href="<?= e(url('reportes/stock', $base + ['pagina' => $pagina + 1])) ?>">Siguiente »</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
