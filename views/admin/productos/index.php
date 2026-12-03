<div class="encabezado">
    <h1>Productos</h1>
    <a class="btn btn-primario" href="<?= e(url('productos/crear')) ?>">Nuevo producto</a>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="productos/index">
    <div class="campo">
        <label for="q">Buscar por SKU o nombre</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="100">
    </div>
    <div class="campo">
        <label for="estado">Estado</label>
        <select id="estado" name="estado">
            <option value="" <?= $estado === '' ? 'selected' : '' ?>>Todos</option>
            <option value="activo" <?= $estado === 'activo' ? 'selected' : '' ?>>Activos</option>
            <option value="inactivo" <?= $estado === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
        </select>
    </div>
    <div class="campo acciones">
        <button type="submit" class="btn btn-primario">Filtrar</button>
        <a class="btn btn-sec" href="<?= e(url('productos/index')) ?>">Limpiar</a>
    </div>
</form>

<p class="nota"><?= (int) $total ?> producto(s) encontrado(s).</p>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr><th>SKU</th><th>Nombre</th><th class="num">Precio</th><th>Estado</th><th>Acciones</th></tr>
        </thead>
        <tbody>
        <?php if (!$productos): ?>
            <tr><td colspan="5" class="nota">No hay productos con esos criterios.</td></tr>
        <?php endif; ?>
        <?php foreach ($productos as $p): ?>
            <?php $activo = (int) $p['activo'] === 1; ?>
            <tr>
                <td><?= e($p['sku']) ?></td>
                <td><?= e($p['nombre']) ?></td>
                <td class="num">$<?= e(number_format((float) $p['precio'], 2)) ?></td>
                <td><span class="insignia <?= $activo ? 'insignia-ok' : 'insignia-off' ?>"><?= $activo ? 'Activo' : 'Inactivo' ?></span></td>
                <td class="acciones">
                    <a class="btn btn-sec" href="<?= e(url('productos/editar', ['id' => $p['id']])) ?>">Editar</a>
                    <form method="post" action="<?= e(url('productos/estado')) ?>"
                          <?= $activo ? 'data-confirm="' . e('¿Desactivar el producto ' . $p['sku'] . '? Dejará de poder venderse.') . '"' : '' ?>>
                        <?= Csrf::campo() ?>
                        <input type="hidden" name="id" value="<?= e($p['id']) ?>">
                        <input type="hidden" name="activo" value="<?= $activo ? '0' : '1' ?>">
                        <button type="submit" class="btn <?= $activo ? 'btn-peligro' : 'btn-primario' ?>"><?= $activo ? 'Desactivar' : 'Activar' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($paginas > 1): ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-sec" href="<?= e(url('productos/index', ['q' => $q, 'estado' => $estado, 'pagina' => $pagina - 1])) ?>">« Anterior</a>
        <?php endif; ?>
        <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
        <?php if ($pagina < $paginas): ?>
            <a class="btn btn-sec" href="<?= e(url('productos/index', ['q' => $q, 'estado' => $estado, 'pagina' => $pagina + 1])) ?>">Siguiente »</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
