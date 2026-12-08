<?php /** @var array $sans @var array $errors @var string $help */
$rows = $sans ?: []; ?>
<div class="section-title">Nombres adicionales (SAN)</div>
<?php if (($help ?? '') !== ''): ?><p class="form-text mt-0"><?= e($help) ?></p><?php endif; ?>
<div id="san-list" class="mb-2">
    <?php foreach ($rows as $san): ?>
        <div class="input-group mb-2 san-row">
            <span class="input-group-text">DNS / IP</span>
            <input type="text" class="form-control" name="sans[]" value="<?= e($san) ?>" placeholder="api.ejemplo.com o 10.0.0.5" maxlength="253">
            <button type="button" class="btn btn-danger-ghost js-remove-san">Quitar</button>
        </div>
    <?php endforeach; ?>
</div>
<?= field_error($errors, 'sans') ?>
<button type="button" class="btn btn-ghost mb-4" id="js-add-san"><?= icon('plus', 'me-1') ?>Agregar nombre</button>
<template id="san-row-template">
    <div class="input-group mb-2 san-row">
        <span class="input-group-text">DNS / IP</span>
        <input type="text" class="form-control" name="sans[]" placeholder="api.ejemplo.com o 10.0.0.5" maxlength="253">
        <button type="button" class="btn btn-danger-ghost js-remove-san">Quitar</button>
    </div>
</template>
