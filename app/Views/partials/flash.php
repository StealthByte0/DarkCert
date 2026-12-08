<?php /** @var list<array{type: string, message: string}> $flash */ ?>
<?php foreach ($flash ?? [] as $msg): ?>
    <?php $type = in_array($msg['type'], ['success', 'warning', 'danger', 'info'], true) ? $msg['type'] : 'info'; ?>
    <div class="alert alert-<?= e($type) ?> mb-4" role="alert"><?= e($msg['message']) ?></div>
<?php endforeach; ?>
