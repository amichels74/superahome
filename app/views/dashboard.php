<?php
$icons = ['cover' => '🪟', 'light' => '💡', 'switch' => '🔌', 'sensor' => '📟', 'lock' => '🔒', 'cover' => '🪟', 'climate' => '🌡️'];
$byRoom = [];
foreach ($devices as $d) {
    $byRoom[$d['room'] ?: 'Sem cômodo'][] = $d;
}
// "Sem cômodo" sempre por último
uksort($byRoom, fn ($a, $b) => ($a === 'Sem cômodo') <=> ($b === 'Sem cômodo') ?: strcmp($a, $b));
$onCount = count(array_filter($devices, fn ($d) => !empty($d['state']['on'])));
$offline = count(array_filter($devices, fn ($d) => !$d['online']));
?>
<section class="page-head">
    <div>
        <h1><?= e($home['name'] ?? 'Minha casa') ?></h1>
        <p class="muted">Olá, <?= e(explode(' ', $user['name'])[0]) ?>.</p>
    </div>
</section>

<?php if ($devices): ?>
    <section class="stats">
        <div class="stat"><span class="stat-value"><?= count($devices) ?></span><span class="stat-label">dispositivos</span></div>
        <div class="stat"><span class="stat-value" id="stat-on"><?= $onCount ?></span><span class="stat-label">ligados</span></div>
        <div class="stat"><span class="stat-value"><?= $offline ?></span><span class="stat-label">offline</span></div>
    </section>

    <?php foreach ($byRoom as $room => $list): ?>
        <section class="room">
            <h2><?= e($room) ?></h2>
            <div class="grid">
                <?php foreach ($list as $d): ?>
                    <?php $togglable = in_array($d['type'], ['light', 'switch'], true); ?>
                    <article class="device<?= !empty($d['state']['on']) ? ' is-on' : '' ?><?= $d['online'] ? '' : ' is-offline' ?>"
                             data-id="<?= (int) $d['id'] ?>" data-type="<?= e($d['type']) ?>">
                        <div class="device-top">
                            <span class="device-icon" aria-hidden="true"><?= $icons[$d['type']] ?? '⚙️' ?></span>
                            <?php if ($togglable): ?>
                                <button class="switch" role="switch" aria-checked="<?= !empty($d['state']['on']) ? 'true' : 'false' ?>"
                                        aria-label="Ligar ou desligar <?= e($d['name']) ?>" <?= $d['online'] ? '' : 'disabled' ?>></button>
                            <?php endif; ?>
                        </div>
                        <h3><?= e($d['name']) ?></h3>
                        <p class="device-state">
                            <?php if (!$d['online']): ?>
                                Offline
                            <?php elseif ($d['type'] === 'sensor' && isset($d['state']['temperature'])): ?>
                                <?= e(number_format((float) $d['state']['temperature'], 1, ',', '')) ?> °C · <?= (int) ($d['state']['humidity'] ?? 0) ?>% umidade
                            <?php elseif ($d['type'] === 'cover'): ?>
                                <?= isset($d['state']['position']) ? '<span class="pos">' . (int) $d['state']['position'] . '</span>% aberta' : 'Cortina' ?>
                            <?php elseif ($d['type'] === 'sensor' && isset($d['state']['contact'])): ?>
                                <?= $d['state']['contact'] === 'open' ? 'Aberta' : 'Fechada' ?>
                            <?php elseif ($d['type'] === 'sensor' && isset($d['state']['motion'])): ?>
                                <?= $d['state']['motion'] ? 'Movimento detectado' : 'Sem movimento' ?>
                            <?php elseif ($d['type'] === 'sensor'): ?>
                                Conectado
                            <?php elseif ($togglable): ?>
                                <span class="label-state"><?= !empty($d['state']['on']) ? 'Ligado' : 'Desligado' ?></span>
                                <?php if (isset($d['state']['power_w'])): ?> · <span class="power"><?= (int) $d['state']['power_w'] ?></span> W<?php endif; ?>
                            <?php endif; ?>
                            <?php if (isset($d['state']['battery'])): ?> · 🔋 <?= (int) $d['state']['battery'] ?>%<?php endif; ?>
                        </p>
                        <?php if ($d['type'] === 'cover' && $d['online']): ?>
                            <div class="cover-controls">
                                <button type="button" class="btn btn-ghost cover-btn" data-action="open">Abrir</button>
                                <button type="button" class="btn btn-ghost cover-btn" data-action="stop">Parar</button>
                                <button type="button" class="btn btn-ghost cover-btn" data-action="close">Fechar</button>
                            </div>
                            <?php if (isset($d['state']['position'])): ?>
                                <input type="range" class="position" min="0" max="100" value="<?= (int) $d['state']['position'] ?>"
                                       aria-label="Abertura de <?= e($d['name']) ?>">
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($d['type'] === 'light' && $d['online']): ?>
                            <input type="range" class="brightness" min="1" max="100" value="<?= (int) ($d['state']['brightness'] ?? 100) ?>"
                                   aria-label="Brilho de <?= e($d['name']) ?>">
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php else: ?>
    <section class="empty">
        <h2>Conecte seu hub Zigbee</h2>
        <p class="muted">Seus dispositivos aparecem aqui assim que você conectar a conta do seu hub.</p>
    </section>
<?php endif; ?>

<section class="hubs">
    <h2>Hubs</h2>
    <?php if (isset(array_flip(array_column($connections, 'provider'))['tuya']) && Auth::isAdmin($user)): ?>
        <p class="muted"><a href="<?= e(url('diagnostico/tuya')) ?>">Diagnóstico da Tuya</a></p>
    <?php endif; ?>
    <div class="grid">
        <?php foreach ($connections as $c): ?>
            <article class="hub">
                <h3><?= e(isset(Connectors::all()[$c['provider']]) ? Connectors::get($c['provider'])->label() : $c['provider']) ?></h3>
                <p class="<?= $c['status'] === 'error' ? 'text-error' : 'muted' ?>">
                    <?= $c['status'] === 'error' ? 'Sem comunicação com o hub' : 'Conectado' ?>
                </p>
                <form method="post" action="<?= e(url('hubs/desconectar')) ?>" onsubmit="return confirm('Desconectar este hub?')">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-ghost">Desconectar</button>
                </form>
            </article>
        <?php endforeach; ?>

        <?php $connected = array_column($connections, 'provider'); ?>
        <?php foreach ($connectable as $provider => $name): ?>
            <?php if (in_array($provider, $connected, true)) continue; ?>
            <article class="hub hub-add">
                <h3><?= e($name) ?></h3>
                <p class="muted">Importa os aparelhos da sua conta.</p>
                <form method="post" action="<?= e(url('hubs/conectar')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="provider" value="<?= e($provider) ?>">
                    <button class="btn btn-primary">Conectar</button>
                </form>
            </article>
        <?php endforeach; ?>

        <?php if (!in_array('demo', $connected, true)): ?>
            <article class="hub hub-add">
                <h3>Modo demonstração</h3>
                <p class="muted">Veja como o painel funciona com dispositivos simulados.</p>
                <form method="post" action="<?= e(url('hubs/conectar')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="provider" value="demo">
                    <button class="btn btn-primary">Ativar demonstração</button>
                </form>
            </article>
        <?php endif; ?>

        <?php foreach ($upcoming as $name): ?>
            <article class="hub hub-soon">
                <h3><?= e($name) ?></h3>
                <p class="muted">Em breve</p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
