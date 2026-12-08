<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <title><?= e($pageTitle ? $pageTitle . ' · SuperaHome' : 'SuperaHome') ?></title>
    <link rel="manifest" href="<?= e(base_path() . '/manifest.webmanifest') ?>">
    <link rel="icon" href="<?= e(asset('icon.svg')) ?>" type="image/svg+xml">
    <link rel="apple-touch-icon" href="<?= e(asset('icon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <meta name="base-url" content="<?= e(url('')) ?>">
    <meta name="pretty-urls" content="<?= config('pretty_urls', true) ? '1' : '0' ?>">
</head>
<body>
<?php $u = Auth::user(); ?>
<header class="topbar">
    <a class="brand" href="<?= e(url('')) ?>">
        <img src="<?= e(asset('icon.svg')) ?>" alt="" width="28" height="28">
        <span>Supera<strong>Home</strong></span>
    </a>
    <?php if ($u): ?>
        <form method="post" action="<?= e(url('sair')) ?>" class="logout">
            <?= Csrf::field() ?>
            <span class="who"><?= e($u['name']) ?></span>
            <button type="submit" class="btn btn-ghost">Sair</button>
        </form>
    <?php endif; ?>
</header>
<main class="container">
    <?php foreach (take_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
</main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
