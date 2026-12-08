<?php
/** @var string $name @var string $label @var string $accept @var bool $required @var array $errors @var string $help */
?>
<div class="mb-3">
    <label for="<?= e($name) ?>" class="form-label"><?= e($label) ?><?= $required ? ' <span class="req">*</span>' : ' <span class="opt">(opcional)</span>' ?></label>
    <input type="file" class="form-control<?= invalid($errors, $name) ?>" id="<?= e($name) ?>" name="<?= e($name) ?>"
           accept="<?= e($accept) ?>"<?= $required ? ' required' : '' ?>>
    <?= field_error($errors, $name) ?>
    <?php if (($help ?? '') !== ''): ?><div class="form-text"><?= e($help) ?></div><?php endif; ?>
</div>
