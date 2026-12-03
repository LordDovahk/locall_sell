<h1>Panel Matriz</h1>
<p class="sub">Administración centralizada de Locall Sell.</p>
<div class="rejilla">
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('usuarios/index')) ?>">
        <h2>Usuarios</h2>
        <p>Crear, editar y activar o desactivar cuentas.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('sucursales/index')) ?>">
        <h2>Sucursales</h2>
        <p>Administrar la matriz y las sucursales remotas.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('productos/index')) ?>">
        <h2>Productos</h2>
        <p>Catálogo central: SKU, nombre y precio.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('inventario/index')) ?>">
        <h2>Inventario</h2>
        <p>Existencias por sucursal, con filtros y stock mínimo.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('inventario/ajuste')) ?>">
        <h2>Ajustes</h2>
        <p>Entradas y salidas de inventario con motivo.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('inventario/historial')) ?>">
        <h2>Historial de ajustes</h2>
        <p>Quién ajustó qué, cuándo y por qué.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('ventas/index')) ?>">
        <h2>Ventas</h2>
        <p>Ventas de todas las sucursales, con filtros y detalle.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('reportes/index')) ?>">
        <h2>Reportes</h2>
        <p>Ventas por periodo, comparación entre sucursales y stock bajo.</p>
    </a>
    <a class="tarjeta tarjeta-enlace" href="<?= e(url('bitacora/index')) ?>">
        <h2>Bitácora</h2>
        <p>Accesos, denegaciones, ajustes y otros eventos de seguridad.</p>
    </a>
</div>
