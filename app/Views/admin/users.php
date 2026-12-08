<?php
/** @var list<array> $users @var array $byRole @var array $names @var array $me @var array|null $temporary */
use DarkCert\Core\View;
use DarkCert\Models\User;

$when = static fn (?int $t): string => $t ? date('Y-m-d H:i', $t) : '—';
?>
<?= View::partial('partials/page_head', ['icon' => 'users', 'heading' => 'Usuarios y roles', 'sub' => 'Altas con contraseña temporal, roles, activar/desactivar y desbloqueos.']) ?>

<?php if ($temporary !== null): ?>
    <div class="panel dc-temp">
        <div class="section-title">Contraseña temporal de <?= e($temporary['username']) ?> (<?= e($temporary['action']) ?>)</div>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <code class="dc-temp-pass" id="tmpPass"><?= e($temporary['password']) ?></code>
            <button type="button" class="btn btn-ghost js-copy" data-copy="<?= e($temporary['password']) ?>"><?= icon('copy', 'me-1') ?>Copiar</button>
        </div>
        <p class="form-text mb-0 mt-3">Compártela por un canal seguro. <strong>No se volverá a mostrar</strong> y no se guarda en ningún lado.
            Al entrar, DarkCert le pedirá cambiarla.</p>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php foreach (User::ROLES as $key => [$name, $desc]): ?>
        <div class="col-md-4">
            <div class="tool-card">
                <span class="tool-icon"><?= icon($key === 'admin' ? 'crown' : ($key === 'operador' ? 'key' : 'eye'), '') ?></span>
                <span><h6><?= e($name) ?> · <?= (int) ($byRole[$key] ?? 0) ?></h6><p><?= e($desc) ?></p></span>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="panel">
    <div class="d-flex align-items-center mb-3">
        <div class="section-title flex-grow-1 m-0">Usuarios (<?= count($users) ?>)</div>
        <a class="btn btn-neon ms-3" href="<?= e(url('/admin/usuarios/nuevo')) ?>"><?= icon('plus', 'me-1') ?>Nuevo usuario</a>
    </div>
    <div class="table-responsive">
        <table class="table dc-table align-middle mb-0">
            <thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th>Alta</th><th class="text-end">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): $isMe = $u['id'] === $me['id']; ?>
                <tr class="<?= $u['active'] === 1 ? '' : 'dc-off' ?>">
                    <td>
                        <strong><?= e($u['name'] ?: $u['username']) ?></strong><?= $isMe ? ' <span class="role-badge">tú</span>' : '' ?><br>
                        <small class="text-secondary"><?= e($u['username']) ?><?= $u['email'] ? ' · ' . e($u['email']) : '' ?></small>
                    </td>
                    <td><span class="role-badge role-<?= e($u['role']) ?>"><?= e(User::ROLES[$u['role']][0] ?? $u['role']) ?></span></td>
                    <td>
                        <?php if ($u['active'] !== 1): ?><span class="st st-off">Inactivo</span>
                        <?php elseif ($u['must_change'] === 1): ?><span class="st st-warn">Contraseña temporal</span>
                        <?php else: ?><span class="st st-ok">Activo</span><?php endif; ?>
                    </td>
                    <td class="text-nowrap"><?= e($when($u['last_login_at'])) ?></td>
                    <td class="text-nowrap"><?= e($when($u['created_at'])) ?><?php if ($u['created_by'] && isset($names[$u['created_by']])): ?><br><small class="text-secondary">por <?= e($names[$u['created_by']]) ?></small><?php endif; ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-ghost" href="<?= e(url('/admin/usuarios/editar?id=' . $u['id'])) ?>" title="Editar"><?= icon('edit', '') ?></a>
                        <?php if (!$isMe): ?>
                            <form method="post" action="<?= e(url('/admin/usuarios/reset')) ?>" class="d-inline" data-confirm="¿Generar una contraseña temporal nueva para <?= e($u['username']) ?>? La actual deja de servir y se cierran sus sesiones.">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn btn-ghost" title="Contraseña temporal / desbloquear"><?= icon('key', '') ?></button>
                            </form>
                            <form method="post" action="<?= e(url('/admin/usuarios/estado')) ?>" class="d-inline" data-confirm="¿<?= $u['active'] === 1 ? 'Desactivar' : 'Activar' ?> a <?= e($u['username']) ?>?">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn <?= $u['active'] === 1 ? 'btn-danger-ghost' : 'btn-ghost' ?>" title="<?= $u['active'] === 1 ? 'Desactivar' : 'Activar' ?>"><?= icon('power', '') ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
