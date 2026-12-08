<?php /** @var array $errors @var string $op @var bool $available */ use DarkCert\Core\View;
$cert = '.cer,.crt,.pem,.der'; $old = []; ?>
<?= View::partial('partials/page_head', ['icon' => 'shield', 'heading' => 'Truststore / cacerts', 'sub' => 'Agrega los certificados de tu CA para que Java confíe en ellos. Sube tu <code>cacerts</code> (o un truststore) y descárgalo actualizado, o déjalo vacío para crear un <code>truststore.jks</code> nuevo.']) ?>
<?= View::partial('partials/keytool_nav', ['op' => $op, 'available' => $available]) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/keytool/trust')) ?>" enctype="multipart/form-data" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Truststore</div>
        <?= View::partial('partials/file_field', ['name' => 'store_file', 'label' => 'cacerts / truststore', 'accept' => '', 'required' => false, 'errors' => $errors, 'help' => 'Suele estar en $JAVA_HOME/lib/security/cacerts. En Comandos tienes cómo ubicarlo.']) ?>
        <div class="row">
            <?= text_field($old, $errors, 'store_password', 'Contraseña', ['type' => 'password'], 'col-md-6', 'Vacío = changeit (la contraseña por defecto del cacerts de Java).') ?>
        </div>
        <div class="section-title">Certificados de confianza</div>
        <div class="row">
            <div class="col-md-4"><?= View::partial('partials/file_field', ['name' => 'root_file', 'label' => 'ROOT', 'accept' => $cert, 'required' => false, 'errors' => $errors, 'help' => '']) ?></div>
            <div class="col-md-4"><?= View::partial('partials/file_field', ['name' => 'inter_file', 'label' => 'CA intermedia', 'accept' => $cert, 'required' => false, 'errors' => $errors, 'help' => '']) ?></div>
            <div class="col-md-4"><?= View::partial('partials/file_field', ['name' => 'cert_file', 'label' => 'Servidor', 'accept' => $cert, 'required' => false, 'errors' => $errors, 'help' => '']) ?></div>
        </div>
        <p class="form-text">El alias de cada certificado se toma de su CN; si ya existe, se agrega un sufijo (-2, -3…).</p>
        <button type="submit" class="btn btn-neon"<?= $available ? '' : ' disabled' ?>><?= icon('download', 'me-2') ?>Agregar y descargar</button>
    </form>
</div>
