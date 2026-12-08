<?php /** @var array $old @var array $errors @var string $op @var bool $available */ use DarkCert\Core\View;
$cert = '.cer,.crt,.pem,.der'; ?>
<?= View::partial('partials/page_head', ['icon' => 'upload', 'heading' => 'Importar certificado firmado', 'sub' => 'Equivale a <code>keytool -importcert -trustcacerts</code> sobre el alias de la llave. Descargas el keystore actualizado.']) ?>
<?= View::partial('partials/keytool_nav', ['op' => $op, 'available' => $available]) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/keytool/import')) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Keystore</div>
        <?= View::partial('partials/file_field', ['name' => 'store_file', 'label' => 'Keystore con la llave (.jks / .p12)', 'accept' => '.jks,.keystore,.p12,.pfx,.ks,.jceks', 'required' => true, 'errors' => $errors, 'help' => '']) ?>
        <div class="row">
            <?= text_field($old, $errors, 'store_password', 'Contraseña del keystore', ['type' => 'password', 'required' => true], 'col-md-6') ?>
            <?= text_field($old, $errors, 'alias', 'Alias', ['maxlength' => '64'], 'col-md-6', 'Opcional si el keystore tiene una sola llave.') ?>
        </div>
        <div class="section-title">Respuesta de la CA</div>
        <?= View::partial('partials/file_field', ['name' => 'cert_file', 'label' => 'Certificado firmado', 'accept' => $cert, 'required' => true, 'errors' => $errors, 'help' => 'También acepta un PEM con toda la cadena.']) ?>
        <div class="row">
            <div class="col-md-6"><?= View::partial('partials/file_field', ['name' => 'inter_file', 'label' => 'Certificado intermedio', 'accept' => $cert, 'required' => false, 'errors' => $errors, 'help' => '']) ?></div>
            <div class="col-md-6"><?= View::partial('partials/file_field', ['name' => 'root_file', 'label' => 'Certificado ROOT', 'accept' => $cert, 'required' => false, 'errors' => $errors, 'help' => '']) ?></div>
        </div>
        <button type="submit" class="btn btn-neon"<?= $available ? '' : ' disabled' ?>><?= icon('download', 'me-2') ?>Importar y descargar</button>
    </form>
</div>
