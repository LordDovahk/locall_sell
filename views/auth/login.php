<section class="tarjeta tarjeta-login">
    <h1>Locall Sell</h1>
    <p class="sub">Inicia sesión para continuar</p>
    <?php if (!empty($error)): ?>
        <div class="alerta alerta-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('auth/login')) ?>" autocomplete="off">
        <?= Csrf::campo() ?>
        <div class="campo">
            <label for="usuario">Usuario</label>
            <input type="text" id="usuario" name="usuario" value="<?= e($usuarioPrevio) ?>" maxlength="50" required autofocus autocomplete="username">
        </div>
        <div class="campo">
            <label for="password">Contraseña</label>
            <input type="password" id="password" name="password" maxlength="200" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primario btn-ancho">Entrar</button>
    </form>
</section>
