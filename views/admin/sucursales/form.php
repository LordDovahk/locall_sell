<?php $editando = $modo === 'editar'; ?>
<h1><?= e($titulo) ?></h1>
<?php if ($errores): ?>
    <div class="alerta alerta-error" role="alert">
        <strong>Revisa los siguientes puntos:</strong>
        <ul><?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<form class="tarjeta formulario" method="post" action="<?= e(url($editando ? 'sucursales/actualizar' : 'sucursales/guardar')) ?>" autocomplete="off">
    <?= Csrf::campo() ?>
    <?php if ($editando): ?><input type="hidden" name="id" value="<?= e($datos['id']) ?>"><?php endif; ?>

    <div class="campo">
        <label for="codigo">Código (3 caracteres)</label>
        <input type="text" id="codigo" name="codigo" value="<?= e($datos['codigo']) ?>" maxlength="3"
               <?= $editando ? 'readonly' : 'required' ?>>
        <small><?= $editando ? 'El código no se puede cambiar: forma parte de los folios de venta.' : 'Se usa en el folio de las ventas (por ejemplo SUA). No podrá cambiarse después.' ?></small>
    </div>
    <div class="campo">
        <label for="nombre">Nombre</label>
        <input type="text" id="nombre" name="nombre" value="<?= e($datos['nombre']) ?>" maxlength="100" required>
    </div>
    <div class="campo">
        <label for="direccion">Dirección (opcional)</label>
        <input type="text" id="direccion" name="direccion" value="<?= e($datos['direccion']) ?>" maxlength="255">
    </div>
    <div class="acciones">
        <button type="submit" class="btn btn-primario">Guardar</button>
        <a class="btn btn-sec" href="<?= e(url('sucursales/index')) ?>">Cancelar</a>
    </div>
</form>
