<?php
/** @var string $format @var array $old @var array $errors */
use DarkCert\Core\View;

$ext = strtoupper($format);
$certAccept = '.cer,.crt,.pem,.der';
?>
<?= View::partial('partials/page_head', ['icon' => $format === 'pfx' ? 'box' : 'lock', 'heading' => $ext . ' (.' . $format . ')',
    'sub' => 'Empaqueta llave privada + certificado + cadena de la CA en un PKCS#12 con contraseña. Se verifica que la llave corresponda al certificado.']) ?>
<div class="panel">

    <form method="post" action="<?= e(url('/' . $format)) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="row">
            <div class="col-lg-6">
                <?= View::partial('partials/file_field', ['name' => 'key_file', 'label' => 'Llave privada (.key / .pem)', 'accept' => '.key,.pem', 'required' => true, 'errors' => $errors, 'help' => '']) ?>
                <div class="mb-3">
                    <label for="key_passphrase" class="form-label">Contraseña de la llave <span class="opt">(solo si está cifrada)</span></label>
                    <input type="password" class="form-control<?= invalid($errors, 'key_passphrase') ?>" id="key_passphrase" name="key_passphrase" autocomplete="off">
                    <?= field_error($errors, 'key_passphrase') ?>
                </div>
                <?= View::partial('partials/file_field', ['name' => 'cert_file', 'label' => 'Certificado firmado por la CA', 'accept' => $certAccept, 'required' => true, 'errors' => $errors, 'help' => 'PEM o DER.']) ?>
            </div>
            <div class="col-lg-6">
                <?= View::partial('partials/file_field', ['name' => 'inter_file', 'label' => 'Certificado CA (intermedio)', 'accept' => $certAccept, 'required' => false, 'errors' => $errors, 'help' => '']) ?>
                <?= View::partial('partials/file_field', ['name' => 'root_file', 'label' => 'Certificado ROOT', 'accept' => $certAccept, 'required' => false, 'errors' => $errors, 'help' => '']) ?>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4 mb-3">
                <label for="output_name" class="form-label">Nombre del archivo <span class="opt">(opcional)</span></label>
                <input type="text" class="form-control" id="output_name" name="output_name" value="<?= e($old['output_name']) ?>"
                       maxlength="64" placeholder="por defecto, el CN del certificado">
            </div>
            <div class="col-md-4 mb-3">
                <label for="password" class="form-label">Contraseña del <?= e($ext) ?> <span class="req">*</span></label>
                <input type="password" class="form-control<?= invalid($errors, 'password') ?>" id="password" name="password"
                       required minlength="8" autocomplete="new-password">
                <?= field_error($errors, 'password') ?>
            </div>
            <div class="col-md-4 mb-3">
                <label for="password_confirmation" class="form-label">Confirmar contraseña <span class="req">*</span></label>
                <input type="password" class="form-control<?= invalid($errors, 'password_confirmation') ?>" id="password_confirmation"
                       name="password_confirmation" required minlength="8" autocomplete="new-password">
                <?= field_error($errors, 'password_confirmation') ?>
            </div>
        </div>

        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" value="1" id="legacy" name="legacy"<?= $old['legacy'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="legacy">
                Modo compatible (3DES/SHA1) para Windows Server 2016, Java 8 o equipos antiguos
            </label>
        </div>

        <button type="submit" class="btn btn-neon"><?= icon('download', 'me-2') ?>Generar y descargar .<?= e($format) ?></button>
    </form>
</div>
