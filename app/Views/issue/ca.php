<?php /** @var array $old @var array $errors @var array $keyTypes */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'crown', 'heading' => 'CA local', 'sub' => 'Crea tu propia autoridad certificadora raíz para firmar certificados de servidor y de cliente (mTLS).']) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/ca')) ?>" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Autoridad certificadora</div>
        <div class="row">
            <?= text_field($old, $errors, 'name', 'Nombre de la CA', ['maxlength' => '64', 'placeholder' => 'Mi Empresa Root CA', 'required' => true], 'col-12') ?>
        </div>
        <?= View::partial('partials/key_days', ['old' => $old, 'errors' => $errors, 'keyTypes' => $keyTypes, 'maxDays' => 7300]) ?>
        <div class="section-title">Protección de la llave</div>
        <div class="row">
            <?= text_field($old, $errors, 'key_password', 'Contraseña de la llave (recomendada)', ['type' => 'password', 'minlength' => '8'], 'col-md-6', 'Cifra la llave con AES-256. Déjala vacía para una llave sin cifrar.') ?>
            <?= text_field($old, $errors, 'key_password_confirmation', 'Confirmar contraseña', ['type' => 'password'], 'col-md-6') ?>
        </div>
        <?= View::partial('partials/subject', ['old' => $old, 'errors' => $errors, 'required' => false]) ?>
        <button type="submit" class="btn btn-neon"><?= icon('download', 'me-2') ?>Generar CA y descargar ZIP</button>
        <p class="form-text mt-3 mb-0">Guarda la llave de la CA fuera de los servidores. Con ella cualquiera puede emitir certificados en su nombre.</p>
    </form>
</div>
