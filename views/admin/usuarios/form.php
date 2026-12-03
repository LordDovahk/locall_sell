<?php $editando = $modo === 'editar'; ?>
<h1><?= e($titulo) ?></h1>
<?php if ($errores): ?>
    <div class="alerta alerta-error" role="alert">
        <strong>Revisa los siguientes puntos:</strong>
        <ul>
            <?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<form class="tarjeta formulario" method="post" action="<?= e(url($editando ? 'usuarios/actualizar' : 'usuarios/guardar')) ?>" autocomplete="off">
    <?= Csrf::campo() ?>
    <?php if ($editando): ?><input type="hidden" name="id" value="<?= e($datos['id']) ?>"><?php endif; ?>

    <div class="campo">
        <label for="usuario">Usuario</label>
        <input type="text" id="usuario" name="usuario" value="<?= e($datos['usuario']) ?>" maxlength="50"
               <?= $editando ? 'readonly' : 'required' ?> autocomplete="off">
        <small><?= $editando ? 'El nombre de usuario no se puede cambiar.' : 'De 3 a 50 caracteres: letras, números, punto, guion o guion bajo.' ?></small>
    </div>
    <div class="campo">
        <label for="nombre">Nombre completo</label>
        <input type="text" id="nombre" name="nombre" value="<?= e($datos['nombre']) ?>" maxlength="100" required>
    </div>
    <div class="campo">
        <label for="rol">Rol</label>
        <select id="rol" name="rol" <?= $esPropio ? 'disabled' : '' ?>>
            <option value="empleado" <?= $datos['rol'] === 'empleado' ? 'selected' : '' ?>>Empleado de sucursal</option>
            <option value="admin" <?= $datos['rol'] === 'admin' ? 'selected' : '' ?>>Administrador de matriz</option>
        </select>
        <?php if ($esPropio): ?>
            <input type="hidden" name="rol" value="<?= e($datos['rol']) ?>">
            <small>No puedes cambiar tu propio rol.</small>
        <?php endif; ?>
    </div>
    <div class="campo" id="campo-sucursal">
        <label for="sucursal_id">Sucursal</label>
        <select id="sucursal_id" name="sucursal_id">
            <option value="">— Selecciona —</option>
            <?php foreach ($sucursales as $s): ?>
                <option value="<?= e($s['id']) ?>" <?= (string) $datos['sucursal_id'] === (string) $s['id'] ? 'selected' : '' ?>>
                    <?= e($s['nombre']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <small>Obligatoria para empleados; los administradores no tienen sucursal.</small>
    </div>
    <div class="campo">
        <label for="password"><?= $editando ? 'Nueva contraseña (opcional)' : 'Contraseña' ?></label>
        <input type="password" id="password" name="password" maxlength="72" <?= $editando ? '' : 'required' ?> autocomplete="new-password">
        <small>Mínimo 8 caracteres, con al menos una letra y un número.<?= $editando ? ' Déjala vacía para conservar la actual.' : '' ?></small>
    </div>
    <div class="campo">
        <label for="password_confirmacion">Confirmar contraseña</label>
        <input type="password" id="password_confirmacion" name="password_confirmacion" maxlength="72" <?= $editando ? '' : 'required' ?> autocomplete="new-password">
    </div>
    <div class="acciones">
        <button type="submit" class="btn btn-primario">Guardar</button>
        <a class="btn btn-sec" href="<?= e(url('usuarios/index')) ?>">Cancelar</a>
    </div>
</form>
