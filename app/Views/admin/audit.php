<?php /** @var list<array> $rows @var list<array> $events @var string $event */ use DarkCert\Core\View; ?>
<?= View::partial('partials/page_head', ['icon' => 'list', 'heading' => 'Bitácora', 'sub' => 'Últimos 500 eventos. Se guarda cifrada en la base; nunca contiene contraseñas ni llaves.']) ?>
<div class="panel">
    <form method="get" action="<?= e(url('/admin/bitacora')) ?>" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <div>
            <label for="evento" class="form-label">Evento</label>
            <select class="form-select" id="evento" name="evento">
                <option value="">Todos</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= e($ev['event']) ?>"<?= $ev['event'] === $event ? ' selected' : '' ?>><?= e($ev['event']) ?> (<?= (int) $ev['n'] ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-ghost"><?= icon('search', 'me-1') ?>Filtrar</button>
    </form>
    <div class="table-responsive">
        <table class="table dc-table dc-table-sm align-middle mb-0">
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Evento</th><th>Detalle</th><th>IP</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-nowrap"><?= e(date('Y-m-d H:i:s', $r['created_at'])) ?></td>
                    <td><?= e($r['username'] ?? '—') ?></td>
                    <td><span class="ev ev-<?= str_contains($r['event'], 'fallido') || str_contains($r['event'], 'denegado') || str_contains($r['event'], 'bloqueado') || str_contains($r['event'], 'rechazado') || str_contains($r['event'], 'invalido') ? 'bad' : 'ok' ?>"><?= e($r['event']) ?></span></td>
                    <td class="dc-detail"><?= e($r['detail'] ?? '') ?></td>
                    <td class="text-nowrap"><?= e($r['ip'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?><tr><td colspan="5" class="text-secondary">Sin eventos.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
