<?php /** @var array $old @var array $errors @var array $keyTypes */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'shield', 'heading' => 'Certificado self-signed', 'sub' => 'Certificado de servidor autofirmado con SAN. Útil para laboratorio, desarrollo o servicios internos.']) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/selfsigned')) ?>" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Dominio y llave</div>
        <div class="row">
            <?= text_field($old, $errors, 'cn', 'Common Name (dominio)', ['maxlength' => '253', 'placeholder' => 'servidor.local o *.ejemplo.com', 'required' => true], 'col-12') ?>
        </div>
        <?= View::partial('partials/key_days', ['old' => $old, 'errors' => $errors, 'keyTypes' => $keyTypes, 'maxDays' => 3650]) ?>
        <?= View::partial('partials/sans', ['sans' => $old['sans'], 'errors' => $errors, 'help' => 'El dominio principal ya se incluye. Agrega aquí otros nombres o IPs.']) ?>
        <?= View::partial('partials/subject', ['old' => $old, 'errors' => $errors, 'required' => false]) ?>
        <button type="submit" class="btn btn-neon"><?= icon('download', 'me-2') ?>Generar y descargar ZIP</button>
        <p class="form-text mt-3 mb-0">Recibes <code>.crt</code> y <code>.key</code>. Los navegadores mostrarán advertencia: no está firmado por una CA de confianza.</p>
    </form>
</div>
