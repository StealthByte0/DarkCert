<?php /** @var array $old @var array $errors @var array $levels @var bool $supported */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'atom', 'heading' => 'Híbrido post-cuántico', 'sub' => 'Dos cadenas para el mismo dominio: ECDSA P-384 (clientes actuales) y ML-DSA (FIPS 204). TLS 1.3 negocia X25519MLKEM768.']) ?>
<?php if (!$supported): ?>
    <div class="alert alert-warning">El OpenSSL de este servidor no soporta ML-DSA. Se requiere OpenSSL 3.5 o superior.</div>
<?php endif; ?>
<div class="panel">
    <form method="post" action="<?= e(url('/pq')) ?>" class="js-download-form">
        <?= csrf_field() ?>
        <div class="section-title">Dominio</div>
        <div class="row">
            <?= text_field($old, $errors, 'cn', 'Common Name (dominio)', ['maxlength' => '253', 'placeholder' => 'pq.ejemplo.com', 'required' => true], 'col-md-6') ?>
            <?= text_field($old, $errors, 'ca_name', 'Nombre de las CAs', ['maxlength' => '48', 'required' => true], 'col-md-6') ?>
            <div class="col-md-6 mb-3">
                <label for="mldsa" class="form-label">Nivel ML-DSA</label>
                <select class="form-select<?= invalid($errors, 'mldsa') ?>" id="mldsa" name="mldsa">
                    <?php foreach ($levels as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $old['mldsa'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'mldsa') ?>
            </div>
            <?= text_field($old, $errors, 'days', 'Vigencia (días)', ['type' => 'number', 'min' => '1', 'max' => '825', 'required' => true], 'col-md-6') ?>
        </div>
        <?= View::partial('partials/sans', ['sans' => $old['sans'], 'errors' => $errors, 'help' => 'El dominio principal ya se incluye.']) ?>
        <button type="submit" class="btn btn-neon"<?= $supported ? '' : ' disabled' ?>><?= icon('download', 'me-2') ?>Generar y descargar ZIP</button>
        <p class="form-text mt-3 mb-0">El ZIP incluye <code>SERVER-CONFIG.txt</code> con la configuración para nginx, Apache y una prueba con <code>openssl s_server</code>.</p>
    </form>
</div>
