<?php $editando = $modo === 'editar'; ?>
<h1><?= e($titulo) ?></h1>
<?php if ($errores): ?>
    <div class="alerta alerta-error" role="alert">
        <strong>Revisa los siguientes puntos:</strong>
        <ul><?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<form class="tarjeta formulario" method="post" action="<?= e(url($editando ? 'productos/actualizar' : 'productos/guardar')) ?>" autocomplete="off">
    <?= Csrf::campo() ?>
    <?php if ($editando): ?><input type="hidden" name="id" value="<?= e($datos['id']) ?>"><?php endif; ?>

    <div class="campo">
        <label for="sku">SKU</label>
        <input type="text" id="sku" name="sku" value="<?= e($datos['sku']) ?>" maxlength="40" required>
        <small>Único. De 2 a 40 caracteres: letras, números, punto, guion o guion bajo. Se guarda en mayúsculas.</small>
    </div>
    <div class="campo">
        <label for="nombre">Nombre</label>
        <input type="text" id="nombre" name="nombre" value="<?= e($datos['nombre']) ?>" maxlength="150" required>
    </div>
    <div class="campo">
        <label for="precio">Precio (MXN)</label>
        <input type="text" id="precio" name="precio" value="<?= e($datos['precio']) ?>" maxlength="12" inputmode="decimal" required>
        <small>Hasta 2 decimales, por ejemplo 45.90. Cambiar el precio no modifica ventas ya registradas.</small>
    </div>
    <div class="acciones">
        <button type="submit" class="btn btn-primario">Guardar</button>
        <a class="btn btn-sec" href="<?= e(url('productos/index')) ?>">Cancelar</a>
    </div>
</form>
