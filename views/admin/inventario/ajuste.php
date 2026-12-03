<h1><?= e($titulo) ?></h1>
<?php if ($errores): ?>
    <div class="alerta alerta-error" role="alert">
        <strong>Revisa los siguientes puntos:</strong>
        <ul><?php foreach ($errores as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<form class="tarjeta formulario" method="post" action="<?= e(url('inventario/ajustar')) ?>" autocomplete="off"
      data-confirm="¿Registrar este ajuste de inventario? Quedará guardado en el historial.">
    <?= Csrf::campo() ?>
    <div class="campo">
        <label for="sucursal_id">Sucursal</label>
        <select id="sucursal_id" name="sucursal_id" required>
            <option value="">— Selecciona —</option>
            <?php foreach ($sucursales as $s): ?>
                <option value="<?= e($s['id']) ?>" <?= (string) $datos['sucursal_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo">
        <label for="sku">SKU del producto</label>
        <input type="text" id="sku" name="sku" value="<?= e($datos['sku']) ?>" maxlength="40" required>
        <small>Escribe el SKU exacto (no distingue mayúsculas). El producto debe estar activo.</small>
    </div>
    <div class="campo">
        <label for="tipo">Tipo de ajuste</label>
        <select id="tipo" name="tipo" required>
            <option value="entrada" <?= $datos['tipo'] === 'entrada' ? 'selected' : '' ?>>Entrada (suma existencia)</option>
            <option value="salida" <?= $datos['tipo'] === 'salida' ? 'selected' : '' ?>>Salida (resta existencia)</option>
        </select>
        <small>La primera entrada de un producto en una sucursal crea su registro de inventario.</small>
    </div>
    <div class="campo">
        <label for="cantidad">Cantidad</label>
        <input type="number" id="cantidad" name="cantidad" value="<?= e($datos['cantidad']) ?>" min="1" max="1000000" step="1" required>
    </div>
    <div class="campo">
        <label for="motivo">Motivo</label>
        <textarea id="motivo" name="motivo" rows="3" minlength="5" maxlength="255" required><?= e($datos['motivo']) ?></textarea>
        <small>Obligatorio (5 a 255 caracteres). Ejemplo: "Recepción de mercancía", "Merma por caducidad", "Conteo físico".</small>
    </div>
    <div class="acciones">
        <button type="submit" class="btn btn-primario">Registrar ajuste</button>
        <a class="btn btn-sec" href="<?= e(url('inventario/index')) ?>">Cancelar</a>
    </div>
</form>
