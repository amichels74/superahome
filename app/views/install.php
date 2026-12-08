<section class="auth-card">
    <h1>Instalação</h1>
    <p class="muted">Cria ou atualiza as tabelas do banco de dados. Pode ser executado mais de uma vez com segurança.</p>
    <?php if ($result): ?>
        <div class="alert alert-<?= $result['ok'] ? 'success' : 'error' ?>"><?= e($result['msg']) ?></div>
        <?php if ($result['ok']): ?>
            <p class="center"><a class="btn btn-primary" href="<?= e(url('cadastrar')) ?>">Criar a primeira conta</a></p>
        <?php endif; ?>
    <?php endif; ?>
    <form method="post" action="<?= e(url('instalar')) ?>">
        <?= Csrf::field() ?>
        <label>Código de instalação <small class="muted">(o SETUP_TOKEN cadastrado no GitHub)</small>
            <input type="password" name="token" required autocomplete="off">
        </label>
        <button type="submit" class="btn btn-primary btn-block">Preparar banco de dados</button>
    </form>
</section>
