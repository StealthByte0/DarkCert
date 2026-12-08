<?php
/** @var array $old @var array $errors */
use DarkCert\Core\View;

$certAccept = '.cer,.crt,.pem,.der';
?>
<?= View::partial('partials/page_head', ['icon' => 'layers', 'heading' => 'PEM (.pem)',
    'sub' => 'Une llave, certificado, intermedio y root en un solo PEM (en ese orden). Los DER se convierten automáticamente.']) ?>
<div class="panel">

    <form method="post" action="<?= e(url('/pem')) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="row">
            <div class="col-lg-6">
                <?= View::partial('partials/file_field', ['name' => 'key_file', 'label' => 'Llave privada (.key / .pem)', 'accept' => '.key,.pem', 'required' => true, 'errors' => $errors, 'help' => '']) ?>
                <div class="mb-3">
                    <label for="key_passphrase" class="form-label">Contraseña de la llave <span class="opt">(solo si está cifrada)</span></label>
                    <input type="password" class="form-control<?= invalid($errors, 'key_passphrase') ?>" id="key_passphrase" name="key_passphrase" autocomplete="off">
                    <?= field_error($errors, 'key_passphrase') ?>
                </div>
                <?= View::partial('partials/file_field', ['name' => 'cert_file', 'label' => 'Certificado primario', 'accept' => $certAccept, 'required' => true, 'errors' => $errors, 'help' => '']) ?>
            </div>
            <div class="col-lg-6">
                <?= View::partial('partials/file_field', ['name' => 'inter_file', 'label' => 'Certificado intermedio (CA)', 'accept' => $certAccept, 'required' => false, 'errors' => $errors, 'help' => '']) ?>
                <?= View::partial('partials/file_field', ['name' => 'root_file', 'label' => 'Certificado ROOT', 'accept' => $certAccept, 'required' => false, 'errors' => $errors, 'help' => '']) ?>
                <div class="mb-3">
                    <label for="output_name" class="form-label">Nombre del archivo <span class="opt">(opcional)</span></label>
                    <input type="text" class="form-control" id="output_name" name="output_name" value="<?= e($old['output_name']) ?>"
                           maxlength="64" placeholder="por defecto, el CN del certificado">
                </div>
            </div>
        </div>

        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" value="1" id="include_key" name="include_key"<?= $old['include_key'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="include_key">Incluir la llave privada en el archivo PEM</label>
        </div>

        <button type="submit" class="btn btn-neon"><?= icon('download', 'me-2') ?>Generar y descargar .pem</button>
    </form>
</div>
