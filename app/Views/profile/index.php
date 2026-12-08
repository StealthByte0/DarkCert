<?php /** @var array $me @var array $old @var array $errors */
use DarkCert\Core\View;
use DarkCert\Models\User; ?>
<?= View::partial('partials/page_head', ['icon' => 'user', 'heading' => 'Mi perfil', 'sub' => e($me['username']) . ' · ' . e(User::ROLES[$me['role']][0] ?? $me['role'])]) ?>
<?php if ($me['must_change'] === 1): ?>
    <div class="alert alert-warning">Estás usando una <strong>contraseña temporal</strong>. Cámbiala para poder usar DarkCert.</div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="section-title">Cambiar contraseña</div>
            <form method="post" action="<?= e(url('/perfil/password')) ?>" data-loading="Guardando…">
                <?= csrf_field() ?>
                <input type="text" name="username" value="<?= e($me['username']) ?>" autocomplete="username" hidden>
                <div class="row">
                    <?= text_field([], $errors, 'current_password', $me['must_change'] === 1 ? 'Contraseña temporal' : 'Contraseña actual', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password'], 'col-12') ?>
                    <?= text_field([], $errors, 'new_password', 'Nueva contraseña', ['type' => 'password', 'minlength' => '12', 'required' => true], 'col-md-6') ?>
                    <?= text_field([], $errors, 'new_password_confirmation', 'Confirmar', ['type' => 'password', 'required' => true], 'col-md-6') ?>
                </div>
                <p class="form-text mt-0">Mínimo 12 caracteres con 3 de: minúsculas, mayúsculas, números y símbolos, sin tu usuario. Al cambiarla se cierran tus otras sesiones.</p>
                <button type="submit" class="btn btn-neon"><?= icon('key', 'me-2') ?>Cambiar contraseña</button>
            </form>
        </div>
    </div>
    <?php if ($me['must_change'] !== 1): ?>
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="section-title">Mis datos</div>
            <form method="post" action="<?= e(url('/perfil')) ?>">
                <?= csrf_field() ?>
                <div class="row">
                    <?= text_field($old, $errors, 'name', 'Nombre', ['maxlength' => '100', 'required' => true], 'col-12') ?>
                    <?= text_field($old, $errors, 'email', 'Correo', ['type' => 'email', 'maxlength' => '254'], 'col-12') ?>
                </div>
                <ul class="hud-stats mb-4">
                    <li><span class="k">Último acceso</span><span class="v"><?= e($me['last_login_at'] ? date('Y-m-d H:i', $me['last_login_at']) : '—') ?></span></li>
                    <li><span class="k">Cuenta creada</span><span class="v"><?= e(date('Y-m-d', $me['created_at'])) ?></span></li>
                </ul>
                <button type="submit" class="btn btn-ghost">Guardar datos</button>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
