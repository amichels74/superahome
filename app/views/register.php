<section class="auth-card">
    <h1>Criar conta</h1>
    <p class="muted">Leva menos de um minuto.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('cadastrar')) ?>">
        <?= Csrf::field() ?>
        <label>Nome
            <input type="text" name="name" value="<?= e((string) ($old['name'] ?? '')) ?>" required maxlength="100" autocomplete="name" autofocus>
        </label>
        <label>E-mail
            <input type="email" name="email" value="<?= e((string) ($old['email'] ?? '')) ?>" required autocomplete="email">
        </label>
        <label>Senha <small class="muted">(mínimo 8 caracteres)</small>
            <input type="password" name="password" required minlength="8" autocomplete="new-password">
        </label>
        <button type="submit" class="btn btn-primary btn-block">Criar conta</button>
    </form>
    <p class="muted center">Já tem conta? <a href="<?= e(url('entrar')) ?>">Entrar</a></p>
</section>
