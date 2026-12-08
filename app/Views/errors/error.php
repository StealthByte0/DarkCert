<?php /** @var int $status @var string $message @var bool $loggedIn */ ?>
<div class="dc-form text-center">
    <div class="hud-title display-4 mb-2"><?= e($status) ?></div>
    <p class="mb-4"><?= e($message) ?></p>
    <a class="btn btn-neon" href="<?= e(url($loggedIn ? '/' : '/login')) ?>">
        <?= $loggedIn ? 'Volver al inicio' : 'Ir a iniciar sesión' ?>
    </a>
</div>
