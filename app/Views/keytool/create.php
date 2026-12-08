<?php /** @var array $old @var array $errors @var array $keyTypes @var string $op @var bool $available */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'plus', 'heading' => 'Crear JKS + CSR', 'sub' => 'Equivale a <code>keytool -genkeypair</code> + <code>keytool -certreq</code>. Recibes un ZIP con el <code>.jks</code> y el <code>.csr</code>.']) ?>
<?= View::partial('partials/keytool_nav', ['op' => $op, 'available' => $available]) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/keytool/create')) ?>" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Dominio y llave</div>
        <div class="row">
            <?= text_field($old, $errors, 'cn', 'Common Name (dominio)', ['maxlength' => '253', 'placeholder' => 'app.ejemplo.com', 'required' => true], 'col-md-6') ?>
            <?= text_field($old, $errors, 'alias', 'Alias', ['maxlength' => '64', 'placeholder' => 'Si lo dejas vacío, se usa el dominio'], 'col-md-6') ?>
        </div>
        <?= View::partial('partials/key_days', ['old' => $old, 'errors' => $errors, 'keyTypes' => $keyTypes, 'maxDays' => 3650]) ?>
        <div class="section-title">Contraseña del keystore</div>
        <div class="row">
            <?= text_field($old, $errors, 'store_password', 'Contraseña', ['type' => 'password', 'minlength' => '8', 'required' => true], 'col-md-6', 'Se usa también para la llave (lo que esperan Tomcat y la mayoría de servidores).') ?>
            <?= text_field($old, $errors, 'store_password_confirmation', 'Confirmar contraseña', ['type' => 'password', 'required' => true], 'col-md-6') ?>
        </div>
        <?= View::partial('partials/sans', ['sans' => $old['sans'], 'errors' => $errors, 'help' => 'El dominio principal ya se incluye.']) ?>
        <?= View::partial('partials/subject', ['old' => $old, 'errors' => $errors, 'required' => false]) ?>
        <button type="submit" class="btn btn-neon"<?= $available ? '' : ' disabled' ?>><?= icon('download', 'me-2') ?>Crear y descargar ZIP</button>
    </form>
</div>
