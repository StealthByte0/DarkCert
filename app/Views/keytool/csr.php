<?php /** @var array $old @var array $errors @var string $op @var bool $available */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'doc', 'heading' => 'CSR desde JKS', 'sub' => 'Equivale a <code>keytool -certreq</code>. Útil para renovar con la misma llave o si perdiste el .csr.']) ?>
<?= View::partial('partials/keytool_nav', ['op' => $op, 'available' => $available]) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/keytool/csr')) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Keystore</div>
        <?= View::partial('partials/file_field', ['name' => 'store_file', 'label' => 'Keystore (.jks / .p12)', 'accept' => '.jks,.keystore,.p12,.pfx,.ks,.jceks', 'required' => true, 'errors' => $errors, 'help' => '']) ?>
        <div class="row">
            <?= text_field($old, $errors, 'store_password', 'Contraseña del keystore', ['type' => 'password', 'required' => true], 'col-md-6') ?>
            <?= text_field($old, $errors, 'alias', 'Alias', ['maxlength' => '64'], 'col-md-6', 'Opcional si el keystore tiene una sola llave.') ?>
        </div>
        <?= View::partial('partials/sans', ['sans' => $old['sans'], 'errors' => $errors, 'help' => 'Opcional: nombres a incluir en la CSR (el primero debe ser el dominio principal).']) ?>
        <button type="submit" class="btn btn-neon"<?= $available ? '' : ' disabled' ?>><?= icon('download', 'me-2') ?>Generar CSR</button>
    </form>
</div>
