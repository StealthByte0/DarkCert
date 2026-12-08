<?php /** @var string $back */ use DarkCert\Core\I18n; ?>
<nav class="lang-switch" aria-label="Idioma">
    <?php foreach (I18n::LANGS as $code => $name): ?>
        <a href="<?= e(lang_url($code, $back)) ?>" hreflang="<?= e($code) ?>" lang="<?= e($code) ?>" title="<?= e($name) ?>"<?= I18n::lang() === $code ? ' class="on" aria-current="true"' : '' ?>><?= e(strtoupper($code)) ?></a>
    <?php endforeach; ?>
</nav>
