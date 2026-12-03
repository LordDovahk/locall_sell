<div class="encabezado">
    <h1>Usuarios</h1>
    <a class="btn btn-primario" href="<?= e(url('usuarios/crear')) ?>">Nuevo usuario</a>
</div>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr><th>Usuario</th><th>Nombre</th><th>Rol</th><th>Sucursal</th><th>Estado</th><th>Acciones</th></tr>
        </thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
            <tr>
                <td><?= e($u['usuario']) ?></td>
                <td><?= e($u['nombre']) ?></td>
                <td><?= $u['rol'] === 'admin' ? 'Administrador' : 'Empleado' ?></td>
                <td><?= e($u['sucursal_nombre'] ?? '—') ?></td>
                <td>
                    <span class="insignia <?= (int) $u['activo'] === 1 ? 'insignia-ok' : 'insignia-off' ?>">
                        <?= (int) $u['activo'] === 1 ? 'Activo' : 'Inactivo' ?>
                    </span>
                </td>
                <td class="acciones">
                    <a class="btn btn-sec" href="<?= e(url('usuarios/editar', ['id' => $u['id']])) ?>">Editar</a>
                    <?php if ((int) $u['id'] === $actorId): ?>
                        <span class="nota">(tu cuenta)</span>
                    <?php else: ?>
                        <?php $activo = (int) $u['activo'] === 1; ?>
                        <form method="post" action="<?= e(url('usuarios/estado')) ?>"
                              <?= $activo ? 'data-confirm="' . e('¿Desactivar a ' . $u['usuario'] . '? No podrá iniciar sesión.') . '"' : '' ?>>
                            <?= Csrf::campo() ?>
                            <input type="hidden" name="id" value="<?= e($u['id']) ?>">
                            <input type="hidden" name="activo" value="<?= $activo ? '0' : '1' ?>">
                            <button type="submit" class="btn <?= $activo ? 'btn-peligro' : 'btn-primario' ?>">
                                <?= $activo ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
