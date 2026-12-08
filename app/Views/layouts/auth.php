<?php /** @var string $title @var string $content */ ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e(config('app_name')) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
    <link href="<?= e(asset('css/bootstrap.min.css')) ?>" rel="stylesheet">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body class="dc-login">
<div class="fx-scanlines" aria-hidden="true"></div>
<div class="dc-login-wrap">
    <section class="dc-hero" aria-hidden="true">
        <canvas id="dcRadar"></canvas>
        <div class="dc-hero-top">
            <img src="<?= e(asset('img/emblem.webp')) ?>" alt="" width="54" height="54">
            <div>
                <div class="brand-name">DARK<span>CERT</span></div>
                <span class="brand-tag">Generador de certificados</span>
            </div>
        </div>
        <div class="dc-hero-main">
            <h1>Tus certificados,<br><span>bajo control.</span></h1>
            <p>CSR, CA propia, mTLS, post-cuántico, PFX/PEM y Java keytool desde una sola consola. Sin recordar comandos y sin dejar llaves en el servidor.</p>
            <ul class="dc-feats">
                <li><?= icon('shield', '') ?><span><b>Emisión</b>Self-signed, CA local y firma de servidor o cliente</span></li>
                <li><?= icon('atom', '') ?><span><b>Post-cuántico</b>ECDSA + ML-DSA con TLS 1.3 X25519MLKEM768</span></li>
                <li><?= icon('coffee', '') ?><span><b>Java keytool</b>JKS, CSR, importar firmado y cacerts</span></li>
            </ul>
        </div>
        <div class="dc-hero-term"><span class="p">darkcert@forge:~$</span> <span id="dcTyping"></span><i class="c"></i></div>
    </section>

    <section class="dc-panel">
        <div class="dc-panel-top"><?= \DarkCert\Core\View::partial('partials/lang_switch', ['back' => '/login']) ?></div>
        <div class="dc-panel-inner">
            <img class="auth-logo" src="<?= e(asset('img/logo.webp')) ?>" alt="DarkCert" width="560" height="560">
            <?= $content ?>
            <p class="dc-legal"><?= icon('lock', '') ?> Acceso restringido. Toda sesión queda registrada.</p>
        </div>
        <footer class="dc-copy">&copy; <strong>DarkCertificate</strong>, All Right Reserved by <a class="dc-author" href="https://x.com/bl4ckd34thz" target="_blank" rel="noopener noreferrer" title="@bl4ckd34thz en X"><strong>Bl4ckD34thz</strong></a></footer>
    </section>
</div>
<script src="<?= e(asset('js/login.js')) ?>"></script>
</body>
</html>
