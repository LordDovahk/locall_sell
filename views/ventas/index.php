<div class="encabezado">
    <h1>Ventas<?= $nombreSucursal !== null ? ' · ' . e($nombreSucursal) : '' ?></h1>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="ventas/index">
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
        <label for="q">Folio</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="40">
    </div>
    <div class="campo">
        <label for="desde">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= e($desde) ?>">
    </div>
    <div class="campo">
        <label for="hasta">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>">
    </div>
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Filtrar</button>
        <a class="btn btn-sec" href="<?= e(url('ventas/index')) ?>">Limpiar</a>
    </div>
</form>

<p class="nota"><?= (int) $total ?> venta(s) · Importe total: <strong>$<?= e(number_format((float) $suma, 2)) ?></strong></p>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr>
                <th>Folio</th><th>Fecha</th>
                <?php if ($esAdmin): ?><th>Sucursal</th><?php endif; ?>
                <th>Vendedor</th><th class="num">Piezas</th><th class="num">Total</th><th>Estado</th><th>Detalle</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$filas): ?>
            <tr><td colspan="<?= $esAdmin ? 8 : 7 ?>" class="nota">No hay ventas con esos criterios.</td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $v): ?>
            <tr>
                <td><?= e($v['folio']) ?></td>
                <td><?= e($v['fecha']) ?></td>
                <?php if ($esAdmin): ?><td><?= e($v['sucursal']) ?></td><?php endif; ?>
                <td><?= e($v['vendedor']) ?></td>
                <td class="num"><?= (int) $v['piezas'] ?></td>
                <td class="num">$<?= e(number_format((float) $v['total'], 2)) ?></td>
                <td><span class="insignia <?= $v['estado'] === 'completada' ? 'insignia-ok' : 'insignia-off' ?>"><?= $v['estado'] === 'completada' ? 'Completada' : 'Cancelada' ?></span></td>
                <td><a class="btn btn-sec" href="<?= e(url('ventas/ver', ['id' => $v['id']])) ?>">Ver</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($paginas > 1): ?>
    <?php $base = ['sucursal' => $sucFiltro ?? '', 'q' => $q, 'desde' => $desde, 'hasta' => $hasta]; ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-sec" href="<?= e(url('ventas/index', $base + ['pagina' => $pagina - 1])) ?>">« Anterior</a>
        <?php endif; ?>
        <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
        <?php if ($pagina < $paginas): ?>
            <a class="btn btn-sec" href="<?= e(url('ventas/index', $base + ['pagina' => $pagina + 1])) ?>">Siguiente »</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
