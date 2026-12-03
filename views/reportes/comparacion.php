<div class="encabezado">
    <h1>Comparación entre sucursales</h1>
    <a class="btn btn-sec" href="<?= e(url('reportes/index')) ?>">« Reportes</a>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="reportes/comparacion">
    <div class="campo">
        <label for="desde">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= e($desde) ?>">
    </div>
    <div class="campo">
        <label for="hasta">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>">
    </div>
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Generar</button>
        <a class="btn btn-sec" href="<?= e(url('reportes/comparacion')) ?>">Últimos 30 días</a>
    </div>
</form>

<?php if ($errores): ?>
    <div class="alerta alerta-error" role="alert">
        <ul><?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php else: ?>
    <p class="nota">Periodo: del <strong><?= e($desde) ?></strong> al <strong><?= e($hasta) ?></strong> (ambos incluidos). Solo ventas completadas.<?= $ms !== null ? ' Consulta en ' . (int) $ms . ' ms.' : '' ?></p>
    <div class="tabla-contenedor">
        <table class="tabla">
            <thead>
                <tr>
                    <th>Sucursal</th><th class="num">Ventas</th><th class="num">Piezas</th>
                    <th class="num">Importe</th><th class="num">Ticket promedio</th><th>Participación</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$filas): ?>
                <tr><td colspan="6" class="nota">No hay sucursales con ventas o empleados asignados.</td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $f): ?>
                <?php $pct = $totales['importe_c'] > 0 ? 100 * $f['importe_c'] / $totales['importe_c'] : 0; ?>
                <tr>
                    <td><?= e($f['nombre']) ?> <span class="nota">(<?= e($f['codigo']) ?>)</span></td>
                    <td class="num"><?= number_format($f['ventas']) ?></td>
                    <td class="num"><?= number_format($f['piezas']) ?></td>
                    <td class="num"><?= e(Dinero::mostrar($f['importe_c'])) ?></td>
                    <td class="num"><?= e(Dinero::mostrar($f['ticket_c'])) ?></td>
                    <td class="celda-pct">
                        <progress class="barra-pct" max="100" value="<?= e(round($pct, 1)) ?>" aria-label="Participación de <?= e($f['nombre']) ?>"></progress>
                        <span><?= e(number_format($pct, 1)) ?>%</span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($filas): ?>
                <tfoot>
                    <tr>
                        <td><strong>Total</strong></td>
                        <td class="num"><strong><?= number_format($totales['ventas']) ?></strong></td>
                        <td class="num"><strong><?= number_format($totales['piezas']) ?></strong></td>
                        <td class="num"><strong><?= e(Dinero::mostrar($totales['importe_c'])) ?></strong></td>
                        <td class="num"><strong><?= e(Dinero::mostrar($totales['ticket_c'])) ?></strong></td>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
<?php endif; ?>
