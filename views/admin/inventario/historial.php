<div class="encabezado">
    <h1>Historial de ajustes</h1>
    <a class="btn btn-primario" href="<?= e(url('inventario/ajuste')) ?>">Nuevo ajuste</a>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="inventario/historial">
    <div class="campo">
        <label for="sucursal">Sucursal</label>
        <select id="sucursal" name="sucursal">
            <option value="">Todas</option>
            <?php foreach ($sucursales as $s): ?>
                <option value="<?= e($s['id']) ?>" <?= (int) $sucFiltro === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo">
        <label for="q">Producto (SKU o nombre)</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="100">
    </div>
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Filtrar</button>
        <a class="btn btn-sec" href="<?= e(url('inventario/historial')) ?>">Limpiar</a>
    </div>
</form>

<p class="nota"><?= (int) $total ?> ajuste(s) registrado(s).</p>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr>
                <th>Fecha</th><th>Sucursal</th><th>Producto</th><th class="num">Cantidad</th>
                <th class="num">Antes</th><th class="num">Después</th><th>Motivo</th><th>Responsable</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$filas): ?>
            <tr><td colspan="8" class="nota">No hay ajustes con esos criterios.</td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $a): ?>
            <?php $c = (int) $a['cantidad']; ?>
            <tr>
                <td><?= e($a['fecha']) ?></td>
                <td><?= e($a['sucursal']) ?></td>
                <td><?= e($a['sku']) ?> · <?= e($a['producto']) ?></td>
                <td class="num"><span class="<?= $c > 0 ? 'texto-ok' : 'texto-err' ?>"><?= $c > 0 ? '+' . (int) $c : (int) $c ?></span></td>
                <td class="num"><?= (int) $a['existencia_anterior'] ?></td>
                <td class="num"><?= (int) $a['existencia_nueva'] ?></td>
                <td><?= e($a['motivo']) ?></td>
                <td><?= e($a['responsable']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($paginas > 1): ?>
    <?php $base = ['sucursal' => $sucFiltro ?? '', 'q' => $q]; ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-sec" href="<?= e(url('inventario/historial', $base + ['pagina' => $pagina - 1])) ?>">« Anterior</a>
        <?php endif; ?>
        <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
        <?php if ($pagina < $paginas): ?>
            <a class="btn btn-sec" href="<?= e(url('inventario/historial', $base + ['pagina' => $pagina + 1])) ?>">Siguiente »</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
