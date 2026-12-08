<?php /** @var array $old @var array $errors @var string $op @var bool $available */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'box', 'heading' => 'PFX a JKS', 'sub' => 'Equivale a <code>keytool -importkeystore</code>. El alias queda igual que en el PFX.']) ?>
<?= View::partial('partials/keytool_nav', ['op' => $op, 'available' => $available]) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/keytool/pfx')) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Origen</div>
        <?= View::partial('partials/file_field', ['name' => 'pfx_file', 'label' => 'Archivo .pfx / .p12', 'accept' => '.pfx,.p12', 'required' => true, 'errors' => $errors, 'help' => '']) ?>
        <div class="row">
            <?= text_field($old, $errors, 'pfx_password', 'Contraseña del PFX', ['type' => 'password', 'required' => true], 'col-md-6') ?>
        </div>
        <div class="section-title">Destino</div>
        <div class="row">
            <?= text_field($old, $errors, 'output_name', 'Nombre del archivo', ['maxlength' => '100', 'placeholder' => 'keystore'], 'col-md-12') ?>
            <?= text_field($old, $errors, 'jks_password', 'Contraseña del JKS', ['type' => 'password', 'minlength' => '8', 'required' => true], 'col-md-6') ?>
            <?= text_field($old, $errors, 'jks_password_confirmation', 'Confirmar contraseña', ['type' => 'password', 'required' => true], 'col-md-6') ?>
        </div>
        <button type="submit" class="btn btn-neon"<?= $available ? '' : ' disabled' ?>><?= icon('download', 'me-2') ?>Convertir y descargar</button>
    </form>
</div>
