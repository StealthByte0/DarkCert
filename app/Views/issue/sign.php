<?php /** @var array $old @var array $errors @var array $keyTypes */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'pen', 'heading' => 'Firmar con CA', 'sub' => 'Emite un certificado de servidor o de cliente (mTLS) firmado por tu CA. Sube el certificado y la llave de la CA (por ejemplo, la creada en <a href="' . e(url('/ca')) . '">CA local</a>).']) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/sign')) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Tipo de certificado</div>
        <div class="seg mb-4" role="radiogroup">
            <input type="radio" id="type_server" name="type" value="server"<?= $old['type'] !== 'client' ? ' checked' : '' ?>>
            <label for="type_server">Servidor (TLS)</label>
            <input type="radio" id="type_client" name="type" value="client"<?= $old['type'] === 'client' ? ' checked' : '' ?>>
            <label for="type_client">Cliente (mTLS)</label>
        </div>
        <?= field_error($errors, 'type') ?>

        <div class="section-title">Autoridad certificadora</div>
        <div class="row">
            <div class="col-md-6"><?= View::partial('partials/file_field', ['name' => 'ca_cert', 'label' => 'Certificado de la CA', 'accept' => '.crt,.cer,.pem,.der', 'required' => true, 'errors' => $errors, 'help' => '']) ?></div>
            <div class="col-md-6"><?= View::partial('partials/file_field', ['name' => 'ca_key', 'label' => 'Llave privada de la CA', 'accept' => '.key,.pem', 'required' => true, 'errors' => $errors, 'help' => '']) ?></div>
            <?= text_field($old, $errors, 'ca_key_password', 'Contraseña de la llave de la CA', ['type' => 'password'], 'col-md-6', 'Solo si la llave está cifrada.') ?>
        </div>

        <div class="section-title">Certificado a emitir</div>
        <div class="row">
            <?= text_field($old, $errors, 'cn', 'Common Name', ['maxlength' => '253', 'placeholder' => 'Servidor: www.ejemplo.com · Cliente: usuario o servicio', 'required' => true], 'col-12') ?>
        </div>
        <?= View::partial('partials/key_days', ['old' => $old, 'errors' => $errors, 'keyTypes' => $keyTypes, 'maxDays' => 825]) ?>
        <?= View::partial('partials/sans', ['sans' => $old['sans'], 'errors' => $errors, 'help' => 'Servidor: el CN ya se incluye. Cliente: opcional.']) ?>

        <div class="section-title">Paquete para el cliente (opcional)</div>
        <div class="row">
            <?= text_field($old, $errors, 'p12_password', 'Contraseña del .p12', ['type' => 'password', 'minlength' => '8'], 'col-md-6', 'Si la escribes, se incluye un .p12 listo para importar en navegador o sistema operativo.') ?>
            <?= text_field($old, $errors, 'p12_password_confirmation', 'Confirmar contraseña', ['type' => 'password'], 'col-md-6') ?>
        </div>

        <?= View::partial('partials/subject', ['old' => $old, 'errors' => $errors, 'required' => false]) ?>
        <button type="submit" class="btn btn-neon"><?= icon('download', 'me-2') ?>Firmar y descargar ZIP</button>
        <p class="form-text mt-3 mb-0">La llave de la CA solo se usa durante esta petición y se borra al terminar.</p>
    </form>
</div>
