<?php /** @var array $old @var array $errors @var array $keyTypes @var int $maxDays */ ?>
<div class="row">
    <div class="col-md-6 mb-3">
        <label for="key_type" class="form-label">Tipo de llave</label>
        <select class="form-select<?= invalid($errors, 'key_type') ?>" id="key_type" name="key_type">
            <?php foreach ($keyTypes as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $old['key_type'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'key_type') ?>
    </div>
    <?= text_field($old, $errors, 'days', 'Vigencia (días)', ['type' => 'number', 'min' => '1', 'max' => (string) $maxDays, 'required' => true], 'col-md-6', 'Máximo ' . $maxDays . ' días.') ?>
</div>
