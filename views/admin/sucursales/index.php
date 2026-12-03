<div class="encabezado">
    <h1>Sucursales</h1>
    <a class="btn btn-primario" href="<?= e(url('sucursales/crear')) ?>">Nueva sucursal</a>
</div>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr><th>Código</th><th>Nombre</th><th>Dirección</th><th>Empleados activos</th><th>Estado</th><th>Acciones</th></tr>
        </thead>
        <tbody>
        <?php foreach ($sucursales as $s): ?>
            <?php $activa = $s['estado'] === 'activa'; $n = (int) $s['empleados_activos']; ?>
            <tr>
                <td><?= e($s['codigo']) ?></td>
                <td><?= e($s['nombre']) ?></td>
                <td><?= e($s['direccion'] ?? '—') ?></td>
                <td class="num"><?= (int) $n ?></td>
                <td>
                    <span class="insignia <?= $activa ? 'insignia-ok' : 'insignia-off' ?>"><?= $activa ? 'Activa' : 'Inactiva' ?></span>
                </td>
                <td class="acciones">
                    <a class="btn btn-sec" href="<?= e(url('sucursales/editar', ['id' => $s['id']])) ?>">Editar</a>
                    <?php
                    $aviso = '¿Desactivar la sucursal ' . $s['nombre'] . '?'
                        . ($n > 0 ? " Sus $n empleado(s) activo(s) no podrán iniciar sesión." : '');
                    ?>
                    <form method="post" action="<?= e(url('sucursales/estado')) ?>" <?= $activa ? 'data-confirm="' . e($aviso) . '"' : '' ?>>
                        <?= Csrf::campo() ?>
                        <input type="hidden" name="id" value="<?= e($s['id']) ?>">
                        <input type="hidden" name="activa" value="<?= $activa ? '0' : '1' ?>">
                        <button type="submit" class="btn <?= $activa ? 'btn-peligro' : 'btn-primario' ?>"><?= $activa ? 'Desactivar' : 'Activar' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
