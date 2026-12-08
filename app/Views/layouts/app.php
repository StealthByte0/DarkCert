<?php
/** @var string $title @var string $content @var string $currentPath @var string|null $username @var array|null $user @var array $flash */
use DarkCert\Core\View;

$menu = require BASE_PATH . '/config/menu.php';
$isActive = static fn (string $path): bool => $currentPath === $path
    || ($path !== '/' && str_starts_with($currentPath, $path . '/'));
?>
<!DOCTYPE html>
<html lang="es" data-i18n-generating="Generando..." data-i18n-copied="¡Copiado!">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e(config('app_name')) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
    <link href="<?= e(asset('css/bootstrap.min.css')) ?>" rel="stylesheet">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="fx-backdrop" aria-hidden="true"></div>
<div class="fx-scanlines" aria-hidden="true"></div>

<div class="shell">
    <aside class="sidebar" id="sidebar">
        <a href="<?= e(url('/')) ?>" class="brand">
            <img src="<?= e(asset('img/emblem.webp')) ?>" alt="" width="54" height="54">
            <div>
                <div class="brand-name">DARK<span>CERT</span></div>
                <span class="brand-tag">Generador de certificados</span>
            </div>
        </a>

        <nav aria-label="Menú principal">
            <div class="nav-group">
                <a href="<?= e(url('/')) ?>" class="nav-link-x<?= $currentPath === '/' ? ' active' : '' ?>"><?= icon('home', '') ?>Inicio</a>
            </div>
            <?php foreach ($menu as $group => $items): ?>
                <div class="nav-group">
                    <div class="nav-label"><?= e($group) ?></div>
                    <?php foreach ($items as [$path, $ico, $name]): ?>
                        <a href="<?= e(url($path)) ?>" class="nav-link-x<?= $isActive($path) ? ' active' : '' ?>"><?= icon($ico, '') ?><?= e($name) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-radar" aria-hidden="true">
            <div class="radar radar-mini"><div class="radar-sweep"></div><div class="radar-core"></div></div>
            <div>SCAN ACTIVO<br>v<?= e(config('version')) ?></div>
        </div>
    </aside>
    <div class="sidebar-backdrop js-sidebar-close"></div>

    <div class="main">
        <header class="topbar">
            <button type="button" class="sidebar-toggle js-sidebar-toggle" aria-label="Mostrar menú" aria-controls="sidebar"><?= icon('menu', '') ?></button>
            <div class="binary-ticker" aria-hidden="true">
                <span>01001110 01110101 01101110 01100011 01100001 00100000 01100100 01100101 01101010 01100101 01110011 00100000 01100100 01100101 00100000 01100001 01110000 01110010 01100101 01101110 01100100 01100101 01110010 00101100 00100000 01110000 01101111 01110010 01110001 01110101 01100101 00100000 01101100 01100001 00100000 01110110 01101001 01100100 01100001 00100000 01101110 01110101 01101110 01100011 01100001 00100000 01100100 01100101 01101010 01100001 00100000 01100100 01100101 00100000 01100101 01101110 01110011 01100101 11000011 10110001 01100001 01110010</span>
            </div>
            <?= \DarkCert\Core\View::partial('partials/lang_switch', ['back' => $currentPath]) ?>
            <div class="user-chip">
                <a href="<?= e(url('/perfil')) ?>" class="user-link<?= $currentPath === '/perfil' ? ' active' : '' ?>" title="Mi perfil">
                    <span class="dot" aria-hidden="true"></span>
                    <span class="d-none d-sm-inline"><?= e(($user['name'] ?? '') ?: $username) ?></span>
                    <?php if ($user !== null): ?><span class="role-badge role-<?= e($user['role']) ?>"><?= e(\DarkCert\Models\User::ROLES[$user['role']][0] ?? $user['role']) ?></span><?php endif; ?>
                </a>
                <form method="post" action="<?= e(url('/logout')) ?>" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost"><?= icon('logout', 'me-1') ?>Salir</button>
                </form>
            </div>
        </header>

        <main class="page">
            <?= View::partial('partials/flash', ['flash' => $flash]) ?>
            <?= $content ?>
        </main>

        <footer class="footer">
            <span>&copy; <strong>DarkCertificate</strong>, All Right Reserved by <a class="dc-author" href="https://x.com/bl4ckd34thz" target="_blank" rel="noopener noreferrer" title="@bl4ckd34thz en X"><strong>Bl4ckD34thz</strong></a></span>
            <span>v<?= e(config('version')) ?></span>
        </footer>
    </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
