<?php /** @var string $error @var string $username @var array $flash @var array|null $initial */ ?>
<div class="dc-form">
    <h2 class="hud-title">Bienvenido a DarkCert</h2>
    <p class="hud-sub mb-4">Accede con tus credenciales para continuar.</p>

    <?= \DarkCert\Core\View::partial('partials/flash', ['flash' => $flash]) ?>

    <?php if ($initial !== null): ?>
        <div class="alert alert-warning small">
            <strong>Primer arranque.</strong> Se creó el usuario <code><?= e($initial['user']) ?></code> con una contraseña aleatoria.
            Léela en el servidor:<br><code>cat <?= e($initial['file']) ?></code><br>
            Al entrar te pedirá cambiarla.
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger dc-shake" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login')) ?>" autocomplete="on" data-loading="Accediendo…">
        <?= csrf_field() ?>
        <label for="username" class="form-label">Usuario</label>
        <div class="dc-input mb-3">
            <?= icon('user', '') ?>
            <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>"
                   required maxlength="64" autocomplete="username" autocapitalize="none" spellcheck="false"<?= $username === '' ? ' autofocus' : '' ?>>
        </div>
        <label for="password" class="form-label">Contraseña</label>
        <div class="dc-input mb-1">
            <?= icon('key', '') ?>
            <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password"<?= $username !== '' ? ' autofocus' : '' ?>>
            <button type="button" class="dc-show" data-show="password" aria-label="Mostrar contraseña"><?= icon('eye', '') ?></button>
        </div>
        <div class="dc-caps" hidden>Bloq Mayús está activado</div>
        <button type="submit" class="btn btn-neon w-100 mt-3">Acceder <?= icon('send', 'ms-1') ?></button>
    </form>
    <p class="dc-help">¿Olvidaste tu contraseña? Pídele a un administrador que te genere una temporal.</p>
</div>
