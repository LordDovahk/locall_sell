<?php
// Eventos relacionados con seguridad: se resaltan.
$sensibles = ['acceso_denegado', 'csrf_invalido', 'login_fallido', 'login_bloqueado',
              'login_cuenta_inactiva', 'login_sucursal_invalida', 'venta_fuera_de_ambito'];
?>
<div class="encabezado">
    <h1>Bitácora de eventos</h1>
</div>

<form class="filtros" method="get" action="index.php">
    <input type="hidden" name="r" value="bitacora/index">
    <div class="campo">
        <label for="tipo">Evento</label>
        <select id="tipo" name="tipo">
            <option value="">Todos</option>
            <?php foreach ($tipos as $t): ?>
                <option value="<?= e($t) ?>" <?= $tipo === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo">
        <label for="usuario">Usuario</label>
        <input type="search" id="usuario" name="usuario" value="<?= e($usuario) ?>" maxlength="50">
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
        <a class="btn btn-sec" href="<?= e(url('bitacora/index')) ?>">Limpiar</a>
    </div>
</form>

<p class="nota"><?= (int) $total ?> evento(s). Más recientes primero. Solo lectura.</p>
<div class="tabla-contenedor">
    <table class="tabla">
        <thead>
            <tr><th>Fecha</th><th>Evento</th><th>Usuario</th><th>IP</th><th>Detalle</th></tr>
        </thead>
        <tbody>
        <?php if (!$filas): ?>
            <tr><td colspan="5" class="nota">No hay eventos con esos criterios.</td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $f): ?>
            <tr>
                <td><?= e($f['fecha']) ?></td>
                <td><span class="insignia <?= in_array($f['tipo'], $sensibles, true) ? 'insignia-alerta' : 'insignia-off' ?>"><?= e($f['tipo']) ?></span></td>
                <td><?= e($f['usuario'] ?? '—') ?></td>
                <td><?= e($f['ip'] ?? '—') ?></td>
                <td><?= e($f['detalle'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($paginas > 1): ?>
    <?php $base = ['tipo' => $tipo, 'usuario' => $usuario, 'desde' => $desde, 'hasta' => $hasta]; ?>
    <nav class="paginacion" aria-label="Paginación">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-sec" href="<?= e(url('bitacora/index', $base + ['pagina' => $pagina - 1])) ?>">« Anterior</a>
        <?php endif; ?>
        <span>Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
        <?php if ($pagina < $paginas): ?>
            <a class="btn btn-sec" href="<?= e(url('bitacora/index', $base + ['pagina' => $pagina + 1])) ?>">Siguiente »</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
