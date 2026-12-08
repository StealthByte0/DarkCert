<?php /** @var array $errors @var string $op @var bool $available @var string $listing */ use DarkCert\Core\View; $old = []; ?>
<?= View::partial('partials/page_head', ['icon' => 'search', 'heading' => 'Inspeccionar keystore', 'sub' => 'Equivale a <code>keytool -list -v</code>: alias, tipo de entrada, vigencia, emisor y huellas.']) ?>
<?= View::partial('partials/keytool_nav', ['op' => $op, 'available' => $available]) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/keytool/inspect')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <?= View::partial('partials/file_field', ['name' => 'store_file', 'label' => 'Keystore / cacerts', 'accept' => '', 'required' => true, 'errors' => $errors, 'help' => '']) ?>
        <div class="row">
            <?= text_field($old, $errors, 'store_password', 'Contraseña', ['type' => 'password', 'required' => true], 'col-md-6') ?>
        </div>
        <button type="submit" class="btn btn-neon"<?= $available ? '' : ' disabled' ?>><?= icon('search', 'me-2') ?>Inspeccionar</button>
    </form>
</div>
<?php if ($listing !== ''): ?>
    <div class="panel">
        <div class="section-title">Contenido</div>
        <pre class="listing"><?= e($listing) ?></pre>
    </div>
<?php endif; ?>
