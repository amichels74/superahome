<section class="page-head">
    <div>
        <h1>Diagnóstico Tuya</h1>
        <p class="muted">Dados técnicos que a Tuya envia sobre cada aparelho. Não contém senhas nem chaves.</p>
    </div>
</section>

<?php if ($error): ?>
    <div class="alert alert-error">Erro ao consultar a Tuya: <?= e($error) ?></div>
<?php endif; ?>

<h2>Consumo da API</h2>
<p class="muted">
    Chamadas à Tuya hoje: <strong><?= number_format($diag['calls']['today'], 0, ',', '.') ?></strong>
    · neste mês: <strong><?= number_format($diag['calls']['month'], 0, ',', '.') ?></strong>
    (plano de teste: 26.000 por mês; contagem aproximada, em horário UTC)
</p>

<h2>Cômodos</h2>
<?php if ($diag['room_errors']): ?>
    <ul class="diag-list">
        <?php foreach ($diag['room_errors'] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul>
<?php else: ?>
    <p class="muted">Nenhum erro ao ler os cômodos.</p>
<?php endif; ?>

<h2>Aparelhos (<?= count($diag['devices']) ?>)</h2>
<div class="diag-grid">
    <?php foreach ($diag['devices'] as $d): ?>
        <article class="device">
            <h3><?= e($d['name']) ?></h3>
            <p class="device-state">
                categoria <strong><?= e($d['category']) ?></strong>
                · <?= $d['online'] ? 'online' : 'offline' ?>
                · casa informada: <?= e($d['home']) ?>
                · cômodo: <?= e($d['room'] ?? '—') ?>
                <?= $d['gateway'] ? '· <strong>hub (escondido no painel)</strong>' : '' ?>
            </p>
            <pre class="diag-codes"><?= e(implode("\n", $d['status']) ?: '(sem dados de status)') ?></pre>
        </article>
    <?php endforeach; ?>
</div>
<p><a class="btn btn-ghost" href="<?= e(url('')) ?>">Voltar ao painel</a></p>
