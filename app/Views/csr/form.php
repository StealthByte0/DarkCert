<?php
/** @var string $mode @var array $old @var array $errors @var array $keyTypes @var array $digests */
$isSan = $mode === 'san';
$action = $isSan ? '/csr/san' : '/csr';
$sans = $old['sans'] ?: [''];
$text = static function (string $name, string $label, string $placeholder = '', string $extra = '') use ($old, $errors): string {
    return '<div class="col-md-6 mb-3">'
        . '<label for="' . e($name) . '" class="form-label">' . e($label) . '</label>'
        . '<input type="text" class="form-control' . invalid($errors, $name) . '" id="' . e($name) . '" name="' . e($name) . '"'
        . ' value="' . e($old[$name] ?? '') . '" placeholder="' . e($placeholder) . '" ' . $extra . '>'
        . field_error($errors, $name) . '</div>';
};
?>
<?= \DarkCert\Core\View::partial('partials/page_head', [
    'icon' => $isSan ? 'list' : 'doc',
    'heading' => $isSan ? 'CSR con SAN' : 'CSR',
    'sub' => ($isSan ? 'Una CSR con varios nombres; el primero es el principal (CN).' : 'Una CSR y su llave privada para un solo nombre.')
        . ' Recibes un ZIP con el <code>.csr</code> y el <code>.key</code>. El servidor no guarda copia de la llave.',
]) ?>
<div class="panel">

    <form method="post" action="<?= e(url($action)) ?>" class="js-download-form">
        <?= csrf_field() ?>

        <?php if ($isSan): ?>
            <div class="section-title">Nombres del certificado</div>
            <div id="san-list" class="mb-2">
                <?php foreach ($sans as $i => $san): ?>
                    <div class="input-group mb-2 san-row">
                        <span class="input-group-text"><?= $i === 0 ? 'Principal (CN)' : 'DNS / IP' ?></span>
                        <input type="text" class="form-control<?= $i === 0 ? invalid($errors, 'sans') : '' ?>" name="sans[]"
                               value="<?= e($san) ?>" placeholder="<?= $i === 0 ? 'www.ejemplo.com' : 'api.ejemplo.com o 10.0.0.5' ?>"<?= $i === 0 ? ' required' : '' ?>>
                        <?php if ($i > 0): ?><button type="button" class="btn btn-danger-ghost js-remove-san">Quitar</button><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?= field_error($errors, 'sans') ?>
            <button type="button" class="btn btn-ghost mb-4" id="js-add-san"><?= icon('plus', 'me-1') ?>Agregar nombre</button>
        <?php else: ?>
            <div class="row">
                <?= $text('cn', 'Common Name (dominio)', 'www.ejemplo.com o *.ejemplo.com', 'required maxlength="253"') ?>
            </div>
        <?php endif; ?>

        <div class="section-title">Llave y firma</div>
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
            <div class="col-md-6 mb-3">
                <label for="digest" class="form-label">Algoritmo de firma</label>
                <select class="form-select<?= invalid($errors, 'digest') ?>" id="digest" name="digest">
                    <?php foreach ($digests as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $old['digest'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'digest') ?>
            </div>
        </div>

        <div class="section-title">Datos de la organización</div>
        <div class="row">
            <?= $text('C', 'País (C)', 'MX', 'maxlength="2" required') ?>
            <?= $text('ST', 'Estado (ST)', '', 'maxlength="64" required') ?>
            <?= $text('L', 'Localidad (L)', '', 'maxlength="64" required') ?>
            <?= $text('O', 'Organización (O)', '', 'maxlength="64" required') ?>
            <?= $text('OU', 'Unidad organizativa (OU)', '', 'maxlength="64" required') ?>
            <?= $text('email', 'Correo (opcional)', 'infraestructura@ejemplo.com', 'maxlength="128"') ?>
        </div>

        <button type="submit" class="btn btn-neon"><?= icon('download', 'me-2') ?>Generar y descargar ZIP</button>
    </form>
</div>

<template id="san-row-template">
    <div class="input-group mb-2 san-row">
        <span class="input-group-text">DNS / IP</span>
        <input type="text" class="form-control" name="sans[]" placeholder="api.ejemplo.com o 10.0.0.5">
        <button type="button" class="btn btn-danger-ghost js-remove-san">Quitar</button>
    </div>
</template>
