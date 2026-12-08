<?php /** @var string $icon @var string $heading @var string $sub */ ?>
<div class="page-head">
    <div class="head-icon"><?= icon($icon, '') ?></div>
    <div>
        <h1 class="hud-title"><?= e($heading) ?></h1>
        <?php if (($sub ?? '') !== ''): ?><p class="hud-sub"><?= $sub ?></p><?php endif; ?>
    </div>
</div>
