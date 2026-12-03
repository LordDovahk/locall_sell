<div class="encabezado">
    <h1>Ventas por periodo<?= $nombreSucursal !== null ? ' · ' . e($nombreSucursal) : '' ?></h1>
    <a class="btn btn-sec" href="<?= e(url('reportes/index')) ?>">« Reportes</a>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="reportes/ventas">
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
        <label for="desde">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= e($desde) ?>">
    </div>
    <div class="campo">
        <label for="hasta">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>">
    </div>
    <div class="campo">
        <label for="grupo">Agrupar por</label>
        <select id="grupo" name="grupo">
            <option value="dia" <?= $grupo === 'dia' ? 'selected' : '' ?>>Día</option>
            <option value="mes" <?= $grupo === 'mes' ? 'selected' : '' ?>>Mes</option>
        </select>
    </div>
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Generar</button>
        <a class="btn btn-sec" href="<?= e(url('reportes/ventas')) ?>">Últimos 30 días</a>
    </div>
</form>

<?php if ($errores): ?>
    <div class="alerta alerta-error" role="alert">
        <ul><?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php else: ?>
    <p class="nota">Periodo: del <strong><?= e($desde) ?></strong> al <strong><?= e($hasta) ?></strong> (ambos incluidos). Solo ventas completadas.<?= $ms !== null ? ' Consulta en ' . (int) $ms . ' ms.' : '' ?></p>

    <div class="kpis">
        <div class="kpi"><div class="etiqueta">Ventas</div><div class="valor"><?= number_format($resumen['ventas']) ?></div></div>
        <div class="kpi"><div class="etiqueta">Piezas vendidas</div><div class="valor"><?= number_format($resumen['piezas']) ?></div></div>
        <div class="kpi"><div class="etiqueta">Importe total</div><div class="valor"><?= e(Dinero::mostrar($resumen['importe_c'])) ?></div></div>
        <div class="kpi"><div class="etiqueta">Ticket promedio</div><div class="valor"><?= e(Dinero::mostrar($resumen['ticket_c'])) ?></div></div>
    </div>

    <div class="tabla-contenedor">
        <table class="tabla">
            <thead>
                <tr><th><?= $grupo === 'mes' ? 'Mes' : 'Día' ?></th><th class="num">Ventas</th><th class="num">Piezas</th><th class="num">Importe</th></tr>
            </thead>
            <tbody>
            <?php if (!$filas): ?>
                <tr><td colspan="4" class="nota">No hay ventas en este periodo.</td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $f): ?>
                <tr>
                    <td><?= e($f['periodo']) ?></td>
                    <td class="num"><?= number_format($f['ventas']) ?></td>
                    <td class="num"><?= number_format($f['piezas']) ?></td>
                    <td class="num"><?= e(Dinero::mostrar($f['importe_c'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($paginas > 1): ?>
        <?php $base = ['sucursal' => $sucFiltro ?? '', 'desde' => $desde, 'hasta' => $hasta, 'grupo' => $grupo]; ?>
        <nav class="paginacion" aria-label="Paginación">
            <?php if ($pagina > 1): ?>
                <a class="btn btn-sec" href="<?= e(url('reportes/ventas', $base + ['pagina' => $pagina - 1])) ?>">« Anterior</a>
            <?php endif; ?>
            <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
            <?php if ($pagina < $paginas): ?>
                <a class="btn btn-sec" href="<?= e(url('reportes/ventas', $base + ['pagina' => $pagina + 1])) ?>">Siguiente »</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
