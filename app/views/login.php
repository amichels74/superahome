<section class="auth-card">
    <h1>Entrar</h1>
    <p class="muted">Controle sua casa de qualquer lugar.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('entrar')) ?>">
        <?= Csrf::field() ?>
        <label>E-mail
            <input type="email" name="email" value="<?= e((string) $email) ?>" required autocomplete="email" autofocus>
        </label>
        <label>Senha
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit" class="btn btn-primary btn-block">Entrar</button>
    </form>
    <p class="muted center">Ainda não tem conta? <a href="<?= e(url('cadastrar')) ?>">Criar conta</a></p>
</section>
