<?php
/** @var bool $isNew @var array $old @var array $errors @var array $me */
use DarkCert\Core\View;
use DarkCert\Models\User;

$isMe = !$isNew && (int) $old['id'] === (int) $me['id'];
?>
<?= View::partial('partials/page_head', ['icon' => $isNew ? 'plus' : 'edit', 'heading' => $isNew ? 'Nuevo usuario' : 'Editar ' . $old['username'], 'sub' => '']) ?>
<div class="panel">
    <form method="post" action="<?= e(url('/admin/usuarios/guardar')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $old['id'] ?>">
        <div class="row">
            <?php if ($isNew): ?>
                <?= text_field($old, $errors, 'username', 'Usuario', ['maxlength' => '32', 'required' => true, 'autofocus' => true, 'autocapitalize' => 'none', 'pattern' => '[a-z][a-z0-9._\-]{2,31}', 'placeholder' => 'ej. jperez'], 'col-md-4', 'Minúsculas, números, punto o guion.') ?>
            <?php else: ?>
                <div class="col-md-4 mb-3"><label class="form-label">Usuario</label><input class="form-control" value="<?= e($old['username']) ?>" disabled></div>
            <?php endif; ?>
            <?= text_field($old, $errors, 'name', 'Nombre', ['maxlength' => '100', 'required' => true], 'col-md-4') ?>
            <?= text_field($old, $errors, 'email', 'Correo', ['type' => 'email', 'maxlength' => '254'], 'col-md-4') ?>
        </div>

        <div class="section-title">Rol</div>
        <div class="row g-3 mb-2">
            <?php foreach (User::ROLES as $key => [$name, $desc]): ?>
                <div class="col-md-4">
                    <label class="dc-role-opt">
                        <input type="radio" name="role" value="<?= e($key) ?>"<?= $old['role'] === $key ? ' checked' : '' ?><?= $isMe ? ' disabled' : '' ?>>
                        <span><b><?= e($name) ?></b><small><?= e($desc) ?></small></span>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($isMe): ?><input type="hidden" name="role" value="<?= e($old['role']) ?>"><p class="form-text">No puedes cambiar tu propio rol.</p><?php endif; ?>
        <?= field_error($errors, 'role') ?>

        <?php if ($isNew): ?>
            <div class="alert alert-success small mt-3">Al guardar se genera una <strong>contraseña temporal</strong> que verás una sola vez. El usuario la cambiará en su primer acceso.</div>
        <?php endif; ?>
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-neon"><?= $isNew ? 'Crear usuario' : 'Guardar cambios' ?></button>
            <a class="btn btn-ghost" href="<?= e(url('/admin/usuarios')) ?>">Cancelar</a>
        </div>
    </form>
</div>
